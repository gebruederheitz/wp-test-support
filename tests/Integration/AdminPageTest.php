<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Integration;

use Gebruederheitz\WpTestSupport\TestCase;

/**
 * What the libraries' tests mostly do: register admin pages on admin_menu
 * and render them.
 */
final class AdminPageTest extends TestCase
{
    public function testRegistersAndRendersThePluginsAdminPage(): void
    {
        wp_set_current_user(1);

        do_action('admin_menu');

        $this->assertContains(
            'wpts-fixture',
            array_column($GLOBALS['submenu']['tools.php'] ?? [], 2),
        );

        $hook = get_plugin_page_hookname('wpts-fixture', 'tools.php');
        $this->assertNotFalse(has_action($hook));

        $GLOBALS['plugin_page'] = 'wpts-fixture';
        $_GET['page'] = 'wpts-fixture';
        ob_start();
        do_action($hook);
        $html = (string) ob_get_clean();

        $this->assertSame(
            '<div class="wrap"><h1>Fixture Page</h1></div>',
            $html,
        );
    }

    public function testDoesNotShowThePageToVisitors(): void
    {
        do_action('admin_menu');

        $this->assertNotContains(
            'wpts-fixture',
            array_column($GLOBALS['submenu']['tools.php'] ?? [], 2),
        );
    }
}
