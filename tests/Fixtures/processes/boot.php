<?php

/**
 * Boots WordPress in a process of its own with a broken configuration and
 * prints the SetupFailed message. Usage: php boot.php <scenario>
 */

declare(strict_types=1);

use Gebruederheitz\WpTestSupport\Config;
use Gebruederheitz\WpTestSupport\Exception\SetupFailed;
use Gebruederheitz\WpTestSupport\WordPress;

require __DIR__ . '/../../../vendor/autoload.php';

$scenario = $argv[1] ?? '';
$config = match ($scenario) {
    'not-configured' => null,
    'working' => new Config(),
    'unknown-theme' => new Config(theme: 'no-such-theme'),
    'unknown-plugin' => new Config(plugins: ['nope/nope.php']),
    'deprecation-while-loading' => new Config(
        beforeLoad: static function (): void {
            add_action('init', static function (): void {
                trigger_error('Something old', E_USER_DEPRECATED);
            });
        },
    ),
    'deprecated-api-while-loading' => new Config(
        beforeLoad: static function (): void {
            add_action('init', static function (): void {
                get_page_by_title('wpts');
            });
        },
    ),
    'exit-during-install' => new Config(
        pluginDirectory: __DIR__ . '/../plugins',
        plugins: ['exits-on-activation/exits-on-activation.php'],
    ),
    'exception-on-init' => new Config(
        beforeLoad: static function (): void {
            add_action('init', static function (): void {
                throw new LogicException('Fixture broke on init');
            });
        },
    ),
    'wp-die-on-init' => new Config(
        beforeLoad: static function (): void {
            add_action('init', static function (): void {
                wp_die('Died on init');
            });
        },
    ),
    'exception-after-load' => new Config(
        afterLoad: static function (): void {
            throw new LogicException('afterLoad broke');
        },
    ),
    'stand-ins' => (static function (): Config {
        require __DIR__ . '/stand-ins.php';

        return new Config();
    })(),
    'no-core' => new Config(wordPressDirectory: __DIR__),
    'no-sqlite' => new Config(sqliteDirectory: __DIR__),
    default => exit("Unknown scenario\n"),
};

if ($config !== null) {
    WordPress::configure($config);
}

foreach ([1, 2] as $attempt) {
    try {
        WordPress::boot();
        echo "booted\n";
    } catch (SetupFailed $e) {
        echo "attempt $attempt: " . $e->getMessage() . "\n";
    }
}
