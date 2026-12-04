<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\View;

use PHPForge\Debug\Tests\Provider\ShellViewProvider;
use PHPForge\Debug\Tests\Support\TemplateRenderer;
use PHPUnit\Framework\Attributes\{DataProviderExternal, Group};
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the shared `_shell.php` debugger view covering both render modes, the focusable skip-link target, and
 * the declared debugger base URL attribute.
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
}
