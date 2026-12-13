<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\View\History;

use PHPForge\Debug\Storage\RequestSummary;
use PHPForge\Debug\View\History\HistorySummary;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for {@see HistorySummary} covering the manifest aggregation that feeds the History index summary header:
 * total requests and per-bucket counts, sample codes, and variants.
 */
#[Group('view')]
#[Group('history')]
final class HistorySummaryTest extends TestCase
{
    public function testConstructorDefaultsToNoConsoleRuns(): void
    {
        $summary = new HistorySummary(totalRequests: 1, statusBuckets: []);

        self::assertSame(
            0,
            $summary->consoleSucceeded,
            'Successful console runs must default to zero.',
        );
        self::assertSame(
            0,
            $summary->consoleFailed,
            'Failed console runs must default to zero.',
        );
    }

    public function testFromManifestBucketsByStatusRange(): void
    {
        $summary = HistorySummary::fromManifest(
            [
                $this->summary(200),
                $this->summary(201),
                $this->summary(304),
                $this->summary(404),
                $this->summary(500),
            ],
        );

        $counts = [];

        foreach ($summary->statusBuckets as $bucket) {
            $counts[$bucket->label] = $bucket->count;
        }

        self::assertSame(
            [
                '2xx' => 2,
                '3xx' => 1,
                '4xx' => 1,
                '5xx' => 1,
            ],
            $counts,
            'Bucket counts must reflect the manifest distribution.',
        );
    }

    public function testFromManifestCountsConsoleRunsOutsideHttpBuckets(): void
    {
        $summary = HistorySummary::fromManifest(
            [
                $this->summary(200),
                $this->summary(404),
                $this->console(0),
                $this->console(0),
                $this->console(0),
                $this->console(1),
                $this->console(200),
            ],
        );

        $counts = [];

        foreach ($summary->statusBuckets as $bucket) {
            $counts[$bucket->label] = $bucket->count;
        }

        self::assertSame(
            7,
            $summary->totalRequests,
            'The total must count HTTP requests and console runs.',
        );
        self::assertSame(
            ['2xx' => 1, '4xx' => 1],
            $counts,
            'Console exit codes must never enter an HTTP bucket.',
        );
        self::assertSame(
            3,
            $summary->consoleSucceeded,
            "Console runs exiting with '0' must count as successes.",
        );
        self::assertSame(
            2,
            $summary->consoleFailed,
            'Console runs exiting with any other code must count as failures.',
        );
    }

    public function testFromManifestCountsTypedEntries(): void
    {
        $summary = HistorySummary::fromManifest(
            [
                $this->summary(200),
                $this->summary(404),
            ],
        );

        self::assertSame(
            2,
            $summary->totalRequests,
            'Total count must reflect every typed manifest entry.',
        );
        self::assertCount(
            2,
            $summary->statusBuckets,
            'Each status family must contribute one bucket.',
        );
    }

    public function testFromManifestExposesFirstSeenSampleCode(): void
    {
        $summary = HistorySummary::fromManifest(
            [
                $this->summary(201),
                $this->summary(200),
            ],
        );

        $first = $summary->statusBuckets[0] ?? null;

        self::assertNotNull(
            $first,
            'Bucket list must be non-empty.',
        );
        self::assertSame(
            201,
            $first->sampleCode,
            'Sample code must be the first observed in the bucket.',
        );
    }

    public function testFromManifestKeepsStatusFamilyBoundariesExclusive(): void
    {
        $summary = HistorySummary::fromManifest(
            [
                $this->summary(0),
                $this->summary(199),
                $this->summary(200),
                $this->summary(299),
                $this->summary(300),
                $this->summary(399),
                $this->summary(400),
                $this->summary(499),
                $this->summary(500),
                $this->summary(599),
                $this->summary(600),
            ],
        );

        $counts = [];

        foreach ($summary->statusBuckets as $bucket) {
            $counts[$bucket->label] = $bucket->count;
        }

        self::assertSame(
            [
                '2xx' => 2,
                '3xx' => 2,
                '4xx' => 2,
                '5xx' => 2,
            ],
            $counts,
            'Each status family must include its lower boundary and exclude the next family boundary.',
        );
    }

    public function testFromManifestMapsBucketsToVocabularyStatusClasses(): void
    {
        $summary = HistorySummary::fromManifest(
            [
                $this->summary(200),
                $this->summary(301),
                $this->summary(404),
                $this->summary(500),
            ],
        );

        $variants = [];

        foreach ($summary->statusBuckets as $bucket) {
            $variants[$bucket->label] = $bucket->variant;
        }

        self::assertSame(
            [
                '2xx' => '2xx',
                '3xx' => '3xx',
                '4xx' => '4xx',
                '5xx' => '5xx',
            ],
            $variants,
            'Bucket variants must equal their status-class labels.',
        );
    }

    public function testFromManifestReturnsEmptyForEmptyManifest(): void
    {
        $summary = HistorySummary::fromManifest([]);

        self::assertSame(
            0,
            $summary->totalRequests,
            'Empty manifest must yield zero total requests.',
        );
        self::assertSame(
            [],
            $summary->statusBuckets,
            'Empty manifest must yield no buckets.',
        );
    }

    public function testFromManifestSkipsRequestsWithStatusBelow200(): void
    {
        $summary = HistorySummary::fromManifest(
            [
                $this->summary(100),
                $this->summary(200),
            ],
        );

        $first = $summary->statusBuckets[0] ?? null;

        self::assertNotNull(
            $first,
            "Bucket list must surface the '200' entry.",
        );
        self::assertSame(
            1,
            $first->count,
            "Status '100' must not contribute to any bucket.",
        );
    }

    private function console(int $exitCode): RequestSummary
    {
        return RequestSummary::create('console-' . $exitCode)
            ->withRequest('php yii migrate', 'CONSOLE', 'developer', 1_700_000_000.0)
            ->withResponse($exitCode);
    }

    private function summary(int $statusCode): RequestSummary
    {
        return RequestSummary::create('tag-' . $statusCode)
            ->withRequest('https://example.test', 'GET', '127.0.0.1', 1_700_000_000.0)
            ->withResponse($statusCode);
    }
}
