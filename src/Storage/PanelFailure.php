<?php

declare(strict_types=1);

namespace PHPForge\Debug\Storage;

use JsonSerializable;
use PHPForge\Debug\Capture\CapturePolicy;
use Throwable;

/**
 * Captures a panel failure without invalidating the remaining request snapshot.
 */
final readonly class PanelFailure implements JsonSerializable
{
    /**
     * Lifecycle stage indicating the panel was captured.
     */
    public const string CAPTURE = 'capture';
    /**
     * Lifecycle stage indicating the panel was hydrated.
     */
    public const string HYDRATE = 'hydrate';

    /**
     * Creates a panel failure record.
     *
     * @param 'capture'|'hydrate' $stage Lifecycle stage the panel failed in.
     * @param ExceptionSnapshot $exception Captured panel exception.
     */
    public function __construct(public string $stage, public ExceptionSnapshot $exception) {}

    /**
     * Hydrates a panel failure from decoded JSON data.
     *
     * @param mixed $data Decoded panel failure payload.
     * @param string $path Payload path used in hydration errors.
     *
     * @return self Hydrated panel failure.
     */
    public static function fromArray(mixed $data, string $path): self
    {
        $payload = Payload::object($data, $path)->shape(['stage', 'exception']);

        $stage = $payload->string('stage');

        if ($stage !== self::CAPTURE && $stage !== self::HYDRATE) {
            throw HydrationException::at(
                "{$path}.stage",
                'capture or hydrate',
            );
        }

        return new self($stage, ExceptionSnapshot::fromArray($payload->raw('exception'), "{$path}.exception"));
    }

    /**
     * Captures a throwable raised during a panel lifecycle stage.
     *
     * @param 'capture'|'hydrate' $stage Lifecycle stage the panel failed in.
     * @param Throwable $throwable Panel exception to capture.
     * @param CapturePolicy|null $capturePolicy Host policy redacting the exception chain, or `null` for the default
     * policy.
     *
     * @return self Captured panel failure.
     */
    public static function fromThrowable(
        string $stage,
        Throwable $throwable,
        CapturePolicy|null $capturePolicy = null,
    ): self {
        return new self($stage, ExceptionSnapshot::fromThrowable($throwable, $capturePolicy));
    }

    /**
     * Returns the failure record for JSON serialization.
     *
     * @return array<string, mixed> Serialized failure stage and exception.
     */
    public function jsonSerialize(): array
    {
        return [
            'stage' => $this->stage,
            'exception' => $this->exception->jsonSerialize(),
        ];
    }
}
