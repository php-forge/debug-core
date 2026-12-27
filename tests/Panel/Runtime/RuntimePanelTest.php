<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Panel\Runtime;

use PHPForge\Debug\Panel\{PanelRenderer, PanelTitle};
use PHPForge\Debug\Panel\Runtime\{RuntimePanel, RuntimeSnapshot};
use PHPForge\Debug\{PanelView, Tone};
use PHPForge\Debug\Presenter\{
    FactEntry,
    ParagraphBlock,
    PillEntry,
    ReadoutEntry,
    SectionBlock,
    SummaryMetric,
    TextInline,
    TextStyle,
};
use PHPForge\Debug\Tests\Provider\RuntimeProvider;
use PHPForge\Debug\Tests\Support\PanelViewAccessors;
use PHPUnit\Framework\Attributes\{DataProviderExternal, Group};
use PHPUnit\Framework\TestCase;

use function array_map;
use function array_slice;
use function explode;
use function preg_replace;
use function strip_tags;
use function trim;

/**
 * Unit tests for {@see RuntimePanel} covering classic and worker runtimes, contributed content, and reported problems.
 *
 * {@see RuntimeProvider} for test case data providers.
 */
#[Group('panel')]
#[Group('runtime')]
final class RuntimePanelTest extends TestCase
{
    use PanelViewAccessors;

    public function testCardListsTheFactsOfTheRuntimeInsteadOfASection(): void
    {
        $view = self::present(
            [
                'name' => 'Acme',
                'version' => '1.2',
                'sections' => [
                    'Limits' => [
                        'Jobs' => 500,
                        'Recycle' => false,
                    ],
                    'Broken' => 'text',
                    'Acme' => ['Transport' => 'pipes'],
                    'Pool' => ['Workers' => 3],
                ],
                'own' => [
                    'Limits',
                    'Broken',
                ],
            ],
        );

        self::assertStringContainsString(
            '<span class="yii-debug-readout-meta">1.2</span><dl class="yii-debug-readout-facts">',
            $html = PanelRenderer::render('Runtime', $view),
            'The facts must follow the version.',
        );
        self::assertSame(
            [
                'Jobs: 500',
                'Recycle: no',
                'Transport: pipes',
            ],
            array_map(
                static fn(string $fact): string => trim((string) preg_replace('/\s+/', ' ', strip_tags($fact))),
                array_slice(explode('<dt>', explode('</dl>', $html)[0]), 1),
            ),
            'Order: as contributed.',
        );
        self::assertStringNotContainsString(
            'aria-label="Limits"',
            $html,
            'The section must leave the panel.',
        );
        self::assertStringContainsString(
            'aria-label="Pool"',
            $html,
            'A section of the application must stay.',
        );
    }

    public function testClassicRuntimeShowsNoWorkerSection(): void
    {
        $view = self::present(
            [
                'php' => [
                    'version' => '8.5.1',
                    'sapi' => 'fpm-fcgi',
                    'zts' => false,
                    'pid' => 71,
                    'memoryUsage' => 2 * 1024 * 1024,
                    'memoryPeak' => 3 * 1024 * 1024,
                    'memoryLimit' => '128M',
                    'opcache' => true,
                    'jit' => false,
                    'preload' => null,
                ],
                'server' => [
                    'software' => 'nginx/1.29',
                    'protocol' => 'HTTP/2.0',
                    'secure' => true,
                ],
                'worker' => false,
            ],
        );

        self::assertEquals(
            [
                new SummaryMetric('', new TextInline('PHP-FPM', TextStyle::STRONG)),
                new SummaryMetric('', new TextInline('Classic', TextStyle::PLAIN)),
            ],
            $view->summaryMetrics(),
            'The summary must claim no request count.',
        );
        self::assertEquals(
            [
                new ReadoutEntry('Runtime', 'PHP-FPM', 'fpm-fcgi'),
                new ReadoutEntry('Mode', 'Classic', 'script started for every request'),
                new ReadoutEntry('PHP', '8.5.1', 'non-thread-safe build'),
                new ReadoutEntry('Peak memory', '3.00 MB', 'limit 128M'),
            ],
            self::readouts(self::blockAt($view, 0))->readouts,
            'The readouts must name the runtime and its mode.',
        );

        $process = self::section(self::blockAt($view, 1));

        self::assertSame(
            [
                '//',
                'Process',
            ],
            [
                $process->mark,
                $process->title,
            ],
            'The process section must continue the readouts.',
        );
        self::assertEquals(
            [
                new FactEntry('Server software', 'nginx/1.29'),
                new FactEntry('Server API', 'fpm-fcgi'),
                new FactEntry('Protocol', 'HTTP/2.0'),
                new FactEntry('HTTPS', 'yes'),
                new FactEntry('Process ID', '71'),
                new FactEntry('Memory in use', '2.00 MB'),
            ],
            self::facts(self::blockAt($process->content, 0))->facts,
            'The process facts must match the capture.',
        );

        $opcodeCache = self::section(self::blockAt($view, 2));

        self::assertSame(
            [
                '::',
                'Opcode cache',
            ],
            [
                $opcodeCache->mark,
                $opcodeCache->title,
            ],
            'The opcode cache must follow the process of a classic runtime.',
        );
        self::assertEquals(
            [
                new PillEntry('OPcache', 'on', true),
                new PillEntry('JIT', 'off', false),
                new PillEntry('Preloading', 'unavailable', false),
            ],
            self::pills(self::blockAt($opcodeCache->content, 0))->pills,
            'An unreadable state must not read as disabled.',
        );
        self::assertCount(
            3,
            $view->blocks(),
            'Nothing else may be shown.',
        );
    }

