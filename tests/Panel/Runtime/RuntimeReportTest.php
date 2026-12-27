<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Panel\Runtime;

use PHPForge\Debug\Capture\CapturePolicy;
use PHPForge\Debug\Panel\Runtime\RuntimeReport;
use PHPForge\Debug\Tests\Provider\RuntimeProvider;
use PHPUnit\Framework\Attributes\{DataProviderExternal, Group};
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Unit tests for {@see RuntimeReport} covering both contribution contracts, their failures, and the redaction.
 *
 * {@see RuntimeProvider} for test case data providers.
 */
#[Group('panel')]
#[Group('runtime')]
final class RuntimeReportTest extends TestCase
{
    private const int NOW = 1_787_529_700;

    public function testAnEmptyReportKeepsTheDetectedMode(): void
    {
        $empty = [
            'name' => '',
            'version' => '',
            'logo' => '',
            'worker' => true,
            'stats' => [],
            'sections' => [],
            'own' => [],
            'tables' => [],
            'problems' => [],
        ];

        self::assertSame(
            $empty,
            self::report()->data(true),
            'Without contributions the detected worker mode must stand.',
        );
        self::assertSame(
            [...$empty, 'worker' => false],
            self::report()->data(false),
            'Without contributions the detected classic mode must stand.',
        );
    }

    public function testDeniedLabelsAndColumnsAreRedacted(): void
    {
        $report = self::report();

        $report->addFacts(
            'acme',
            static fn(): array => [
                'sections' => [
                    'Access' => [
                        'password' => 's3cr3t',
                        'Port' => 6001,
                    ],
                ],
                'tables' => [
                    'Peers' => [
                        'columns' => [
                            'Host',
                            'password',
                            'State',
                        ],
                        'rows' => [
                            [
                                'one',
                                's3cr3t',
                                null,
                            ],
                            [
                                'two',
                                's3cr3t',
                                true,
                            ],
                        ],
                    ],
                ],
            ],
        );

        $data = $report->data(false);

        self::assertSame(
            [
                'Access' => [
                    'password' => '[redacted]',
                    'Port' => 6001,
                ],
            ],
            $data['sections'],
            'A denied label must hide its value only.',
        );
        self::assertSame(
            [
                'Peers' => [
                    'columns' => [
                        'Host',
                        'password',
                        'State',
                    ],
                    'rows' => [
                        [
                            'one',
                            '[redacted]',
                            null,
                        ],
                        [
                            'two',
                            '[redacted]',
                            true,
                        ],
                    ],
                ],
            ],
            $data['tables'],
            'A denied column must hide its cells only.',
        );
    }

    public function testFactsStateTheModeOverTheWorkerStatistics(): void
    {
        $stats = static fn(): array => ['requests' => 3];
        $facts = static fn(): array => ['worker' => false];

        $before = self::report();

        $before->addFacts('acme', $facts);
        $before->addWorkerStats('app', $stats);

        $after = self::report();

        $after->addWorkerStats('app', $stats);
        $after->addFacts('acme', $facts);

        self::assertFalse(
            $before->data(true)['worker'],
            'Facts must win when they come first.',
        );
        self::assertFalse(
            $after->data(true)['worker'],
            'Facts must win when they come last.',
        );
        self::assertSame(
            [],
            $after->data(true)['stats'],
            'A classic runtime must show no worker statistics.',
        );
    }

    /**
     * @param mixed $facts Provider result breaking the contract.
     */
    #[DataProviderExternal(RuntimeProvider::class, 'invalidFacts')]
    public function testInvalidFactsAreReportedAndLeftOut(mixed $facts, string $message): void
    {
        $report = self::report();

        $report->addFacts('acme', static fn(): mixed => $facts);

        self::assertSame(
            [
                'name' => '',
                'version' => '',
                'logo' => '',
                'worker' => false,
                'stats' => [],
                'sections' => [],
                'own' => [],
                'tables' => [],
                'problems' => [
                    [
                        'source' => 'acme',
                        'message' => $message,
                    ],
                ],
            ],
            $report->data(false),
            'The problem must name the path and the types, never the value.',
        );
    }

