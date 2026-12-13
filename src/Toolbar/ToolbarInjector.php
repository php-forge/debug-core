<?php

declare(strict_types=1);

namespace PHPForge\Debug\Toolbar;

use function strripos;
use function substr_replace;

/**
 * Places rendered toolbar markup inside an already-rendered HTML response.
 */
final class ToolbarInjector
{
    /**
     * Injects toolbar markup immediately before the last closing body tag.
     *
     * The tag is found by a case-insensitive string search, not by parsing the HTML, so the last literal `</body>` wins
     * even when it sits inside a comment, a script, or an attribute value. Adapters must only pass responses whose
     * final `</body>` is the real closing tag.
     *
     * @param string $html Response HTML.
     * @param string $toolbar Rendered toolbar markup.
     *
     * @return string HTML containing the toolbar, appended when no closing body tag exists.
     */
    public static function inject(string $html, string $toolbar): string
    {
        $offset = strripos($html, '</body>');

        return $offset === false
            ? "{$html}{$toolbar}"
            : substr_replace($html, $toolbar, $offset, 0);
    }
}
