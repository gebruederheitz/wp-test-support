<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Internal;

use Composer\InstalledVersions;
use Gebruederheitz\WpTestSupport\Exception\SetupFailed;

/**
 * Finds the WordPress core directory: the configured one, or the core
 * package Composer installed (wherever its installer put it).
 *
 * @internal
 */
final class CoreLocator
{
    /** Composer packages that hold WordPress core, in the order tried. */
    public const array PACKAGES = [
        'johnpbloch/wordpress-core',
        'roots/wordpress-no-content',
    ];

    /**
     * @param ?string $configured Config::$wordPressDirectory or the environment variable
     * @param ?callable(string): ?string $installPath Composer's install path of a package; for tests
     */
    public static function locate(
        ?string $configured,
        ?callable $installPath = null,
    ): string {
        if ($configured !== null) {
            if (!self::isCore($configured)) {
                throw new SetupFailed(
                    sprintf(
                        '%s is not a WordPress core directory (no wp-settings.php).',
                        $configured,
                    ),
                );
            }

            return self::normalise($configured);
        }

        $installPath ??= self::composerInstallPath(...);

        foreach (self::PACKAGES as $package) {
            $path = $installPath($package);

            if ($path !== null && self::isCore($path)) {
                return self::normalise($path);
            }
        }

        throw new SetupFailed(
            sprintf(
                'WordPress core was not found. Install it as a dev dependency (composer require --dev %s), ' .
                    'or point Config::$wordPressDirectory or the environment variable WP_TEST_SUPPORT_WORDPRESS_DIR at it.',
                self::PACKAGES[0],
            ),
        );
    }

    /**
     * The version of the WordPress core in a directory, without loading it.
     */
    public static function version(string $coreDirectory): string
    {
        $file = $coreDirectory . 'wp-includes/version.php';
        $version = is_file($file)
            ? (static function (string $file): mixed {
                include $file;

                return $wp_version ?? null;
            })($file)
            : null;

        return is_string($version) ? $version : 'unknown';
    }

    private static function isCore(string $path): bool
    {
        return is_file($path . '/wp-settings.php');
    }

    private static function normalise(string $path): string
    {
        return rtrim((string) realpath($path), '/') . '/';
    }

    private static function composerInstallPath(string $package): ?string
    {
        if (!InstalledVersions::isInstalled($package)) {
            return null;
        }

        return InstalledVersions::getInstallPath($package);
    }
}