    public function testInvalidPartsKeepTheValidOnes(): void
    {
        $report = self::report();

        $report->addFacts(
            'acme',
            static fn(): array => [
                'name' => 'Acme',
                'version' => '1.2',
                'sections' => [
                    'Bad' => 1,
                    'Pool' => [
                        'Broken' => [],
                        'Workers' => 2,
                    ],
                    'Void' => [],
                ],
                'tables' => [
                    'Bad' => 1,
                    'Peers' => [
                        'columns' => ['PID'],
                        'rows' => []],
                ],
                'later' => 'ignored',
            ],
        );

        $data = $report->data(false);

        self::assertSame(
            [
                'Acme',
                '1.2',
                ['Pool' => ['Workers' => 2]],
                [
                    'Peers' => [
                        'columns' => ['PID'],
                        'rows' => [],
                    ],
                ],
            ],
            [
                $data['name'],
                $data['version'],
                $data['sections'],
                $data['tables']],
            'Valid parts must survive beside invalid ones.',
        );
        self::assertSame(
            [
                '`sections.Bad` ignored: expected array, got int.',
                '`sections.Pool.Broken` ignored: expected scalar|null, got array.',
                '`tables.Bad` ignored: expected text columns and scalar rows of the same width, got int.',
            ],
            array_column($data['problems'], 'message'),
            'Every invalid part must be reported, and unknown keys must not.',
        );
    }

    public function testInvalidWorkerStatisticsAreReportedAndLeftOut(): void
    {
        $report = self::report();

        $report->addWorkerStats('app', static fn(): array => ['requests' => '7', 'startedAt' => 'now', 'resetters' => 1]);

        $data = $report->data(false);

        self::assertSame(
            ['resetters' => 1],
            $data['stats'],
            'Only the valid statistic must survive.',
        );
        self::assertSame(
            [
                [
                    'source' => 'app',
                    'message' => '`requests` ignored: expected int, got string.',
                ],
                [
                    'source' => 'app',
                    'message' => '`startedAt` ignored: expected int|float, got string.',
                ],
            ],
            $data['problems'],
            'Each invalid statistic must be reported.',
        );
    }

    public function testLaterFactsWinOverEarlierOnes(): void
    {
        $report = self::report();

        $report->addFacts(
            'first',
            static fn(): array => [
                'name' => 'First',
                'version' => '1',
                'worker' => false,
                'sections' => [
                    'Pool' => [
                        'Workers' => 1,
                        'State' => 'idle',
                    ],
                ],
            ],
        );
        $report->addFacts(
            'second',
            static fn(): array => [
                'name' => 'Second',
                'worker' => true,
                'sections' => ['Pool' => ['Workers' => 2]],
            ],
        );

        $data = $report->data(false);

        self::assertSame(
            [
                'Second',
                '1',
                true,
                [
                    'Pool' => [
                        'Workers' => 2,
                        'State' => 'idle',
                    ],
                ],
            ],
            [
                $data['name'],
                $data['version'],
                $data['worker'],
                $data['sections'],
            ],
            'A key the later provider omits must keep its earlier value.',
        );
    }

    public function testLogoIsKeptUpToTheSizeLimit(): void
    {
        $report = self::report();

        $largest = str_repeat('a', 16_384);

        $report->addFacts('first', static fn(): array => ['logo' => $largest]);
        $report->addFacts('second', static fn(): array => ['logo' => "{$largest}a", 'version' => '1.2']);

        $data = $report->data(false);

        self::assertSame(
            [$largest, '1.2'],
            [$data['logo'], $data['version']],
            'A rejected logo must keep the earlier one and the other facts.',
        );
        self::assertSame(
            [
                [
                    'source' => 'second',
                    'message' => '`logo` ignored: expected an SVG document of at most 16 KiB, got string.',
                ],
            ],
            $data['problems'],
            'Only the larger logo must be reported.',
        );
    }

