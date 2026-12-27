<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Support;

use PHPForge\Debug\Capture\CapturePolicy;
use PHPForge\Debug\Helper\SensitiveDataRedactor;

use function array_filter;
use function array_key_first;
use function array_push;
use function array_values;
use function explode;
use function http_build_query;
use function ini_get;
use function parse_str;
use function preg_quote;
use function preg_split;
use function str_contains;
use function urldecode;

/**
 * Redacts a query as version `0.3.1` did, rebuilding it from the values PHP reads, to tell which values must be hidden.
 */
final readonly class ParsedUrlRedactor
{
    /**
     * Names with each form PHP rewrites or rejects.
     */
    private const array NAMES = [
        '',
        '%20api.key',
        '+token',
        '1',
        '1[a]',
        '1[token]',
        'BILLING.PIN',
        'a%26password',
        'a%3Bpassword',
        'a.b',
        'api.key',
        'api_key',
        'a[[password]',
        'billing%2Epin',
        'billing+pin',
        'billing.pin',
        'billing.pin[last]',
        'billing_pin',
        'card+number',
        'card_number',
        'filter',
        'filter[name]',
        'filter[pin]',
        'pass%77ord',
        'password%00x',
        'password[',
        'password]',
        'token',
        'token[a]',
        'user',
        'user[',
        'user[]',
        'user[a][password][b]',
        'user[password',
        'user[password]',
        'x%5Bpassword%5D',
        '[password]',
    ];

    public function __construct(private CapturePolicy $policy) {}

    /**
     * Returns the URLs in which the policy shows a value that version hid.
     *
     * @param string $separator Separator between the two pairs of each query.
     *
     * @return list<string> Redacted URLs holding the value.
     */
    public function exposed(string $separator): array
    {
        $exposed = [];

        foreach (self::NAMES as $name) {
            foreach (self::NAMES as $other) {
                array_push($exposed, ...$this->exposedBeside("{$name}=CANARY", "{$other}=x", $separator));
            }
        }

        return $exposed;
    }

    /**
     * Compares both redactions of a pair, placed before and after another one.
     *
     * @param string $pair Pair holding the value.
     * @param string $other Pair next to it.
     * @param string $separator Separator between them.
     *
     * @return list<string> Redacted URLs holding a value that must be hidden.
     */
    private function exposedBeside(string $pair, string $other, string $separator): array
    {
        // read last, no other pair overwrites the value, so it is missing only when it is denied or rejected.
        if (str_contains($this->redact("{$other}{$separator}{$pair}"), 'CANARY')) {
            return [];
        }

        $urls = [
            $this->policy->redactUrl("/?{$pair}{$separator}{$other}"),
            $this->policy->redactUrl("/?{$other}{$separator}{$pair}"),
        ];

        return array_values(array_filter($urls, static fn(string $url): bool => str_contains($url, 'CANARY')));
    }

    /**
     * Rebuilds a query without its denied values.
     *
     * @param string $query Query string.
     *
     * @return string Query string PHP reads the same values from.
     */
    private function redact(string $query): string
    {
        $denied = [];

        foreach ((array) preg_split('/[&' . preg_quote((string) ini_get('arg_separator.input'), '/') . ']/', $query) as $pair) {
            $name = urldecode(explode('=', (string) $pair)[0]);

            parse_str((string) $pair, $values);

            if ($this->policy->isSensitiveKey($name) || $this->policy->isSensitiveKey(explode('[', $name)[0])) {
                $denied[array_key_first($values) ?? ''] = SensitiveDataRedactor::PLACEHOLDER;
            }
        }

        parse_str($query, $parsed);

        return http_build_query($this->policy->redact($denied + $parsed));
    }
}
