<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Panel\Log;

use DateTimeImmutable;
use PHPForge\Debug\Capture\CapturePolicy;
use PHPForge\Debug\Panel\Log\{LogContext, LogMessage};
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Stringable;

use function array_fill;
use function array_fill_keys;
use function fclose;
use function fopen;
use function is_array;
use function is_string;
use function json_encode;
use function preg_match;
use function range;
use function str_repeat;
use function strlen;

use const INF;
use const JSON_THROW_ON_ERROR;
use const NAN;

/**
 * Unit tests for {@see LogContext} normalizing PSR-3 log contexts into bounded, redacted, JSON-safe value trees.
 */
#[Group('panel')]
#[Group('log')]
final class LogContextTest extends TestCase
{
    public function testNormalizeChecksTheOriginalKeyWhenAVisibleKeyIsCutToASensitiveName(): void
    {
        $name = str_repeat('k', 128);

        self::assertSame(
            [
                $name => 'visible',
                str_repeat('k', 125) . ' #2' => '[redacted]',
            ],
            LogContext::normalize(
                [
                    $name . 'Suffix' => 'visible',
                    $name => "CANARY\xFF",
                ],
                new CapturePolicy([$name]),
            ),
            'Only the exact original name must be masked, even when the stored names collide.',
        );
    }

    public function testNormalizeCollapsesArraysNestedDeeperThanEightLevels(): void
    {
        $context = ['l1' => ['l2' => ['l3' => ['l4' => ['l5' => ['l6' => ['l7' => ['l8' => [1], 'v' => 1]]]]]]]];

        $normalized = LogContext::normalize($context, new CapturePolicy());

        self::assertSame(
            ['l1' => ['l2' => ['l3' => ['l4' => ['l5' => ['l6' => ['l7' => ['l8' => '[...]', 'v' => 1]]]]]]]],
            $normalized,
            'The eighth level must keep its scalars and collapse its arrays.',
        );
    }

    public function testNormalizeCountsCutEntriesWhenEveryKeyCollides(): void
    {
        $prefix = str_repeat('k', 128);
        $map = [];

        foreach (range(1, 103) as $index) {
            $map["{$prefix}{$index}"] = $index;
        }

        $normalized = LogContext::normalize(['map' => $map], new CapturePolicy());

        $kept = $normalized['map'] ?? [];

        self::assertIsArray(
            $kept,
            'Colliding map must stay an array.',
        );
        self::assertCount(
            101,
            $kept,
            'One hundred entries plus the marker must be kept.',
        );
        self::assertSame(
            100,
            $kept[str_repeat('k', 123) . ' #100'] ?? null,
            'Hundredth key must carry a suffix within 128 bytes.',
        );
        self::assertSame(
            '[+3 more]',
            $kept['...'] ?? null,
            'Marker must count the source entries, not the stored keys.',
        );
    }

    public function testNormalizeCutsKeysAtOneHundredTwentyEightBytes(): void
    {
        $normalized = LogContext::normalize(
            [str_repeat('k', 128) => 1, 'k' . str_repeat('λ', 65) => 2],
            new CapturePolicy(),
        );

        self::assertSame(
            [str_repeat('k', 128) => 1, 'k' . str_repeat('λ', 63) => 2],
            $normalized,
            'Keys must keep 128 bytes on a UTF-8 boundary.',
        );
    }

    public function testNormalizeDropsExcludedKeysBeforeCountingTheTopLevelCap(): void
    {
        $context = ['category' => 'application', ...array_fill_keys(range('a', 'z'), 1), 'A' => 1, 'B' => 1];

        $context += ['C' => 1, 'D' => 1, 'E' => 1, 'F' => 1];

        $normalized = LogContext::normalize($context, new CapturePolicy(), ['category', 'missing']);

        self::assertArrayNotHasKey(
            'category',
            $normalized,
            'Excluded key must be dropped.',
        );
        self::assertCount(
            32,
            $normalized,
            'Excluded keys must not count toward the cap.',
        );
        self::assertSame(
            1,
            $normalized['F'] ?? null,
            'The thirty-second key must be kept.',
        );
    }

