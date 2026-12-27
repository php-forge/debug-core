<?php

declare(strict_types=1);

namespace PHPForge\Debug\Panel\Runtime;

use PHPForge\Debug\{Panel, PanelView, Tone};
use PHPForge\Debug\Helper\{Coerce, Format};
use PHPForge\Debug\Panel\PanelRenderer;
use PHPForge\Debug\Presenter\{FactEntry, PillEntry};

use function array_map;
use function count;
use function gmdate;
use function implode;
use function intdiv;
use function is_array;
use function is_bool;
use function number_format;
use function sprintf;

/**
 * Presents the PHP runtime that served the request: its mode, process, worker, opcode cache, and contributed facts.
 */
final class RuntimePanel extends Panel
{
    /**
     * @var string Icon key shared with the built-in Runtime navigation entry.
     */
    protected const string ICON = RuntimeMessage::ID->value;
    /**
     * @var string Stable identifier associating the panel with the captured runtime payload.
     */
    protected const string ID = RuntimeMessage::ID->value;
    /**
     * @var string Panel title used in the debugger navigation.
     */
    protected const string TITLE = RuntimeMessage::RUNTIME->value;

    /**
     * Opcode cache features, keyed by payload field.
     *
     * @var array<string, RuntimeMessage>
     */
    private const array OPCODE_CACHE = [
        'opcache' => RuntimeMessage::OPCACHE,
        'jit' => RuntimeMessage::JIT,
        'preload' => RuntimeMessage::PRELOAD,
    ];
    /**
     * Seconds in one day, the unit above which an uptime names its days.
     */
    private const int SECONDS_PER_DAY = 86400;

    /**
     * Builds the panel view from the decoded runtime capture.
     *
     * @param array<string, mixed> $data Decoded panel payload with a `data` key holding the tagged runtime capture.
     *
     * @return PanelView Identity readouts, reported problems, process, worker, opcode cache, and contributed sections.
     */
    public function present(array $data): PanelView
    {
        $snapshot = RuntimeSnapshot::fromArray($data, '$.runtime');

        $php = $snapshot->slice('php');

        $view = self::identity($snapshot, $php);

        foreach ($snapshot->slice('problems') as $problem) {
            if (is_array($problem)) {
                $view = $view->callout(
                    Tone::WARNING,
                    PanelView::strong(self::text($problem['source'] ?? null)),
                    ' ',
                    self::text($problem['message'] ?? null),
                );
            }
        }

        $view = $view->section(
            RuntimeMessage::MARK_CONTINUATION->value,
            RuntimeMessage::PROCESS->value,
            PanelView::create()->facts(...self::process($php, $snapshot->slice('server'))),
        );

        if ($snapshot->isWorker()) {
            $worker = self::worker($snapshot->slice('stats'));

            $view = $view->section(
                RuntimeMessage::MARK_PRIMARY->value,
                RuntimeMessage::WORKER->value,
                $worker === []
                    ? PanelView::create()->paragraph(RuntimeMessage::NO_WORKER_STATS->value)
                    : PanelView::create()->facts(...$worker),
            );
        }

        $view = $view->section(
            RuntimeMessage::MARK_PRIMARY->value,
            RuntimeMessage::OPCODE_CACHE->value,
            PanelView::create()->pills(...self::opcodeCache($php)),
        );

        foreach ($snapshot->slice('sections') as $title => $values) {
            if (!$snapshot->owns((string) $title)) {
                $view = self::values($view, (string) $title, $values);
            }
        }

        foreach ($snapshot->slice('tables') as $title => $table) {
            $view = self::table($view, (string) $title, $table);
        }

        return self::values($view, RuntimeMessage::ENVIRONMENT->value, $snapshot->slice('environment'));
    }

    /**
     * Formats a captured byte count.
     *
     * @param mixed $value Captured value.
     *
     * @return string Megabyte readout, or the placeholder when no count was captured.
     */
    private static function bytes(mixed $value): string
    {
        $bytes = Coerce::intOrNull($value);

        return $bytes === null
            ? RuntimeMessage::PLACEHOLDER->value
            : Format::bytesToMb($bytes);
    }

