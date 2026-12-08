<?php

declare(strict_types=1);

use Gebruederheitz\WpTestSupport\Config;
use Gebruederheitz\WpTestSupport\WordPress;

require __DIR__ . '/../vendor/autoload.php';

// Loaded by the integration tests only: the unit tests never boot WordPress.
WordPress::configure(
    new Config(
        themeDirectories: [__DIR__ . '/Fixtures/themes'],
        theme: 'fixture-theme',
        pluginDirectory: __DIR__ . '/Fixtures/plugins',
        plugins: ['fixture-plugin/fixture-plugin.php'],
        admin: true,
        beforeLoad: static function (): void {
            WordPress::addEarlyHook(
                'muplugins_loaded',
                static function (): void {
                    $GLOBALS['wpts_early_hook_ran'] =
                        did_action('plugins_loaded') === 0;
                },
            );
        },
        afterLoad: static function (): void {
            $GLOBALS['wpts_after_load_ran'] = did_action('init') === 1;
        },
    ),
);
