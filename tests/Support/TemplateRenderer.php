<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Support;

use LogicException;
use Throwable;

use function dirname;
use function extract;
use function is_file;
use function ob_end_clean;
use function ob_get_clean;
use function ob_get_level;
use function ob_start;

/**
 * Renders the shared templates under `resources/views` from an associative array, as an adapter view component does.
 */
final class TemplateRenderer
{
    /**
     * Template variables of the render in progress, read by the isolated scope before the template runs.
     *
     * @var array<string, mixed>
     */
    private static array $parameters = [];

    /**
     * Absolute template path of the render in progress, read by the isolated scope before the template runs.
     */
    private static string $path = '';

    /**
     * Renders a shared template with the given parameters exposed as variables in an isolated scope.
     *
     * Only the parameter keys are defined inside the template, so a key left out of the array stays undefined there.
     * Output buffers opened during rendering are discarded before a template exception propagates.
     *
     * Usage example:
     * ```php
     * $html = TemplateRenderer::render('snapshot', ['method' => 'GET', 'url' => 'https://example.test/']);
     * ```
     *
     * @param string $template Template path under `resources/views`, without the `.php` extension.
     * @param array<string, mixed> $parameters Template variables keyed by name.
     *
     * @throws LogicException if the template file does not exist.
     * @throws Throwable if the template fails while rendering.
     *
     * @return string Rendered template output.
     */
    public static function render(string $template, array $parameters = []): string
    {
        $path = dirname(__DIR__, 2) . "/resources/views/{$template}.php";

        if (is_file($path) === false) {
            throw new LogicException("Template '{$template}' does not exist under 'resources/views'.");
        }

        self::$parameters = $parameters;
        self::$path = $path;

        // The scope declares no variable of its own: the template sees only the extracted parameter keys.
        $scope = static function (): void {
            extract(self::$parameters);

            require self::$path;
        };

        $level = ob_get_level();

        ob_start();

        try {
            $scope();
        } catch (Throwable $exception) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            throw $exception;
        }

        return (string) ob_get_clean();
    }
}
