<?php

declare(strict_types=1);

namespace PHPForge\Debug\Panel\Request;

use PHPForge\Debug\Helper\Vocabulary;
use PHPForge\Debug\Toolbar\ToolbarItem;

use function trim;

/**
 * Builds the shared Request toolbar metrics in route-then-status order.
 */
final class RequestToolbarItemFactory
{
    /**
     * Builds request toolbar items for the route and response status.
     *
     * @return list<ToolbarItem> Request toolbar metrics.
     */
    public static function create(string $route, int $statusCode, string $statusText = ''): array
    {
        $items = [];

        if ($route !== '') {
            $items[] = ToolbarItem::create($route)
                ->withStatus('default')
                ->withTitle("Resolved route: {$route}")
                ->withId('route');
        }

        $statusClass = Vocabulary::statusClass($statusCode);

        $label = $statusCode === 0 ? 'unknown' : trim("{$statusCode} {$statusText}");

        $items[] = ToolbarItem::create($statusCode === 0 ? '–' : (string) $statusCode)
            ->withStatus($statusClass === 'none' ? 'default' : "status-{$statusClass}")
            ->withTitle("Status code: {$label}")
            ->withId('status');

        return $items;
    }
}
