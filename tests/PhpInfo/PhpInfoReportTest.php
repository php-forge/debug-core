<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\PhpInfo;

use PHPForge\Debug\PhpInfo\{PhpInfoCompactModule, PhpInfoDataNormalizer, PhpInfoReport, PhpInfoTocEntry, PhpInfoView};
use PHPForge\Debug\Tests\Provider\PhpInfoReportProvider;
use PHPUnit\Framework\Attributes\{DataProviderExternal, Group};
use PHPUnit\Framework\TestCase;

use function array_keys;
use function array_map;
use function array_search;
use function array_slice;
use function count;
use function get_loaded_extensions;
use function in_array;
use function ini_get_all;
use function preg_match;
use function preg_match_all;
use function preg_quote;
use function sort;
use function str_contains;
use function strtolower;
use function substr_count;

use const PHP_VERSION;
use const PHP_VERSION_ID;
use const SORT_FLAG_CASE;
use const SORT_STRING;

/**
 * Unit tests for {@see PhpInfoReport} against the data of the process that runs them, whose server API prints text.
 */
#[Group('phpinfo')]
final class PhpInfoReportTest extends TestCase
{
    public function testCompleteAddsOnlyTheDirectivesAnHtmlSectionLeavesOut(): void
    {
        $head = '<h2><a name="module_date" href="#module_date">date</a></h2>'
            . '<table><tr><td class="e">date.timezone</td><td class="v">UTC</td><td class="v">UTC</td></tr></table>';
        $tail = '<h2>Environment</h2><table><tr><td class="e">date.default_latitude</td></tr></table>';

        $latitude = ini_get('date.default_latitude');

        $report = PhpInfoReport::complete($head . $tail);

        self::assertStringStartsWith(
            "{$head}<table><tr class=\"h\"><th>Directive</th><th>Local Value</th><th>Master Value</th></tr><tr>",
            $report,
            'The rest of the directives must follow the section in a table of their own.',
        );
        self::assertStringContainsString(
            "<td class=\"e\">date.default_latitude</td><td class=\"v\">{$latitude}</td><td class=\"v\">{$latitude}</td>",
            $report,
            'Both values must be listed.',
        );
        self::assertStringEndsWith(
            "</table>{$tail}",
            $report,
            'The next section must stay as it is.',
        );
        self::assertSame(
            1,
            substr_count($report, '<td class="e">date.timezone</td>'),
            'A listed directive must not be repeated.',
        );
        self::assertSame(
            count((array) ini_get_all('date')) + 1,
            substr_count($report, '<td class="e">date.'),
            'Every directive must be listed.',
        );
    }

    public function testCompleteAddsTheDirectivesToTheFirstOfTwoEqualHeadings(): void
    {
        $report = PhpInfoReport::complete('<h2>date</h2><h2>date</h2><p>kept</p>');

        self::assertStringStartsWith(
            '<h2>date</h2><table>',
            $report,
            'The first section must list the directives.',
        );
        self::assertStringEndsWith(
            '</table><h2>date</h2><p>kept</p>',
            $report,
            'Everything after it must stay as it is.',
        );
    }

    public function testCompleteKeepsAnHtmlReportWithoutTheSection(): void
    {
        $report = '<h2>datetime</h2><table></table>';

        self::assertSame(
            $report,
            PhpInfoReport::complete($report),
            'Another heading must not be taken for the one of an extension.',
        );
    }

    public function testCompleteKeepsWhatSurroundsTheVariables(): void
    {
        $before = '<h1>PHP</h1><table></table>';
        $after = '<h2>PHP License</h2><table></table>';

        $report = PhpInfoReport::complete("{$before}<h2>PHP Variables</h2><table></table>{$after}");

        self::assertStringStartsWith(
            "{$before}<h2>PHP Variables</h2><table><tr class=\"h\">",
            $report,
            'The sections above must stay as they are.',
        );
        self::assertStringEndsWith(
            "</td></tr></table>{$after}",
            $report,
            'The sections below must follow the table.',
        );
    }

    /**
     * @param string $report Report of a server API, in HTML or as text.
     */
    #[DataProviderExternal(PhpInfoReportProvider::class, 'reports')]
    public function testCompleteRedactsTheDeniedKeysOfNestedVariables(string $report): void
    {
        $post = $_POST;

        $_POST = [
            'profile' => [
                'name' => '<Ada>',
                'account' => ['password' => 'nested-secret'],
            ],
        ];

        try {
            $html = PhpInfoReport::complete($report);
        } finally {
            $_POST = $post;
        }

        self::assertStringContainsString(
            <<<'HTML'
            <tr><td class="e">$_POST['profile']</td><td class="v"><pre>Array
            (
                [name] =&gt; &lt;Ada&gt;
                [account] =&gt; Array
                    (
                        [password] =&gt; [redacted]
                    )

            )
            </pre></td></tr>
            HTML,
            $html,
            'Only the denied key may lose its value.',
        );
        self::assertStringNotContainsString(
            'nested-secret',
            $html,
            'A nested credential must not reach the page.',
        );
        self::assertSame(
            1,
            substr_count($html, '<h2>PHP Variables</h2>'),
            'The variables must be listed once.',
        );
        self::assertStringContainsString(
            '</table><h2>PHP License</h2>',
            $html,
            'The next section must stay in place.',
        );
    }

