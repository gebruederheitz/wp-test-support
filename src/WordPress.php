<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport;

use Composer\Autoload\ClassLoader;
use Gebruederheitz\WpTestSupport\Exception\SetupFailed;
use Gebruederheitz\WpTestSupport\Exception\WordPressDied;
use Gebruederheitz\WpTestSupport\Internal\CoreLocator;
use Gebruederheitz\WpTestSupport\Internal\ErrorCollector;
use Gebruederheitz\WpTestSupport\Internal\Filesystem;
use Gebruederheitz\WpTestSupport\Internal\Installer;
use Gebruederheitz\WpTestSupport\Internal\Loader;
use Gebruederheitz\WpTestSupport\Internal\Site;
use Gebruederheitz\WpTestSupport\Sqlite\SqliteIntegration;
use ReflectionClass;
use Throwable;

/**
 * The tests' WordPress: configured once in tests/bootstrap.php, loaded on
 * first use (by TestCase, or by calling boot()), once per PHP process.
 */
final class WordPress
{
    private const string TEMP_PREFIX = 'wp-test-support-';

    /** The global holding the mail of the current test (reset after each test). */
    public const string SENT_MAIL_GLOBAL = 'wp_test_support_sent_mail';

    private static ?Config $config = null;
    private static bool $loaded = false;
    private static ?SetupFailed $failure = null;

    /**
     * Sets up how WordPress will be loaded; loads nothing yet.
     */
    public static function configure(Config $config): void
    {
        if (self::$loaded || self::$failure !== null) {
            throw new SetupFailed(
                'WordPress::configure() must be called before WordPress is loaded.',
            );
        }

        self::$config = $config;
    }

    /**
     * Installs WordPress into a fresh SQLite database and loads it, unless
     * that has happened already. Any failure is final for the process (half
     * loaded WordPress can't be loaded again): it is thrown as SetupFailed and
     * thrown again on every later call.
     *
     * @throws SetupFailed
     */
    public static function boot(): void
    {
        if (self::$loaded) {
            return;
        }

        if (self::$failure !== null) {
            throw self::$failure;
        }

        try {
            self::load(
                self::$config ??
                    throw new SetupFailed(
                        'WordPress is not configured: call ' .
                            self::class .
                            '::configure() in the tests\' bootstrap file.',
                    ),
            );
            self::$loaded = true;
        } catch (SetupFailed $e) {
            throw (self::$failure = $e);
        } catch (Throwable $e) {
            throw (self::$failure = new SetupFailed(
                sprintf(
                    'Loading WordPress failed: %s: %s',
                    $e::class,
                    $e->getMessage(),
                ),
                previous: $e,
            ));
        }
    }

    public static function isLoaded(): bool
    {
        return self::$loaded;
    }

    /**
     * The mail wp_mail() was asked to send in the current test, oldest first:
     * nothing is sent, and wp_mail() reports success.
     *
     * @return list<array{to: string|string[], subject: string, message: string, headers: string|string[], attachments: string|string[]}>
     */
    public static function sentMail(): array
    {
        $mail = $GLOBALS[self::SENT_MAIL_GLOBAL] ?? [];

        return is_array($mail) ? array_values($mail) : [];
    }

