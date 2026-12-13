<?php

declare(strict_types=1);

namespace PHPForge\Debug\Helper;

use function strtoupper;

/**
 * Maps HTTP methods, status codes, console exit codes, and SQL statement types to the shared semantic hue vocabulary.
 */
final class Vocabulary
{
    /**
     * Method under which adapters store a console command run; its status code holds the process exit code.
     */
    public const string CONSOLE_METHOD = 'CONSOLE';

    /**
     * Returns the level suffix (`error`, `warning`, `info`, `trace`, `profile`, or `other`) for a {@see LogLevel} wire
     * value. Profile begin/end markers share the `profile` hue.
     *
     * @param int $level Log-level wire value.
     *
     * @return string Semantic log-level suffix.
     */
    public static function logLevel(int $level): string
    {
        return match ($level) {
            LogLevel::ERROR => 'error',
            LogLevel::WARNING => 'warning',
            LogLevel::INFO => 'info',
            LogLevel::TRACE => 'trace',
            LogLevel::PROFILE, LogLevel::PROFILE_BEGIN, LogLevel::PROFILE_END => 'profile',
            default => 'other',
        };
    }

    /**
     * Returns the status-class suffix of a capture outcome.
     *
     * A console run, stored under {@see CONSOLE_METHOD}, reads its code as an exit code: `2xx` for a successful `0` and
     * `5xx` for any other code. Every other capture uses {@see statusClass()}.
     *
     * @param string $method Captured method.
     * @param int $code Captured HTTP status code or console exit code.
     *
     * @return string Status-class suffix.
     */
    public static function outcomeClass(string $method, int $code): string
    {
        if ($method === self::CONSOLE_METHOD) {
            return $code === 0 ? '2xx' : '5xx';
        }

        return self::statusClass($code);
    }

    /**
     * Returns the display text of a capture outcome.
     *
     * @param string $method Captured method.
     * @param int $code Captured HTTP status code or console exit code.
     *
     * @return string Exit code of a console run, `0` included; otherwise the HTTP status code, or `–` when it was not
     * captured (`0`).
     */
    public static function outcomeLabel(string $method, int $code): string
    {
        return $method === self::CONSOLE_METHOD || $code > 0 ? (string) $code : '–';
    }

    /**
     * Returns the verb suffix for an SQL statement type.
     *
     * @param string $type SQL statement type.
     *
     * @return string Semantic verb suffix.
     */
    public static function sqlVerb(string $type): string
    {
        return match (strtoupper($type)) {
            'SELECT', 'SHOW', 'EXPLAIN', 'DESCRIBE', 'PRAGMA' => 'get',
            'INSERT' => 'post',
            'UPDATE', 'REPLACE', 'UPSERT' => 'put',
            'DELETE', 'DROP', 'TRUNCATE' => 'delete',
            default => 'other',
        };
    }

    /**
     * Returns the status-class suffix for an HTTP status code.
     *
     * @param int $code HTTP status code.
     *
     * @return string Status-class suffix.
     */
    public static function statusClass(int $code): string
    {
        return match (true) {
            $code >= 500 => '5xx',
            $code >= 400 => '4xx',
            $code >= 300 => '3xx',
            $code >= 200 => '2xx',
            default => 'none',
        };
    }

    /**
     * Returns the semantic verb suffix for an HTTP method.
     *
     * @param string $method HTTP method.
     *
     * @return string Semantic verb suffix.
     */
    public static function verb(string $method): string
    {
        return match (strtoupper($method)) {
            'GET', 'HEAD' => 'get',
            'POST' => 'post',
            'PUT', 'PATCH' => 'put',
            'DELETE' => 'delete',
            default => 'other',
        };
    }
}
