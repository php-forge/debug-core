<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Provider;

use PHPForge\Debug\Tests\View\ShellViewTest;

use function sprintf;

/**
 * Data provider for {@see ShellViewTest} test cases.
 */
final class ShellViewProvider
{
    /**
     * @return iterable<string, array{array<string, bool|string|null>, string}> Variables of a page and the opening tag
     * of its only current chip.
     */
    public static function currentChips(): iterable
    {
        yield 'configuration' => [
            ['actionActive' => true, 'actionUrl' => '/debug/view?panel=config'],
            '<a class="yii-debug-brand-chip is-active yii-debug-brand-chip-config" href="/debug/view?panel=config" '
                . 'title="Open configuration" aria-current="page" aria-label="Open configuration">',
        ];
        yield 'history' => [
            ['mode' => 'index'],
            '<a class="yii-debug-brand-chip is-active yii-debug-brand-chip-yii" href="/debug" aria-current="page">',
        ];
        yield 'PHP configuration' => [
            ['phpInfoActive' => true, 'phpInfoUrl' => '/debug/php-info'],
            '<a class="yii-debug-brand-chip is-active yii-debug-brand-chip-php" href="/debug/php-info" '
                . 'title="Open the PHP configuration" aria-current="page" aria-label="PHP 8.3 configuration">',
        ];
        yield 'runtime' => [
            ['runtimeActive' => true, 'runtimeName' => 'Acme', 'runtimeUrl' => '/debug/view?panel=runtime'],
            '<a class="yii-debug-brand-chip is-active yii-debug-brand-chip-runtime" href="/debug/view?panel=runtime" '
                . 'title="Open the Runtime panel" aria-current="page" aria-label="Runtime: Acme">',
        ];
    }
    /**
     * @return iterable<string, array{array{useShell: bool, debugBaseUrl?: string|null}, string}>
     */
    public static function markup(): iterable
    {
        $path = ' data-yii-debug-base-url="/_profiler"';
        $query = ' data-yii-debug-base-url="/index.php?r=tools%2Finspector&amp;x=&quot;&lt;a&gt;&quot;"';

        yield 'bare mode with base URL' => [
            [
                'useShell' => false,
                'debugBaseUrl' => '/_profiler',
            ],
            self::bare($path),
        ];
        yield 'bare mode with encoded query route' => [
            [
                'useShell' => false,
                'debugBaseUrl' => '/index.php?r=tools%2Finspector&x="<a>"',
            ],
            self::bare($query),
        ];
        yield 'bare mode with empty string' => [
            [
                'useShell' => false,
                'debugBaseUrl' => '',
            ],
            self::bare(),
        ];
        yield 'bare mode with null' => [
            [
                'useShell' => false,
                'debugBaseUrl' => null,
            ],
            self::bare(),
        ];
        yield 'bare mode with omitted variable' => [
            ['useShell' => false],
            self::bare(),
        ];
        yield 'shell mode with base URL' => [
            [
                'useShell' => true,
                'debugBaseUrl' => '/_profiler',
            ],
            self::shell($path),
        ];
        yield 'shell mode with encoded query route' => [
            [
                'useShell' => true,
                'debugBaseUrl' => '/index.php?r=tools%2Finspector&x="<a>"',
            ],
            self::shell($query),
        ];
        yield 'shell mode with empty string' => [
            [
                'useShell' => true,
                'debugBaseUrl' => '',
            ],
            self::shell(),
        ];
        yield 'shell mode with null' => [
            [
                'useShell' => true,
                'debugBaseUrl' => null,
            ],
            self::shell(),
        ];
        yield 'shell mode with omitted variable' => [
            ['useShell' => true],
            self::shell(),
        ];
    }

