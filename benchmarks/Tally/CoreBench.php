<?php

declare(strict_types=1);

namespace PHPForge\Debug\Benchmarks\Tally;

use PHPForge\Debug\Benchmarks\Corpus;
use Tally\Attribute\{After, Before, DataProvider};
use Tally\ScratchDirectory;

require_once dirname(__DIR__) . '/Corpus.php';

final class CoreBench
{
    private Corpus|null $corpus = null;
    private mixed $result = null;

    public function __construct(private readonly ScratchDirectory $scratch) {}

    #[DataProvider('cases')]
    public function benchCore(string $case): void
    {
        $this->result = ($this->corpus ?? throw new \LogicException('Missing setup.'))->run();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function cases(): iterable
    {
        foreach (Corpus::CASES as $case) {
            yield $case => [$case];
        }
    }

    #[Before]
    public function prepare(string $case): void
    {
        $this->corpus = new Corpus($case, $this->scratch->path());
    }

    #[After]
    public function verify(): void
    {
        try {
            ($this->corpus ?? throw new \LogicException('Missing setup.'))->verify($this->result);
        } finally {
            // The native and counted processes share the scratch directory, so each run must leave the store empty.
            $this->corpus?->clean();
        }
    }
}
