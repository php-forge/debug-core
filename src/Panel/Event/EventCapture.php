<?php

declare(strict_types=1);

namespace PHPForge\Debug\Panel\Event;

use PHPForge\Debug\Capture\CapturePolicy;
use PHPForge\Debug\Helper\SensitiveDataRedactor;

use function array_key_exists;
use function array_slice;
use function count;
use function dirname;
use function in_array;
use function is_string;
use function mb_strcut;
use function min;
use function strlen;
use function strstr;

/**
 * Bounds and sanitizes explicitly selected event diagnostics without inspecting arbitrary objects.
 */
final class EventCapture
{
    /**
     * Maximum bytes kept per context key.
     */
    private const int MAX_KEY_BYTES = 128;

    /**
     * Bounds and sanitizes the adapter-selected context fields.
     *
     * Keys are cut at 128 bytes; a key that collides with an earlier one after the cut gets a ` #2`, ` #3` suffix
     * instead of overwriting it.
     *
     * @param array<string, string> $fields Adapter-selected fields only.
     * @param CapturePolicy|null $capturePolicy Host policy deciding which keys and text fragments are redacted, or
     * `null` for the default policy.
     *
     * @return array<string, string> At most sixteen sanitized fields, with sensitive values replaced by `[redacted]`.
     */
    public static function context(array $fields, CapturePolicy|null $capturePolicy = null): array
    {
        $policy = $capturePolicy ?? new CapturePolicy();

        $result = [];

        foreach (array_slice($fields, 0, 16, true) as $key => $value) {
            $result[self::uniqueKey(mb_strcut($key, 0, self::MAX_KEY_BYTES), $result)] = self::text(
                $policy->isSensitiveKey($key) ? SensitiveDataRedactor::PLACEHOLDER : $policy->redactText($value),
            );
        }

        return $result;
    }

    /**
     * Bounds and sanitizes the source frames observed when an event fired.
     *
     * @param list<array<string, mixed>> $frames Backtrace acquired with `DEBUG_BACKTRACE_IGNORE_ARGS`.
     * @param int $limit Maximum frames; hard-limited to sixteen.
     * @param list<string> $skipFiles Adapter instrumentation files to omit.
     *
     * @return list<string> Sanitized `file:line` frames in call order.
     */
    public static function trace(array $frames, int $limit, array $skipFiles = []): array
    {
        $result = [];
        $skipFiles[] = __FILE__;

        $skipFiles[] = dirname(__DIR__, 2)
            . DIRECTORY_SEPARATOR . 'Instrumentation'
            . DIRECTORY_SEPARATOR . 'InstrumentationGuard.php';

        foreach ($frames as $frame) {
            if (count($result) >= min(16, $limit)) {
                return $result;
            }

            $file = $frame['file'] ?? null;

            if (!is_string($file) || in_array($file, $skipFiles, true)) {
                continue;
            }

            $line = $frame['line'] ?? null;
            $result[] = self::text($file . (\is_int($line) ? ":{$line}" : ''));
        }

        return $result;
    }

    /**
     * Strips NUL-delimited declaration paths and bounds the captured text.
     *
     * @param string $value Raw diagnostic text.
     *
     * @return string Text bounded to 2048 bytes, suffixed with `[truncated]` when it was cut.
     */
    private static function text(string $value): string
    {
        // Anonymous class names may contain a NUL-delimited declaration path.
        $prefix = strstr($value, "\0", true);

        $value = $prefix === false ? $value : $prefix;

        return strlen($value) > 2048 ? mb_strcut($value, 0, 2036) . ' [truncated]' : $value;
    }

    /**
     * Returns a key not yet used by the context, keeping earlier fields when a cut key collides.
     *
     * @param string $key Bounded key of the field to store.
     * @param array<string, string> $result Fields already stored.
     *
     * @return string `$key` when free; otherwise `$key` shortened to fit a ` #2`, ` #3`, ... suffix within
     * {@see self::MAX_KEY_BYTES} bytes.
     */
    private static function uniqueKey(string $key, array $result): string
    {
        $candidate = $key;

        for ($suffix = 2; array_key_exists($candidate, $result); $suffix++) {
            $tag = " #{$suffix}";
            $candidate = mb_strcut($key, 0, self::MAX_KEY_BYTES - strlen($tag)) . $tag;
        }

        return $candidate;
    }
}
