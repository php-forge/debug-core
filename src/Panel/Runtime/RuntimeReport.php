<?php

declare(strict_types=1);

namespace PHPForge\Debug\Panel\Runtime;

use PHPForge\Debug\Capture\CapturePolicy;
use PHPForge\Debug\Helper\{Coerce, SensitiveDataRedactor};
use Throwable;

use function array_filter;
use function array_keys;
use function array_map;
use function array_replace;
use function count;
use function get_debug_type;
use function implode;
use function in_array;
use function is_array;
use function is_bool;
use function is_scalar;
use function max;
use function sprintf;
use function strlen;
use function strval;

/**
 * Collects what the application and its runtime integration report about the process serving the request.
 *
 * Both contributions are plain arrays, so an integration needs no debugger dependency. A provider that throws or breaks
 * the contract never fails the capture: the invalid part is left out and listed under `problems`. Unknown keys are
 * ignored. Values whose label, or table column, the capture policy denies are redacted.
 *
 * Worker statistics, every key optional; `[]` states that the application does not run as a worker:
 *
 * ```php
 * [
 *     'requests' => 42,                          // int: requests handled, the current one included
 *     'startedAt' => 1787529600.25,              // int|float: Unix timestamp
 *     'memoryBaseline' => 8388608,               // int: bytes in use when the worker started
 *     'memoryPeak' => 16777216,                  // int: highest bytes in use over the life of the worker
 *     'memoryLimit' => 120795955,                // int: bytes at which the worker is replaced
 *     'gcInterval' => 10,                        // int: requests between two garbage collections
 *     'persistentComponents' => ['db', 'cache'], // list<string>: component IDs kept between requests
 *     'resetters' => 2,                          // int: callables resetting state after every request
 * ]
 * ```
 *
 * Runtime facts, every key optional:
 *
 * ```php
 * [
 *     'name' => 'RoadRunner',                    // string: display name of the runtime
 *     'version' => '2026.1.0',                   // string: server version
 *     'logo' => '<svg ...>...</svg>',            // string: SVG document of at most 16 KiB
 *     'worker' => true,                          // bool: overrides the detected mode
 *     'sections' => [                            // title => label => scalar|null
 *         'Limits' => ['Maximum jobs' => 1000],
 *     ],
 *     'tables' => [                              // title => text columns and scalar|null rows of the same width
 *         'Worker pool' => ['columns' => ['PID', 'Status'], 'rows' => [[71, 'ready'], [72, 'working']]],
 *     ],
 * ]
 * ```
 */
final class RuntimeReport
{
    /**
     * Largest logo accepted, in bytes, because every capture stores its own copy.
     */
    private const int LOGO_LIMIT = 16_384;

    /**
     * Worker statistics copied to the capture, with the types each one accepts.
     *
     * @var array<string, non-empty-list<string>>
     */
    private const array STATS = [
        'requests' => ['int'],
        'startedAt' => ['int', 'float'],
        'memoryBaseline' => ['int'],
        'memoryPeak' => ['int'],
        'memoryLimit' => ['int'],
        'gcInterval' => ['int'],
        'persistentComponents' => ['array'],
        'resetters' => ['int'],
    ];

    /**
     * Contributed SVG document of the logo, or `''` when none was contributed.
     */
    private string $logo = '';
    /**
     * Contributed display name of the runtime, or `''` when none was contributed.
     */
    private string $name = '';
    /**
     * @var array<array-key, true> Titles of the sections the runtime itself contributed.
     */
    private array $own = [];
    /**
     * @var list<array{source: string, message: string}> Contributions that failed or broke the contract.
     */
    private array $problems = [];
    /**
     * @var array<array-key, array<array-key, mixed>> Contributed values keyed by section title, then by label.
     */
    private array $sections = [];
    /**
     * @var array<string, mixed> Accepted worker statistics.
     */
    private array $stats = [];
    /**
     * @var array<array-key, array{columns: list<string>, rows: list<list<mixed>>}> Contributed tables keyed by title.
     */
    private array $tables = [];
    /**
     * Contributed server version, or `''` when none was contributed.
     */
    private string $version = '';
    /**
     * Whether the runtime is a worker, or `null` while no contribution tells.
     */
    private bool|null $worker = null;

