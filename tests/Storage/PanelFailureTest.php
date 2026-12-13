<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Storage;

use LogicException;
use PHPForge\Debug\Capture\CapturePolicy;
use PHPForge\Debug\Storage\{ExceptionSnapshot, HydrationException, PanelFailure};
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Unit tests for {@see PanelFailure} covering the isolated panel-failure envelope and its stage guard.
 */
#[Group('storage')]
final class PanelFailureTest extends TestCase
{
    public function testFromThrowableAppliesTheGivenPolicyToTheExceptionChain(): void
    {
        $failure = PanelFailure::fromThrowable(
            PanelFailure::CAPTURE,
            new RuntimeException('outer', 0, new LogicException('member=CANARY')),
            (new CapturePolicy())->withAdditionalSensitiveKeys(['member']),
        );

        self::assertSame(
            'member=[redacted]',
            $failure->exception->getPrevious()?->getMessage(),
            'The host policy must reach the previous exception.',
        );
        self::assertStringNotContainsString(
            'CANARY',
            (string) $failure->exception,
            'The aggregate string must not retain the secret.',
        );
    }

    public function testRoundTripsTheCapturedStageAndException(): void
    {
        $failure = PanelFailure::fromThrowable(PanelFailure::HYDRATE, new RuntimeException('boom'));
        $restored = PanelFailure::fromArray($failure->jsonSerialize(), '$.failures.log');

        self::assertSame(
            PanelFailure::HYDRATE,
            $restored->stage,
            'The stage must round-trip.',
        );
        self::assertSame(
            'boom',
            $restored->exception->getMessage(),
            'The message must round-trip.',
        );
    }

    public function testThrowHydrationExceptionForAnUnknownStage(): void
    {
        $this->expectException(HydrationException::class);
        $this->expectExceptionMessage(
            "Invalid debug snapshot value at '\$.failures.log.stage'",
        );

        PanelFailure::fromArray(
            [
                'stage' => 'render',
                'exception' => ExceptionSnapshot::fromThrowable(new RuntimeException('boom'))->jsonSerialize(),
            ],
            '$.failures.log',
        );
    }
}
