<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Sqlite;

use Composer\InstalledVersions;
use Gebruederheitz\WpTestSupport\Exception\SetupFailed;

/**
 * Finds the official SQLite integration for WordPress
 * (WordPress/sqlite-database-integration), which the project requires
 * through Composer as it requires WordPress core, and checks its version.
 */
final class SqliteIntegration
{
    /**
     * The Composer packages of the plugin, looked up in this order: from WP
     * Packages (repo.wp-packages.org) and from WPackagist.
     */
    public const array PACKAGES = [
        'wp-plugin/sqlite-database-integration',
        'wpackagist-plugin/sqlite-database-integration',
    ];

    /**
     * The oldest release that works: the first that takes the database file
     * from DB_PATH. Matches the conflict entries in composer.json.
     */
    public const string MINIMUM_VERSION = '3.1.0';

    /** The files of the plugin that the tests use. */
    public const array REQUIRED_FILES = [
        'db.copy',
        'load.php',
        'wp-includes/sqlite/db.php',
    ];

    /**
     * The plugin directory: the configured one, or the one Composer
     * installed the plugin into (wherever its installer put it).
     *
     * @param ?string $configured Config::$sqliteDirectory or the environment variable
     * @param ?callable(string): ?string $installPath Composer's install path of a package; for tests
     */
    public static function locate(
        ?string $configured,
        ?callable $installPath = null,
    ): string {
        if ($configured !== null) {
            return self::checked($configured);
        }

        $installPath ??= self::composerInstallPath(...);

        foreach (self::PACKAGES as $package) {
            $path = $installPath($package);

            if ($path !== null) {
                return self::checked($path);
            }
        }

        throw new SetupFailed(
            sprintf(
                'The SQLite integration plugin was not found. Require it as a dev dependency, as WordPress core ' .
                    '(see Installation in the README of gebruederheitz/wp-test-support). In composer.json: ' .
                    'add {"type": "composer", "url": "https://repo.wp-packages.org", "only": ["wp-plugin/*"]} to "repositories", ' .
                    'set config.allow-plugins."composer/installers" to true, and set extra.installer-paths to ' .
                    '{"vendor/wp-plugins/{$name}/": ["%1$s"]}, so the plugin doesn\'t go into wp-content/ in your project. ' .
                    'Then run composer require --dev %1$s. ' .
                    'Or point Config::$sqliteDirectory or the environment variable WP_TEST_SUPPORT_SQLITE_DIR at a copy of the plugin.',
                self::PACKAGES[0],
            ),
        );
    }

    /**
     * The plugin's version, from the header of load.php; null if there is
     * none.
     */
    public static function version(string $directory): ?string
    {
        $header = @file_get_contents($directory . '/load.php', length: 8192);

        if (
            !is_string($header) ||
            preg_match('/^[ \t\/*#@]*Version:\s*(\S+)/mi', $header, $match) !==
                1
        ) {
            return null;
        }

        return $match[1];
    }

    /**
     * Whether a directory holds the plugin: its drop-in template, its main
     * file and its database integration.
     */
    public static function isPluginDirectory(string $directory): bool
    {
        foreach (self::REQUIRED_FILES as $file) {
            if (!is_file($directory . '/' . $file)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Writes the db.php drop-in: the plugin's own db.copy template with its
     * placeholders filled in, as the plugin does when it is activated.
     */
    public static function writeDropIn(
        string $pluginDirectory,
        string $target,
    ): void {
        $template = @file_get_contents($pluginDirectory . '/db.copy');

        if ($template === false) {
            throw new SetupFailed(
                sprintf('Could not read %s/db.copy.', $pluginDirectory),
            );
        }

        $placeholders = [
            '{SQLITE_IMPLEMENTATION_FOLDER_PATH}' => $pluginDirectory,
            '{SQLITE_PLUGIN}' => basename($pluginDirectory) . '/load.php',
        ];

        foreach ($placeholders as $placeholder => $value) {
            if (!str_contains($template, $placeholder)) {
                throw new SetupFailed(
                    sprintf(
                        '%s/db.copy has no %s placeholder; this version of the SQLite integration is not supported.',
                        $pluginDirectory,
                        $placeholder,
                    ),
                );
            }

            // The placeholders sit inside single-quoted PHP strings.
            $template = str_replace(
                $placeholder,
                addcslashes($value, "'\\"),
                $template,
            );
        }

        $dropIn = preg_replace(
            '/^<\?php\b/',
            "<?php\n// Generated from db.copy by gebruederheitz/wp-test-support.",
            $template,
            1,
            $count,
        );

        if ($dropIn === null || $count !== 1) {
            throw new SetupFailed(
                sprintf(
                    '%s/db.copy does not start with <?php.',
                    $pluginDirectory,
                ),
            );
        }

        if (file_put_contents($target, $dropIn) === false) {
            throw new SetupFailed(sprintf('Could not write %s.', $target));
        }
    }

    private static function checked(string $directory): string
    {
        if (!self::isPluginDirectory($directory)) {
            throw new SetupFailed(
                sprintf(
                    '%s is not the SQLite integration plugin (it needs %s).',
                    $directory,
                    implode(', ', self::REQUIRED_FILES),
                ),
            );
        }

        $version = self::version($directory);

        if (
            $version === null ||
            version_compare($version, self::MINIMUM_VERSION, '<')
        ) {
            throw new SetupFailed(
                sprintf(
                    'The SQLite integration in %s is version %s; wp-test-support needs %s or later.',
                    $directory,
                    $version ?? 'unknown',
                    self::MINIMUM_VERSION,
                ),
            );
        }

        return rtrim((string) realpath($directory), '/');
    }

    private static function composerInstallPath(string $package): ?string
    {
        if (!InstalledVersions::isInstalled($package)) {
            return null;
        }

        return InstalledVersions::getInstallPath($package);
    }
}
