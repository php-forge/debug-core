<?php

declare(strict_types=1);

namespace PHPForge\Debug\View\Sidebar;

use InvalidArgumentException;
use PHPForge\Debug\Exception\Message;

use function trim;

/**
 * Top-level typed view-model for the debugger sidebar partial.
 */
final readonly class SidebarView
{
    /**
     * Creates the debugger sidebar view.
     */
    public function __construct(
        /**
         * Snapshot card view-model; `null` when the manifest is empty so the card section is skipped entirely.
         */
        public SidebarSnapshot|null $snapshot,
        /**
         * Panel navigation entries in display order (History first, then the panels the host lists).
         *
         * @var list<SidebarNavItem>
         */
        public array $navItems,
        /**
         * Additional labeled navigation groups rendered after {@see $navItems}.
         *
         * @var array<string, list<SidebarNavItem>>
         */
        public array $navGroups = [],
    ) {
        foreach ($navGroups as $label => $_items) {
            if (trim($label) === '') {
                throw new InvalidArgumentException(
                    Message::SIDEBAR_GROUP_LABEL_EMPTY->getMessage(),
                );
            }
        }
    }
}
