<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Support;

use PHPForge\Debug\Capture\CapturePolicy;
use PHPForge\Debug\Helper\SensitiveDataRedactor;

use function array_key_first;
use function explode;
use function http_build_query;
use function parse_str;
use function str_contains;
use function urldecode;

/**
 * Redacts a query as version `0.3.1` did, rebuilding it from the values PHP parses, to tell which values must be hidden.
 */
final readonly class ParsedUrlRedactor
{
    public function __construct(private CapturePolicy $policy) {}

    /**
     * Returns whether that version hides the value of a pair because of a rule, or because PHP rejects its name.
     *
     * The pair is read last, so that no later pair hides its value by overwriting it.
     *
     * @param string $others Rest of the query, ending with a separator.
     * @param string $pair Pair to check.
     * @param string $value Value of that pair, which appears nowhere else.
     */
    public function hides(string $others, string $pair, string $value): bool
    {
        return !str_contains($this->redact($others . $pair), $value);
    }

    /**
     * Returns the query with every denied value replaced.
     *
     * @param string $query Query string without its question mark.
     */
    private function redact(string $query): string
    {
        $denied = [];

        foreach (explode('&', $query) as $pair) {
            $name = urldecode(explode('=', $pair)[0]);

            @parse_str($pair, $values);

            $key = array_key_first($values);

            if (
                $key !== null
                && ($this->policy->isSensitiveKey($name) || $this->policy->isSensitiveKey(explode('[', $name)[0]))
            ) {
                $denied[$key] = SensitiveDataRedactor::PLACEHOLDER;
            }
        }

        @parse_str($query, $parsed);

        return http_build_query($this->policy->redact([...$parsed, ...$denied]));
    }
}