    /**
     * Builds the summary metrics and the readouts naming the runtime.
     *
     * @param RuntimeSnapshot $snapshot Hydrated runtime capture.
     * @param array<array-key, mixed> $php Captured PHP slice.
     *
     * @return PanelView View carrying the summary and the identity readouts.
     */
    private static function identity(RuntimeSnapshot $snapshot, array $php): PanelView
    {
        $worker = $snapshot->isWorker();

        $name = self::text($snapshot->name());

        $mode = $worker ? RuntimeMessage::MODE_WORKER->value : RuntimeMessage::MODE_CLASSIC->value;

        $view = PanelView::create()
            ->summary('', $name)
            ->summary('', $mode, false);

        $requests = $snapshot->requests();

        if ($requests !== null) {
            $view = $view->summary(RuntimeMessage::REQUESTS_SUFFIX->value, number_format($requests));
        }

        $version = Coerce::string($snapshot->data()['version'] ?? null);

        return $view->readouts(
            PanelView::readout(
                RuntimeMessage::RUNTIME->value,
                $name,
                PanelRenderer::readoutCaption(
                    $version === '' ? Coerce::string($php['sapi'] ?? null) : $version,
                    self::ownFacts($snapshot),
                ),
            ),
            PanelView::readout(
                RuntimeMessage::MODE->value,
                $mode,
                $worker ? RuntimeMessage::CAPTION_WORKER->value : RuntimeMessage::CAPTION_CLASSIC->value,
            ),
            PanelView::readout(
                RuntimeMessage::PHP->value,
                self::text($php['version'] ?? null),
                match ($php['zts'] ?? null) {
                    // no cell of the process strip is wide enough for the note.
                    true => PanelRenderer::readoutCaption(
                        RuntimeMessage::CAPTION_ZTS->value,
                        [
                            [
                                RuntimeMessage::PROCESS_ID->value,
                                RuntimeMessage::PROCESS_ID_SHARED->value,
                            ],
                        ],
                    ),
                    false => RuntimeMessage::CAPTION_NTS->value,
                    default => '',
                },
            ),
            PanelView::readout(
                RuntimeMessage::MEMORY_PEAK->value,
                self::bytes($php['memoryPeak'] ?? null),
                sprintf(RuntimeMessage::CAPTION_LIMIT->value, self::text($php['memoryLimit'] ?? null)),
            ),
        );
    }

    /**
     * Builds the state pills of the opcode cache features.
     *
     * @param array<array-key, mixed> $php Captured PHP slice.
     *
     * @return list<PillEntry> One pill per feature.
     */
    private static function opcodeCache(array $php): array
    {
        $pills = [];

        foreach (self::OPCODE_CACHE as $key => $label) {
            $state = match ($php[$key] ?? null) {
                true => RuntimeMessage::STATE_ON,
                false => RuntimeMessage::STATE_OFF,
                default => RuntimeMessage::STATE_UNKNOWN,
            };

            $pills[] = PanelView::pill($label->value, $state->value, $state === RuntimeMessage::STATE_ON);
        }

        return $pills;
    }

    /**
     * Lists the values of the sections that describe the runtime itself.
     *
     * @param RuntimeSnapshot $snapshot Hydrated runtime capture.
     *
     * @return list<array{string, string}> Label and value pairs in contribution order.
     */
    private static function ownFacts(RuntimeSnapshot $snapshot): array
    {
        $facts = [];

        foreach ($snapshot->slice('sections') as $title => $values) {
            if (is_array($values) && $snapshot->owns((string) $title)) {
                foreach ($values as $label => $value) {
                    $facts[] = [
                        (string) $label,
                        self::text($value),
                    ];
                }
            }
        }

        return $facts;
    }

    /**
     * Builds the facts describing the process and the request it received.
     *
     * @param array<array-key, mixed> $php Captured PHP slice.
     * @param array<array-key, mixed> $server Captured server slice.
     *
     * @return list<FactEntry> Process facts.
     */
    private static function process(array $php, array $server): array
    {
        // RoadRunner names no server software.
        $software = Coerce::string($server['software'] ?? null);

        return [
            ...($software === '' ? [] : [PanelView::fact(RuntimeMessage::SERVER_SOFTWARE->value, $software)]),
            PanelView::fact(RuntimeMessage::SAPI->value, self::text($php['sapi'] ?? null)),
            PanelView::fact(RuntimeMessage::PROTOCOL->value, self::text($server['protocol'] ?? null)),
            PanelView::fact(RuntimeMessage::HTTPS->value, self::text($server['secure'] ?? null)),
            PanelView::fact(RuntimeMessage::PROCESS_ID->value, self::text($php['pid'] ?? null)),
            PanelView::fact(RuntimeMessage::MEMORY_USAGE->value, self::bytes($php['memoryUsage'] ?? null)),
        ];
    }

