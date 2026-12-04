<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Provider;

use PHPForge\Debug\Tests\View\ToolbarViewTest;

/**
 * Data provider for {@see ToolbarViewTest} test cases.
 */
final class ToolbarViewProvider
{
    /**
     * @return iterable<
     *   string,
     *   array{array{dataUrl?: string, height?: int, position?: string, skipUrls?: list<string>}, string}
     * >
     */
    public static function markup(): iterable
    {
        yield 'no skip URLs without skip attribute' => [
            [],
            <<<HTML
            <yii-debug-toolbar id="yii-debug-toolbar" data-url="/debug/toolbar/5f2b" data-position="bottom" data-height="50"></yii-debug-toolbar>

            HTML,
        ];
        yield 'one skip URL' => [
            ['skipUrls' => ['/assets/app.js']],
            <<<HTML
            <yii-debug-toolbar id="yii-debug-toolbar" data-url="/debug/toolbar/5f2b" data-skip-urls='[&quot;/assets/app.js&quot;]' data-position="bottom" data-height="50"></yii-debug-toolbar>

            HTML,
        ];
        yield 'several skip URLs with unescaped slashes' => [
            ['skipUrls' => ['/assets/app.js', '/api/items?page=2&sort=name', "/search?q='debug'"]],
            <<<HTML
            <yii-debug-toolbar id="yii-debug-toolbar" data-url="/debug/toolbar/5f2b" data-skip-urls='[&quot;/assets/app.js&quot;,&quot;/api/items?page=2&amp;sort=name&quot;,&quot;/search?q=&apos;debug&apos;&quot;]' data-position="bottom" data-height="50"></yii-debug-toolbar>

            HTML,
        ];
        yield 'data URL with query string' => [
            ['dataUrl' => '/index.php?r=debug/default/toolbar&tag=5f2b'],
            <<<HTML
            <yii-debug-toolbar id="yii-debug-toolbar" data-url="/index.php?r=debug/default/toolbar&amp;tag=5f2b" data-position="bottom" data-height="50"></yii-debug-toolbar>

            HTML,
        ];
        yield 'top position with custom height' => [
            ['height' => 35, 'position' => 'top'],
            <<<HTML
            <yii-debug-toolbar id="yii-debug-toolbar" data-url="/debug/toolbar/5f2b" data-position="top" data-height="35"></yii-debug-toolbar>

            HTML,
        ];
    }
}
