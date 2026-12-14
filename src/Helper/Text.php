<?php

declare(strict_types=1);

namespace PHPForge\Debug\Helper;

use UIAwesome\Html\Helper\Encode;

use function array_key_exists;
use function is_string;
use function mb_strcut;
use function mb_strtolower;
use function parse_url;
use function preg_replace;
use function str_replace;
use function strlen;
use function trim;

/**
 * Provides small string conversions shared by the debugger panels.
 */
final class Text
{
    /**
     * Line break sequences, `\r\n` first so that it reads as one line break, as the HTML parser reads it.
     */
    private const array LINE_BREAKS = ["\r\n", "\r", "\n"];

    /**
     * Converts a CamelCase name into a lowercase id with `-` word separators, matching the Yii inflector semantics.
     *
     * @param string $name CamelCase name to convert.
     *
     * @return string Lowercase kebab-case id.
     */
    public static function camel2id(string $name): string
    {
        $replaced = preg_replace('/(?<!\p{Lu})\p{Lu}/u', '-\0', $name) ?? $name;

        return mb_strtolower(trim(str_replace('_', '-', $replaced), '-'), 'UTF-8');
    }

    /**
     * Writes each line break of HTML markup as the `&#10;` character reference, leaving the markup itself unchanged.
     *
     * Use it for markup that is already escaped and carries line breaks only in its text, such as
     * {@see PhpHighlighter::highlightCode()} output; {@see self::preserveLineBreaks()} escapes raw text first. `\r\n`
     * and a lone `\r` become one line break, as the HTML parser reads them.
     *
     * @param string $html Escaped HTML markup.
     *
     * @return string Markup without raw line breaks.
     */
    public static function preserveHtmlLineBreaks(string $html): string
    {
        return str_replace(self::LINE_BREAKS, '&#10;', $html);
    }

    /**
     * Escapes text for HTML content and writes each of its line breaks as the `&#10;` character reference.
     *
     * The UI Awesome block builders other than `<pre>` collapse consecutive line breaks in their rendered output, which
     * drops the blank lines of a multi-line value rendered inside them; a character reference survives that
     * normalization and still renders as a line break under `white-space: pre-wrap`. `\r\n` and a lone `\r` become one
     * line break, as the HTML parser reads them.
     *
     * @param string $text Raw text to render.
     *
     * @return string Escaped HTML content without raw line breaks.
     */
    public static function preserveLineBreaks(string $text): string
    {
        return self::preserveHtmlLineBreaks(Encode::content($text));
    }

    /**
     * Returns a key not yet used in an array, so a bounded key that collides with an earlier one keeps both entries.
     *
     * A taken key is shortened with {@see mb_strcut()}, never splitting a UTF-8 character, to fit the first free
     * ` #2`, ` #3`, ... suffix within `$maxBytes` bytes. The array is not modified.
     *
     * @param string $key Key of the entry to store, already bounded to `$maxBytes` bytes.
     * @param array<array-key, mixed> $used Entries already stored, keyed by the keys in use.
     * @param int $maxBytes Maximum byte length of a key carrying a suffix.
     *
     * @return string `$key` when free; otherwise `$key` shortened and followed by the first free suffix.
     */
    public static function uniqueKey(string $key, array $used, int $maxBytes): string
    {
        $candidate = $key;

        for ($suffix = 2; array_key_exists($candidate, $used); $suffix++) {
            $tag = " #{$suffix}";
            $candidate = mb_strcut($key, 0, $maxBytes - strlen($tag)) . $tag;
        }

        return $candidate;
    }

    /**
     * Strips the authority from a captured URL for display, retaining its path, non-empty query, and fragment.
     *
     * Unparsable URLs and the command line of a console run, as {@see Vocabulary::isConsoleRun()} decides from
     * `$method`, pass through unchanged. This is a display conversion, not URL validation or HTML escaping; callers
     * must retain the original diagnostic URL and escape the result at the rendering boundary.
     *
     * @param string $url Captured URL to convert for display.
     * @param string $method Captured method, so that a console command line such as `app:import --force` is not read
     * as a URL with an `app:` scheme; `''` treats `$url` as a URL.
     *
     * @return string Path with its non-empty query and fragment, or the original URL when unparsable or a command line.
     */
    public static function urlToPath(string $url, string $method = ''): string
    {
        $parsed = Vocabulary::isConsoleRun($method, $url) ? false : parse_url($url);

        if ($parsed === false) {
            return $url;
        }

        $path = is_string($parsed['path'] ?? null) ? $parsed['path'] : '/';
        $query = is_string($parsed['query'] ?? null) && $parsed['query'] !== '' ? '?' . $parsed['query'] : '';
        $fragment = is_string($parsed['fragment'] ?? null) && $parsed['fragment'] !== ''
            ? '#' . $parsed['fragment']
            : '';

        return "{$path}{$query}{$fragment}";
    }
}