    public function testTextReportListsEveryDirectiveOnceUnderItsExtension(): void
    {
        $html = self::textReport();

        foreach (get_loaded_extensions() as $extension) {
            if ($extension === 'Core') {
                continue;
            }

            $names = array_keys((array) ini_get_all(strtolower($extension)));

            if ($names === []) {
                continue;
            }

            preg_match_all(
                '%<tr><td class="e">([^<]+)</td><td class="v">(?:(?!</td>).)*</td><td class="v">%s',
                self::section($html, $extension),
                $rows,
            );

            self::assertSame(
                $names,
                $rows[1],
                "Directives of '{$extension}' must match the configuration.",
            );
        }
    }

    public function testTextReportListsTheDirectivesOfTheCoreAlone(): void
    {
        ini_set('ignore_user_abort', '1');

        try {
            $core = self::section(self::textReport(), 'Core');
        } finally {
            ini_restore('ignore_user_abort');
        }

        self::assertStringContainsString(
            '<td class="e">ignore_user_abort</td><td class="v">On</td><td class="v">Off</td>',
            $core,
            'The local value must precede the master value.',
        );

        self::assertStringContainsString(
            '<td class="e">memory_limit</td>',
            $core,
            'A directive of the core must be listed.',
        );
        self::assertStringNotContainsString(
            '<td class="e">date.timezone</td>',
            $core,
            'A directive of another extension must stay out.',
        );
        self::assertStringContainsString(
            '<td class="e">display_errors</td>',
            $core,
            'Every directive of the core must be listed.',
        );
        self::assertStringContainsString(
            '<td class="e">highlight.comment</td><td class="v">' . ini_get('highlight.comment') . '</td>',
            $core,
            'A value PHP wraps in markup must be read from the configuration.',
        );
        self::assertMatchesRegularExpression(
            '%<td class="e">enable_dl</td><td class="v">O(?:n|ff)</td><td class="v">O(?:n|ff)</td>%',
            $core,
            'A flag must read as PHP shows it.',
        );
        self::assertStringStartsWith(
            '<table><tr><td class="e">PHP Version</td><td class="v">' . PHP_VERSION . '</td></tr></table><table>',
            $core,
            'The facts must precede the directives.',
        );
    }

    public function testTextReportShowsEveryExtensionInTheOrderOfPhp(): void
    {
        $html = self::textReport();

        preg_match_all('%<h2>(.*?)</h2>%', $html, $headings);

        $extensions = get_loaded_extensions();

        sort($extensions, SORT_STRING | SORT_FLAG_CASE);

        $sections = array_slice($headings[1], 0, (int) array_search('Environment', $headings[1], true));

        self::assertSame(
            $extensions,
            $sections,
            'Each extension needs a section.',
        );
        self::assertSame(
            ['Environment', 'PHP Variables', 'PHP License', 'PHP Credits'],
            array_slice($headings[1], -4),
            'The report must end with the same sections as in HTML.',
        );
    }

    public function testTextReportShowsTheGeneralInformationTheLicenseAndTheCredits(): void
    {
        $view = self::view();
        $html = self::textReport();

        self::assertStringContainsString(
            '<td class="e">Server API</td><td class="v">Command Line Interface</td>',
            $html,
            'The general part must be read from the text.',
        );
        self::assertStringNotContainsString(
            '<td class="e">memory_limit</td>',
            explode('<h2>', $html)[0],
            'The general part must end before the configuration.',
        );
        self::assertStringContainsString(
            '<td class="e">Additional .ini files parsed</td><td class="v">'
                . implode(', ', array_map(trim(...), explode(',', (string) php_ini_scanned_files()))),
            $html,
            'A value on several lines must be complete.',
        );
        self::assertStringContainsString(
            '<tr><td class="e">Features</td></tr>',
            self::section($html, 'curl'),
            'A line without a value must keep its place among the facts.',
        );
        self::assertSame(
            substr_count($html, '<table>'),
            substr_count($html, '</table>'),
            'Every table must be closed.',
        );
        self::assertStringNotContainsString(
            'Zend Scripting Language Engine:',
            $html,
            'A line that belongs to no value must be left out.',
        );
        self::assertStringContainsString(
            PHP_VERSION_ID >= 80600
                ? '<h2>PHP License</h2><table><tr class="v"><td>PHP is free software. You may redistribute it and/or modify it under the<br>terms of'
                : '<h2>PHP License</h2><table><tr class="v"><td>This program is free software; you can redistribute it and/or modify<br>it under',
            $html,
            'The license must keep its lines without its title.',
        );
        self::assertStringContainsString(
            '<h2>PHP Credits</h2><table><tr class="v"><td>PHP Group<br>',
            $html,
            'The credits must follow without their title.',
        );
        self::assertStringContainsString(
            '<table><tr class="h"><th>PHP Authors</th></tr><tr class="h"><th>Contribution</th><th>Authors</th></tr><tr><td class="e">Zend Scripting Language Engine</td>',
            $html,
            'A centered caption and the column names must be headers.',
        );
        self::assertContains(
            'Environment',
            array_map(static fn(PhpInfoTocEntry $entry): string => $entry->title, $view->tocEntries),
            'The page must list the sections.',
        );
    }

