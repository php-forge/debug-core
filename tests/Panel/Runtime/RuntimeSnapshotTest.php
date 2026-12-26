<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Panel\Runtime;

use PHPForge\Debug\Panel\Runtime\RuntimeSnapshot;
use PHPForge\Debug\Tests\Provider\RuntimeProvider;
use PHPUnit\Framework\Attributes\{DataProviderExternal, Group};
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for {@see RuntimeSnapshot} covering the runtime name, the mode, and the handled-request count.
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
    }
}