    public function testContributedSectionsTablesAndEnvironmentFollowTheOpcodeCache(): void
    {
        $view = self::present(
            [
                'sections' => [
                    'Limits' => [
                        'Maximum jobs' => 1000,
                        'Debug' => false,
                        'Nothing' => null,
                    ],
                    'Void' => [],
                ],
                'tables' => [
                    'Broken' => [
                        'columns' => [],
                        'rows' => [],
                    ],
                    'Cut' => [
                        'columns' => ['PID'],
                        'rows' => null,
                    ],
                    'Text' => 'text',
                    'Pool' => [
                        'columns' => [
                            'PID',
                            'Ready',
                        ],
                        'rows' => [
                            [
                                71,
                                true,
                            ],
                            [72],
                            'text',
                        ],
                    ],
                    'Idle' => [
                        'columns' => ['PID'],
                        'rows' => [],
                    ],
                ],
                'environment' => [
                    'ACME_MODE' => 'http',
                    'ACME_UNSET' => null,
                ],
            ],
        );

        self::assertEquals(
            [
                new SectionBlock('::', 'Limits', null, self::overviewOf(['Maximum jobs' => '1000', 'Debug' => 'no', 'Nothing' => '—'])),
                new SectionBlock(
                    '+',
                    'Pool',
                    3,
                    PanelView::create()->table(['PID', 'Ready'], [['71', 'yes'], ['72', '—'], ['—', '—']]),
                ),
                new SectionBlock('+', 'Idle', 0, PanelView::create()->table(['PID'], [])),
                new SectionBlock('::', 'Environment', null, self::overviewOf(['ACME_MODE' => 'http', 'ACME_UNSET' => '—'])),
            ],
            array_slice($view->blocks(), 3),
            'Empty and malformed content must be skipped, and short rows completed.',
        );
    }

    public function testEmptyCaptureFallsBackToPlaceholders(): void
    {
        $view = self::present([]);

        self::assertSame(
            [
                [
                    '—',
                    '',
                ],
                [
                    'Classic',
                    'script started for every request',
                ],
                [
                    '—',
                    '',
                ],
                [
                    '—',
                    'limit —',
                ],
            ],
            array_map(
                static fn(ReadoutEntry $readout): array => [$readout->value, $readout->caption],
                self::readouts(self::blockAt($view, 0))->readouts,
            ),
            'Missing identity values must fall back to the placeholder.',
        );
        self::assertSame(
            [
                '—',
                '—',
                '—',
                '—',
                '—',
            ],
            array_map(
                static fn(FactEntry $fact): string => $fact->value,
                self::facts(self::blockAt(self::section(self::blockAt($view, 1))->content, 0))->facts,
            ),
            'Missing values must fall back to the placeholder, and unnamed software must be left out.',
        );
    }

    public function testIdentityMatchesTheSharedCatalog(): void
    {
        $panel = new RuntimePanel();

        self::assertSame(
            [
                'runtime',
                'runtime',
                PanelTitle::RUNTIME->value,
            ],
            [
                $panel->id(),
                $panel->icon(),
                $panel->name(),
            ],
            'Identity must match the built-in panel.',
        );
    }

    public function testProblemsAreShownAboveTheProcess(): void
    {
        $view = self::present(
            [
                'problems' => [
                    'text',
                    [
                        'source' => 'acme',
                        'message' => 'RuntimeException: <b>No answer</b>',
                    ],
                    [
                        'source' => 'other',
                        'message' => 'Late',
                    ],
                ],
            ],
        );

        self::assertEquals(
            [
                new ParagraphBlock(
                    [
                        new TextInline('acme', TextStyle::STRONG),
                        new TextInline(' ', TextStyle::PLAIN),
                        new TextInline('RuntimeException: <b>No answer</b>', TextStyle::PLAIN),
                    ],
                    Tone::WARNING,
                ),
                new ParagraphBlock(
                    [
                        new TextInline('other', TextStyle::STRONG),
                        new TextInline(' ', TextStyle::PLAIN),
                        new TextInline('Late', TextStyle::PLAIN),
                    ],
                    Tone::WARNING,
                ),
            ],
            array_slice($view->blocks(), 1, 2),
            'Each well-formed problem must name its source.',
        );
        self::assertStringContainsString(
            'RuntimeException: &lt;b&gt;No answer&lt;/b&gt;',
            PanelRenderer::render('Runtime', $view),
            'A captured message must be encoded.',
        );
    }

