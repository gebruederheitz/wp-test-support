<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Unit;

use Gebruederheitz\WpTestSupport\Exception\SetupFailed;
use Gebruederheitz\WpTestSupport\Internal\Filesystem;
use Gebruederheitz\WpTestSupport\Sqlite\SqliteIntegration;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\TestCase;

final class SqliteIntegrationTest extends TestCase
{
    private string $directory;

    #[Before]
    public function createDirectory(): void
    {
        $this->directory =
            sys_get_temp_dir() .
            '/wp-test-support-unit-' .
            bin2hex(random_bytes(6));
    }

    #[After]
    public function removeDirectory(): void
    {
        Filesystem::remove($this->directory);
    }

    public function testUsesTheConfiguredDirectory(): void
    {
        $plugin = $this->plugin('configured', '3.1.0');

        $this->assertSame(
            $plugin,
            SqliteIntegration::locate(
                $plugin . '/',
                static fn(): ?string => throw new \LogicException(
                    'Composer is not asked',
                ),
            ),
        );
    }

    public function testRejectsAConfiguredDirectoryWithoutThePlugin(): void
    {
        mkdir($this->directory, 0777, true);

        $this->expectException(SetupFailed::class);
        $this->expectExceptionMessage(
            'is not the SQLite integration plugin (it needs db.copy, load.php, wp-includes/sqlite/db.php)',
        );

        SqliteIntegration::locate($this->directory);
    }

    public function testFollowsTheInstallPathComposerReportsForWpPackagesFirst(): void
    {
        $wpPackages = $this->plugin('wp-packages', '3.2.0');
        $wpackagist = $this->plugin('wpackagist', '3.2.0');
        $paths = [
            'wp-plugin/sqlite-database-integration' => $wpPackages,
            'wpackagist-plugin/sqlite-database-integration' => $wpackagist,
        ];

        $this->assertSame(
            $wpPackages,
            SqliteIntegration::locate(
                null,
                static fn(string $package): ?string => $paths[$package] ?? null,
            ),
        );
    }

    public function testFollowsTheInstallPathComposerReportsForWpackagist(): void
    {
        $wpackagist = $this->plugin('wpackagist', '3.2.0');

        $this->assertSame(
            $wpackagist,
            SqliteIntegration::locate(
                null,
                static fn(string $package): ?string => $package ===
                'wpackagist-plugin/sqlite-database-integration'
                    ? $wpackagist
                    : null,
            ),
        );
    }

    public function testExplainsWhatToAddToComposerJsonWhenNothingIsInstalled(): void
    {
        $this->expectException(SetupFailed::class);
        $this->expectExceptionMessage(
            '{"type": "composer", "url": "https://repo.wp-packages.org"}',
        );
        $this->expectExceptionMessage(
            '{"vendor/wp-plugins/{$name}/": ["wp-plugin/sqlite-database-integration"]}',
        );
        $this->expectExceptionMessage(
            'composer require --dev wp-plugin/sqlite-database-integration',
        );

        SqliteIntegration::locate(null, static fn(): ?string => null);
    }

    public function testRejectsAReleaseOlderThanTheMinimum(): void
    {
        $plugin = $this->plugin('old', '3.0.2');

        $this->expectException(SetupFailed::class);
        $this->expectExceptionMessage(
            'is version 3.0.2; wp-test-support needs 3.1.0 or later.',
        );

        SqliteIntegration::locate(
            null,
            static fn(string $package): string => $plugin,
        );
    }

    public function testRejectsAPluginWithoutAVersion(): void
    {
        $plugin = $this->plugin('unversioned', null);

        $this->expectException(SetupFailed::class);
        $this->expectExceptionMessage('is version unknown;');

        SqliteIntegration::locate($plugin);
    }

    public function testFindsThePluginThisPackageIsDevelopedWith(): void
    {
        $plugin = SqliteIntegration::locate(null);

        $this->assertFileExists($plugin . '/wp-includes/sqlite/db.php');
        $this->assertTrue(
            version_compare(
                (string) SqliteIntegration::version($plugin),
                SqliteIntegration::MINIMUM_VERSION,
                '>=',
            ),
        );
    }

    public function testWritesTheDropInFromThePluginsTemplate(): void
    {
        $plugin = $this->directory . "/plugin's copy";
        mkdir($plugin, 0777, true);
        file_put_contents($plugin . '/db.copy', self::TEMPLATE);

        SqliteIntegration::writeDropIn($plugin, $this->directory . '/db.php');
        $dropIn = (string) file_get_contents($this->directory . '/db.php');

        $this->assertStringStartsWith(
            "<?php\n// Generated from db.copy by gebruederheitz/wp-test-support.\n",
            $dropIn,
        );
        $this->assertStringNotContainsString('{SQLITE_', $dropIn);
        $this->assertSame(
            [$plugin, "plugin's copy/load.php"],
            include $this->directory . '/db.php',
            'Placeholders filled in, quotes escaped',
        );
    }

    public function testRefusesATemplateWithoutThePlaceholders(): void
    {
        mkdir($this->directory, 0777, true);
        file_put_contents($this->directory . '/db.copy', "<?php\nreturn [];\n");

        $this->expectException(SetupFailed::class);
        $this->expectExceptionMessage(
            'has no {SQLITE_IMPLEMENTATION_FOLDER_PATH} placeholder',
        );

        SqliteIntegration::writeDropIn(
            $this->directory,
            $this->directory . '/db.php',
        );
    }

    /** Stands in for the plugin's db.copy: just its two placeholders. */
    private const string TEMPLATE = "<?php\nreturn ['{SQLITE_IMPLEMENTATION_FOLDER_PATH}', '{SQLITE_PLUGIN}'];\n";

    /**
     * A stand-in for the plugin: the files the package looks for, with the
     * header of the plugin's load.php.
     */
    private function plugin(string $name, ?string $version): string
    {
        $directory = $this->directory . '/' . $name;
        mkdir($directory . '/wp-includes/sqlite', 0777, true);
        file_put_contents($directory . '/db.copy', self::TEMPLATE);
        file_put_contents($directory . '/wp-includes/sqlite/db.php', "<?php\n");
        file_put_contents(
            $directory . '/load.php',
            "<?php\n/**\n * Plugin Name: SQLite Database Integration\n" .
                ($version === null ? '' : " * Version: {$version}\n") .
                " */\n",
        );

        return (string) realpath($directory);
    }
}
