<?php

declare(strict_types=1);

namespace PHPForge\Debug\View\History;

use PHPForge\Debug\Helper\Vocabulary;
use PHPForge\Debug\Storage\RequestSummary;

use function count;

/**
 * Typed aggregate view-model for the History index summary header.
 */
final readonly class HistorySummary
{
    /**
     * Creates aggregate metrics for the History summary.
     */
    public function __construct(
        /**
         * Total number of captured requests in the manifest.
         */
        public int $totalRequests,
        /**
         * Non-empty HTTP status buckets in display order; empty when no captured request mapped into a known bucket.
         * Console runs never enter these buckets.
         *
         * @var list<HistoryStatusBucket>
         */
        public array $statusBuckets,
    ) {}

    /**
     * Builds the typed summary from the request manifest.
     *
     * Console runs, as {@see Vocabulary::isConsoleRun()} decides, count toward the total but never toward an HTTP
     * status bucket; a web request sent with the `CONSOLE` method enters the bucket of its status code.
     *
     * @param array<array-key, RequestSummary> $manifest Manifest entries; only the values are read.
     */
    public static function fromManifest(array $manifest): self
    {
        $totalRequests = count($manifest);

        $buckets = ['2xx' => 0, '3xx' => 0, '4xx' => 0, '5xx' => 0];
        $sample = [];

        foreach ($manifest as $entry) {
            if (Vocabulary::isConsoleRun($entry->method, $entry->url)) {
                continue;
            }

            $statusCode = $entry->statusCode;

            if ($statusCode < 200 || $statusCode >= 600) {
                continue;
            }

            $bucket = match (true) {
                $statusCode >= 500 => '5xx',
                $statusCode >= 400 => '4xx',
                $statusCode >= 300 => '3xx',
                default => '2xx',
            };

            $buckets[$bucket]++;
            $sample[$bucket] ??= $statusCode;
        }

        $statusBuckets = [];

        foreach ($buckets as $label => $count) {
            if (!isset($sample[$label])) {
                continue;
            }

            $statusBuckets[] = new HistoryStatusBucket(
                label: $label,
                count: $count,
                sampleCode: $sample[$label],
                variant: $label,
            );
        }

        return new self(
            totalRequests: $totalRequests,
            statusBuckets: $statusBuckets,
        );
    }
}
