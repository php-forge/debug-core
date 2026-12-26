<?php

declare(strict_types=1);

use UIAwesome\Html\Embedded\Img;
use UIAwesome\Html\Flow\{Div, Main};
use UIAwesome\Html\Form\Button;
use UIAwesome\Html\Palpable\A;
use UIAwesome\Html\Phrasing\Span;
use UIAwesome\Html\Root\Header;

/**
 * @var bool|null $actionActive Whether the page shows the target of the action chip, which marks it as current.
 * @var string|null $actionUrl Optional adapter-defined action URL.
 * @var string $actionIcon Trusted bundled SVG markup for the action chip.
 * @var string $actionLabel Adapter-defined action label.
 * @var string $actionTitle Adapter-defined action tooltip.
 * @var string $content Rendered adapter-owned page content.
 * @var string|null $debugBaseUrl Optional base URL every debugger URL starts with, rendered as
 * `data-yii-debug-base-url` on the root element so the frontend recognizes debugger links under a custom route prefix
 * or module ID; omitted, `null`, or `''` renders no attribute and keeps the frontend path heuristic.
 * @var string $debugTheme Resolved theme, either `light` or `dark`.
 * @var string $historyUrl Debug history URL.
 * @var string $mode Adapter-defined page mode; `index` names the debug history and marks the Yii chip as current.
 * @var string|null $peakMemory Formatted peak memory or `null` when unavailable.
 * @var string $phpIcon Trusted bundled PHP SVG markup.
 * @var bool|null $phpInfoActive Whether the page shows the PHP configuration, which marks the PHP chip as current.
 * @var string|null $phpInfoUrl PHP configuration page; omitted or `null` renders the PHP chip as plain text.
 * @var string $phpVersion PHP version label.
 * @var bool|null $runtimeActive Whether the page shows the Runtime panel, which marks the runtime chip as current.
 * @var string|null $runtimeIcon Trusted bundled SVG markup, shown when the runtime has no logo.
 * @var string|null $runtimeLogo `data:` URI of the runtime logo; its SVG is third-party markup and is never inlined.
 * @var string|null $runtimeName Name of the runtime; omitted, `null`, or `''` renders no runtime chip.
 * @var string|null $runtimeUrl Runtime panel of the capture the page describes, or `null` when it holds no such panel.
 * @var string|null $runtimeVersion Runtime version label, or `''` when unknown.
 * @var string $sidebar Rendered sidebar content.
 * @var string $themeIconMoon Trusted bundled moon SVG markup.
 * @var string $themeIconSun Trusted bundled sun SVG markup.
 * @var bool $useShell Whether to render the debugger shell.
 * @var string $yiiIcon Trusted bundled Yii SVG markup.
 * @var string $yiiVersion Yii version label.
 */
$debugBaseUrl = ($debugBaseUrl ?? '') === '' ? null : $debugBaseUrl;
$actionActive ??= false;
$phpInfoActive ??= false;
$phpInfoUrl ??= null;
$runtimeActive ??= false;
$runtimeName ??= '';
$runtimeUrl ??= null;
$runtimeVersion ??= '';

