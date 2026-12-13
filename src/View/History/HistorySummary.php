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
        /**
         * Number of console runs that exited with code `0`.
         */
        public int $consoleSucceeded = 0,
        /**
         * Number of console runs that exited with a non-zero code.
         */
        public int $consoleFailed = 0,
    ) {}

    /**
     * Builds the typed summary from the request manifest.
     *
     * Console runs, stored under {@see Vocabulary::CONSOLE_METHOD}, count toward the total and toward their own exit
     * outcome, never toward an HTTP status bucket.
     *
     * @param array<array-key, RequestSummary> $manifest Manifest entries; only the values are read.
     */
    public static function fromManifest(array $manifest): self
    {
        $totalRequests = count($manifest);

        $buckets = ['2xx' => 0, '3xx' => 0, '4xx' => 0, '5xx' => 0];
        $sample = [];
        $consoleSucceeded = 0;
        $consoleFailed = 0;

        foreach ($manifest as $entry) {
            $statusCode = $entry->statusCode;

            if ($entry->method === Vocabulary::CONSOLE_METHOD) {
                if ($statusCode === 0) {
                    $consoleSucceeded++;
                } else {
                    $consoleFailed++;
                }

                continue;
            }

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
            consoleSucceeded: $consoleSucceeded,
            consoleFailed: $consoleFailed,
        );
    }
}
