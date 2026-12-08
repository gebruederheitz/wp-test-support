<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Sqlite;

use Closure;
use Gebruederheitz\WpTestSupport\Exception\SetupFailed;
use Gebruederheitz\WpTestSupport\Internal\Filesystem;
use ZipArchive;

/**
 * Provides the official SQLite integration for WordPress
 * (WordPress/sqlite-database-integration): a release pinned here, downloaded
 * once into a cache directory and verified against its SHA-256 checksum.
 */
final readonly class SqliteIntegration
{
    /** The pinned release. Bump VERSION and SHA256 together. */
    public const string VERSION = '3.2.0';

    /** SHA-256 of the release asset, as GitHub lists it for the release. */
    public const string SHA256 = '1946c4d571ac1d09d1a7216ac5e6b45fd8c056cdd9afbc52405d0107cc126310';

    private const string URL = 'https://github.com/WordPress/sqlite-database-integration/releases/download/v%s/plugin-sqlite-database-integration.zip';

    /** The directory at the archive's top level. */
    private const string ARCHIVE_ROOT = 'plugin-sqlite-database-integration';

    /** @var Closure(string): string */
    private Closure $download;

    /**
     * @param ?Closure(string): string $download Fetches a URL and returns the body; for tests.
     */
    public function __construct(
        private string $cacheDirectory,
        private string $version = self::VERSION,
        private string $sha256 = self::SHA256,
        ?Closure $download = null,
    ) {
        $this->download = $download ?? self::httpGet(...);
    }

    /** The files of the plugin that the tests use. */
    public const array REQUIRED_FILES = [
        'db.copy',
        'wp-includes/sqlite/db.php',
    ];

    /**
     * Whether a directory holds the plugin: its drop-in template and its
     * database integration.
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

    /**
     * The extracted plugin directory, downloaded first if it isn't cached.
     */
    public function directory(): string
    {
        $target =
            $this->cacheDirectory .
            '/sqlite-database-integration-' .
            $this->version;

        if (self::isPluginDirectory($target)) {
            return $target;
        }

        $url = sprintf(self::URL, $this->version);
        $archive = ($this->download)($url);
        $actual = hash('sha256', $archive);

        if (!hash_equals($this->sha256, $actual)) {
            throw new SetupFailed(
                sprintf(
                    "The SQLite integration %s downloaded from %s has the SHA-256 checksum %s, expected %s.\n" .
                        'Nothing was cached. %s',
                    $this->version,
                    $url,
                    $actual,
                    $this->sha256,
                    self::OFFLINE_HINT,
                ),
            );
        }

        $this->extract($archive, $target);

        return $target;
    }

    public const string OFFLINE_HINT =
        'PHP downloads without HTTPS_PROXY. To use a copy of the plugin that is already on disk ' .
        '(offline, or behind a proxy), point the environment variable ' .
        'WP_TEST_SUPPORT_SQLITE_DIR or Config::$sqliteDirectory at its directory.';

    /**
     * Extracts into a temporary directory and renames it into place, so a
     * run that's interrupted, or one running in parallel, never sees a half
     * extracted plugin.
     */
    private function extract(string $archive, string $target): void
    {
        if (
            !is_dir($this->cacheDirectory) &&
            !@mkdir($this->cacheDirectory, 0777, true) &&
            !is_dir($this->cacheDirectory)
        ) {
            throw new SetupFailed(
                sprintf(
                    'Could not create the cache directory %s.',
                    $this->cacheDirectory,
                ),
            );
        }

        $work = $this->cacheDirectory . '/.extract-' . bin2hex(random_bytes(6));
        $zipFile = $work . '.zip';

        try {
            file_put_contents($zipFile, $archive);
            $zip = new ZipArchive();

            if ($zip->open($zipFile) !== true || !$zip->extractTo($work)) {
                throw new SetupFailed(
                    sprintf(
                        'Could not extract the SQLite integration archive into %s.',
                        $work,
                    ),
                );
            }

            $zip->close();
            $extracted = $work . '/' . self::ARCHIVE_ROOT;

            if (!self::isPluginDirectory($extracted)) {
                throw new SetupFailed(
                    sprintf(
                        'The SQLite integration archive %s lacks %s/%s.',
                        $this->version,
                        self::ARCHIVE_ROOT,
                        implode(' or ', self::REQUIRED_FILES),
                    ),
                );
            }

            // A parallel run may have won the race; its copy is identical.
            if (
                !@rename($extracted, $target) &&
                !self::isPluginDirectory($target)
            ) {
                throw new SetupFailed(
                    sprintf(
                        'Could not move the SQLite integration into %s.',
                        $target,
                    ),
                );
            }
        } finally {
            @unlink($zipFile);
            Filesystem::remove($work);
        }

        // Releases pinned by earlier versions of this package.
        foreach (
            (array) glob(
                $this->cacheDirectory . '/sqlite-database-integration-*',
                GLOB_ONLYDIR,
            )
            as $old
        ) {
            if (is_string($old) && $old !== $target) {
                Filesystem::remove($old);
            }
        }
    }

    private static function httpGet(string $url): string
    {
        $context = stream_context_create([
            'http' => [
                'timeout' => 30,
                'follow_location' => 1,
                'ignore_errors' => false,
            ],
        ]);
        $body = @file_get_contents($url, false, $context);

        if ($body === false) {
            throw new SetupFailed(
                sprintf(
                    "Could not download the SQLite integration from %s: %s.\n%s",
                    $url,
                    error_get_last()['message'] ?? 'unknown error',
                    self::OFFLINE_HINT,
                ),
            );
        }

        return $body;
    }
}
