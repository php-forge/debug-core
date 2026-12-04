<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Provider;

use PHPForge\Debug\Tests\View\ShellViewTest;

/**
 * Data provider for {@see ShellViewTest} test cases.
 */
final class ShellViewProvider
{
    /**
     * @return iterable<string, array{array{useShell: bool, debugBaseUrl?: string|null}, string}>
     */
    public static function markup(): iterable
    {
        $path = ' data-yii-debug-base-url="/_profiler"';
        $query = ' data-yii-debug-base-url="/index.php?r=tools%2Finspector&amp;x=&quot;&lt;a&gt;&quot;"';

        yield 'bare mode with base URL' => [
            ['useShell' => false, 'debugBaseUrl' => '/_profiler'],
            self::bare($path),
        ];
        yield 'bare mode with encoded query route' => [
            ['useShell' => false, 'debugBaseUrl' => '/index.php?r=tools%2Finspector&x="<a>"'],
            self::bare($query),
        ];
        yield 'bare mode with empty string' => [
            ['useShell' => false, 'debugBaseUrl' => ''],
            self::bare(),
        ];
        yield 'bare mode with null' => [
            ['useShell' => false, 'debugBaseUrl' => null],
            self::bare(),
        ];
        yield 'bare mode with omitted variable' => [
            ['useShell' => false],
            self::bare(),
        ];
        yield 'shell mode with base URL' => [
            ['useShell' => true, 'debugBaseUrl' => '/_profiler'],
            self::shell($path),
        ];
        yield 'shell mode with encoded query route' => [
            ['useShell' => true, 'debugBaseUrl' => '/index.php?r=tools%2Finspector&x="<a>"'],
            self::shell($query),
        ];
        yield 'shell mode with empty string' => [
            ['useShell' => true, 'debugBaseUrl' => ''],
            self::shell(),
        ];
        yield 'shell mode with null' => [
            ['useShell' => true, 'debugBaseUrl' => null],
            self::shell(),
        ];
        yield 'shell mode with omitted variable' => [
            ['useShell' => true],
            self::shell(),
        ];
    }

    /**
     * Returns the bare mode markup: the focusable `main` element is the root and carries the given attribute.
     */
    private static function bare(string $rootAttribute = ''): string
    {
        return <<<HTML
        <main class="yii-debug-main-bare" id="yii-debug-main" tabindex="-1"{$rootAttribute}>
        <p>Panel content</p>
        </main>
        HTML;
    }

    /**
     * Returns the shell mode markup: the page `div` is the root and carries the given attribute.
     */
    private static function shell(string $rootAttribute = ''): string
    {
        return <<<HTML
        <div class="yii-debug-page default-panel"{$rootAttribute}>
        <a class="yii-debug-skip-link" href="#yii-debug-main">Skip to debug content</a><header class="yii-debug-brand-bar">
        <a class="yii-debug-brand-chip yii-debug-brand-chip-yii" href="/debug"><span class="yii-debug-brand-icon"></span><span class="yii-debug-brand-label">Yii</span><span class="yii-debug-brand-value">2.0</span></a><span class="yii-debug-brand-chip yii-debug-brand-chip-php"><span class="yii-debug-brand-icon"></span><span class="yii-debug-brand-value">8.3</span></span><span class="yii-debug-brand-chip yii-debug-brand-chip-config is-disabled" title="Open configuration" aria-disabled="true"><span class="yii-debug-brand-icon" aria-hidden="true"></span><span class="yii-debug-brand-label">Configuration</span></span><button class="yii-debug-brand-chip yii-debug-brand-chip-control yii-debug-brand-chip-copy" type="button" title="Copy debug link" aria-label="Copy debug link" data-yii-debug-copy-link="true"><span class="yii-debug-brand-label" aria-live="polite" data-yii-debug-copy-label="true">Copy link</span></button><button class="yii-debug-brand-chip yii-debug-brand-chip-theme" type="button" title="Switch to dark theme" aria-label="Switch to dark theme" aria-pressed="false" data-yii-debug-theme-toggle="true" data-current-theme="light"><span class="yii-debug-brand-icon" aria-hidden="true"></span></button>
        </header><div class="yii-debug-layout">
        <nav>Panels</nav><main class="yii-debug-main yii-debug-card" id="yii-debug-main" tabindex="-1">
        <p>Panel content</p>
        </main>
        </div>
        </div>
        HTML;
    }
}
