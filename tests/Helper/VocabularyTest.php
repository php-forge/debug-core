<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Helper;

use PHPForge\Debug\Helper\{LogLevel, Vocabulary};
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for {@see Vocabulary} mapping HTTP and SQL values to semantic suffixes.
 */
#[Group('helpers')]
#[Group('vocabulary')]
final class VocabularyTest extends TestCase
{
    public function testIsConsoleRunNeedsTheConsoleMethodAndACommandLine(): void
    {
        self::assertSame(
            [
                true,
                true,
                true,
                true,
                false,
                false,
                false,
            ],
            [
                Vocabulary::isConsoleRun(Vocabulary::CONSOLE_METHOD, 'php yii migrate/up'),
                Vocabulary::isConsoleRun(Vocabulary::CONSOLE_METHOD, 'php yii'),
                Vocabulary::isConsoleRun(Vocabulary::CONSOLE_METHOD, 'yii app:import /tmp/data.csv'),
                Vocabulary::isConsoleRun(Vocabulary::CONSOLE_METHOD, 'app:import --force'),
                Vocabulary::isConsoleRun('console', 'php yii migrate/up'),
                Vocabulary::isConsoleRun('GET', 'php yii migrate/up'),
                Vocabulary::isConsoleRun('GET', 'https://example.test/'),
            ],
            'Only the console method stored with a command line must match.',
        );
    }

    public function testIsConsoleRunRejectsAWebRequestSentWithTheConsoleMethod(): void
    {
        self::assertSame(
            [
                false,
                false,
                false,
                false,
                false,
            ],
            [
                Vocabulary::isConsoleRun(Vocabulary::CONSOLE_METHOD, 'https://example.test/?_method=CONSOLE'),
                Vocabulary::isConsoleRun(Vocabulary::CONSOLE_METHOD, '/site/index'),
                Vocabulary::isConsoleRun(Vocabulary::CONSOLE_METHOD, '//example.test/site/index'),
                Vocabulary::isConsoleRun(Vocabulary::CONSOLE_METHOD, 'HTTP://EXAMPLE.TEST/'),
                Vocabulary::isConsoleRun(Vocabulary::CONSOLE_METHOD, ''),
            ],
            'A web URL or no URL must keep the capture a web request.',
        );
    }
    public function testLogLevelMapsWireValuesToVocabularySuffixes(): void
    {
        $mappings = [
            LogLevel::ERROR => 'error',
            LogLevel::WARNING => 'warning',
            LogLevel::INFO => 'info',
            LogLevel::TRACE => 'trace',
            LogLevel::PROFILE => 'profile',
            LogLevel::PROFILE_BEGIN => 'profile',
            LogLevel::PROFILE_END => 'profile',
            0 => 'other',
            0x999 => 'other',
        ];

        foreach ($mappings as $level => $expected) {
            self::assertSame(
                $expected,
                Vocabulary::logLevel($level),
                "Level '{$level}' must map to '{$expected}'.",
            );
        }
    }

    public function testOutcomeClassReadsConsoleExitCodesAndHttpStatusCodes(): void
    {
        $command = 'php yii migrate/up';
        $web = 'https://example.test/';

        $mappings = [
            [
                Vocabulary::CONSOLE_METHOD,
                $command,
                0,
                '2xx',
            ],
            [
                Vocabulary::CONSOLE_METHOD,
                $command,
                1,
                '5xx',
            ],
            [
                Vocabulary::CONSOLE_METHOD,
                $command,
                200,
                '5xx',
            ],
            [
                Vocabulary::CONSOLE_METHOD,
                $command,
                255,
                '5xx',
            ],
            [
                Vocabulary::CONSOLE_METHOD,
                $web,
                0,
                'none',
            ],
            [
                Vocabulary::CONSOLE_METHOD,
                '/site/index',
                404,
                '4xx',
            ],
            [
                'console',
                $command,
                0,
                'none',
            ],
            [
                'GET',
                $web,
                0,
                'none',
            ],
            [
                'GET',
                $web,
                200,
                '2xx',
            ],
            [
                'POST',
                $web,
                404,
                '4xx',
            ],
        ];

        foreach ($mappings as [$method, $url, $code, $expected]) {
            self::assertSame(
                $expected,
                Vocabulary::outcomeClass($method, $url, $code),
                "Method '{$method}' at '{$url}' with code '{$code}' must map to '{$expected}'.",
            );
        }
    }