    public function testNormalizeKeepsCollidingKeysUnderDisambiguatedNames(): void
    {
        $prefix = str_repeat('k', 128);

        $normalized = LogContext::normalize(
            [
                "{$prefix}a" => 1,
                "{$prefix}b" => 2,
                "{$prefix}_password" => 'secret',
                'kk' . str_repeat('λ', 64) . 'a' => 3,
                'kk' . str_repeat('λ', 64) . 'b' => 4,
                "\xFF" => 'binary',
                '(binary: base64 /w==)' => 'literal',
            ],
            new CapturePolicy(),
        );

        self::assertSame(
            [
                $prefix => 1,
                str_repeat('k', 125) . ' #2' => 2,
                str_repeat('k', 125) . ' #3' => '[redacted]',
                'kk' . str_repeat('λ', 63) => 3,
                'kk' . str_repeat('λ', 61) . ' #2' => 4,
                '(binary: base64 /w==)' => 'binary',
                '(binary: base64 /w==) #2' => 'literal',
            ],
            $normalized,
            'Earlier entries must be kept and redaction decided on the original key.',
        );
    }

    public function testNormalizeKeepsJsonScalarsAndStringifiesNonFiniteFloats(): void
    {
        $normalized = LogContext::normalize(
            [
                'null' => null,
                'true' => true,
                'int' => 42,
                'float' => 1.5,
                'inf' => INF,
                'negativeInf' => -INF,
                'nan' => NAN,
                7 => 'numeric key',
            ],
            new CapturePolicy(),
        );

        self::assertSame(
            [
                'null' => null,
                'true' => true,
                'int' => 42,
                'float' => 1.5,
                'inf' => 'INF',
                'negativeInf' => '-INF',
                'nan' => 'NAN',
                7 => 'numeric key',
            ],
            $normalized,
            'JSON scalars must be kept and non-finite floats stringified.',
        );
    }

    public function testNormalizeKeepsSourceEllipsisKeyBesideTheMoreMarker(): void
    {
        $map = ['...' => 'source'];

        foreach (range(1, 100) as $index) {
            $map["key{$index}"] = $index;
        }

        $normalized = LogContext::normalize(['map' => $map], new CapturePolicy());

        $kept = $normalized['map'] ?? [];

        self::assertIsArray(
            $kept,
            'Map must stay an array.',
        );
        self::assertSame(
            'source',
            $kept['...'] ?? null,
            'Source entry must keep its key and value.',
        );
        self::assertSame(
            '[+1 more]',
            $kept['... #2'] ?? null,
            'Marker must take the next free key.',
        );
    }

    public function testNormalizeLimitsNestedArraysToOneHundredItems(): void
    {
        $map = [];
        $expectedMap = [];

        foreach (range(1, 103) as $index) {
            $map["key{$index}"] = $index;

            if ($index <= 100) {
                $expectedMap["key{$index}"] = $index;
            }
        }

        $expectedMap['...'] = '[+3 more]';

        $normalized = LogContext::normalize(
            ['list' => range(1, 101), 'map' => $map, 'full' => range(1, 100)],
            new CapturePolicy(),
        );

        self::assertSame(
            [...range(1, 100), '[+1 more]'],
            $normalized['list'] ?? null,
            'List marker must be appended.',
        );
        self::assertSame(
            $expectedMap,
            $normalized['map'] ?? null,
            'Map marker must count the cut entries.'
        );
        self::assertSame(
            range(1, 100),
            $normalized['full'] ?? null,
            'One hundred items must not get a marker.',
        );
    }

    public function testNormalizeLimitsTheTopLevelToThirtyTwoKeys(): void
    {
        $context = [];

        foreach (range(1, 35) as $index) {
            $context["key{$index}"] = $index;
        }

        $normalized = LogContext::normalize($context, new CapturePolicy());

        self::assertCount(
            33,
            $normalized,
            'Top level must keep thirty-two keys plus the marker.',
        );
        self::assertSame(
            32,
            $normalized['key32'] ?? null,
            'The thirty-second key must be kept.',
        );
        self::assertArrayNotHasKey(
            'key33',
            $normalized,
            'Keys past the cap must be cut.',
        );
        self::assertSame(
            '[+3 more]',
            $normalized['...'] ?? null,
            'Marker must count the cut keys.',
        );
    }

    public function testNormalizeProducesJsonEncodableTreeForBinaryText(): void
    {
        $normalized = LogContext::normalize(["\xFF" => "\xC3\x28"], new CapturePolicy());

        self::assertSame(
            ['(binary: base64 /w==)' => '(binary: base64 wyg=)'],
            $normalized,
            'Binary keys and values must be represented as base64.',
        );
        self::assertSame(
            '{"(binary: base64 \/w==)":"(binary: base64 wyg=)"}',
            json_encode($normalized, JSON_THROW_ON_ERROR),
            'Tree must survive strict JSON encoding.',
        );
    }

