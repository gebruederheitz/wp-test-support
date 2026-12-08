<?php

/**
 * Plugin Name: Fixture Plugin
 * Description: A plugin for wp-test-support's own tests.
 */

register_activation_hook(__FILE__, static function (): void {
    update_option('wpts_fixture_plugin_activated', 'yes');
});

add_action('admin_menu', static function (): void {
    add_submenu_page(
        'tools.php',
        'Fixture Page',
        'Fixture Page',
        'manage_options',
        'wpts-fixture',
        static function (): void {
            echo '<div class="wrap"><h1>' .
                esc_html(get_admin_page_title()) .
                '</h1></div>';
        },
    );
});