    public function testOutcomeLabelShowsConsoleExitCodesAndHidesUncapturedHttpStatus(): void
    {
        $command = 'php yii migrate/up';
        $web = 'https://example.test/';

        $mappings = [
            [
                Vocabulary::CONSOLE_METHOD,
                $command,
                0,
                '0',
            ],
            [
                Vocabulary::CONSOLE_METHOD,
                $command,
                1,
                '1',
            ],
            [
                Vocabulary::CONSOLE_METHOD,
                $web,
                0,
                '–',
            ],
            [
                Vocabulary::CONSOLE_METHOD,
                '/site/index',
                200,
                '200',
            ],
            [
                'console',
                $command,
                0,
                '–',
            ],
            [
                'GET',
                $web,
                0,
                '–',
            ],
            [
                'GET',
                $web,
                200,
                '200',
            ],
            [
                '',
                '',
                1,
                '1',
            ],
        ];

        foreach ($mappings as [$method, $url, $code, $expected]) {
            self::assertSame(
                $expected,
                Vocabulary::outcomeLabel($method, $url, $code),
                "Method '{$method}' at '{$url}' with code '{$code}' must read '{$expected}'.",
            );
        }
    }

    public function testSqlVerbMapsStatementFamiliesToRestVerbs(): void
    {
        $mappings = [
            'SELECT' => 'get',
            'SHOW' => 'get',
            'EXPLAIN' => 'get',
            'DESCRIBE' => 'get',
            'PRAGMA' => 'get',
            'INSERT' => 'post',
            'UPDATE' => 'put',
            'REPLACE' => 'put',
            'UPSERT' => 'put',
            'DELETE' => 'delete',
            'DROP' => 'delete',
            'TRUNCATE' => 'delete',
            'select' => 'get',
            'Insert' => 'post',
            'BOGUS' => 'other',
            '' => 'other',
        ];

        foreach ($mappings as $type => $expected) {
            self::assertSame(
                $expected,
                Vocabulary::sqlVerb($type),
                "Statement '{$type}' must map to '{$expected}'.",
            );
        }
    }

    public function testStatusClassMapsRangeBoundariesToStatusSuffixes(): void
    {
        $mappings = [
            0 => 'none',
            100 => 'none',
            199 => 'none',
            200 => '2xx',
            299 => '2xx',
            300 => '3xx',
            399 => '3xx',
            400 => '4xx',
            499 => '4xx',
            500 => '5xx',
            599 => '5xx',
            999 => '5xx',
        ];

        foreach ($mappings as $code => $expected) {
            self::assertSame(
                $expected,
                Vocabulary::statusClass($code),
                "Code '{$code}' must map to '{$expected}'.",
            );
        }
    }

    public function testVerbMapsHttpMethodsToVocabularySuffixes(): void
    {
        $mappings = [
            'GET' => 'get',
            'HEAD' => 'get',
            'POST' => 'post',
            'PUT' => 'put',
            'PATCH' => 'put',
            'DELETE' => 'delete',
            'get' => 'get',
            'pAtCh' => 'put',
            'OPTIONS' => 'other',
            'TRACE' => 'other',
            'CONNECT' => 'other',
            'COMMAND' => 'other',
            '' => 'other',
            'BOGUS' => 'other',
        ];

        foreach ($mappings as $method => $expected) {
            self::assertSame(
                $expected,
                Vocabulary::verb($method),
                "Method '{$method}' must map to '{$expected}'.",
            );
        }
    }
}