    #[DataProviderExternal(RuntimeProvider::class, 'uptimes')]
    public function testUptimeNamesTheDaysOnceItReachesOne(int $seconds, string $expected): void
    {
        self::assertEquals(
            [new FactEntry('Uptime', $expected)],
            self::workerFacts(['uptime' => $seconds]),
            'The clock must wrap at midnight.',
        );
    }

    public function testWorkerRuntimeShowsTheReportedStatistics(): void
    {
        $data = [
            'php' => [
                'zts' => true,
                'pid' => 1,
                'sapi' => 'acme',
            ],
            'name' => 'Acme',
            'version' => '1.2',
            'worker' => true,
            'stats' => [
                'requests' => 1234,
                'uptime' => 61,
                'memoryBaseline' => 1024 * 1024,
                'memoryPeak' => 2 * 1024 * 1024,
                'memoryLimit' => 3 * 1024 * 1024,
                'gcInterval' => 10,
                'persistentComponents' => [
                    'db',
                    'cache',
                ],
                'resetters' => 0,
            ],
        ];

        $view = self::present($data);

        self::assertEquals(
            [
                new SummaryMetric('', new TextInline('Acme', TextStyle::STRONG)),
                new SummaryMetric('', new TextInline('Worker', TextStyle::PLAIN)),
                new SummaryMetric(' requests handled', new TextInline('1,234', TextStyle::STRONG)),
            ],
            $view->summaryMetrics(),
            'The summary must count the handled requests.',
        );

        $readouts = self::readouts(self::blockAt($view, 0))->readouts;

        self::assertEquals(
            [
                new ReadoutEntry('Runtime', 'Acme', '1.2'),
                new ReadoutEntry('Mode', 'Worker', 'process kept between requests'),
                new ReadoutEntry(
                    'PHP',
                    '—',
                    PanelRenderer::readoutCaption('thread-safe build', [['Process ID', 'shared by all threads']]),
                ),
            ],
            array_slice($readouts, 0, 3),
            'The contributed version must replace the server API.',
        );
        self::assertEquals(
            new FactEntry('Process ID', '1'),
            self::facts(self::blockAt(self::section(self::blockAt($view, 1))->content, 0))->facts[3] ?? null,
            'The process ID of a thread-safe build must not read as a worker ID.',
        );

        $worker = self::section(self::blockAt($view, 2));

        self::assertSame(
            [
                '::',
                'Worker process',
            ],
            [
                $worker->mark,
                $worker->title,
            ],
            'The worker must follow the process.',
        );
        self::assertEquals(
            [
                new FactEntry('Requests handled', '1,234'),
                new FactEntry('Uptime', '00:01:01'),
                new FactEntry('Memory at start', '1.00 MB'),
                new FactEntry('Highest memory', '2.00 MB'),
                new FactEntry('Recycle threshold', '3.00 MB'),
                new FactEntry('Garbage collection', 'every 10 requests'),
                new FactEntry('Persistent components', 'db, cache'),
                new FactEntry('Resetters', '0'),
            ],
            self::facts(self::blockAt($worker->content, 0))->facts,
            'Every reported statistic must be shown.',
        );
    }

    public function testWorkerWithoutComponentsShowsThePlaceholder(): void
    {
        self::assertEquals(
            [new FactEntry('Persistent components', '—')],
            self::workerFacts(['persistentComponents' => []]),
            'An empty list must stay visible.',
        );
    }

    public function testWorkerWithoutStatisticsSaysSo(): void
    {
        $worker = self::section(self::blockAt(self::present(['worker' => true]), 2));

        self::assertEquals(
            PanelView::create()->paragraph('The application reports no worker statistics.'),
            $worker->content,
            'A worker that reports nothing must not look idle.',
        );
    }

    /**
     * @param array<string, string> $values Displayed values keyed by label.
     */
    private static function overviewOf(array $values): PanelView
    {
        return PanelView::create()->overview($values, true);
    }

    /**
     * @param array<string, mixed> $data Raw runtime capture.
     */
    private static function present(array $data): PanelView
    {
        return (new RuntimePanel())->present(RuntimeSnapshot::capture($data)->jsonSerialize());
    }

    /**
     * @param array<string, mixed> $stats Worker statistics.
     *
     * @return list<FactEntry> Facts of the worker section.
     */
    private static function workerFacts(array $stats): array
    {
        $view = self::present(['worker' => true, 'stats' => $stats]);

        return self::facts(self::blockAt(self::section(self::blockAt($view, 2))->content, 0))->facts;
    }
}
