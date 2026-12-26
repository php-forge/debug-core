<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Provider;

/**
 * Data provider for {@see \PHPForge\Debug\Tests\Panel\Runtime\RuntimeSnapshotTest},
 * {@see \PHPForge\Debug\Tests\Panel\Runtime\RuntimeReportTest}, and
 * {@see \PHPForge\Debug\Tests\Panel\Runtime\RuntimePanelTest} test cases.
 */
final class RuntimeProvider
{
    /**
     * @return iterable<string, array{mixed, string}> Facts result and the problem it reports.
     */
    public static function invalidFacts(): iterable
    {
        $table = 'text columns and scalar rows of the same width';

        yield 'logo' => [
            ['logo' => 7],
            '`logo` ignored: expected string, got int.',
        ];
        yield 'name' => [
            ['name' => 7],
            '`name` ignored: expected string, got int.',
        ];
        yield 'result' => [
            false,
            '`return` ignored: expected array, got bool.',
        ];
        yield 'section' => [
            ['sections' => ['Pool' => 'text']],
            '`sections.Pool` ignored: expected array, got string.',
        ];
        yield 'section value' => [
            ['sections' => ['Pool' => ['Workers' => [1]]]],
            '`sections.Pool.Workers` ignored: expected scalar|null, got array.',
        ];
        yield 'sections' => [
            ['sections' => 'text'],
            '`sections` ignored: expected array, got string.',
        ];
        yield 'table cell' => [
            ['tables' => ['Pool' => ['columns' => ['PID'], 'rows' => [[[1]]]]]],
            "`tables.Pool` ignored: expected {$table}, got array.",
        ];
        yield 'table column' => [
            ['tables' => ['Pool' => ['columns' => ['PID', 7], 'rows' => []]]],
            "`tables.Pool` ignored: expected {$table}, got array.",
        ];
        yield 'table row' => [
            ['tables' => ['Pool' => ['columns' => ['PID'], 'rows' => ['text']]]],
            "`tables.Pool` ignored: expected {$table}, got array.",
        ];
        yield 'table row width' => [
            ['tables' => ['Pool' => ['columns' => ['PID', 'Status'], 'rows' => [[1]]]]],
            "`tables.Pool` ignored: expected {$table}, got array.",
        ];
        yield 'table without columns' => [
            ['tables' => ['Pool' => ['columns' => [], 'rows' => []]]],
            "`tables.Pool` ignored: expected {$table}, got array.",
        ];
        yield 'table without rows' => [
            ['tables' => ['Pool' => ['columns' => ['PID']]]],
            "`tables.Pool` ignored: expected {$table}, got array.",
        ];
        yield 'table type' => [
            ['tables' => ['Pool' => 'text']],
            "`tables.Pool` ignored: expected {$table}, got string.",
        ];
        yield 'tables' => [
            ['tables' => 'text'],
            '`tables` ignored: expected array, got string.',
        ];
        yield 'version' => [
            ['version' => 1.5],
            '`version` ignored: expected string, got float.',
        ];
        yield 'worker' => [
            ['worker' => 'yes'],
            '`worker` ignored: expected bool, got string.',
        ];
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}> Captured payload and its runtime name.
     */
    public static function names(): iterable
    {
        yield 'Apache module' => [
            [
                'php' => ['sapi' => 'apache2handler'],
                'server' => ['software' => 'Apache/2.4.66 (Debian)'],
            ],
            'Apache module',
        ];
        yield 'built-in server' => [
            [
                'php' => ['sapi' => 'cli-server'],
                'server' => ['software' => 'PHP/8.5.0 (Development Server)'],
            ],
            'PHP built-in server',
        ];
        yield 'CGI' => [
            ['php' => ['sapi' => 'cgi-fcgi']],
            'PHP CGI',
        ];
        yield 'CLI' => [
            ['php' => ['sapi' => 'cli']],
            'PHP CLI',
        ];
        yield 'contributed name' => [
            [
                'name' => 'Acme',
                'php' => ['sapi' => 'cli'],
                'server' => ['software' => 'nginx/1.29'],
            ],
            'Acme',
        ];
        yield 'nothing captured' => [
            [],
            '',
        ];
        yield 'PHP-FPM behind a server' => [
            [
                'php' => ['sapi' => 'fpm-fcgi'],
                'server' => ['software' => 'nginx/1.29'],
            ],
            'PHP-FPM',
        ];
        yield 'server API alone' => [
            [
                'php' => ['sapi' => 'acme'],
                'server' => ['software' => ''],
            ],
            'acme',
        ];
        yield 'server product' => [
            [
                'name' => '',
                'php' => ['sapi' => 'acme'],
                'server' => ['software' => 'Acme/1.2/beta'],
            ],
            'Acme',
        ];
    }

    /**
     * @return iterable<string, array{int, string}> Uptime in seconds and its readout.
     */
    public static function uptimes(): iterable
    {
        yield 'days' => [
            183845,
            '2d 03:04:05',
        ];
        yield 'hours' => [
            11045,
            '03:04:05',
        ];
        yield 'last second of a day' => [
            86399,
            '23:59:59',
        ];
        yield 'one day' => [
            86400,
            '1d 00:00:00',
        ];
        yield 'start' => [
            0,
            '00:00:00',
        ];
    }
}
