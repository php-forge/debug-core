<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Provider;

use PHPForge\Debug\Tests\View\SnapshotViewTest;

/**
 * Data provider for {@see SnapshotViewTest} test cases.
 */
final class SnapshotViewProvider
{
    /**
     * @return iterable<
     *   string,
     *   array{
     *     array{
     *       failure?: array{exception: string, stage: string},
     *       method?: string,
     *       panelContent?: string,
     *       panelLabel?: string,
     *       payload?: string,
     *       renderError?: string,
     *       url?: string,
     *     },
     *     string,
     *   }
     * >
     */
    public static function markup(): iterable
    {
        yield 'JSON fallback with heading and focusable payload' => [
            [],
            <<<HTML
            <h1 class="yii-debug-sr-only">
            GET https://example.test/
            </h1><header class="yii-debug-panel-heading">
            <div class="yii-debug-panel-heading-copy">
            <small class="yii-debug-panel-heading-eyebrow">Selected panel</small><h2 id="yii-debug-panel-title">
            router
            </h2>
            </div><span class="yii-debug-panel-heading-kind">JSON snapshot</span>
            </header><pre class="yii-debug-panel-payload" tabindex="0">
            <code>{"routes": []}</code>
            </pre>
            HTML,
        ];
        yield 'adapter panel content without heading' => [
            ['panelContent' => '<p>Panel <b>markup</b></p>'],
            <<<HTML
            <h1 class="yii-debug-sr-only">
            GET https://example.test/
            </h1><p>Panel <b>markup</b></p>
            HTML,
        ];
        yield 'captured failure callout' => [
            ['failure' => ['exception' => 'RuntimeException: Capture failed', 'stage' => 'capture']],
            <<<HTML
            <h1 class="yii-debug-sr-only">
            GET https://example.test/
            </h1><header class="yii-debug-panel-heading">
            <div class="yii-debug-panel-heading-copy">
            <small class="yii-debug-panel-heading-eyebrow">Selected panel</small><h2 id="yii-debug-panel-title">
            router
            </h2>
            </div><span class="yii-debug-panel-heading-kind">JSON snapshot</span>
            </header><div class="yii-debug-callout yii-debug-callout-danger" role="alert">
            <div>
            <strong>Panel capture failed.</strong><br><span>RuntimeException: Capture failed</span>
            </div>
            </div><pre class="yii-debug-panel-payload" tabindex="0">
            <code>{"routes": []}</code>
            </pre>
            HTML,
        ];
        yield 'render error callout' => [
            ['renderError' => 'Panel view is missing.'],
            <<<HTML
            <h1 class="yii-debug-sr-only">
            GET https://example.test/
            </h1><header class="yii-debug-panel-heading">
            <div class="yii-debug-panel-heading-copy">
            <small class="yii-debug-panel-heading-eyebrow">Selected panel</small><h2 id="yii-debug-panel-title">
            router
            </h2>
            </div><span class="yii-debug-panel-heading-kind">JSON snapshot</span>
            </header><div class="yii-debug-callout yii-debug-callout-danger" role="alert">
            <div>
            <strong>Panel rendering failed.</strong><br><span>Panel view is missing.</span>
            </div>
            </div><pre class="yii-debug-panel-payload" tabindex="0">
            <code>{"routes": []}</code>
            </pre>
            HTML,
        ];
        yield 'failure callout before render error callout' => [
            [
                'failure' => ['exception' => 'RuntimeException: Shutdown failed', 'stage' => 'shutdown'],
                'renderError' => 'Panel view is missing.',
            ],
            <<<HTML
            <h1 class="yii-debug-sr-only">
            GET https://example.test/
            </h1><header class="yii-debug-panel-heading">
            <div class="yii-debug-panel-heading-copy">
            <small class="yii-debug-panel-heading-eyebrow">Selected panel</small><h2 id="yii-debug-panel-title">
            router
            </h2>
            </div><span class="yii-debug-panel-heading-kind">JSON snapshot</span>
            </header><div class="yii-debug-callout yii-debug-callout-danger" role="alert">
            <div>
            <strong>Panel shutdown failed.</strong><br><span>RuntimeException: Shutdown failed</span>
            </div>
            </div><div class="yii-debug-callout yii-debug-callout-danger" role="alert">
            <div>
            <strong>Panel rendering failed.</strong><br><span>Panel view is missing.</span>
            </div>
            </div><pre class="yii-debug-panel-payload" tabindex="0">
            <code>{"routes": []}</code>
            </pre>
            HTML,
        ];
        yield 'values requiring HTML encoding' => [
            [
                'failure' => ['exception' => 'Error: <b> & "c"', 'stage' => '<stage>'],
                'method' => '<GET>',
                'panelLabel' => 'Router & <Rules>',
                'payload' => '{"route": "/post/<id>?a=1&b=2"}',
                'renderError' => "Missing '<view>' & layout.",
                'url' => 'https://example.test/?a=1&b=<2>',
            ],
            <<<HTML
            <h1 class="yii-debug-sr-only">
            &lt;GET&gt; https://example.test/?a=1&amp;b=&lt;2&gt;
            </h1><header class="yii-debug-panel-heading">
            <div class="yii-debug-panel-heading-copy">
            <small class="yii-debug-panel-heading-eyebrow">Selected panel</small><h2 id="yii-debug-panel-title">
            Router &amp; &lt;Rules&gt;
            </h2>
            </div><span class="yii-debug-panel-heading-kind">JSON snapshot</span>
            </header><div class="yii-debug-callout yii-debug-callout-danger" role="alert">
            <div>
            <strong>Panel &lt;stage&gt; failed.</strong><br><span>Error: &lt;b&gt; &amp; "c"</span>
            </div>
            </div><div class="yii-debug-callout yii-debug-callout-danger" role="alert">
            <div>
            <strong>Panel rendering failed.</strong><br><span>Missing '&lt;view&gt;' &amp; layout.</span>
            </div>
            </div><pre class="yii-debug-panel-payload" tabindex="0">
            <code>{"route": "/post/&lt;id&gt;?a=1&amp;b=2"}</code>
            </pre>
            HTML,
        ];
    }
}
