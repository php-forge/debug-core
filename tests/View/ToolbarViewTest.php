<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\View;

use PHPForge\Debug\Tests\Provider\ToolbarViewProvider;
use PHPForge\Debug\Tests\Support\TemplateRenderer;
use PHPUnit\Framework\Attributes\{DataProviderExternal, Group};
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the shared `toolbar.php` view covering the toolbar element attributes.
 *
 * {@see ToolbarViewProvider} for test case data providers.
 */
#[Group('view')]
final class ToolbarViewTest extends TestCase
{
    /**
     * @var array<string, int|list<string>|string> Template variables shared by every dataset; `skipUrls` is empty, so
     * no skip attribute renders.
     */
    private const array PARAMETERS = [
        'dataUrl' => '/debug/toolbar/5f2b',
        'height' => 50,
        'position' => 'bottom',
        'skipUrls' => [],
    ];

    /**
     * @param array{dataUrl?: string, height?: int, position?: string, skipUrls?: list<string>} $parameters Template
     * variables of the dataset.
     */
    #[DataProviderExternal(ToolbarViewProvider::class, 'markup')]
    public function testRenderToolbarElementAttributes(array $parameters, string $expected): void
    {
        self::assertSame(
            $expected,
            TemplateRenderer::render('toolbar', [...self::PARAMETERS, ...$parameters]),
            'Toolbar element attributes must render exactly.',
        );
    }
}
