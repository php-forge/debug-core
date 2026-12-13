<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Support;

use PHPForge\Debug\CollectorInterface;
use RuntimeException;

/**
 * Provides configurable collector behavior for coordinator tests.
 */
final class CollectorFixture implements CollectorInterface
{
    public int $shutdownCount = 0;
    public int $startupCount = 0;

    /**
     * @param string $collectorId Stable collector ID.
     * @param array<string, mixed>|null $payload Payload returned from capture.
     * @param bool $failCapture Whether capture should fail.
     * @param bool $failShutdown Whether shutdown should fail.
     * @param int $startupFailuresRemaining Number of startup calls that should fail.
     * @param int $shutdownFailuresRemaining Number of shutdown calls that should fail before succeeding.
     * @param string $captureFailureMessage Message of the exception thrown when capture fails.
     */
    public function __construct(
        private readonly string $collectorId,
        private readonly array|null $payload = null,
        private readonly bool $failCapture = false,
        private readonly bool $failShutdown = false,
        private readonly string $shutdownFailureMessage = 'Collector shutdown failed.',
        private int $startupFailuresRemaining = 0,
        private readonly string $startupFailureMessage = 'Collector startup failed.',
        private int $shutdownFailuresRemaining = 0,
        private readonly string $captureFailureMessage = 'Collector capture failed.',
    ) {}

    /**
     * @return array<string, mixed>|null Configured payload returned from capture.
     */
    public function capture(): array|null
    {
        if ($this->failCapture) {
            throw new RuntimeException(
                $this->captureFailureMessage,
            );
        }

        return $this->payload;
    }

    public function id(): string
    {
        return $this->collectorId;
    }

    public function shutdown(): void
    {
        ++$this->shutdownCount;

        $shouldFail = $this->failShutdown || $this->shutdownFailuresRemaining > 0;

        if ($this->shutdownFailuresRemaining > 0) {
            --$this->shutdownFailuresRemaining;
        }

        if ($shouldFail) {
            throw new RuntimeException(
                $this->shutdownFailureMessage,
            );
        }
    }

    public function startup(): void
    {
        ++$this->startupCount;

        if ($this->startupFailuresRemaining > 0) {
            --$this->startupFailuresRemaining;

            throw new RuntimeException(
                $this->startupFailureMessage,
            );
        }
    }
}