    /**
     * Appends one contributed table behind a collapsed disclosure; malformed captures are skipped.
     *
     * @param PanelView $view View to extend.
     * @param string $title Table title.
     * @param mixed $table Captured table.
     *
     * @return PanelView View with the additional section.
     */
    private static function table(PanelView $view, string $title, mixed $table): PanelView
    {
        $columns = Coerce::stringList(is_array($table) ? $table['columns'] ?? null : null);

        $rows = is_array($table) ? $table['rows'] ?? null : null;

        if ($columns === [] || is_array($rows) === false) {
            return $view;
        }

        $cells = [];

        foreach ($rows as $row) {
            $line = [];

            foreach ($columns as $index => $_column) {
                $line[] = self::text(is_array($row) ? $row[$index] ?? null : null);
            }

            $cells[] = $line;
        }

        return $view->section(
            PanelRenderer::MARK_COLLAPSED,
            $title,
            PanelView::create()->table($columns, $cells),
            count($cells),
        );
    }

    /**
     * Returns the display text of a captured value.
     *
     * @param mixed $value Captured value.
     *
     * @return string Text of the value, `yes` or `no` for a flag, or the placeholder when it is empty.
     */
    private static function text(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? RuntimeMessage::YES->value : RuntimeMessage::NO->value;
        }

        $text = Coerce::stringOrNull($value) ?? '';

        return $text === ''
            ? RuntimeMessage::PLACEHOLDER->value
            : $text;
    }

    /**
     * Formats an uptime as `HH:MM:SS`, preceded by the days once it reaches one.
     *
     * @param int $seconds Uptime in seconds.
     *
     * @return string Uptime readout.
     */
    private static function uptime(int $seconds): string
    {
        $days = intdiv($seconds, self::SECONDS_PER_DAY);

        // The format drops whole days, so the remainder needs no modulo.
        return ($days === 0 ? '' : "{$days}d ") . gmdate('H:i:s', $seconds);
    }

    /**
     * Appends one section of labeled values; an empty one is skipped.
     *
     * @param PanelView $view View to extend.
     * @param string $title Section title.
     * @param mixed $values Captured values keyed by label.
     *
     * @return PanelView View with the additional section.
     */
    private static function values(PanelView $view, string $title, mixed $values): PanelView
    {
        if (is_array($values) === false || $values === []) {
            return $view;
        }

        return $view->section(
            RuntimeMessage::MARK_PRIMARY->value,
            $title,
            PanelView::create()->overview(array_map(self::text(...), $values), true),
        );
    }

    /**
     * Builds the facts of the statistics a worker reported, leaving out the ones it did not report.
     *
     * @param array<array-key, mixed> $stats Captured worker statistics.
     *
     * @return list<FactEntry> Worker facts.
     */
    private static function worker(array $stats): array
    {
        $labels = [
            'requests' => RuntimeMessage::REQUESTS_HANDLED,
            'uptime' => RuntimeMessage::UPTIME,
            'memoryBaseline' => RuntimeMessage::MEMORY_BASELINE,
            'memoryPeak' => RuntimeMessage::MEMORY_WORKER_PEAK,
            'memoryLimit' => RuntimeMessage::MEMORY_LIMIT,
            'gcInterval' => RuntimeMessage::GC_INTERVAL,
            'persistentComponents' => RuntimeMessage::PERSISTENT_COMPONENTS,
            'resetters' => RuntimeMessage::RESETTERS,
        ];

        $facts = [];

        foreach ($labels as $key => $label) {
            $value = $stats[$key] ?? null;

            if ($value === null) {
                continue;
            }

            $facts[] = PanelView::fact(
                $label->value,
                match ($key) {
                    'requests' => number_format(Coerce::int($value)),
                    'uptime' => self::uptime(Coerce::int($value)),
                    'memoryBaseline', 'memoryPeak', 'memoryLimit' => self::bytes($value),
                    'gcInterval' => sprintf(RuntimeMessage::EVERY_REQUESTS->value, Coerce::int($value)),
                    'persistentComponents' => self::text(implode(', ', Coerce::stringList($value))),
                    default => self::text($value),
                },
            );
        }

        return $facts;
    }
}