    /**
     * @param CapturePolicy $policy Host policy redacting the contributed values and failure messages.
     * @param int $now Unix timestamp of the capture, from which the uptime of the worker is measured.
     */
    public function __construct(private readonly CapturePolicy $policy, private readonly int $now) {}

    /**
     * Runs a facts provider and merges its result; a later provider wins over an earlier one for the same key.
     *
     * @param string $source Name identifying the provider in a reported problem.
     * @param callable(): mixed $provider Provider returning the runtime facts described above.
     * @param bool $own Whether the runtime itself provides the facts, so the panel shows its sections in the Runtime
     * card.
     */
    public function addFacts(string $source, callable $provider, bool $own = false): void
    {
        $facts = $this->call($source, $provider);

        $this->name = Coerce::string($this->accept($source, $facts, 'name', ['string']), $this->name);
        $this->version = Coerce::string($this->accept($source, $facts, 'version', ['string']), $this->version);

        $logo = Coerce::string($this->accept($source, $facts, 'logo', ['string']), $this->logo);

        if (strlen($logo) > self::LOGO_LIMIT) {
            $this->reject($source, 'logo', RuntimeMessage::EXPECTED_LOGO->value, $logo);
        } else {
            $this->logo = $logo;
        }

        $worker = $this->accept($source, $facts, 'worker', ['bool']);

        if (is_bool($worker)) {
            $this->worker = $worker;
        }

        $sections = $this->accept($source, $facts, 'sections', ['array']);

        foreach (is_array($sections) ? $sections : [] as $title => $values) {
            $this->addSection($source, $title, $values, $own);
        }

        $tables = $this->accept($source, $facts, 'tables', ['array']);

        foreach (is_array($tables) ? $tables : [] as $title => $table) {
            $accepted = $this->table($table);

            if ($accepted === null) {
                $this->reject($source, "tables.{$title}", RuntimeMessage::EXPECTED_TABLE->value, $table);
            } else {
                $this->tables[$title] = $accepted;
            }
        }
    }

    /**
     * Runs the statistics provider of a worker and records its result.
     *
     * A result other than `[]` marks the runtime as a worker, unless a facts provider states the mode.
     *
     * @param string $source Name identifying the provider in a reported problem.
     * @param callable(): mixed $provider Provider returning the worker statistics described above.
     */
    public function addWorkerStats(string $source, callable $provider): void
    {
        $problems = count($this->problems);

        $stats = $this->call($source, $provider);

        // A failed provider tells nothing about the mode.
        if (count($this->problems) !== $problems) {
            return;
        }

        $this->worker ??= $stats !== [];

        foreach (self::STATS as $key => $types) {
            $value = $this->accept($source, $stats, $key, $types);

            if ($value !== null) {
                $this->stats[$key] = $key === 'persistentComponents' ? Coerce::stringList($value) : $value;
            }
        }

        if (isset($this->stats['startedAt'])) {
            $this->stats['uptime'] = max(0, $this->now - Coerce::int($this->stats['startedAt']));
        }
    }

    /**
     * Returns the contributed part of the payload {@see RuntimeSnapshot} captures.
     *
     * @param bool $worker Mode the adapter detected, used while no contribution states one.
     *
     * @return array{
     *   name: string,
     *   version: string,
     *   logo: string,
     *   worker: bool,
     *   stats: array<string, mixed>,
     *   sections: array<array-key, array<array-key, mixed>>,
     *   own: list<string>,
     *   tables: array<array-key, array{columns: list<string>, rows: list<list<mixed>>}>,
     *   problems: list<array{source: string, message: string}>,
     * } Contributed data; `stats` is `[]` unless the runtime is a worker.
     */
    public function data(bool $worker): array
    {
        $worker = $this->worker ?? $worker;

        return [
            'name' => $this->name,
            'version' => $this->version,
            'logo' => $this->logo,
            'worker' => $worker,
            'stats' => $worker ? $this->stats : [],
            'sections' => $this->sections,
            'own' => array_map(strval(...), array_keys($this->own)),
            'tables' => $this->tables,
            'problems' => $this->problems,
        ];
    }