    public function testNormalizeRedactsBinaryTextBeforeEncodingIt(): void
    {
        $normalized = LogContext::normalize(
            [
                'note' => "password=CANARY\xFF",
                'bytes' => "\xFE token=INNER",
            ],
            new CapturePolicy(),
        );

        self::assertSame(
            [
                'note' => 'password=[redacted]',
                'bytes' => '(binary: base64 ' . base64_encode("\xFE token=[redacted]") . ')',
            ],
            $normalized,
            'Secrets in binary text must be masked before the text is encoded.',
        );
    }

    public function testNormalizeRedactsSensitiveKeysAtEveryDepthAndSecretsInText(): void
    {
        $normalized = LogContext::normalize(
            [
                'password' => ['nested' => 'secret'],
                'request' => ['token' => 'abc', 'query' => 'page=2&api_key=xyz'],
                'user' => 'admin',
            ],
            new CapturePolicy(),
        );

        self::assertSame(
            [
                'password' => '[redacted]',
                'request' => ['token' => '[redacted]', 'query' => 'page=2&api_key=[redacted]'],
                'user' => 'admin',
            ],
            $normalized,
            'Denied keys and secret assignments must be redacted.',
        );
    }

    public function testNormalizeReducesObjectsAndResourcesToReadableStrings(): void
    {
        $exception = new RuntimeException('boom');
        $closedResource = fopen('php://memory', 'rb');

        if ($closedResource !== false) {
            fclose($closedResource);
        }

        $normalized = LogContext::normalize(
            [
                'exception' => $exception,
                'date' => new DateTimeImmutable('2026-10-14 08:30:00+02:00'),
                'enum' => LogMessage::CATEGORY,
                'stringable' => new class implements Stringable {
                    public function __toString(): string
                    {
                        return 'secret=s3cr3t';
                    }
                },
                'failing' => new class implements Stringable {
                    public function __toString(): string
                    {
                        throw new RuntimeException('conversion failed');
                    }
                },
                'object' => new stdClass(),
                'closure' => static fn(): int => 1,
                'resource' => STDIN,
                'closed' => $closedResource,
            ],
            new CapturePolicy(),
        );

        self::assertSame(
            [
                'exception' => "RuntimeException: boom in {$exception->getFile()}:{$exception->getLine()}",
                'date' => '2026-10-14T08:30:00+02:00',
                'enum' => LogMessage::class . '::CATEGORY',
                'stringable' => 'secret=[redacted]',
                'failing' => '{Stringable@anonymous}',
                'object' => '{stdClass}',
                'closure' => '{Closure}',
                'resource' => '{resource (stream)}',
                'closed' => '{resource (closed)}',
            ],
            $normalized,
            'Objects and resources must be reduced to redacted readable strings.',
        );
    }

    public function testNormalizeStopsRetainingValuesAtTheNodeBudget(): void
    {
        $normalized = LogContext::normalize(
            ['deep' => array_fill(0, 100, range(1, 100)), 'after' => 1, 'later' => ['never' => 1]],
            new CapturePolicy(),
        );

        self::assertSame(
            [
                'deep' => [
                    ...array_fill(0, 5, range(1, 100)),
                    [1, 2, 3, 4, 5, '[+95 more]'],
                    '[+94 more]',
                ],
                '...' => '[+2 more]',
            ],
            $normalized,
            'Every level must fold its unvisited entries into a counted marker.',
        );
        self::assertSame(
            512,
            self::retainedValues($normalized),
            'Retained values must stop at the budget.',
        );
    }

    public function testNormalizeTruncatesStringsLongerThanTwoThousandFortyEightBytes(): void
    {
        $normalized = LogContext::normalize(
            ['limit' => str_repeat('a', 2048), 'long' => 'a' . str_repeat('λ', 1025)],
            new CapturePolicy(),
        );

        $long = $normalized['long'] ?? '';

        self::assertSame(
            str_repeat('a', 2048),
            $normalized['limit'] ?? null,
            'Strings at the limit must be kept.',
        );
        self::assertIsString(
            $long,
            'Truncated value must stay a string.',
        );
        self::assertSame(
            'a' . str_repeat('λ', 1017) . ' [truncated]',
            $long,
            'Cut must keep a UTF-8 boundary.',
        );
        self::assertSame(
            2047,
            strlen($long),
            'Truncated value must fit the byte budget.',
        );
    }

    /**
     * @param array<array-key, mixed> $tree
     */
    private static function retainedValues(array $tree): int
    {
        $count = 0;

        foreach ($tree as $value) {
            if (is_array($value)) {
                $count += 1 + self::retainedValues($value);
            } elseif (!is_string($value) || preg_match('/^\[\+\d+ more]$/', $value) !== 1) {
                $count++;
            }
        }

        return $count;
    }
}
