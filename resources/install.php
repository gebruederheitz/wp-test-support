<?php

/**
 * Installs WordPress into the test database. Runs as a subprocess of the
 * test run, because wp_install() needs WordPress loaded in installing mode,
 * which the tests' WordPress must not be.
 *
 * Usage: php install.php <site JSON>
 * Exits non-zero and prints the reason when anything goes wrong, including
 * any PHP error, warning, notice or deprecation (except deprecations
 * third-party code raises from its own code, see ErrorCollector).
 */

declare(strict_types=1);

use Gebruederheitz\WpTestSupport\Internal\ErrorCollector;
use Gebruederheitz\WpTestSupport\Internal\Installer;
use Gebruederheitz\WpTestSupport\Internal\Site;

(static function (array $argv): void {
    $site = isset($argv[1]) ? json_decode($argv[1], true) : null;

    if (!is_array($site) || !is_string($site['autoloader'] ?? null)) {
        fwrite(STDERR, "Usage: php install.php <site JSON>\n");
        exit(2);
    }

    require $site['autoloader'];

    try {
        $site = Site::fromJson($argv[1]);
        ErrorCollector::run(
            'Installing WordPress',
            static fn() => Installer::install($site),
            $site->thirdPartyPaths(),
        );
        echo Installer::SUCCESS . "\n";
    } catch (Throwable $e) {
        fwrite(STDERR, $e->getMessage() . "\n");
        exit(1);
    }
})($argv ?? []);