    /**
     * Returns one contributed value, reporting a value of another type.
     *
     * @param string $source Name identifying the provider in a reported problem.
     * @param array<array-key, mixed> $values Contributed array.
     * @param string $key Key to read.
     * @param non-empty-list<string> $types Accepted types, as {@see get_debug_type()} names them.
     *
     * @return mixed Accepted value, or `null` when it is missing or of another type.
     */
    private function accept(string $source, array $values, string $key, array $types): mixed
    {
        $value = $values[$key] ?? null;

        if ($value === null || in_array(get_debug_type($value), $types, true)) {
            return $value;
        }

        $this->reject($source, $key, implode('|', $types), $value);

        return null;
    }

    /**
     * Merges the scalar values of one section into the section of the same title.
     *
     * @param string $source Name identifying the provider in a reported problem.
     * @param int|string $title Section title.
     * @param mixed $values Contributed section.
     * @param bool $own Whether the runtime itself contributes the section.
     */
    private function addSection(string $source, int|string $title, mixed $values, bool $own): void
    {
        if (is_array($values) === false) {
            $this->reject($source, "sections.{$title}", 'array', $values);

            return;
        }

        $accepted = [];

        foreach ($values as $label => $value) {
            if ($value === null || is_scalar($value)) {
                $accepted[$label] = $value;
            } else {
                $this->reject($source, "sections.{$title}.{$label}", 'scalar|null', $value);
            }
        }

        if ($accepted === []) {
            return;
        }

        $this->sections[$title] = array_replace(
            $this->sections[$title] ?? [],
            $this->policy->redact($accepted),
        );

        if ($own) {
            $this->own[$title] = true;
        }
    }

    /**
     * Runs a provider, reporting a failure or a result that is not an array.
     *
     * @param string $source Name identifying the provider in a reported problem.
     * @param callable(): mixed $provider Provider to run.
     *
     * @return array<array-key, mixed> Provider result, or `[]` when the provider failed.
     */
    private function call(string $source, callable $provider): array
    {
        try {
            $result = $provider();
        } catch (Throwable $throwable) {
            $this->problems[] = [
                'source' => $source,
                'message' => $throwable::class . ': ' . $this->policy->redactText($throwable->getMessage()),
            ];

            return [];
        }

        if (is_array($result)) {
            return $result;
        }

        $this->reject($source, 'return', 'array', $result);

        return [];
    }

    /**
     * Reports a contributed value that breaks the contract, without repeating the value.
     *
     * @param string $source Name identifying the provider.
     * @param string $path Location of the value in the contributed array.
     * @param string $expected Expected type.
     * @param mixed $value Rejected value.
     */
    private function reject(string $source, string $path, string $expected, mixed $value): void
    {
        $this->problems[] = [
            'source' => $source,
            'message' => sprintf(RuntimeMessage::EXPECTED->value, $path, $expected, get_debug_type($value)),
        ];
    }

    /**
     * Copies a contributed table, redacting the columns the capture policy denies.
     *
     * @param mixed $table Contributed table.
     *
     * @return array{columns: list<string>, rows: list<list<mixed>>}|null Accepted table, or `null` when it does not
     * declare text columns and scalar rows of the same width.
     */
    private function table(mixed $table): array|null
    {
        $columns = is_array($table) ? $table['columns'] ?? null : null;
        $rows = is_array($table) ? $table['rows'] ?? null : null;

        $labels = Coerce::stringList($columns);

        if ($labels === [] || $labels !== $columns || is_array($rows) === false) {
            return null;
        }

        $denied = array_filter($labels, $this->policy->isSensitiveKey(...));
        $lines = [];

        foreach ($rows as $row) {
            if (is_array($row) === false || array_keys($row) !== array_keys($labels)) {
                return null;
            }

            $line = [];

            foreach ($row as $index => $cell) {
                if ($cell !== null && is_scalar($cell) === false) {
                    return null;
                }

                $line[] = isset($denied[$index]) ? SensitiveDataRedactor::PLACEHOLDER : $cell;
            }

            $lines[] = $line;
        }

        return [
            'columns' => $labels,
            'rows' => $lines,
        ];
    }
}
