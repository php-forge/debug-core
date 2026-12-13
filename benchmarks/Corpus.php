<?php

declare(strict_types=1);

namespace PHPForge\Debug\Benchmarks;

use JsonException;
use PHPForge\Debug\Capture\CapturePolicy;
use PHPForge\Debug\Comparison\SnapshotComparison;
use PHPForge\Debug\Data\FilterEngine;
use PHPForge\Debug\Helper\{Icon, Trace};
use PHPForge\Debug\Panel\Asset\AssetPanel;
use PHPForge\Debug\Panel\Config\{ConfigPanel, ConfigSnapshot};
use PHPForge\Debug\Panel\Db\{DbExplainRenderer, DbQueryRenderer, DbSnapshot, DbSummary, DbSummaryRenderer, NPlusOneDetector};
use PHPForge\Debug\Panel\Dump\{DumpCardRenderer, DumpSnapshot};
use PHPForge\Debug\Panel\Event\{EventCellRenderer, EventInspectorRenderer, EventSequence, EventSnapshot};
use PHPForge\Debug\Panel\Log\{LogCellRenderer, LogContext, LogRow, LogSnapshot};
use PHPForge\Debug\Panel\Mail\MailPanel;
use PHPForge\Debug\Panel\PanelRenderer;
use PHPForge\Debug\Panel\Profile\{ProfileCellRenderer, ProfilingSnapshot};
use PHPForge\Debug\Panel\Queue\QueuePanel;
use PHPForge\Debug\Panel\Request\{RequestDataNormalizer, RequestRenderer, RequestSnapshot, RequestToolbarItemFactory};
use PHPForge\Debug\Panel\Router\RouterPanel;
use PHPForge\Debug\Panel\Timeline\{TimelineGeometry, TimelineMemoryRenderer, TimelineRenderer};
use PHPForge\Debug\Panel\User\{UserPanel, UserSnapshot};
use PHPForge\Debug\PhpInfo\{PhpInfoDataNormalizer, PhpInfoRenderer};
use PHPForge\Debug\Storage\{
    DebugSnapshot,
    DebugValue,
    ExceptionSnapshot,
    HydrationException,
    Json,
    Manifest,
    RequestSummary,
    SnapshotStore,
    SnapshotWriteResult,
};
use PHPForge\Debug\Toolbar\{ToolbarData, ToolbarInjector, ToolbarItem, ToolbarPanel};
use PHPForge\Debug\View\History\{HistoryCellRenderer, HistoryRow, HistoryScale, HistorySummary};
use PHPForge\Debug\View\Sidebar\{SidebarNavItem, SidebarRenderer, SidebarView};
use RuntimeException;

use function array_slice;
use function in_array;
use function is_array;

require_once dirname(__DIR__) . '/vendor/autoload.php';

/**
 * One invocation per fresh fixture. Neither harness times preparation or output verification.
 */
final class Corpus
{
    public const array CASES = [
        'keys',
        'text',
        'customText',
        'longText',
        'body',
        'url',
        'context',
        'normalize',
        'deep',
        'binary',
        'freeze',
        'rejectJson',
        'rejectVersion',
        'exceptions',
        'summaries',
        'manifest',
        'load',
        'missing',
        'invalidTag',
        'corrupt',
        'write',
        'rotate',
        'rebuild',
        'capture',
        'captureText',
        'captureCustom',
        'captureCold',
        'search',
        'filter',
        'unfiltered',
        'summary',
        'history',
        'viewer',
        'compare',
        'request',
        'log',
        'volume',
        'volumeRender',
        'trees',
        'fallback',
        'event',
        'profiling',
        'db',
        'explain',
        'dump',
        'timeline',
        'asset',
        'config',
        'mail',
        'queue',
        'router',
        'user',
        'phpInfo',
        'snapshot',
        'shell',
        'toolbar',
    ];
    private const int FLAGS = JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION;
    private const int TIME = 1787529601;

    /**
     * @var list<string>
     */
    private array $binary = [];
    private DebugSnapshot $dense;
    private DebugSnapshot $empty;
    private RuntimeException $error;
    /**
     * @var array<string, RequestSummary>
     */
    private array $history = [];
    private string $long;
    /**
     * @var array<string, mixed>
     */
    private array $nested;
    private string $output;
    private CapturePolicy|null $policy = null;
    /**
     * @var array<array-key, mixed>
     */
    private array $request;
    private SnapshotStore $store;
    private string $text;
    /**
     * @var list<LogRow>
     */
    private array $trees = [];
    private string $url;

