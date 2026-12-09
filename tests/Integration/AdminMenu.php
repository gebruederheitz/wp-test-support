<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Integration;

/**
 * Reads the admin menu WordPress builds on admin_menu; it has no API for
 * that, only the global $submenu.
 */
final class AdminMenu
{
    /**
     * The page slugs in the submenu of a top-level page.
     *
     * @return list<mixed>
     */
    public static function submenuSlugs(string $parent): array
    {
        $submenu = $GLOBALS['submenu'] ?? [];
        $items = is_array($submenu) ? $submenu[$parent] ?? [] : [];

        return is_array($items) ? array_column($items, 2) : [];
    }
}
