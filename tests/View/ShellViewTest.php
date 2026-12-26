<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\View;

use PHPForge\Debug\Tests\Provider\ShellViewProvider;
use PHPForge\Debug\Tests\Support\TemplateRenderer;
use PHPUnit\Framework\Attributes\{DataProviderExternal, Group};
use PHPUnit\Framework\TestCase;

use function substr_count;

/**
 * Unit tests for the shared `_shell.php` debugger view covering both render modes, the focusable skip-link target, the
 * declared debugger base URL attribute, and the PHP and runtime chips.
 *
 * {@see ShellViewProvider} for test case data providers.
 */
#[Group('view')]
final class ShellViewTest extends TestCase
{
    /**
     * @var array<string, string|null> Template variables shared by every dataset; datasets choose `useShell` and
     * `debugBaseUrl`.
     */
    private const array PARAMETERS = [
        'actionIcon' => '',
        'actionLabel' => 'Configuration',
        'actionTitle' => 'Open configuration',
        'actionUrl' => null,
        'content' => '<p>Panel content</p>',
        'debugTheme' => 'light',
        'historyUrl' => '/debug',
        'mode' => 'panel',
        'peakMemory' => null,
        'phpIcon' => '',
        'phpVersion' => '8.3',
        'sidebar' => '<nav>Panels</nav>',
        'themeIconMoon' => '',
        'themeIconSun' => '',
        'yiiIcon' => '',
        'yiiVersion' => '2.0',
    ];

    /**
     * @param array<string, bool|string|null> $parameters Variables of the open page.
     */
    #[DataProviderExternal(ShellViewProvider::class, 'currentChips')]
    public function testRenderOnlyTheChipOfTheOpenPageAsCurrent(array $parameters, string $expected): void
    {
        $html = TemplateRenderer::render('_shell', [...self::PARAMETERS, 'useShell' => true, ...$parameters]);

        self::assertStringContainsString(
            $expected,
            $html,
            'The chip must carry the shared mark.',
        );
        self::assertSame(
            1,
            substr_count($html, 'is-active'),
            'No other chip may be marked.',
        );
    }

    /**
     * @param array<string, bool|string|null> $parameters PHP variables of the dataset.
     */
    #[DataProviderExternal(ShellViewProvider::class, 'phpChips')]
    public function testRenderPhpChipAfterTheYiiChip(array $parameters, string $expected): void
    {
        self::assertStringContainsString(
            '<span class="yii-debug-brand-value">2.0</span></a>' . $expected
                . '<span class="yii-debug-brand-chip yii-debug-brand-chip-config is-disabled"',
            TemplateRenderer::render('_shell', [...self::PARAMETERS, 'useShell' => true, ...$parameters]),
            'The chip must link the page only when there is one.',
        );
    }

    /**
     * @param array{useShell: bool, debugBaseUrl?: string|null} $parameters Template variables of the dataset.
     */
    #[DataProviderExternal(ShellViewProvider::class, 'markup')]
    public function testRenderRootAttributeAndFocusableMain(array $parameters, string $expected): void
    {
        self::assertSame(
            $expected,
            TemplateRenderer::render('_shell', [...self::PARAMETERS, ...$parameters]),
            'Root attribute, skip link and focusable main must render exactly.',
        );
    }

    /**
     * @param array<string, bool|string|null> $parameters Runtime variables of the dataset.
     */
    #[DataProviderExternal(ShellViewProvider::class, 'runtimeChips')]
    public function testRenderRuntimeChipAfterThePhpChip(array $parameters, string $expected): void
    {
        self::assertStringContainsString(
            '<span class="yii-debug-brand-value">8.3</span></span>' . $expected
                . '<span class="yii-debug-brand-chip yii-debug-brand-chip-config is-disabled"',
            TemplateRenderer::render('_shell', [...self::PARAMETERS, 'useShell' => true, ...$parameters]),
            'The chip must follow the PHP version, with every value encoded.',
        );
    }
}