    public function __construct(private readonly string $case, private readonly string $directory)
    {
        $path = getenv('DEBUG_BENCH_FIXTURES');

        if ($path === false || $path === '') {
            throw new RuntimeException(
                'Set DEBUG_BENCH_FIXTURES to the seeded scratch debug directory.',
            );
        }

        $fixtures = new SnapshotStore($path, 0o700, 0o600);

        $this->empty = $fixtures->readSnapshot('quality-fixture-empty-v1') ?? throw new RuntimeException(
            'No empty fixture.',
        );

        $dense = $fixtures->readSnapshot('quality-fixture-dense-v1') ?? throw new RuntimeException(
            'No dense fixture.',
        );

        $panels = $dense->panels;

        $config = ConfigSnapshot::fromArray(
            $panels['config'] ?? throw new RuntimeException('Missing config.'),
            '$',
        )->data();

        $config['phpVersion'] = '8.3.0';
        $config['php'] = [
            'version' => '8.3.0',
            'xdebug' => false,
            'apcu' => false,
            'memcache' => false,
            'memcached' => false,
        ];

        $panels['config'] = ConfigSnapshot::capture($config)->jsonSerialize();

        $user = UserSnapshot::fromArray(
            $panels['user'] ?? throw new RuntimeException('Missing user.'),
            '$',
        )->data();

        if (is_array($user['identity'] ?? null)) {
            $user['identity']['created_at'] = '0';
        }

        $panels['user'] = UserSnapshot::capture($user)->jsonSerialize();

        $this->dense = new DebugSnapshot($dense->summary, $panels, []);

        $this->request = RequestSnapshot::fromArray(
            $panels['request'] ?? throw new RuntimeException('Missing request.'),
            '$',
        )->data();

        if ($case !== 'captureCold') {
            $this->policy = new CapturePolicy(sensitiveKeyPrefixes: ['fixture_blocked_']);

            if (in_array($case, ['customText', 'captureCustom'], true)) {
                $this->policy = $this->policy->withAdditionalSensitiveKeys(['route']);
            }
        }

        $this->text = str_repeat(
            'route=site/index; password=fixture; page=42; ',
            32,
        );
        $this->long = str_repeat(
            'diagnostic ',
            18000,
        )
        . 'token=fixture';

        if ($case === 'binary') {
            for ($i = 0; $i < 8; ++$i) {
                $this->binary[] = $this->long . $i . "\xff";
            }
        }

        $this->url = '/orders?' . http_build_query(
            [
                'filters' => array_fill(
                    0,
                    32,
                    [
                        'page' => 2,
                        'token' => 'fixture',
                    ],
                ),
            ],
        );
        $this->request['POST'] = array_fill(
            0,
            32,
            [
                'item' => 'book',
                'password' => 'fixture',
                'price' => 3.25,
            ],
        );

        $this->nested = [
            'values' => range(1, 64),
            'binary' => "\xff",
        ];

        for ($i = 0; $i < 18; ++$i) {
            $this->nested = [
                'child' => $this->nested,
                'visible' => range(1, 16),
            ];
        }

        $this->error = new RuntimeException(
            'password=fixture',
        );

        for ($i = 1; $i < 12; ++$i) {
            $this->error = new RuntimeException(
                "stage=$i; password=fixture",
                $i,
                $this->error,
            );
        }

        $this->output = '<h2>Core</h2><table>'
            . str_repeat(
                '<tr><td class="e">memory_limit</td><td class="v">128M</td><td class="v">256M</td></tr>',
                48,
            )
            . '</table>';

        if ($case === 'trees' || $case === 'fallback') {
            foreach ([print_r(range(1, 48), true), var_export(range(1, 48), true)] as $message) {
                $text = $message . ($case === 'fallback' ? "\ntrailing" : '');

                $this->trees[] = new LogRow(
                    1,
                    $text,
                    4,
                    'app',
                    1000,
                    1000,
                    0,
                    null,
                    null,
                    0,
                    [],
                );
            }
        }

        if ($case === 'volume' || $case === 'volumeRender') {
            foreach (['db', 'dump', 'event', 'log'] as $id) {
                $rows = $panels[$id]['entries'] ?? null;

                if (!is_array($rows) || $rows === []) {
                    throw new RuntimeException(
                        "Missing rows for $id.",
                    );
                }

                $panels[$id]['entries'] = array_merge(...array_fill(0, $case === 'volume' ? 12 : 4, $rows));
            }

            $this->dense = new DebugSnapshot($dense->summary, $panels, []);

            $this->put($dense->summary->tag, json_encode($this->dense, self::FLAGS));
        }

        $this->store = new SnapshotStore($directory, 0o700, 0o600);

        if (
            in_array(
                $case,
                [
                    'search',
                    'filter',
                    'unfiltered',
                    'summary',
                    'summaries',
                    'history',
                    'viewer',
                    'manifest',
                    'rotate',
                    'rebuild',
                    'write',
                    'capture',
                    'captureText',
                    'captureCustom',
                    'captureCold',
                ],
                true,
            )
        ) {
            $count = match ($case) {
                'write', 'rebuild' => 8,
                'rotate', 'capture', 'captureText', 'captureCustom', 'captureCold' => 100,
                default => 1000,
            };

            $this->history = self::summaries($count);
        }

        if (
            in_array(
                $case,
                [
                    'manifest',
                    'viewer',
                    'rotate',
                    'rebuild',
                    'write',
                    'capture',
                    'captureText',
                    'captureCustom',
                    'captureCold',
                ],
                true
            )
        ) {
            $this->put('index', $case === 'rebuild' ? '{' : json_encode(new Manifest($this->history), self::FLAGS));

            if ($case !== 'manifest' && $case !== 'viewer') {
                foreach ($this->history as $tag => $entry) {
                    $this->put($tag, json_encode(new DebugSnapshot($entry, $this->empty->panels, []), self::FLAGS));
                }
            }
        }

        if (in_array($case, ['load', 'viewer', 'corrupt', 'invalidTag', 'missing'], true)) {
            $this->put($dense->summary->tag, json_encode($this->dense, self::FLAGS));

            if ($this->store->readSnapshot($dense->summary->tag) === null) {
                throw new RuntimeException(
                    'Valid snapshot control failed.',
                );
            }

            $this->put('corrupt', '{');
        }

        if ($case === 'rejectJson') {
            Json::payload(['value' => 'valid']);
        }

        if ($case === 'rejectVersion') {
            DebugSnapshot::fromArray($this->dense->jsonSerialize());
        }
    }