    public function testTextReportShowsVariablesAndTheNormalizerRedactsThem(): void
    {
        $server = $_SERVER;
        $post = $_POST;
        $request = $_REQUEST;

        putenv('PHPINFO_PROBE=first=>second');

        $_SERVER['PHPINFO_LIST'] = ['one' => '<b>'];
        $_SERVER['PHPINFO_TOKEN'] = 'server-secret';
        $_POST = ['field' => '', 'password' => 'post-secret'];
        $_REQUEST = ['page' => '1'];

        try {
            $html = self::textReport();
            $view = self::view();
        } finally {
            $_SERVER = $server;
            $_POST = $post;
            $_REQUEST = $request;

            putenv('PHPINFO_PROBE');
        }

        self::assertStringContainsString(
            '<h2>Environment</h2><table><tr class="h"><th>Variable</th><th>Value</th></tr><tr><td class="e">',
            $html,
            'The table must carry the header the page groups variables by.',
        );
        self::assertStringContainsString(
            '<tr><td class="e">PHPINFO_PROBE</td><td class="v">first=&gt;second</td></tr>',
            $html,
            'A value must be read from the environment, not split.',
        );
        self::assertStringContainsString(
            "<td class=\"e\">\$_POST['field']</td><td class=\"v\"><i>no value</i></td>",
            $html,
            'An empty value must be marked as PHP does.',
        );
        self::assertStringContainsString(
            "<td class=\"e\">\$_REQUEST['page']</td><td class=\"v\">1</td>",
            $html,
            'The merged request variables must be listed.',
        );
        self::assertStringContainsString(
            "<td class=\"e\">\$_SERVER['PHPINFO_LIST']</td><td class=\"v\"><pre>Array\n(\n    [one] =&gt; &lt;b&gt;\n)\n</pre></td>",
            $html,
            'A list must be printed and encoded.',
        );
        self::assertStringNotContainsString(
            'server-secret',
            $view->modulesHtml,
            'A credential among the server variables must be redacted.',
        );
        self::assertStringNotContainsString(
            'post-secret',
            $view->modulesHtml,
            'A credential in the form must be redacted.',
        );
    }

    public function testTheNormalizerShowsEveryExtensionAndDirective(): void
    {
        $view = self::view();

        $titles = [
            ...array_map(static fn(PhpInfoTocEntry $entry): string => $entry->title, $view->tocEntries),
            ...array_map(static fn(PhpInfoCompactModule $module): string => $module->title, $view->compactModules),
        ];

        $hidden = [];

        foreach (get_loaded_extensions() as $extension) {
            if (!in_array($extension, $titles, true) && !str_contains($view->modulesHtml, "class=\"e\">{$extension}<")) {
                $hidden[] = $extension;
            }
        }

        foreach (array_keys((array) ini_get_all()) as $directive) {
            if (!str_contains($view->modulesHtml, "class=\"e\">{$directive}<")) {
                $hidden[] = $directive;
            }
        }

        self::assertSame(
            [],
            $hidden,
            'The page must show everything PHP loaded.',
        );
    }

    private static function section(string $html, string $extension): string
    {
        $pattern = '%<h2>' . preg_quote($extension, '%') . '</h2>(.*?)(?=<h2>)%s';

        return preg_match($pattern, $html, $section) === 1
            ? $section[1] ?? ''
            : self::fail("Section '{$extension}' is missing.");
    }

    private static function textReport(): string
    {
        ob_start();
        phpinfo();

        return PhpInfoReport::complete((string) ob_get_clean());
    }

    private static function view(): PhpInfoView
    {
        return PhpInfoDataNormalizer::capture();
    }
}