    /**
     * @return iterable<string, array{array<string, bool|string|null>, string}> PHP variables and the chip they render.
     */
    public static function phpChips(): iterable
    {
        $content = '<span class="yii-debug-brand-icon"></span><span class="yii-debug-brand-value">8.3</span>';
        $link = '<a class="yii-debug-brand-chip%s yii-debug-brand-chip-php" href="/debug/php-info" '
            . 'title="Open the PHP configuration"%s aria-label="PHP 8.3 configuration">' . $content . '</a>';

        yield 'disabled page' => [
            ['phpInfoUrl' => null],
            '<span class="yii-debug-brand-chip yii-debug-brand-chip-php">' . $content . '</span>',
        ];
        yield 'link to the open page' => [
            [
                'phpInfoActive' => true,
                'phpInfoUrl' => '/debug/php-info',
            ],
            sprintf($link, ' is-active', ' aria-current="page"'),
        ];
        yield 'link to the page' => [
            [
                'phpInfoActive' => false,
                'phpInfoUrl' => '/debug/php-info',
            ],
            sprintf($link, '', ''),
        ];
        yield 'omitted variables' => [
            [],
            '<span class="yii-debug-brand-chip yii-debug-brand-chip-php">' . $content . '</span>',
        ];
    }

    /**
     * @return iterable<string, array{array<string, bool|string|null>, string}> Runtime variables and the chip they render.
     */
    public static function runtimeChips(): iterable
    {
        $chip = '<span class="yii-debug-brand-chip yii-debug-brand-chip-runtime">'
            . '<span class="yii-debug-brand-icon" aria-hidden="true">';

        $link = '<a class="yii-debug-brand-chip%s yii-debug-brand-chip-runtime" href="/debug/view?tag=1&amp;panel=runtime" '
            . 'title="Open the Runtime panel"%s aria-label="Runtime: %s"><span class="yii-debug-brand-icon" '
            . 'aria-hidden="true"></span><span class="yii-debug-brand-label">Acme</span>%s</a>';

        yield 'link to the open panel' => [
            [
                'runtimeActive' => true,
                'runtimeName' => 'Acme',
                'runtimeUrl' => '/debug/view?tag=1&panel=runtime',
            ],
            sprintf($link, ' is-active', ' aria-current="page"', 'Acme', ''),
        ];
        yield 'link to the panel' => [
            [
                'runtimeActive' => false,
                'runtimeName' => 'Acme',
                'runtimeUrl' => '/debug/view?tag=1&panel=runtime',
                'runtimeVersion' => '1.2',
            ],
            sprintf($link, '', '', 'Acme 1.2', '<span class="yii-debug-brand-value">1.2</span>'),
        ];
        yield 'logo and version' => [
            [
                'runtimeIcon' => '<svg></svg>',
                'runtimeLogo' => 'data:image/svg+xml;base64,PHN2Zy8+',
                'runtimeName' => 'Acme',
                'runtimeVersion' => '1.2',
            ],
            $chip . '<img src="data:image/svg+xml;base64,PHN2Zy8+"></span>'
                . '<span class="yii-debug-brand-label">Acme</span><span class="yii-debug-brand-value">1.2</span></span>',
        ];
        yield 'markup in every label' => [
            ['runtimeLogo' => '"><script>', 'runtimeName' => '<b>Acme</b>', 'runtimeVersion' => '<i>1</i>'],
            $chip . '<img src="&quot;&gt;&lt;script&gt;"></span>'
                . '<span class="yii-debug-brand-label">&lt;b&gt;Acme&lt;/b&gt;</span>'
                . '<span class="yii-debug-brand-value">&lt;i&gt;1&lt;/i&gt;</span></span>',
        ];
        yield 'name alone' => [
            ['runtimeName' => 'Acme'],
            $chip . '</span><span class="yii-debug-brand-label">Acme</span></span>',
        ];
        yield 'no logo and no version' => [
            [
                'runtimeIcon' => '<svg></svg>',
                'runtimeLogo' => null,
                'runtimeName' => 'PHP-FPM',
                'runtimeVersion' => '',
            ],
            $chip . '<svg></svg></span><span class="yii-debug-brand-label">PHP-FPM</span></span>',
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