    public function clean(): void
    {
        $this->store->clear();
        unlink($this->directory . '/index.lock');
    }

    public function run(): mixed
    {
        $panels = $this->dense->panels;

        $this->policy ??= new CapturePolicy(sensitiveKeyPrefixes: ['fixture_blocked_']);

        return match ($this->case) {
            'keys' => $this->policy->redact($this->request),
            'text', 'customText' => $this->policy->redactText($this->text),
            'longText' => $this->policy->redactText($this->long),
            'body' => $this->policy->redactBody($this->long, null),
            'url' => $this->policy->redactUrl($this->url),
            'context' => LogContext::normalize(['order' => $this->request, 'message' => $this->text], $this->policy),
            'normalize' => DebugValue::capture($this->request),
            'deep' => DebugValue::capture($this->nested),
            'binary' => DebugValue::capture($this->binary),
            'freeze' => Json::payload($panels),
            'rejectJson', 'rejectVersion', 'invalidTag', 'missing', 'corrupt' => $this->rejections(),
            'exceptions' => ExceptionSnapshot::fromThrowable($this->error),
            'summaries' => self::summaries(1000),
            'manifest' => $this->store->loadManifest(),
            'volume' => Json::payload($this->load()->panels),
            'volumeRender' => $this->volumeRender(),
            'load' => $this->load(),
            'write', 'rotate', 'rebuild' => $this->store->writeSnapshotResult($this->dense, 50),
            'capture', 'captureText', 'captureCustom', 'captureCold' => $this->capture(),
            'search', 'filter', 'unfiltered' => self::filter($this->history, $this->case),
            'summary' => HistorySummary::fromManifest($this->history),
            'history' => self::history($this->history),
            'viewer' => self::history($this->store->loadManifest())
                . self::logs($this->load()->panels['log'] ?? throw new RuntimeException('No logs.')),
            'compare' => SnapshotComparison::between($this->empty, $this->dense),
            'log' => self::logs($panels['log'] ?? throw new RuntimeException('Missing log.')),
            'trees', 'fallback' => $this->trees(),
            'event' => self::events($panels['event'] ?? throw new RuntimeException('Missing event.')),
            'explain' => DbExplainRenderer::render('SELECT id FROM orders', [['detail' => 'SCAN orders']])
                . DbExplainRenderer::renderError('SELECT id FROM orders', 'Not available'),
            'db' => self::database($panels['db'] ?? throw new RuntimeException('Missing db.')),
            'dump' => self::dumps($panels['dump'] ?? throw new RuntimeException('Missing dump.')),
            'profiling', 'timeline' => self::profiles(
                $panels['profiling'] ?? throw new RuntimeException('Missing profiling.'),
                $this->case === 'timeline',
            ),
            'request' => RequestRenderer::render(RequestDataNormalizer::fromPanelData(
                RequestSnapshot::fromArray(
                    $panels['request'] ?? throw new RuntimeException('Missing request.'),
                    '$',
                )->data(),
                $this->dense->summary,
            )),
            'phpInfo' => PhpInfoRenderer::render(
                PhpInfoDataNormalizer::fromOutput(
                    $this->output,
                    '8.3.0',
                    'cli',
                    'Linux',
                    '256M',
                ),
            ),
            'snapshot' => self::snapshot(),
            'shell' => self::shell(),
            'toolbar' => $this->toolbar(),
            default => $this->portable(),
        };
    }

