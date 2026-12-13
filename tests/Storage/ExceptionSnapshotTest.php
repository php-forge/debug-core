<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Storage;

use LogicException;
use PHPForge\Debug\Capture\CapturePolicy;
use PHPForge\Debug\Storage\{DebugArray, ExceptionSnapshot, HydrationException};
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Unit tests for {@see ExceptionSnapshot} covering safe throwable capture and strict hydration.
 */
#[Group('storage')]
final class ExceptionSnapshotTest extends TestCase
{
    public function testThrowableCaptureAppliesTheGivenPolicyToTheWholeChain(): void
    {
        $policy = new CapturePolicy(
            sensitiveKeys: ['member'],
            sensitiveKeyPrefixes: ['private_'],
            sensitiveKeyPatterns: ['~^pin-\d+$~'],
        );

        $throwable = new RuntimeException(
            'member=OUTER',
            0,
            new LogicException('private_code=INNER; pin-7=DEEP; visible=kept'),
        );

        $snapshot = ExceptionSnapshot::fromThrowable($throwable, $policy);

        self::assertSame(
            'member=[redacted]',
            $snapshot->getMessage(),
            'The exact key rule must mask the outer message.',
        );
        self::assertSame(
            'private_code=[redacted]; pin-7=[redacted]; visible=kept',
            $snapshot->getPrevious()?->getMessage(),
            'Prefix and pattern rules must reach the previous throwable.',
        );

        $serialized = json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        foreach (['OUTER', 'INNER', 'DEEP'] as $secret) {
            self::assertStringNotContainsString(
                $secret,
                $serialized,
                "Neither message nor aggregate string may retain '{$secret}'.",
            );
        }

        self::assertSame(
            'member=OUTER',
            ExceptionSnapshot::fromThrowable($throwable)->getMessage(),
            'Without a policy the default rules must apply.',
        );
    }

    public function testThrowableCapturePreservesTraceFrameFileAndLine(): void
    {
        $line = __LINE__ + 3;

        try {
            $this->throwFromTrace();
        } catch (RuntimeException $throwable) {
            $frame = ExceptionSnapshot::fromThrowable($throwable)
                ->getTrace()[0] ?? self::fail('Expected the throwing method in the captured trace.');
        }

        self::assertSame(
            __FILE__,
            $frame['file'] ?? null,
            'Frame file must survive capture.',
        );
        self::assertSame(
            $line,
            $frame['line'] ?? null,
            'Frame line must survive capture.',
        );
    }

    public function testThrowableCaptureRedactsBinaryTextBeforeEncodingIt(): void
    {
        $throwable = new RuntimeException(
            "password=CANARY\xFF",
            0,
            new LogicException("bytes \xFE token=INNER"),
        );

        $snapshot = ExceptionSnapshot::fromThrowable($throwable);

        self::assertSame(
            'password=[redacted]',
            $snapshot->getMessage(),
            'The secret and the binary byte after it must be masked together.',
        );
        self::assertSame(
            '(binary: base64 ' . base64_encode("bytes \xFE token=[redacted]") . ')',
            $snapshot->getPrevious()?->getMessage(),
            'Binary text must be encoded only after its secret is masked.',
        );

        $serialized = json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        self::assertStringNotContainsString(
            'CANARY',
            $serialized . self::decodeBinaryLabels($serialized),
            'Neither plain nor encoded text may retain the outer secret.',
        );
        self::assertStringNotContainsString(
            'INNER',
            $serialized . self::decodeBinaryLabels($serialized),
            'Neither plain nor encoded text may retain the previous secret.',
        );
    }

    public function testThrowableCaptureRedactsMessagesAndOmitsTraceArguments(): void
    {
        $throwable = $this->exceptionContainingSecret('do-not-persist');

        $snapshot = ExceptionSnapshot::fromThrowable($throwable);

        $serialized = json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        self::assertStringNotContainsString(
            'do-not-persist',
            $serialized,
            'Neither exception text nor trace arguments may retain a secret.',
        );
        self::assertSame(
            'Failure: password=[redacted]',
            $snapshot->getMessage(),
            'Exception messages must redact common assignments before persistence.',
        );

        foreach ($snapshot->getTrace() as $frame) {
            self::assertSame([], $frame['args'] ?? null, 'Newly captured trace frames must omit argument values.');
        }
    }

    public function testThrowableRoundTripsThroughJson(): void
    {
        $throwable = new RuntimeException('outer failure', 42, new LogicException('inner failure', 7));

        $snapshot = ExceptionSnapshot::fromThrowable($throwable);

        $encoded = json_encode($snapshot, JSON_THROW_ON_ERROR);
        $decoded = json_decode($encoded, true, 512, JSON_THROW_ON_ERROR);

        $hydrated = ExceptionSnapshot::fromArray($decoded);

        self::assertSame(
            RuntimeException::class,
            $hydrated->getClass(),
            'The hydrated exception must retain its original class.',
        );
        self::assertSame(
            'outer failure',
            $hydrated->getMessage(),
            'The hydrated exception must retain its original message.',
        );
        self::assertSame(
            42,
            $hydrated->getCode(),
            'The hydrated exception must retain its original code.',
        );
        self::assertSame(
            $throwable->getFile(),
            $hydrated->getFile(),
            'The hydrated exception must retain its original file.',
        );
        self::assertSame(
            $throwable->getLine(),
            $hydrated->getLine(),
            'The hydrated exception must retain its original line.',
        );
        self::assertSame(
            (string) $throwable,
            (string) $hydrated,
            'The hydrated exception must retain its original string representation.',
        );

        $frame = $hydrated->getTrace()[0] ?? self::fail('Expected the helper call in the captured trace.');

        self::assertSame(
            ['namespace', 'short_class', 'class', 'type', 'function', 'file', 'line', 'args'],
            array_keys($frame),
            'Trace projection must retain frame metadata alongside its arguments.',
        );

        $previous = $hydrated->getPrevious();

        self::assertNotNull(
            $previous,
            'The hydrated exception must retain its previous exception.',
        );
        self::assertSame(
            LogicException::class,
            $previous->getClass(),
            'The hydrated previous exception must retain its original class.',
        );
        self::assertSame(
            'inner failure',
            $previous->getMessage(),
            'The hydrated previous exception must retain its original message.',
        );
        self::assertSame(
            7,
            $previous->getCode(),
            'The hydrated previous exception must retain its original code.',
        );
    }

