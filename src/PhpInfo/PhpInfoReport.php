<?php

declare(strict_types=1);

namespace PHPForge\Debug\PhpInfo;

use PHPForge\Debug\Helper\SensitiveDataRedactor;
use ReflectionExtension;
use UIAwesome\Html\Helper\Encode;

use function array_diff_key;
use function array_filter;
use function array_map;
use function array_shift;
use function array_values;
use function count;
use function explode;
use function get_loaded_extensions;
use function getenv;
use function implode;
use function in_array;
use function ini_get_all;
use function is_array;
use function phpcredits;
use function preg_split;
use function print_r;
use function sort;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strstr;
use function strtolower;
use function substr;
use function trim;

use const INFO_LICENSE;
use const PREG_SPLIT_DELIM_CAPTURE;
use const SORT_FLAG_CASE;
use const SORT_STRING;

/**
 * Completes the {@see phpinfo()} report, so the page holds the same information under every server API.
 *
 * PHP prints the report as text instead of HTML under the `cli` API, which RoadRunner workers use, and leaves out the
 * directives of an extension that does not list them itself, such as `mysqlnd`, under any API.
 *
 * @internal
 */
final class PhpInfoReport
{
    /**
     * Header of the directive tables in the text report.
     */
    private const string DIRECTIVES_HEADER = 'Directive => Local Value => Master Value';
    /**
     * Rows of the text report that name the columns of a table.
     */
    private const array HEADERS = [
        'Contribution => Authors',
        'Feature => Enabled/Disabled',
        'Module => Authors',
    ];
    /**
     * Title of the license, which PHP 8.6 shortens.
     */
    private const string LICENSE_TITLE = '/^phpinfo\(\)\s+(?:PHP )?License\n/';
    /**
     * Start of the color sequences of the terminal banner one extension prints.
     */
    private const string TERMINAL_BANNER = "\e[1m";
    /**
     * End of the color sequences of that banner.
     */
    private const string TERMINAL_RESET = "\e[0m";
    /**
     * First line of the text report.
     */
    private const string TEXT_REPORT = "phpinfo()\n";
    /**
     * Heading of the section that lists the superglobals.
     */
    private const string VARIABLES_HEADING = '<h2>PHP Variables</h2>';

    /**
     * Returns the report as HTML with every directive of the loaded extensions and without the denied values that the
     * superglobals nest.
     *
     * @param string $output Output of {@see phpinfo()}, in HTML or as text.
     *
     * @return string Report in the markup {@see phpinfo()} produces.
     */
    public static function complete(string $output): string
    {
        $html = str_starts_with($output, self::TEXT_REPORT) ? self::fromText($output) : self::replaceVariables($output);

        foreach (get_loaded_extensions() as $extension) {
            $html = self::addMissingDirectives($html, $extension);
        }

        return $html;
    }

    /**
     * Appends the directives the report leaves out to the section of an extension.
     *
     * @param string $html Report to complete.
     * @param string $extension Extension name.
     *
     * @return string Report, unchanged when it has no section for the extension or lists every directive.
     */
    private static function addMissingDirectives(string $html, string $extension): string
    {
        $heading = "%(<h2>(?:<a [^>]*>)?{$extension}(?:</a>)?</h2>)%";

        $parts = preg_split($heading, $html, 2, PREG_SPLIT_DELIM_CAPTURE);

        if ($parts === false || count($parts) !== 3) {
            return $html;
        }

        [$before, $title, $after] = $parts;

        // the next heading ends the section.
        $body = explode('<h', $after)[0];

        $rows = '';

        foreach (self::directives($extension) as $name => $values) {
            if (!str_contains($body, "<td class=\"e\">{$name}</td>")) {
                $rows .= self::row([$name, ...$values]);
            }
        }

        $directives = $rows === '' ? '' : self::directiveTable($rows);

        return $before . $title . $body . $directives . substr($after, strlen($body));
    }

    /**
     * Splits a text into its paragraphs.
     *
     * @param string $text Text report, or a part of it.
     *
     * @return list<non-empty-list<string>> Lines of each paragraph.
     */
    private static function blocks(string $text): array
    {
        $blocks = [];

        foreach (explode("\n\n", str_replace(self::TERMINAL_RESET, '', $text)) as $block) {
            $lines = array_filter(
                explode("\n", $block),
                static fn(string $line): bool => !str_contains($line, self::TERMINAL_BANNER) && $line !== '',
            );

            if ($lines !== []) {
                $blocks[] = array_values($lines);
            }
        }

        return $blocks;
    }

    /**
     * Captures what a function prints.
     *
     * @param callable(): mixed $print Function to run.
     *
     * @return string Printed text.
     */
    private static function captured(callable $print): string
    {
        \ob_start();

        $print();

        return (string) \ob_get_clean();
    }