    public function verify(mixed $result): void
    {
        if ($result instanceof SnapshotWriteResult) {
            $result = [
                $result,
                $this->store->loadManifest(),
                $this->load(),
            ];
        }

        if ($result instanceof ExceptionSnapshot) {
            // Stack frames differ by runner. Compare the entire chain of public messages and codes.
            $chain = [];

            do {
                $chain[] = [
                    $result->getClass(),
                    $result->getCode(),
                    $result->getMessage(),
                ];

                $result = $result->getPrevious();
            } while ($result !== null);

            $result = $chain;
        }

        $hash = hash('sha256', json_encode($result, self::FLAGS));

        $expected = require __DIR__ . '/outputs.php';

        if (!is_array($expected) || $hash !== ($expected[$this->case] ?? null)) {
            throw new RuntimeException(
                "Unexpected {$this->case} output: $hash",
            );
        }
    }

    private function capture(): SnapshotWriteResult
    {
        $panels = $this->dense->panels;

        $policy = $this->policy ?? throw new RuntimeException(
            'Missing policy.',
        );

        $request = $policy->redact($this->request);

        if ($this->case !== 'capture') {
            $request['requestBody'] = $policy->redactBody($this->text, null);
        }

        $panels['request'] = RequestSnapshot::capture($request)->jsonSerialize();
        $panels['db'] = DbSnapshot::capture(
            DbSnapshot::fromArray(
                $panels['db'] ?? throw new RuntimeException('Missing db.'),
                '$'
            )->entries(),
        )->jsonSerialize();
        $panels['log'] = LogSnapshot::fromArray(
            $panels['log'] ?? throw new RuntimeException('Missing log.'),
            '$',
        )->jsonSerialize();

        return $this->store->writeSnapshotResult(DebugSnapshot::fromArray([
            'version' => DebugSnapshot::VERSION,
            'summary' => $this->dense->summary->jsonSerialize(),
            'panels' => Json::payload($panels),
            'failures' => [],
        ]), 100);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function database(array $data): string
    {
        $rows = DbSnapshot::fromArray($data, '$')->entries();
        $trace = Trace::create()->render(...);
        $html = DbSummaryRenderer::render(new DbSummary($rows))
            . DbQueryRenderer::renderNPlusOneSummary(NPlusOneDetector::detect($rows));

        foreach ($rows as $row) {
            $html .= DbQueryRenderer::renderQueryCell(
                $row,
                $trace,
                true,
                static fn(int $id): string => "/explain/$id",
            )
                . DbQueryRenderer::renderTypeCell($row) . DbQueryRenderer::renderRowsCell($row)
                . DbQueryRenderer::renderTimeCell($row) . DbQueryRenderer::renderDurationCell($row);
        }

        return $html;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function dumps(array $data): string
    {
        $trace = Trace::create()->render(...);
        $html = '';

        foreach (DumpSnapshot::fromArray($data, '$')->entries() as $i => $row) {
            $html .= DumpCardRenderer::renderMessageCell($row, $trace, $i);
        }

        return $html;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function events(array $data): string
    {
        $rows = EventSnapshot::fromArray($data, '$')->entries();
        $sequence = new EventSequence($rows);
        $html = '';

        foreach ($rows as $row) {
            $html .= EventInspectorRenderer::renderEventCell($row, $sequence)
                . EventInspectorRenderer::renderTimeCell($row, $sequence)
                . EventInspectorRenderer::renderDetailRow($row, $sequence, 6)
                . EventCellRenderer::renderClassCell($row) . EventCellRenderer::renderSenderCell($row)
                . EventCellRenderer::renderStaticCell($row);
        }

        return $html;
    }

    /**
     * @param array<string, RequestSummary> $entries
     * @return list<RequestSummary>
     */
    private static function filter(array $entries, string $case): array
    {
        $engine = new FilterEngine();

        if ($case !== 'unfiltered') {
            $engine->addCondition('url', 'ORDER', true);
        }

        if ($case === 'filter') {
            $engine->addCondition('method', 'GET');
            $engine->addMinimumCondition('statusCode', 400);
        }

        return $engine->filter(array_values($entries));
    }

    /**
     * @param array<string, RequestSummary> $entries
     */
    private static function history(array $entries): string
    {
        $html = HistoryCellRenderer::renderSummary(HistorySummary::fromManifest($entries), [], '');

        $rows = array_map(
            HistoryRow::fromSummary(...),
            array_slice(self::filter($entries, 'filter'), 0, 25),
        );

        $scale = HistoryScale::fromModels($rows);

        foreach ($rows as $row) {
            $html .= HistoryCellRenderer::renderTagCell($row, '/debug')
                . HistoryCellRenderer::renderMethodCell($row) . HistoryCellRenderer::renderStatusCell($row)
                . HistoryCellRenderer::renderUrlCell($row) . HistoryCellRenderer::renderTimeCell($row)
                . HistoryCellRenderer::renderDurationCell($row, $scale->maxProcessingTime)
                . HistoryCellRenderer::renderMemoryCell($row, $scale->maxPeakMemory)
                . HistoryCellRenderer::renderAjaxCell($row)
                . HistoryCellRenderer::renderSqlCountCell($row, '/db', false, 50);
        }

        return $html;
    }

    private function load(): DebugSnapshot
    {
        return $this->store->readSnapshot($this->dense->summary->tag) ?? throw new RuntimeException(
            'Snapshot missing.',
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function logs(array $data): string
    {
        $trace = Trace::create()->render(...);
        $html = '';

        foreach (LogSnapshot::fromArray($data, '$')->entries() as $row) {
            $html .= LogCellRenderer::renderMessageCell($row, $trace) . LogCellRenderer::renderCategoryCell($row)
                . LogCellRenderer::renderLevelCell($row) . LogCellRenderer::renderTimeCell($row)
                . LogCellRenderer::renderTimeSincePreviousCell($row);
        }

        return $html;
    }

    private function portable(): string
    {
        $panel = match ($this->case) {
            'config' => new ConfigPanel(),
            'router' => new RouterPanel(),
            'user' => new UserPanel(),
            'queue' => new QueuePanel(),
            'mail' => new MailPanel(),
            'asset' => new AssetPanel(),
            default => throw new RuntimeException('Unknown panel.'),
        };

        return PanelRenderer::render(
            $panel->name(),
            $panel->present(
                $this->dense->panels[$this->case] ?? throw new RuntimeException('Missing panel.'),
            ),
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function profiles(array $data, bool $timeline): string
    {
        $snapshot = ProfilingSnapshot::fromArray($data, '$');
        $rows = $snapshot->entries();

        if ($timeline) {
            return TimelineRenderer::renderChart(
                TimelineGeometry::spans($rows, self::TIME * 1000, 485),
                TimelineGeometry::rulers(485),
                TimelineMemoryRenderer::render($snapshot->samples(), self::TIME, 0.485, 16777216),
                16777216,
            );
        }

        $html = '';

        foreach ($rows as $row) {
            $html .= ProfileCellRenderer::renderTimeCell($row) . ProfileCellRenderer::renderCategoryCell($row)
                . ProfileCellRenderer::renderDurationCell($row, 25) . ProfileCellRenderer::renderInfoCell($row);
        }

        return $html;
    }

    private function put(string $tag, string $contents): void
    {
        if (file_put_contents("$this->directory/$tag.json", $contents) !== strlen($contents)) {
            throw new RuntimeException(
                'Cannot seed store.',
            );
        }
    }

    /**
     * @return list<string>
     */
    private function rejections(): array
    {
        $results = [];

        for ($i = 0; $i < 32; ++$i) {
            try {
                if ($this->case === 'rejectJson') {
                    Json::payload(['value' => "\xff"]);
                } elseif ($this->case === 'rejectVersion') {
                    DebugSnapshot::fromArray(['version' => 3] + $this->dense->jsonSerialize());
                } else {
                    $tag = $this->case === 'invalidTag' ? '../invalid' : $this->case;

                    $read = $this->store->readSnapshotResult($tag);

                    $results[] = $read->error?->getMessage() ?? ($read->snapshot === null ? 'missing' : 'unexpected');
                }
            } catch (JsonException|HydrationException $error) {
                $results[] = $error::class . ':' . $error->getMessage();
            }
        }

        return $results;
    }

    private static function shell(): string
    {
        $actionUrl = $historyUrl = '/debug';
        $actionLabel = $actionTitle = 'History';

        $actionIcon = Icon::render('history');
        $yiiIcon = Icon::render('yii');
        $phpIcon = Icon::render('php');
        $themeIconMoon = Icon::render('moon');
        $themeIconSun = Icon::render('sun');

        $debugTheme = 'light';
        $mode = 'view';
        $phpVersion = '8.3.0';
        $yiiVersion = '2.0';
        $useShell = true;
        $peakMemory = '16 MB';
        $content = '<main>Capture</main>';
        $items = [];

        foreach (['History', 'Request', 'Logs', 'Events', 'Profiling', 'Database'] as $label) {
            $items[] = new SidebarNavItem($label, '', "/debug/$label", $label, $label === 'Request');
        }

        $sidebar = SidebarRenderer::render(new SidebarView(null, $items));

        ob_start();

        require dirname(__DIR__) . '/resources/views/_shell.php';

        return (string) ob_get_clean();
    }

    private static function snapshot(): string
    {
        $method = 'GET';
        $url = '/orders';
        $panelLabel = 'Orders';
        $panelContent = null;
        $failure = ['stage' => 'capture', 'exception' => 'Fixture error'];
        $renderError = 'Fixture rendering failed';
        $payload = '{"order":42}';

        ob_start();

        require dirname(__DIR__) . '/resources/views/snapshot.php';

        return (string) ob_get_clean();
    }

    /**
     * @return array<string, RequestSummary>
     */
    private static function summaries(int $count): array
    {
        $entries = [];

        for ($i = 0; $i < $count; ++$i) {
            $tag = "entry-$i";
            $entries[$tag] = RequestSummary::create($tag)
                ->withRequest(
                    $i % 3 === 0 ? '/cart' : "/orders/$i",
                    $i % 4 !== 0 ? 'GET' : 'POST',
                    '127.0.0.1',
                    self::TIME - $count + $i,
                )
                ->withResponse([200, 302, 404, 500][$i % 4])
                ->withDatabase($i % 30)
                ->withProfiling(($i % 90) / 1000, 1048576 + $i * 100);
        }

        return $entries;
    }

    private function toolbar(): string
    {
        $items = [];

        foreach (array_keys($this->dense->panels) as $id) {
            $metrics = $id === 'request'
                ? RequestToolbarItemFactory::create('/orders', 200, 'OK')
                : [ToolbarItem::create('80')->withLabel($id)->withTitle("Captured $id")];
            $items[] = ToolbarPanel::create($id, $id)->withIcon($id)->withUrl("/debug/$id")->withItems($metrics);
        }

        $data = ToolbarData::create('dense', 'Fixture')
            ->withNavigation('/debug', '/config', '/info')
            ->withPanels($items);

        $dataUrl = '/debug/data';
        $position = 'bottom';
        $height = 40;
        $skipUrls = ['/debug'];

        ob_start();

        require dirname(__DIR__) . '/resources/views/toolbar.php';

        return json_encode($data, self::FLAGS) . ToolbarInjector::inject('<body></body>', (string) ob_get_clean());
    }

    private function trees(): string
    {
        $trace = Trace::create()->render(...);

        $html = '';

        foreach ($this->trees as $row) {
            $html .= LogCellRenderer::renderMessageCell($row, $trace);
        }

        return $html;
    }

    private function volumeRender(): string
    {
        $panels = $this->load()->panels;

        return self::logs($panels['log'] ?? throw new RuntimeException('Missing log.'))
            . self::events($panels['event'] ?? throw new RuntimeException('Missing event.'))
            . self::database($panels['db'] ?? throw new RuntimeException('Missing db.'))
            . self::dumps($panels['dump'] ?? throw new RuntimeException('Missing dump.'));
    }
}
