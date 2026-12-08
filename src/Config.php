<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport;

use Closure;

/**
 * How the tests' WordPress is set up. Pass it to WordPress::configure() in
 * tests/bootstrap.php; every argument is optional.
 */
final readonly class Config
{
    /**
     * @param ?string $wordPressDirectory WordPress core. Default: the environment variable
     *     WP_TEST_SUPPORT_WORDPRESS_DIR, else where Composer installed johnpbloch/wordpress-core
     *     (or roots/wordpress-no-content).
     * @param list<string> $themeDirectories Directories holding fixture themes, registered with
     *     register_theme_directory(). Core's bundled themes are always available.
     * @param ?string $theme The theme (stylesheet directory name) to activate. Default: the
     *     default theme of the WordPress version under test.
     * @param ?string $pluginDirectory WP_PLUGIN_DIR, for fixture plugins. Default: an empty
     *     directory.
     * @param list<string> $plugins Plugins to activate, as paths relative to $pluginDirectory
     *     (e.g. "demo/demo.php"). Their activation hooks run during the install.
     * @param bool $admin Load WordPress as an admin request: WP_ADMIN is true and
     *     wp-admin/includes/admin.php is loaded.
     * @param ?Closure(): void $beforeLoad Runs after the constants are defined and before
     *     wp-settings.php; WordPress functions are not available yet. Use
     *     WordPress::addEarlyHook() here to hook into the load.
     * @param ?Closure(): void $afterLoad Runs once WordPress (and the admin includes) are loaded.
     * @param ?string $sqliteDirectory An extracted copy of the SQLite integration plugin to use
     *     instead of downloading the pinned release. Default: the environment variable
     *     WP_TEST_SUPPORT_SQLITE_DIR.
     * @param ?string $cacheDirectory Where the downloaded SQLite integration is kept. Default:
     *     the environment variable WP_TEST_SUPPORT_CACHE_DIR, else .cache/wp-test-support in
     *     Composer's vendor directory.
     */
    public function __construct(
        public ?string $wordPressDirectory = null,
        public array $themeDirectories = [],
        public ?string $theme = null,
        public ?string $pluginDirectory = null,
        public array $plugins = [],
        public bool $admin = false,
        public ?Closure $beforeLoad = null,
        public ?Closure $afterLoad = null,
        public ?string $sqliteDirectory = null,
        public ?string $cacheDirectory = null,
    ) {}
}
