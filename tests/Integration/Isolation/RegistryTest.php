<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Integration\Isolation;

use Gebruederheitz\WpTestSupport\TestCase;
use PHPUnit\Framework\Attributes\Depends;
use WP_Rewrite;

/**
 * Registrations a library's code makes are undone after each test, whether
 * they live in arrays, in objects changed in place, or in the database.
 */
final class RegistryTest extends TestCase
{
    public function testRegistersThings(): void
    {
        register_post_type('wpts_leak', ['public' => true]);
        register_taxonomy('wpts_leak_tax', 'post');
        add_theme_support('wpts-leak-feature');
        register_meta('post', 'wpts_leak_meta', ['type' => 'string']);
        register_sidebar(['id' => 'wpts-leak-sidebar']);
        register_nav_menus(['wpts_leak_menu' => 'Leak']);
        add_image_size('wpts_leak_size', 10, 10);
        add_role('wpts_leak_role', 'Leak', ['read' => true]);
        get_role('administrator')?->add_cap('wpts_leak_cap');
        add_rewrite_rule('^wpts-leak/?$', 'index.php?p=1', 'top');

        $this->assertTrue(post_type_exists('wpts_leak'));
        $this->assertNotNull(get_role('wpts_leak_role'));
    }

    #[Depends('testRegistersThings')]
    public function testFindsNoTraceOfThem(): void
    {
        $this->assertFalse(post_type_exists('wpts_leak'));
        $this->assertFalse(taxonomy_exists('wpts_leak_tax'));
        $this->assertFalse(current_theme_supports('wpts-leak-feature'));
        $this->assertFalse(
            registered_meta_key_exists('post', 'wpts_leak_meta'),
        );
        $this->assertNull(wp_get_sidebar('wpts-leak-sidebar'));
        $this->assertArrayNotHasKey(
            'wpts_leak_menu',
            get_registered_nav_menus(),
        );
        $this->assertFalse(has_image_size('wpts_leak_size'));
        $this->assertNull(get_role('wpts_leak_role'));
        $this->assertFalse(
            get_role('administrator')?->has_cap('wpts_leak_cap'),
        );
        $this->assertInstanceOf(WP_Rewrite::class, $GLOBALS['wp_rewrite']);
        $this->assertArrayNotHasKey(
            '^wpts-leak/?$',
            $GLOBALS['wp_rewrite']->extra_rules_top,
        );
    }
}