if ($useShell) {
    $chip = ['class' => 'yii-debug-brand-chip'];
    // every chip that opens a page: the same markup and the same mark while that page is open.
    $pageChip = static fn(string $url, bool $active, string|null $label = null, string|null $title = null): A
        => A::tag($chip)
            ->addAriaAttribute('current', $active ? 'page' : null)
            ->addAriaAttribute('label', $label)
            ->class($active ? 'is-active' : '')
            ->href($url)
            ->title($title);
    $themeIcon = $debugTheme === 'dark' ? $themeIconSun : $themeIconMoon;
    $themeAction = $debugTheme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme';

    $yiiChip = $pageChip($historyUrl, $mode === 'index')
        ->class('yii-debug-brand-chip-yii')
        ->html(
            Span::tag()->class('yii-debug-brand-icon')->html($yiiIcon),
            Span::tag()->class('yii-debug-brand-label')->content('Yii'),
            Span::tag()->class('yii-debug-brand-value')->content($yiiVersion),
        );
    $phpTag = $phpInfoUrl === null
        ? Span::tag($chip)
        : $pageChip($phpInfoUrl, $phpInfoActive, "PHP {$phpVersion} configuration", 'Open the PHP configuration');
    $phpChip = $phpTag
        ->class('yii-debug-brand-chip-php')
        ->html(
            Span::tag()->class('yii-debug-brand-icon')->html($phpIcon),
            Span::tag()->class('yii-debug-brand-value')->content($phpVersion),
        );
    $runtimeChip = '';

    if ($runtimeName !== '') {
        $runtimeMark = ($runtimeLogo ?? null) === null
            ? $runtimeIcon ?? ''
            : Img::tag()->src($runtimeLogo);
        $runtimeLabel = $runtimeVersion === ''
            ? ''
            : Span::tag()->class('yii-debug-brand-value')->content($runtimeVersion);
        $runtimeTitle = trim("Runtime: {$runtimeName} {$runtimeVersion}");
        $runtimeTag = $runtimeUrl === null
            ? Span::tag($chip)
            : $pageChip($runtimeUrl, $runtimeActive, $runtimeTitle, 'Open the Runtime panel');
        $runtimeChip = $runtimeTag
            ->class('yii-debug-brand-chip-runtime')
            ->html(
                Span::tag()
                    ->addAriaAttribute('hidden', 'true')
                    ->class('yii-debug-brand-icon')
                    ->html($runtimeMark),
                Span::tag()->class('yii-debug-brand-label')->content($runtimeName),
                $runtimeLabel,
            );
    }

    $memoryChip = $peakMemory === null
        ? ''
        : Span::tag($chip)
            ->class('yii-debug-brand-chip-mem')
            ->html(
                Span::tag()->class('yii-debug-brand-label')->content('Memory'),
                Span::tag()->class('yii-debug-brand-value')->content($peakMemory),
            );
    $actionIcon = Span::tag()
        ->addAriaAttribute('hidden', 'true')
        ->class('yii-debug-brand-icon')
        ->html($actionIcon);
    $actionLabel = Span::tag()->class('yii-debug-brand-label')->content($actionLabel);
    $actionChip = $actionUrl === null
        ? Span::tag($chip)
            ->addAriaAttribute('disabled', 'true')
            ->class('yii-debug-brand-chip-config is-disabled')
            ->html($actionIcon, $actionLabel)
            ->title($actionTitle)
        : $pageChip($actionUrl, $actionActive, $actionTitle, $actionTitle)
            ->class('yii-debug-brand-chip-config')
            ->html($actionIcon, $actionLabel);
    $themeChip = Button::tag($chip)
        ->addAriaAttribute('label', $themeAction)
        ->addAriaAttribute('pressed', $debugTheme === 'dark' ? 'true' : 'false')
        ->addDataAttribute('yii-debug-theme-toggle', true)
        ->class('yii-debug-brand-chip-theme')
        ->dataAttributes(
            [
                'current-theme' => $debugTheme,
                'icon-sun' => $themeIconSun,
                'icon-moon' => $themeIconMoon,
            ],
        )
        ->html(
            Span::tag()
                ->addAriaAttribute('hidden', 'true')
                ->class('yii-debug-brand-icon')
                ->html($themeIcon),
        )
        ->title($themeAction)
        ->type('button');
    $copyChip = Button::tag($chip)
        ->addAriaAttribute('label', 'Copy debug link')
        ->addDataAttribute('yii-debug-copy-link', true)
        ->class('yii-debug-brand-chip-control yii-debug-brand-chip-copy')
        ->html(
            Span::tag()
                ->addAriaAttribute('live', 'polite')
                ->addDataAttribute('yii-debug-copy-label', true)
                ->class('yii-debug-brand-label')
                ->content('Copy link'),
        )
        ->title('Copy debug link')
        ->type('button');
    $header = Header::tag()
        ->class('yii-debug-brand-bar')
        ->html($yiiChip, $phpChip, $runtimeChip, $memoryChip, $actionChip, $copyChip, $themeChip);
    $skipLink = A::tag()
        ->class('yii-debug-skip-link')
        ->content('Skip to debug content')
        ->href('#yii-debug-main');
    $shell = Div::tag()
        ->addDataAttribute('yii-debug-base-url', $debugBaseUrl)
        ->class('yii-debug-page default-' . $mode)
        ->html(
            $skipLink,
            $header,
            Div::tag()
                ->class('yii-debug-layout')
                ->html(
                    $sidebar,
                    Main::tag()
                        ->addAttribute('tabindex', '-1')
                        ->id('yii-debug-main')
                        ->class('yii-debug-main yii-debug-card')
                        ->html($content),
                ),
        );
} else {
    $shell = Main::tag()
        ->addAttribute('tabindex', '-1')
        ->addDataAttribute('yii-debug-base-url', $debugBaseUrl)
        ->id('yii-debug-main')
        ->class('yii-debug-main-bare')
        ->html($content);
}
?>
<?= $shell->render();
