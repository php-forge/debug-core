<?php

declare(strict_types=1);

namespace PHPForge\Debug\Benchmarks\PhpBench;

use PHPForge\Debug\Benchmarks\Corpus;
use PhpBench\Attributes\{AfterMethods, BeforeMethods, Iterations, ParamProviders, Revs, Warmup};

#[BeforeMethods('prepare')]
#[AfterMethods('verify')]
#[Iterations(5)]
#[Revs(1)]
#[Warmup(0)]
final class CoreBench
{
    private Corpus|null $corpus = null;
    private string $directory = '';
    private mixed $result = null;

    /**
     * @param array{case: string} $params
     */
    #[ParamProviders('cases')]
    public function benchCore(array $params): void
    {
        $this->result = ($this->corpus ?? throw new \LogicException('Missing setup.'))->run();
    }

    /**
     * @return iterable<string, array{case: string}>
     */
    public function cases(): iterable
    {
        foreach (Corpus::CASES as $case) {
            yield $case => ['case' => $case];
        }
    }

    /**
     * @param array{case: string} $params
     */
    public function prepare(array $params): void
    {
        $this->directory = sys_get_temp_dir() . '/debug-bench-' . getmypid();

        if (!mkdir($this->directory, 0o700)) {
            throw new \RuntimeException(
                'Cannot create private benchmark directory.',
            );
        }

        $this->corpus = new Corpus($params['case'], $this->directory);
    }

    public function verify(): void
    {
        try {
            ($this->corpus ?? throw new \LogicException('Missing setup.'))->verify($this->result);
        } finally {
            $this->corpus?->clean();

            rmdir($this->directory);
        }
    }
}
