<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Unit;

use Gebruederheitz\WpTestSupport\Exception\SetupFailed;
use Gebruederheitz\WpTestSupport\Sqlite\SqliteIntegration;
use Gebruederheitz\WpTestSupport\Internal\Filesystem;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class SqliteIntegrationTest extends TestCase
{
    private string $cache;

    #[Before]
    public function createCache(): void
    {
        $this->cache =
            sys_get_temp_dir() .
            '/wp-test-support-unit-' .
            bin2hex(random_bytes(6));
    }

    #[After]
    public function removeCache(): void
    {
        Filesystem::remove($this->cache);
    }

    public function testDownloadsVerifiesAndExtractsThePinnedRelease(): void
    {
        $archive = self::archive();
        $requested = [];
        $integration = new SqliteIntegration(
            $this->cache,
            '9.9.9',
            hash('sha256', $archive),
            static function (string $url) use ($archive, &$requested): string {
                $requested[] = $url;

                return $archive;
            },
        );

        $directory = $integration->directory();

        $this->assertSame(
            $this->cache . '/sqlite-database-integration-9.9.9',
            $directory,
        );
        $this->assertFileExists($directory . '/wp-includes/sqlite/db.php');
        $this->assertSame(
            [
                'https://github.com/WordPress/sqlite-database-integration/releases/download/v9.9.9/plugin-sqlite-database-integration.zip',
            ],
            $requested,
        );
        $this->assertSame(
            ['sqlite-database-integration-9.9.9'],
            array_values(
                array_diff((array) scandir($this->cache), ['.', '..']),
            ),
            'Leaves nothing else in the cache',
        );
    }

    public function testUsesTheCacheWithoutDownloadingAgain(): void
    {
        $archive = self::archive();
        $downloads = 0;
        $download = static function () use ($archive, &$downloads): string {
            $downloads++;

            return $archive;
        };

        (new SqliteIntegration(
            $this->cache,
            '9.9.9',
            hash('sha256', $archive),
            $download,
        ))->directory();
        (new SqliteIntegration(
            $this->cache,
            '9.9.9',
            hash('sha256', $archive),
            $download,
        ))->directory();

        $this->assertSame(1, $downloads);
    }

    public function testRemovesReleasesPinnedEarlier(): void
    {
        mkdir(
            $this->cache . '/sqlite-database-integration-1.0.0/wp-includes',
            0777,
            true,
        );
        $archive = self::archive();

        (new SqliteIntegration(
            $this->cache,
            '9.9.9',
            hash('sha256', $archive),
            static fn(): string => $archive,
        ))->directory();

        $this->assertSame(
            ['sqlite-database-integration-9.9.9'],
            array_values(
                array_diff((array) scandir($this->cache), ['.', '..']),
            ),
        );
    }

    public function testRejectsAnArchiveWithTheWrongChecksumAndCachesNothing(): void
    {
        $integration = new SqliteIntegration(
            $this->cache,
            '9.9.9',
            str_repeat('0', 64),
            static fn(): string => self::archive(),
        );

        try {
            $integration->directory();
            $this->fail('Expected SetupFailed');
        } catch (SetupFailed $e) {
            $this->assertStringContainsString(
                'expected ' . str_repeat('0', 64),
                $e->getMessage(),
            );
            $this->assertStringContainsString(
                'WP_TEST_SUPPORT_SQLITE_DIR',
                $e->getMessage(),
            );
        }

        $this->assertDirectoryDoesNotExist(
            $this->cache . '/sqlite-database-integration-9.9.9',
        );
    }

    public function testRejectsAnArchiveWithoutThePlugin(): void
    {
        $archive = self::archive('something-else');
        $integration = new SqliteIntegration(
            $this->cache,
            '9.9.9',
            hash('sha256', $archive),
            static fn(): string => $archive,
        );

        $this->expectException(SetupFailed::class);
        $this->expectExceptionMessage(
            'lacks plugin-sqlite-database-integration/db.copy or wp-includes/sqlite/db.php',
        );

        try {
            $integration->directory();
        } finally {
            $this->assertSame(
                [],
                array_values(
                    array_diff((array) scandir($this->cache), ['.', '..']),
                ),
            );
        }
    }

    public function testPassesDownloadFailuresOn(): void
    {
        $integration = new SqliteIntegration(
            $this->cache,
            '9.9.9',
            str_repeat('0', 64),
            static function (): string {
                throw new SetupFailed('offline');
            },
        );

        $this->expectExceptionMessage('offline');
        $integration->directory();
    }

    public function testWritesTheDropInFromThePluginsTemplate(): void
    {
        $plugin = $this->cache . "/plugin's copy";
        mkdir($plugin, 0777, true);
        file_put_contents($plugin . '/db.copy', self::TEMPLATE);

        SqliteIntegration::writeDropIn($plugin, $this->cache . '/db.php');
        $dropIn = (string) file_get_contents($this->cache . '/db.php');

        $this->assertStringStartsWith(
            "<?php\n// Generated from db.copy by gebruederheitz/wp-test-support.\n",
            $dropIn,
        );
        $this->assertStringNotContainsString('{SQLITE_', $dropIn);
        $this->assertSame(
            [$plugin, "plugin's copy/load.php"],
            include $this->cache . '/db.php',
            'Placeholders filled in, quotes escaped',
        );
    }

    public function testRefusesATemplateWithoutThePlaceholders(): void
    {
        mkdir($this->cache, 0777, true);
        file_put_contents($this->cache . '/db.copy', "<?php\nreturn [];\n");

        $this->expectException(SetupFailed::class);
        $this->expectExceptionMessage(
            'has no {SQLITE_IMPLEMENTATION_FOLDER_PATH} placeholder',
        );

        SqliteIntegration::writeDropIn($this->cache, $this->cache . '/db.php');
    }

    /** Stands in for the plugin's db.copy: just its two placeholders. */
    private const string TEMPLATE = "<?php\nreturn ['{SQLITE_IMPLEMENTATION_FOLDER_PATH}', '{SQLITE_PLUGIN}'];\n";

    private static function archive(
        string $root = 'plugin-sqlite-database-integration',
    ): string {
        $file = tempnam(sys_get_temp_dir(), 'wpts');
        $zip = new ZipArchive();
        $zip->open($file, ZipArchive::OVERWRITE);
        $zip->addFromString($root . '/wp-includes/sqlite/db.php', "<?php\n");
        $zip->addFromString($root . '/load.php', "<?php\n");
        $zip->addFromString($root . '/db.copy', self::TEMPLATE);
        $zip->close();
        $archive = (string) file_get_contents($file);
        unlink($file);

        return $archive;
    }
}