    /**
     * Splits a line of the text report into a name and its value.
     *
     * @param string $line Line of the text report.
     *
     * @return non-empty-list<string> Name and value, or the whole line when it holds no value.
     */
    private static function cells(string $line): array
    {
        return explode(' =>', $line, 2);
    }

    /**
     * Returns the directives of an extension with their local and master values.
     *
     * @param string $extension Extension name.
     *
     * @return array<string, list<string>> Values indexed by directive name.
     */
    private static function directives(string $extension): array
    {
        $directives = self::iniEntries($extension);

        if ($extension === 'Core') {
            // PHP returns the directives of every extension for this name.
            foreach (get_loaded_extensions() as $other) {
                if ($other !== 'Core') {
                    $directives = array_diff_key($directives, self::iniEntries($other));
                }
            }
        }

        return $directives;
    }

    /**
     * Wraps directive rows in the table {@see phpinfo()} prints for them.
     *
     * @param string $rows Rendered rows.
     *
     * @return string Table with its header row.
     */
    private static function directiveTable(string $rows): string
    {
        return '<table><tr class="h"><th>Directive</th><th>Local Value</th><th>Master Value</th></tr>'
            . "{$rows}</table>";
    }

    /**
     * Rebuilds the HTML report of a server API that prints text.
     *
     * The general part comes from the text. The rest is read where PHP takes it from, extension by extension, because
     * the text marks neither the headings nor the end of a value.
     *
     * @param string $text Text report.
     *
     * @return string Report in the markup {@see phpinfo()} produces.
     */
    private static function fromText(string $text): string
    {
        $html = self::general(explode("\n ___", $text)[0]);

        $extensions = get_loaded_extensions();

        sort($extensions, SORT_STRING | SORT_FLAG_CASE);

        foreach ($extensions as $extension) {
            $html .= self::module($extension);
        }

        $license = self::captured(static fn(): bool => \phpinfo(INFO_LICENSE));
        $credits = self::captured(static fn(): bool => phpcredits());

        return $html
            . self::variables('<h2>Environment</h2>', getenv())
            . self::superglobals()
            . '<h2>PHP License</h2>' . self::tables(self::blocks((string) \preg_replace(self::LICENSE_TITLE, '', $license)))
            . '<h2>PHP Credits</h2>' . self::tables(self::sectionBlocks($credits, 'PHP Credits'));
    }

    /**
     * Converts the general part of the text report, where a value can continue on the next lines.
     *
     * @param string $text General part of the text report.
     *
     * @return string Table of the general information.
     */
    private static function general(string $text): string
    {
        $values = [];

        foreach (self::blocks($text) as $lines) {
            $name = null;

            foreach ($lines as $line) {
                $cells = self::cells($line);

                if (isset($cells[1])) {
                    [$name, $values[$name]] = $cells;
                } elseif ($name !== null) {
                    $values[$name] .= " {$line}";
                }
            }
        }

        $rows = '';

        foreach ($values as $name => $value) {
            $rows .= self::row([$name, $value]);
        }

        return "<table>{$rows}</table>";
    }

    /**
     * Reads the configuration entries PHP registers for an extension.
     *
     * @param string $extension Extension name.
     *
     * @return array<string, list<string>> Local and master value indexed by directive name.
     */
    private static function iniEntries(string $extension): array
    {
        $entries = [];

        /** @var array<string, array{global_value: string|null, local_value: string|null}> $registered */
        $registered = ini_get_all(strtolower($extension));

        foreach ($registered as $name => $values) {
            $entries[$name] = [
                (string) $values['local_value'],
                (string) $values['global_value'],
            ];
        }

        return $entries;
    }

    /**
     * Converts the section of one extension.
     *
     * @param string $extension Extension name.
     *
     * @return string Heading and tables.
     */
    private static function module(string $extension): string
    {
        $text = self::captured((new ReflectionExtension($extension))->info(...));

        $facts = [];
        $shown = [];

        foreach (self::sectionBlocks($text, $extension) as $lines) {
            if ($lines[0] === self::DIRECTIVES_HEADER) {
                $shown = $lines;
            } else {
                $facts[] = $lines;
            }
        }

        $rows = '';

        foreach (self::directives($extension) as $name => $values) {
            $rows .= self::row([$name, ...(self::shownValues($name, $shown) ?? $values)]);
        }

        return '<h2>' . Encode::content($extension) . '</h2>'
            . self::tables($facts)
            . ($rows === '' ? '' : self::directiveTable($rows));
    }

    /**
     * Replaces the superglobals PHP lists in an HTML report, whose nested values it prints as text.
     *
     * @param string $html Report in HTML.
     *
     * @return string Report, unchanged when it lists no superglobals.
     */
    private static function replaceVariables(string $html): string
    {
        $before = strstr($html, self::VARIABLES_HEADING, true);

        if ($before === false) {
            return $html;
        }

        // PHP encodes the values, so the first closing tag ends the table.
        $rest = (string) strstr(substr($html, strlen($before)), '</table>');

        return $before . self::superglobals() . substr($rest, strlen('</table>'));
    }

