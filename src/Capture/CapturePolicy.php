<?php

declare(strict_types=1);

namespace PHPForge\Debug\Capture;

use InvalidArgumentException;
use PHPForge\Debug\Exception\Message;
use PHPForge\Debug\Helper\SensitiveDataRedactor;
use SensitiveParameter;

use function array_key_first;
use function array_keys;
use function array_map;
use function array_reverse;
use function explode;
use function get_object_vars;
use function http_build_query;
use function is_array;
use function is_object;
use function is_string;
use function mb_check_encoding;
use function mb_strcut;
use function parse_str;
use function preg_match;
use function preg_match_all;
use function strcspn;
use function strlen;
use function strpos;
use function strval;
use function substr;
use function substr_replace;
use function urldecode;

use const PREG_OFFSET_CAPTURE;
use const PREG_SET_ORDER;

/**
 * Applies the default redaction and size limits before debug data reaches persistent storage.
 */
final readonly class CapturePolicy
{
    /**
     * Raw body bytes retained by persistent capture when no explicit limit is configured.
     */
    public const int DEFAULT_MAX_BODY_BYTES = 65536;
    /**
     * Matches a `key=value` or `key: value` assignment up to the start of its value.
     */
    private const string ASSIGNMENT_PATTERN = '~(?<![[:alnum:]_.-])(["\']?)([[:alnum:]_.-]++)\\1\s*[:=]\s*~i';
    /**
     * Matches header names whose value is a `;` or `,` separated list that is sensitive as a whole.
     */
    private const string LINE_VALUE_KEY_PATTERN = '~(?:^|[_-])(?:authorization|cookie)$~i';
    /**
     * Matches a quoted value from its opening quote to the same unescaped closing quote.
     */
    private const string QUOTED_VALUE_PATTERN = '~\G(["\'])(?:(?!\1)[^\\\\]|\\\\.)*+\1~s';

    /**
     * PCRE patterns applied to complete original keys.
     *
     * @var list<string>
     */
    private array $sensitiveKeyPatterns;

    /**
     * Creates a capture policy with redaction and size limits.
     *
     * @param list<string> $sensitiveKeys Exact, case-insensitive keys to redact recursively.
     * @param int $maxBodyBytes Maximum raw request or response body bytes to retain; must be positive.
     * @param list<string> $sensitiveKeyPrefixes Literal, case-insensitive key prefixes to redact recursively.
     * @param list<string>|null $sensitiveKeyPatterns PCRE patterns applied to complete original keys. `null` uses
     * segment-aware defaults only with the default exact-key list; `[]` explicitly disables pattern matching.
     */
    public function __construct(
        private array $sensitiveKeys = SensitiveDataRedactor::DEFAULT_KEYS,
        private int $maxBodyBytes = self::DEFAULT_MAX_BODY_BYTES,
        private array $sensitiveKeyPrefixes = [],
        array|null $sensitiveKeyPatterns = null,
    ) {
        if ($this->maxBodyBytes < 1) {
            throw new InvalidArgumentException(
                Message::BODY_SIZE_INVALID->getMessage(),
            );
        }

        $this->sensitiveKeyPatterns = SensitiveDataRedactor::patterns($this->sensitiveKeys, $sensitiveKeyPatterns);

        // One probe rejects an empty prefix or an invalid pattern at configuration time instead of on first capture.
        $this->isSensitiveKey('');
    }

    /**
     * Returns whether a key is denied by this policy.
     *
     * @param string $key Original key to check case-insensitively.
     *
     * @return bool `true` when the key matches an exact name, a prefix, or a pattern rule; `false` otherwise.
     */
    public function isSensitiveKey(string $key): bool
    {
        return SensitiveDataRedactor::isSensitiveKey(
            $key,
            $this->sensitiveKeys,
            $this->sensitiveKeyPrefixes,
            $this->sensitiveKeyPatterns,
        );
    }

    /**
     * Returns the maximum number of body bytes that may reach persistent capture.
     *
     * @return int Configured body byte limit.
     */
    public function maxBodyBytes(): int
    {
        return $this->maxBodyBytes;
    }

    /**
     * Redacts sensitive keys throughout a bounded value tree.
     *
     * @template TKey of array-key
     *
     * @param array<TKey, mixed> $value Value tree to sanitize.
     *
     * @return array<TKey, mixed> Sanitized value tree.
     */
    public function redact(#[SensitiveParameter] array $value): array
    {
        return SensitiveDataRedactor::redact(
            $value,
            $this->sensitiveKeys,
            $this->sensitiveKeyPrefixes,
            $this->sensitiveKeyPatterns,
        );
    }

    /**
     * Redacts a decoded body and its raw representation, suppressing the raw representation whenever either
     * representation required redaction and truncating it at the configured byte boundary otherwise.
     *
     * Decoded values are masked by key and their string leaves pass through {@see redactText()}, so a secret carried
     * inside an ordinary field is masked in both representations. Without a decoded body the raw text keeps its
     * best-effort inline redaction. The byte limit counts the retained body only; the `[truncated]` marker follows it.
     * Valid UTF-8 is never cut inside a character, while a binary body is cut at the exact byte limit.
     *
     * @param string $raw Raw body exactly as received.
     * @param mixed $decoded Decoded body, or `null` when the body could not be decoded.
     *
     * @return array{decoded: mixed, raw: string} Sanitized decoded body and its bounded raw representation.
     */
    public function redactBody(#[SensitiveParameter] string $raw, #[SensitiveParameter] mixed $decoded): array
    {
        $sanitized = match (true) {
            is_array($decoded) => $this->redactLeaves($this->redact($decoded)),
            is_object($decoded) => $this->redactLeaves($this->redact(get_object_vars($decoded))),
            is_string($decoded) => $this->redactText($decoded),
            default => $decoded,
        };

        $body = $this->redactText($raw);

        if ($sanitized !== $decoded || ($decoded !== null && $body !== $raw)) {
            return ['decoded' => $sanitized, 'raw' => SensitiveDataRedactor::PLACEHOLDER];
        }

        return ['decoded' => $sanitized, 'raw' => $this->truncate($body)];
    }

    /**
     * Redacts common `key=value` and `key: value` secret fragments in diagnostic text.
     *
     * An unquoted value ends at the next `,`, `;`, `&`, or line break. A quoted value is replaced up to its closing
     * quote, or up to the end of the line when the quote is never closed, and a cookie or authorization header value
     * is replaced up to the end of the line. Text the redaction pattern cannot parse is replaced as a whole.
     *
     * @param string $text Diagnostic text to sanitize.
     *
     * @return string Text with every sensitive assignment value replaced.
     */
    public function redactText(#[SensitiveParameter] string $text): string
    {
        $matches = [];

        $parsed = preg_match_all(
            self::ASSIGNMENT_PATTERN,
            $text,
            $matches,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
        );

        if ($parsed === false) {
            // Text the pattern cannot parse may still hold a secret, so none of it is retained.
            return SensitiveDataRedactor::PLACEHOLDER;
        }

        // Later assignments are rewritten first so earlier match offsets stay valid.
        $assignments = array_reverse($matches);

        foreach ($assignments as $match) {
            [$assignment, $assignmentOffset] = $match[0];
            [$key] = $match[2];

            if ($this->isSensitiveKey($key) === false) {
                continue;
            }

            [$valueStart, $valueLength] = self::valueRange($text, $assignmentOffset + strlen($assignment), $key);

            $text = substr_replace(
                $text,
                SensitiveDataRedactor::PLACEHOLDER,
                $valueStart,
                $valueLength,
            );
        }

        return $text;
    }

    /**
     * Redacts sensitive values in a URL query string without changing the URL outside its query component.
     *
     * Each top-level key is checked as sent, before PHP replaces its dots and spaces with underscores, and the decoded
     * query is then redacted recursively like any value tree. The rebuilt query uses PHP's canonical key names.
     *
     * @param string $url URL to sanitize.
     *
     * @return string URL with every sensitive query value replaced.
     */
    public function redactUrl(#[SensitiveParameter] string $url): string
    {
        $fragmentPosition = strpos($url, '#');

        $fragment = $fragmentPosition === false ? '' : substr($url, $fragmentPosition);
        $withoutFragment = $fragmentPosition === false ? $url : substr($url, 0, $fragmentPosition);

        $queryPosition = strpos($withoutFragment, '?');

        if ($queryPosition === false) {
            return $url;
        }

        $rawQuery = substr($withoutFragment, $queryPosition + 1);

        $sensitiveKeys = $this->sensitiveQueryKeys($rawQuery);

        $query = [];

        parse_str($rawQuery, $query);

        foreach ($sensitiveKeys as $key) {
            $query[$key] = SensitiveDataRedactor::PLACEHOLDER;
        }

        return substr($withoutFragment, 0, $queryPosition + 1)
            . http_build_query($this->redact($query))
            . $fragment;
    }

    /**
     * Returns a new instance whose exact-key list also covers the given keys.
     *
     * The already resolved pattern rules are carried over, so extending the default key list keeps the segment-aware
     * defaults active instead of silently dropping them.
     *
     * @param list<string> $sensitiveKeys Extra exact, case-insensitive keys to redact recursively.
     *
     * @return self New instance denying both the configured and the additional keys.
     */
    public function withAdditionalSensitiveKeys(array $sensitiveKeys): self
    {
        return new self(
            [...$this->sensitiveKeys, ...$sensitiveKeys],
            $this->maxBodyBytes,
            $this->sensitiveKeyPrefixes,
            $this->sensitiveKeyPatterns,
        );
    }

    /**
     * Returns the position of the quote closing a quoted value, skipping backslash-escaped characters.
     *
     * @param string $text Text holding the value.
     * @param int $offset Position of the opening quote.
     *
     * @return int|null Position of the closing quote, or `null` when the value is never closed or cannot be parsed.
     */
    private static function closingQuote(string $text, int $offset): int|null
    {
        return preg_match(self::QUOTED_VALUE_PATTERN, $text, $match, 0, $offset) === 1
            ? $offset + strlen($match[0]) - 1
            : null;
    }

    /**
     * Applies {@see redactText()} to every string leaf of a key-redacted value tree.
     *
     * @param array<array-key, mixed> $value Value tree already bounded and masked by key.
     *
     * @return array<array-key, mixed> Value tree with redacted string leaves.
     */
    private function redactLeaves(#[SensitiveParameter] array $value): array
    {
        foreach ($value as $key => $item) {
            $value[$key] = match (true) {
                is_string($item) => $this->redactText($item),
                is_array($item) => $this->redactLeaves($item),
                default => $item,
            };
        }

        return $value;
    }

    /**
     * Returns the top-level query keys, as PHP names them, whose original name is sensitive.
     *
     * Each name is checked as sent and, for a bracketed name, also without its brackets, because PHP replaces the dots
     * and spaces of a top-level name with underscores when it decodes the query.
     *
     * @param string $rawQuery Query string without its leading question mark.
     *
     * @return list<int|string> Decoded top-level keys to replace as a whole.
     */
    private function sensitiveQueryKeys(#[SensitiveParameter] string $rawQuery): array
    {
        $pairs = [];

        foreach (explode('&', $rawQuery) as $pair) {
            $separator = strpos($pair, '=');
            $name = urldecode($separator === false ? $pair : substr($pair, 0, $separator));
            $bracket = strpos($name, '[');

            $pairs[$name] = $pair;

            if ($bracket !== false) {
                $pairs[substr($name, 0, $bracket)] = $pair;
            }
        }

        $sensitiveNames = SensitiveDataRedactor::matchingKeys(
            array_map(strval(...), array_keys($pairs)),
            $this->sensitiveKeys,
            $this->sensitiveKeyPrefixes,
            $this->sensitiveKeyPatterns,
        );

        $keys = [];

        foreach ($sensitiveNames as $name) {
            $canonical = [];

            parse_str($pairs[$name] ?? '', $canonical);

            $key = array_key_first($canonical);

            if ($key !== null) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * Cuts a raw body at the configured byte limit, appending the truncation marker when bytes were dropped.
     *
     * @param string $body Redacted raw body.
     *
     * @return string Body of at most {@see maxBodyBytes()} bytes plus the marker; valid UTF-8 stays valid.
     */
    private function truncate(string $body): string
    {
        if (strlen($body) <= $this->maxBodyBytes) {
            return $body;
        }

        $retained = mb_check_encoding($body, 'UTF-8')
            ? mb_strcut($body, 0, $this->maxBodyBytes, 'UTF-8')
            : substr($body, 0, $this->maxBodyBytes);

        return $retained . SensitiveDataRedactor::TRUNCATED;
    }

    /**
     * Returns the byte range of a sensitive assignment value.
     *
     * @param string $text Text holding the assignment.
     * @param int $start Position where the value starts.
     * @param string $key Assignment key.
     *
     * @return array{int, int} Start position and length of the bytes to replace.
     */
    private static function valueRange(string $text, int $start, string $key): array
    {
        $quote = $text[$start] ?? '';

        if ($quote === '"' || $quote === "'") {
            $closing = self::closingQuote($text, $start);

            return $closing === null
                ? [$start, strcspn($text, "\r\n", $start)]
                : [$start + 1, $closing - $start - 1];
        }

        if (preg_match(self::LINE_VALUE_KEY_PATTERN, $key) === 1) {
            return [$start, strcspn($text, "\r\n", $start)];
        }

        return [
            $start,
            strcspn($text, ",;&\r\n", $start),
        ];
    }
}
