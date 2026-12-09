<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Internal;

use Gebruederheitz\WpTestSupport\WordPress;
use JsonException;

/**
 * The resolved, serialisable description of the test site, shared by the
 * install subprocess and the in-process load.
 *
 * @internal
 */
final readonly class Site
{
    public const string HOST = 'example.test';
    public const string TABLE_PREFIX = 'wp_';

    /**
     * @param list<string> $themeDirectories
     * @param list<string> $plugins
     */
    public function __construct(
        public string $coreDirectory,
        public string $contentDirectory,
        public string $databasePath,
        public string $pluginDirectory,
        public array $themeDirectories,
        public ?string $theme,
        public array $plugins,
        public bool $admin,
        public string $autoloader,
        public string $sqliteDirectory,
    ) {}

    public function toJson(): string
    {
        return json_encode(
            get_object_vars($this),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
        );
    }

    /**
     * @throws JsonException
     */
    public static function fromJson(string $json): self
    {
        /** @var array{coreDirectory: string, contentDirectory: string, databasePath: string, pluginDirectory: string, themeDirectories: list<string>, theme: ?string, plugins: list<string>, admin: bool, autoloader: string, sqliteDirectory: string} $data */
        $data = json_decode($json, true, 4, JSON_THROW_ON_ERROR);

        return new self(...$data);
    }

    /**
     * Where third-party code lives: WordPress core, the SQLite integration,
     * its db.php drop-in (generated from the plugin's template) and the
     * Composer packages. Deprecations raised there from code there are not
     * ours to fix.
     *
     * @return list<string> directories, and the drop-in file
     */
    public function thirdPartyPaths(): array
    {
        return [
            $this->coreDirectory,
            $this->sqliteDirectory,
            $this->contentDirectory . '/db.php',
            dirname($this->autoloader),
        ];
    }

    /**
     * The directories registered as theme roots: core's bundled themes, so
     * the default theme exists and can serve as a parent, then the fixtures.
     *
     * @return list<string>
     */
    public function themeRoots(): array
    {
        $bundled = $this->coreDirectory . 'wp-content/themes';

        return [
            ...is_dir($bundled) ? [$bundled] : [],
            ...$this->themeDirectories,
        ];
    }

    /**
     * What wp-config.php would define.
     */
    public function defineConstants(): void
    {
        $constants = [
            'ABSPATH' => $this->coreDirectory,
            'WP_CONTENT_DIR' => $this->contentDirectory,
            'WP_PLUGIN_DIR' => $this->pluginDirectory,
            'DB_ENGINE' => 'sqlite',
            'DB_PATH' => $this->databasePath,
            'DB_NAME' => 'wordpress',
            'DB_USER' => '',
            'DB_PASSWORD' => '',
            'DB_HOST' => '',
            'DB_CHARSET' => 'utf8mb4',
            'DB_COLLATE' => '',
            'WP_HOME' => 'http://' . self::HOST,
            'WP_SITEURL' => 'http://' . self::HOST,
            'WP_DEBUG' => true,
            'WP_DEBUG_DISPLAY' => true,
            'WP_DEBUG_LOG' => false,
            // No requests leave the process: no cron spawning, update checks
            // or other HTTP calls to the outside.
            'DISABLE_WP_CRON' => true,
            'WP_HTTP_BLOCK_EXTERNAL' => true,
            'AUTOMATIC_UPDATER_DISABLED' => true,
            'WP_ENVIRONMENT_TYPE' => 'local',
        ];

        foreach ($constants as $name => $value) {
            if (!defined($name)) {
                define($name, $value);
            }
        }

        if ($this->admin && !defined('WP_ADMIN')) {
            define('WP_ADMIN', true);
        }

        $_SERVER['HTTP_HOST'] = self::HOST;
        $_SERVER['SERVER_NAME'] = self::HOST;
        $_SERVER['SERVER_PORT'] = '80';
        $_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = $this->admin ? '/wp-admin/' : '/';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    }

    /**
     * Hooks WordPress needs before its own code runs (the plugin API is
     * loaded by then): registering the theme roots before the theme loads,
     * and keeping mail and HTTP requests inside the process.
     */
    public function addEarlyHooks(): void
    {
        add_action(
            'muplugins_loaded',
            function (): void {
                foreach ($this->themeRoots() as $directory) {
                    register_theme_directory($directory);
                }
            },
            0,
            0,
        );
        // wp_install() mails the new admin; tests must not send mail either.
        // The mail is recorded (WordPress::sentMail()), and wp_mail() reports
        // success, as it would on a working site.
        add_filter('pre_wp_mail', [self::class, 'recordMail'], 0, 2);
        // wp_install() probes permalinks over HTTP, and the test site's host
        // isn't blocked by WP_HTTP_BLOCK_EXTERNAL.
        add_filter('pre_http_request', [self::class, 'blockHttpRequest'], 0, 3);
    }

    /**
     * Keeps mail in a global, so the per-test reset empties it.
     */
    public static function recordMail(mixed $return, mixed $mail): bool
    {
        $sent = $GLOBALS[WordPress::SENT_MAIL_GLOBAL] ?? [];
        $GLOBALS[WordPress::SENT_MAIL_GLOBAL] = [
            ...is_array($sent) ? $sent : [],
            $mail,
        ];

        return true;
    }

    /**
     * Fails every HTTP request WordPress makes.
     */
    public static function blockHttpRequest(
        mixed $response,
        mixed $args,
        string $url,
    ): \WP_Error {
        return new \WP_Error(
            'http_request_blocked',
            sprintf('HTTP requests are blocked in tests: %s', $url),
        );
    }
}
