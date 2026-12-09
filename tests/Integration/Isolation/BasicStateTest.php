<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Integration\Isolation;

use Gebruederheitz\WpTestSupport\TestCase;
use Gebruederheitz\WpTestSupport\Tests\Integration\AdminMenu;
use PHPUnit\Framework\Attributes\Depends;

/**
 * The first test changes WordPress state; the second one, which runs after
 * it, sees none of the changes.
 */
final class BasicStateTest extends TestCase
{
    private const string PAGE = 'wpts-isolation';

    public function testChangesWordPressState(): void
    {
        add_filter('wpts_isolation', '__return_true');
        do_action('wpts_isolation_action');
        add_shortcode('wpts_isolation', '__return_empty_string');

        wp_set_current_user(1);
        $this->assertTrue(current_user_can('manage_options'));
        add_submenu_page(
            'tools.php',
            'Isolation',
            'Isolation',
            'manage_options',
            self::PAGE,
            '__return_null',
        );

        update_option('wpts_isolation', 'changed');
        $postId = wp_insert_post([
            'post_title' => 'Isolation',
            'post_status' => 'publish',
        ]);
        $this->assertGreaterThan(0, $postId);

        $_GET['page'] = self::PAGE;
        register_theme_directory(__DIR__);
        $GLOBALS['wpts_new_global'] = 'leaked';

        $this->assertTrue(apply_filters('wpts_isolation', false));
        $this->assertSame(1, did_action('wpts_isolation_action'));
        $this->assertSame('changed', get_option('wpts_isolation'));
    }

    #[Depends('testChangesWordPressState')]
    public function testFindsNoTraceOfTheChanges(): void
    {
        $this->assertFalse(has_filter('wpts_isolation'));
        $this->assertSame(0, did_action('wpts_isolation_action'));
        $this->assertFalse(shortcode_exists('wpts_isolation'));

        $this->assertSame(0, get_current_user_id());
        $this->assertNotContains(
            self::PAGE,
            AdminMenu::submenuSlugs('tools.php'),
        );

        $this->assertFalse(get_option('wpts_isolation'));
        $this->assertSame(
            [],
            get_posts(['title' => 'Isolation', 'post_status' => 'any']),
        );

        $this->assertArrayNotHasKey('page', $_GET);
        $this->assertIsArray($GLOBALS['wp_theme_directories']);
        $this->assertNotContains(__DIR__, $GLOBALS['wp_theme_directories']);
        $this->assertArrayNotHasKey('wpts_new_global', $GLOBALS);
    }

    public function testKeepsWhatWasThereBefore(): void
    {
        $this->assertSame('yes', get_option('wpts_fixture_plugin_activated'));
        $this->assertSame('fixture-theme', get_stylesheet());
        $this->assertNotFalse(has_action('init', 'wp_widgets_init'));
    }
}
