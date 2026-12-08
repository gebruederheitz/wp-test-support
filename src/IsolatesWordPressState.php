<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport;

use Gebruederheitz\WpTestSupport\Internal\StateSnapshot;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\BeforeClass;

/**
 * Boots WordPress before the first test of a class, and puts WordPress
 * state back after every test: hooks, the globals isolatedGlobals() lists,
 * and the database (each test runs in a transaction that is rolled back).
 *
 * TestCase uses it; use it directly in a base class of your own. The hook
 * methods run before setUp() and after tearDown().
 */
trait IsolatesWordPressState
{
    private ?StateSnapshot $wordPressState = null;

    #[BeforeClass(1000)]
    final public static function bootWordPress(): void
    {
        WordPress::boot();
    }

    #[Before(1000)]
    final public function snapshotWordPressState(): void
    {
        $this->wordPressState = StateSnapshot::take(
            static::isolatedGlobals(),
            static::isolatesDatabase(),
        );
    }

    #[After(-1000)]
    final public function restoreWordPressState(): void
    {
        $this->wordPressState?->restore();
        $this->wordPressState = null;
    }

    /**
     * Globals restored after each test, by value: a global reassigned or
     * unset in a test is put back, but changes to the inside of an object
     * a global holds are not undone (except for $wp_scripts and $wp_styles,
     * which are copied). Add to the list with
     * [...parent::isolatedGlobals(), 'my_global'].
     *
     * @return list<string>
     */
    protected static function isolatedGlobals(): array
    {
        return [
            // Hook bookkeeping (the hooks themselves are always restored)
            'wp_actions',
            'wp_filters',
            'wp_current_filter',
            // Current user, as wp_set_current_user() sets it
            'current_user',
            'user_login',
            'userdata',
            'user_level',
            'user_ID',
            'user_email',
            'user_url',
            'user_identity',
            // Admin menu and the admin page being rendered
            'menu',
            'submenu',
            '_wp_menu_nopriv',
            '_wp_submenu_nopriv',
            '_wp_real_parent_file',
            'admin_page_hooks',
            '_registered_pages',
            '_parent_pages',
            'plugin_page',
            'hook_suffix',
            'pagenow',
            'typenow',
            'taxnow',
            'title',
            'parent_file',
            'submenu_file',
            'current_screen',
            // Settings API and meta boxes
            'wp_registered_settings',
            'new_allowed_options',
            'wp_settings_sections',
            'wp_settings_fields',
            'wp_settings_errors',
            'wp_meta_boxes',
            // Registered and enqueued scripts and styles (copied, so
            // registering or enqueueing in a test is undone as well)
            'wp_scripts',
            'wp_styles',
            // Theme and templates
            'wp_theme_directories',
            'wp_stylesheet_path',
            'wp_template_path',
            // Shortcodes, query and the current post
            'shortcode_tags',
            'wp_query',
            'wp_the_query',
            'post',
            // Request
            '_GET',
            '_POST',
            '_REQUEST',
            '_COOKIE',
            '_SERVER',
        ];
    }

    /**
     * Whether each test runs in a database transaction that is rolled back
     * afterwards. Override to return false for tests that need to commit.
     */
    protected static function isolatesDatabase(): bool
    {
        return true;
    }
}