    public function testSectionsOfTheRuntimeItselfAreNamed(): void
    {
        $report = self::report();

        $report->addFacts('runtime', static fn(): array => ['sections' => ['Limits' => ['Jobs' => 1], 8 => ['Port' => 2]]], true);
        $report->addFacts('acme', static fn(): array => ['sections' => ['Pool' => ['Workers' => 3]]]);

        self::assertSame(
            [
                'Limits',
                '8',
            ],
            $report->data(false)['own'],
            'Only the sections of the runtime may be named.',
        );
    }

    public function testSectionsTheRuntimeLeavesEmptyStayWithTheApplication(): void
    {
        $report = self::report();

        $report->addFacts('acme', static fn(): array => ['sections' => ['Pool' => ['Workers' => 3]]]);
        $report->addFacts('runtime', static fn(): array => ['sections' => ['Pool' => []]], true);

        $data = $report->data(false);

        self::assertSame(
            ['Pool' => ['Workers' => 3]],
            $data['sections'],
            'The section of the application must survive.',
        );
        self::assertSame(
            [],
            $data['own'],
            'A section without values must not be taken from the application.',
        );
    }

    public function testThrowingProvidersAreReportedWithARedactedMessage(): void
    {
        $report = self::report();

        $failure = static fn(): never => throw new RuntimeException('No answer, password=s3cr3t');

        $report->addWorkerStats('app', $failure);
        $report->addFacts('acme', $failure);

        $data = $report->data(true);

        self::assertSame(
            [
                [
                    'source' => 'app',
                    'message' => 'RuntimeException: No answer, password=[redacted]',
                ],
                [
                    'source' => 'acme',
                    'message' => 'RuntimeException: No answer, password=[redacted]',
                ],
            ],
            $data['problems'],
            'Both failures must stay visible without the secret.',
        );
        self::assertTrue(
            $data['worker'],
            'A failure must not change the detected mode.',
        );
    }

    public function testWorkerStatisticsAreCopiedWithTheUptime(): void
    {
        $report = self::report();

        $stats = [
            'requests' => 42,
            'startedAt' => self::NOW - 90.5,
            'memoryBaseline' => 8,
            'memoryPeak' => 16,
            'memoryLimit' => 32,
            'gcInterval' => 10,
            'persistentComponents' => [
                'db',
                7,
                'cache',
            ],
            'resetters' => 2,
        ];

        $report->addWorkerStats('app', static fn(): array => [...$stats, 'later' => 'ignored']);

        $data = $report->data(false);

        self::assertTrue(
            $data['worker'],
            'Reported statistics must mark the runtime as a worker.',
        );
        self::assertSame(
            [
                ...$stats,
                'persistentComponents' => [
                    'db',
                    'cache',
                ],
                'uptime' => 91,
            ],
            $data['stats'],
            'Known statistics must be kept, and the uptime measured from the capture.',
        );
        self::assertSame(
            [],
            $data['problems'],
            'Unknown keys must not be reported.',
        );
    }

    public function testWorkerThatStartedAfterTheCaptureHasNoNegativeUptime(): void
    {
        $report = self::report();

        $report->addWorkerStats('app', static fn(): array => ['startedAt' => self::NOW + 5]);

        self::assertSame(
            0,
            $report->data(true)['stats']['uptime'] ?? null,
            'A clock change must not produce a negative uptime.',
        );
    }

    public function testWorkerWithoutStatisticsStatesAClassicRuntime(): void
    {
        $report = self::report();

        $report->addWorkerStats('app', static fn(): array => []);

        self::assertFalse(
            $report->data(true)['worker'],
            'An empty result must override the detected mode.',
        );
    }

    private static function report(): RuntimeReport
    {
        return new RuntimeReport(new CapturePolicy(), self::NOW);
    }
}
