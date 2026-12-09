<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Internal;

use Gebruederheitz\WpTestSupport\Exception\SetupFailed;

/**
 * Creates the test site in a fresh database. Only ever runs in the install
 * subprocess (resources/install.php).
 *
 * @internal
 */
final class Installer
{
    /** Printed by the install subprocess on success, and nothing else. */
    public const string SUCCESS = 'wp-test-support: installed';

    public const string ADMIN_LOGIN = 'admin';
    public const string ADMIN_EMAIL = 'admin@example.test';

    public static function install(Site $site): void
    {
        define('WP_INSTALLING', true);
        Loader::load($site);

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        require_once ABSPATH . 'wp-admin/includes/plugin.php';

        wp_install(
            'Test Site',
            self::ADMIN_LOGIN,
            self::ADMIN_EMAIL,
            false,
            '',
            wp_generate_password(),
        );

        update_option('permalink_structure', '');

        if ($site->theme !== null) {
            self::activateTheme($site->theme);
        }

        foreach ($site->plugins as $plugin) {
            $activated = activate_plugin($plugin);

            if (is_wp_error($activated)) {
                throw new SetupFailed(
                    sprintf(
                        'Could not activate the plugin %s from %s: %s',
                        $plugin,
                        WP_PLUGIN_DIR,
                        $activated->get_error_message(),
                    ),
                );
            }
        }
    }

    private static function activateTheme(string $stylesheet): void
    {
        $theme = wp_get_theme($stylesheet);
        $directories = $GLOBALS['wp_theme_directories'] ?? [];

        if (!$theme->exists() || $theme->errors()) {
            throw new SetupFailed(
                sprintf(
                    'The theme %s is not in any theme directory (%s)%s',
                    $stylesheet,
                    implode(
                        ', ',
                        is_array($directories)
                            ? array_filter($directories, is_string(...))
                            : [],
                    ),
                    $theme->errors()
                        ? ': ' . $theme->errors()->get_error_message()
                        : '.',
                ),
            );
        }

        switch_theme($stylesheet);
    }
}
