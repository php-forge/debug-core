<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Panel\Runtime;

use PHPForge\Debug\Panel\Runtime\RuntimeSnapshot;
use PHPForge\Debug\Tests\Provider\RuntimeProvider;
use PHPUnit\Framework\Attributes\{DataProviderExternal, Group};
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for {@see RuntimeSnapshot} covering the runtime name, version, logo, and mode, and the
 * handled-request count.
 *
 * {@see RuntimeProvider} for test case data providers.
 */
#[Group('panel')]
#[Group('runtime')]
final class RuntimeSnapshotTest extends TestCase
{
    /**
     * @param array<string, mixed> $data Captured payload.
     */
    #[DataProviderExternal(RuntimeProvider::class, 'names')]
    public function testNamesTheRuntimeFromTheMostSpecificSource(array $data, string $expected): void
    {
        self::assertSame(
            $expected,
            RuntimeSnapshot::capture($data)->name(),
            'Order: contributed name, bundled server API, server product, server API.',
        );
    }

    public function testOwnsTheSectionsOfTheRuntimeAndTheOneWithItsName(): void
    {
        $snapshot = RuntimeSnapshot::capture(['name' => 'Acme', 'own' => ['Limits']]);

        self::assertSame(
            [
                true,
                true,
                false,
            ],
            [
                $snapshot->owns('Limits'),
                $snapshot->owns('Acme'),
                $snapshot->owns('Pool'),
            ],
            'Order: contributed by the runtime, titled with its name, contributed by the application.',
        );
    }

    public function testReadsTheModeAndTheRequestCount(): void
    {
        $worker = RuntimeSnapshot::fromArray(
            RuntimeSnapshot::capture(['worker' => true, 'stats' => ['requests' => 42]])->jsonSerialize(),
            '$.runtime',
        );

        self::assertTrue(
            $worker->isWorker(),
            'The captured mode must survive a round trip.',
        );
        self::assertSame(
            42,
            $worker->requests(),
            'The captured count must survive a round trip.',
        );
        self::assertSame(
            ['worker' => true, 'stats' => ['requests' => 42]],
            $worker->data(),
            'The payload must survive a round trip.',
        );
    }

    public function testReadsTheVersionAndTheLogo(): void
    {
        $empty = RuntimeSnapshot::capture([]);

        self::assertSame(
            [
                '',
                null,
            ],
            [
                $empty->version(),
                $empty->logo(),
            ],
            'Missing values must not read as a version or an image.',
        );

        $svg = '<svg><script>alert("1")</script></svg>';

        $captured = RuntimeSnapshot::capture(['version' => '1.2', 'logo' => $svg]);

        self::assertSame(
            [
                '1.2',
                'data:image/svg+xml;base64,' . base64_encode($svg),
            ],
            [
                $captured->version(),
                $captured->logo(),
            ],
            'The logo must leave the snapshot as an image source only.',
        );
    }

    public function testReportsNoWorkerAndNoCountWhenNoneWasCaptured(): void
    {
        $empty = RuntimeSnapshot::capture(['stats' => 'invalid']);

        self::assertFalse(
            $empty->isWorker(),
            'A missing mode must read as classic.',
        );
        self::assertNull(
            $empty->requests(),
            'A missing count must not read as zero.',
        );

        $classic = RuntimeSnapshot::capture(['worker' => false, 'stats' => ['requests' => 42]]);

        self::assertNull(
            $classic->requests(),
            'A classic runtime must report no request count, whatever its payload holds.',
        );
    }
}