    public function testThrowableWhoseStringConversionFailsUsesClassAndMessage(): void
    {
        $throwable = new class ('conversion failure') extends RuntimeException {
            /**
             * Simulates a failing throwable string conversion.
             *
             * @return string Throwable text.
             */
            public function __toString(): string
            {
                throw new LogicException('cannot stringify');
            }
        };

        $snapshot = ExceptionSnapshot::fromThrowable($throwable);

        self::assertSame(
            $throwable::class . ': conversion failure',
            (string) $snapshot,
            'A failed throwable string conversion must fall back to its class and message.',
        );
    }

    public function testThrowableWhoseStringConversionFailsUsesTheRedactedFallback(): void
    {
        $throwable = new class ("password=CANARY\xFF") extends RuntimeException {
            /**
             * Simulates a failing throwable string conversion.
             *
             * @return string Throwable text.
             */
            public function __toString(): string
            {
                throw new LogicException('cannot stringify');
            }
        };

        $fallback = (string) ExceptionSnapshot::fromThrowable($throwable);

        self::assertSame(
            $throwable::class . ': password=[redacted]',
            $fallback,
            'The fallback string must be masked before it is encoded.',
        );
        self::assertStringNotContainsString(
            'CANARY',
            self::decodeBinaryLabels($fallback),
            'An encoded fallback must not retain the secret.',
        );
    }

    public function testThrowableWithInvalidUtf8MessageRemainsJsonSafe(): void
    {
        $snapshot = ExceptionSnapshot::fromThrowable(new RuntimeException("\xB1\x31"));

        self::assertSame(
            '(binary: base64 sTE=)',
            $snapshot->getMessage(),
            'A binary throwable message must be represented as base64.',
        );
        self::assertJson(
            json_encode($snapshot, JSON_THROW_ON_ERROR),
            'A binary throwable message must not break snapshot serialization.',
        );
    }

    public function testThrowHydrationExceptionForInvalidCodeType(): void
    {
        $payload = ExceptionSnapshot::fromThrowable(new RuntimeException('failure'))
            ->jsonSerialize();

        $payload['code'] = false;

        $this->expectException(HydrationException::class);
        $this->expectExceptionMessage(
            '$.exception.code',
        );

        ExceptionSnapshot::fromArray($payload);
    }

    public function testTraceProjectsArgumentsToPlainValues(): void
    {
        $snapshot = new ExceptionSnapshot(
            class: RuntimeException::class,
            message: 'failure',
            code: 0,
            file: __FILE__,
            line: __LINE__,
            trace: [
                [
                    'namespace' => __NAMESPACE__,
                    'short_class' => 'ExceptionSnapshotTest',
                    'class' => self::class,
                    'type' => '->',
                    'function' => 'fixture',
                    'file' => __FILE__,
                    'line' => __LINE__,
                    'args' => DebugArray::capture(['trace argument']),
                ],
            ],
            toString: 'failure',
            previous: null,
        );

        $frame = $snapshot->getTrace()[0] ?? self::fail('Expected the deterministic fixture frame.');

        self::assertSame(
            ['trace argument'],
            $frame['args'] ?? null,
            'Frame arguments must be restored to plain values.',
        );
    }

    public function testTraceRetainsClassMetadata(): void
    {
        try {
            $this->throwFromTrace();
        } catch (RuntimeException $throwable) {
            $frame = ExceptionSnapshot::fromThrowable($throwable)
                ->getTrace()[0] ?? self::fail('Expected the throwing method in the captured trace.');
        }

        self::assertSame(
            __NAMESPACE__,
            $frame['namespace'] ?? null,
            'Frame namespace must exclude the class name.',
        );
        self::assertSame(
            self::class,
            $frame['class'] ?? null,
            'Frame class must retain its fully qualified name.',
        );
        self::assertSame(
            'ExceptionSnapshotTest',
            $frame['short_class'] ?? null,
            'Short class must exclude its namespace.',
        );
    }

    /**
     * Returns the decoded bytes of every `(binary: base64 ...)` label found in the text.
     */
    private static function decodeBinaryLabels(string $text): string
    {
        preg_match_all('~\(binary: base64 ([A-Za-z0-9+/=]+)\)~', $text, $matches);

        return implode('', array_map(static fn(string $data): string => (string) base64_decode($data, true), $matches[1]));
    }

    /**
     * Creates a throwable whose message and call stack receive the same secret fixture.
     */
    private function exceptionContainingSecret(#[\SensitiveParameter] string $secret): RuntimeException
    {
        return new RuntimeException("Failure: password={$secret}");
    }

    /**
     * Throws from a class method so trace metadata can be verified.
     */
    private function throwFromTrace(): never
    {
        throw new RuntimeException('trace fixture');
    }
}