    private static function load(Config $config): void
    {
        $vendor = dirname(
            (string) (new ReflectionClass(ClassLoader::class))->getFileName(),
            2,
        );
        $core = CoreLocator::locate(
            $config->wordPressDirectory ??
                self::env('WP_TEST_SUPPORT_WORDPRESS_DIR'),
        );
        $sqlite = self::sqliteDirectory($config, $vendor);
        $version = CoreLocator::version($core);

        self::removeStaleTempDirectories();
        $temp =
            sys_get_temp_dir() .
            '/' .
            self::TEMP_PREFIX .
            bin2hex(random_bytes(8));
        // Removed at the very end of the process: a shutdown function
        // registered from a shutdown function runs after all the others,
        // WordPress's own shutdown work included.
        register_shutdown_function(static function () use ($temp): void {
            register_shutdown_function(
                static fn() => Filesystem::remove($temp),
            );
        });

        $content = $temp . '/content';
        $plugins = $config->pluginDirectory ?? $content . '/plugins';
        // An empty themes directory in WP_CONTENT_DIR, so WordPress looks
        // up each theme's root among all registered theme directories.
        @mkdir($content . '/themes', 0777, true);
        @mkdir($plugins, 0777, true);
        SqliteIntegration::writeDropIn($sqlite, $content . '/db.php');

        $site = new Site(
            coreDirectory: $core,
            contentDirectory: $content,
            databasePath: $temp . '/wordpress.sqlite',
            pluginDirectory: rtrim($plugins, '/'),
            themeDirectories: array_map(
                static fn(string $d): string => rtrim($d, '/'),
                $config->themeDirectories,
            ),
            theme: $config->theme,
            plugins: $config->plugins,
            admin: $config->admin,
            autoloader: $vendor . '/autoload.php',
            sqliteDirectory: $sqlite,
        );

        self::install($site, $version);

        ErrorCollector::run(
            sprintf('Loading WordPress %s', $version),
            static function () use ($site, $config): void {
                Loader::load($site, static function () use ($config): void {
                    WordPressDied::takeOverWpDie();

                    if ($config->beforeLoad !== null) {
                        ($config->beforeLoad)();
                    }
                });

                if ($config->afterLoad !== null) {
                    ($config->afterLoad)();
                }
            },
            $site->thirdPartyDirectories(),
        );
    }

    /**
     * Removes what runs that were killed (e.g. with Ctrl-C) left behind;
     * a day old at least, so a run in progress is never affected.
     */
    private static function removeStaleTempDirectories(): void
    {
        $dayAgo = time() - 86400;

        foreach (
            (array) glob(
                sys_get_temp_dir() . '/' . self::TEMP_PREFIX . '*',
                GLOB_ONLYDIR,
            )
            as $directory
        ) {
            if (
                is_string($directory) &&
                (int) @filemtime($directory) < $dayAgo
            ) {
                Filesystem::remove($directory);
            }
        }
    }

    private static function sqliteDirectory(
        Config $config,
        string $vendor,
    ): string {
        $configured =
            $config->sqliteDirectory ?? self::env('WP_TEST_SUPPORT_SQLITE_DIR');

        if ($configured !== null) {
            if (!SqliteIntegration::isPluginDirectory($configured)) {
                throw new SetupFailed(
                    sprintf(
                        '%s is not the SQLite integration plugin (it needs %s).',
                        $configured,
                        implode(' and ', SqliteIntegration::REQUIRED_FILES),
                    ),
                );
            }

            return rtrim((string) realpath($configured), '/');
        }

        $cache = $config->cacheDirectory ?? $vendor . '/.cache/wp-test-support';

        return (new SqliteIntegration($cache))->directory();
    }

    /**
     * Runs wp_install() in a subprocess: installing needs WordPress loaded in
     * installing mode, which the tests' WordPress must not be.
     */
    private static function install(Site $site, string $version): void
    {
        // Output goes to a file rather than pipes, which could fill up and
        // block the subprocess.
        $log = tmpfile();
        $process =
            $log === false
                ? false
                : proc_open(
                    [
                        PHP_BINARY,
                        dirname(__DIR__) . '/resources/install.php',
                        $site->toJson(),
                    ],
                    [1 => $log, 2 => $log],
                    $pipes,
                );

        if ($log === false || $process === false) {
            throw new SetupFailed(
                'Could not start the WordPress install subprocess.',
            );
        }

        $exitCode = proc_close($process);
        rewind($log);
        $output = (string) stream_get_contents($log);
        fclose($log);

        // A wp_die() during the install exits 0 with HTML, so success is the
        // installer's own message and nothing else.
        if ($exitCode !== 0 || trim($output) !== Installer::SUCCESS) {
            throw new SetupFailed(
                sprintf(
                    "Installing WordPress %s (%s) failed with exit code %d:\n%s",
                    $version,
                    $site->coreDirectory,
                    $exitCode,
                    trim($output),
                ),
            );
        }
    }

    private static function env(string $name): ?string
    {
        $value = getenv($name);

        return $value === false || $value === '' ? null : $value;
    }
}
