<?php

declare(strict_types=1);

namespace PHPForge\Debug\Helper;

use UIAwesome\Html\Svg\Svg;

use function dirname;
use function is_file;
use function preg_match;

/**
 * Renders SVG icons bundled with the debug extension via {@see Svg::tag()}.
 */
final class Icon
{
    /**
     * Shape an icon key must match: lowercase alphanumerics and hyphens, starting with an alphanumeric.
     */
    public const string KEY_PATTERN = '/\A[a-z0-9][a-z0-9-]*\z/';

    /**
     * @var array<string, string> In-memory cache of rendered SVG markup, indexed by the name of a bundled icon.
     */
    private static array $cache = [];

    /**
     * Returns the rendered SVG markup for the given icon name, or an empty string when the file does not exist.
     *
     * Only bundled icons are cached, so the cache stays bounded by the shipped set in a long-lived worker however many
     * invalid or missing names are requested.
     *
     * @param string $name Icon basename without the `.svg` extension (for example, `chevron-down`).
     *
     * @return string Sanitized SVG markup, or `''` when the name is invalid or the source file is missing.
     */
    public static function render(string $name): string
    {
        if (isset(self::$cache[$name])) {
            return self::$cache[$name];
        }

        if (preg_match(self::KEY_PATTERN, $name) !== 1) {
            return '';
        }

        $path = dirname(__DIR__, 2) . '/resources/assets/svg/' . $name . '.svg';

        if (!is_file($path)) {
            return '';
        }

        return self::$cache[$name] = Svg::tag()
            ->filePath($path)
            ->render();
    }
}