    /**
     * Renders a row with the classes {@see phpinfo()} gives to names and values.
     *
     * @param list<string> $cells Cell texts, the name first.
     *
     * @return string Table row.
     */
    private static function row(array $cells): string
    {
        $name = Encode::content(array_shift($cells) ?? '');

        $html = "<td class=\"e\">{$name}</td>";

        foreach ($cells as $cell) {
            $html .= '<td class="v">' . self::value($cell) . '</td>';
        }

        return "<tr>{$html}</tr>";
    }

    /**
     * Returns the paragraphs of a section without its heading.
     *
     * @param string $text Text of the section.
     * @param string $title Heading of the section.
     *
     * @return list<non-empty-list<string>> Lines of each paragraph.
     */
    private static function sectionBlocks(string $text, string $title): array
    {
        $blocks = self::blocks($text);

        if (($blocks[0][0] ?? null) === $title) {
            array_shift($blocks[0]);
        }

        return array_values(array_filter($blocks, static fn(array $lines): bool => $lines !== []));
    }

    /**
     * Returns the values PHP shows for a directive, such as `On` instead of `1`.
     *
     * @param string $name Directive name.
     * @param list<string> $lines Directive lines of the text report.
     *
     * @return array{string, string}|null Local and master value, or `null` when the line is missing or ambiguous.
     */
    private static function shownValues(string $name, array $lines): array|null
    {
        foreach ($lines as $line) {
            $cells = explode(' => ', $line);

            // PHP wraps the values of the highlighting directives in markup, whose tag depends on the version.
            if ($cells[0] === $name && count($cells) === 3 && !str_contains($line, '</')) {
                return [$cells[1], $cells[2]];
            }
        }

        return null;
    }

    /**
     * Lists the superglobals in the order of PHP, with the values of their denied keys replaced at any depth.
     *
     * @return string Heading and table.
     */
    private static function superglobals(): string
    {
        $variables = [
            '_REQUEST' => $_REQUEST,
            '_GET' => $_GET,
            '_POST' => $_POST,
            '_FILES' => $_FILES,
            '_COOKIE' => $_COOKIE,
            '_SERVER' => $_SERVER,
            '_ENV' => $_ENV,
        ];

        $rows = [];

        foreach ($variables as $variable => $values) {
            foreach (SensitiveDataRedactor::redact($values) as $key => $value) {
                $rows["\${$variable}['{$key}']"] = $value;
            }
        }

        return self::variables(self::VARIABLES_HEADING, $rows);
    }

    /**
     * Converts one line of a table.
     *
     * @param string $line Line of the text report.
     *
     * @return string Header row for a caption or for column names, otherwise a row with the name and its value.
     */
    private static function tableRow(string $line): string
    {
        $cells = self::cells($line);

        // captions are centered with spaces.
        if (in_array($line, self::HEADERS, true) || (count($cells) === 1 && str_starts_with($line, '  '))) {
            $headers = array_map(static fn(string $cell): string => Encode::content(trim($cell)), $cells);

            return '<tr class="h"><th>' . implode('</th><th>', $headers) . '</th></tr>';
        }

        return self::row($cells);
    }

    /**
     * Converts paragraphs of the text report into tables, or into notes when they hold no values.
     *
     * @param list<non-empty-list<string>> $blocks Lines of each paragraph.
     *
     * @return string One table per paragraph.
     */
    private static function tables(array $blocks): string
    {
        $html = '';

        foreach ($blocks as $lines) {
            if (!str_contains(implode("\n", $lines), ' =>')) {
                $note = implode('<br>', array_map(static fn(string $line): string => Encode::content(trim($line)), $lines));

                $html .= "<table><tr class=\"v\"><td>{$note}</td></tr></table>";

                continue;
            }

            $html .= '<table>' . implode('', array_map(self::tableRow(...), $lines)) . '</table>';
        }

        return $html;
    }

    /**
     * Renders a value as {@see phpinfo()} does.
     *
     * @param string $value Value text.
     *
     * @return string Encoded value, or the mark of an empty one.
     */
    private static function value(string $value): string
    {
        $text = trim($value);

        return $text === '' ? '<i>no value</i>' : Encode::content($text);
    }

    /**
     * Renders a section of variables.
     *
     * @param string $heading Section heading in HTML.
     * @param array<array-key, mixed> $variables Values indexed by name.
     *
     * @return string Heading and table.
     */
    private static function variables(string $heading, array $variables): string
    {
        $rows = '';

        foreach ($variables as $name => $value) {
            $text = print_r($value, true);

            $rows .= '<tr><td class="e">' . Encode::content((string) $name) . '</td><td class="v">'
                . (is_array($value) ? '<pre>' . Encode::content($text) . '</pre>' : self::value($text))
                . '</td></tr>';
        }

        return "{$heading}<table><tr class=\"h\"><th>Variable</th><th>Value</th></tr>{$rows}</table>";
    }
}
