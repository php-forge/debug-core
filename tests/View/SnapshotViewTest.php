<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\View;

use PHPForge\Debug\Tests\Provider\SnapshotViewProvider;
use PHPForge\Debug\Tests\Support\TemplateRenderer;
use PHPUnit\Framework\Attributes\{DataProviderExternal, Group};
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the shared `snapshot.php` panel view covering the JSON fallback, adapter panel content, and the
 * failure callouts.
 *
 * {@see SnapshotViewProvider} for test case data providers.
 */
#[Group('view')]
final class SnapshotViewTest extends TestCase
{
    /**
     * @var array<string, string|null> Template variables shared by every dataset; `panelContent` is `null`, so the
     * JSON fallback renders.
     */
    private const array PARAMETERS = [
        'failure' => null,
        'method' => 'GET',
        'panelContent' => null,
        'panelLabel' => 'router',
        'payload' => '{"routes": []}',
        'renderError' => null,
        'url' => 'https://example.test/',
    ];

    /**
     * @param array{
     *   failure?: array{exception: string, stage: string},
     *   method?: string,
     *   panelContent?: string,
     *   panelLabel?: string,
     *   payload?: string,
     *   renderError?: string,
     *   url?: string,
     * } $parameters Template variables of the dataset.
     */
    #[DataProviderExternal(SnapshotViewProvider::class, 'markup')]
    public function testRenderPanelBodyAndCallouts(array $parameters, string $expected): void
    {
        self::assertSame(
            $expected,
            TemplateRenderer::render('snapshot', [...self::PARAMETERS, ...$parameters]),
            'Heading, callouts and panel body must render exactly.',
        );
    }
}
