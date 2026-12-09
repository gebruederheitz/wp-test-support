<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Unit;

use Gebruederheitz\WpTestSupport\Exception\SetupFailed;
use Gebruederheitz\WpTestSupport\Internal\CoreLocator;
use Gebruederheitz\WpTestSupport\Internal\Filesystem;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\TestCase;

final class CoreLocatorTest extends TestCase
{
    private string $root;

    #[Before]
    public function createRoot(): void
    {
        $this->root =
            sys_get_temp_dir() .
            '/wp-test-support-unit-' .
            bin2hex(random_bytes(6));
        mkdir($this->root . '/vendor/johnpbloch/wordpress-core', 0777, true);
        mkdir($this->root . '/vendor/composer');
        mkdir($this->root . '/.wp/wordpress', 0777, true);
        touch($this->root . '/.wp/wordpress/wp-settings.php');
        self::writeVersion($this->root . '/.wp/wordpress', '6.4');
    }

    #[After]
    public function removeRoot(): void
    {
        Filesystem::remove($this->root);
    }

    public function testUsesTheConfiguredDirectory(): void
    {
        $this->assertSame(
            $this->root . '/.wp/wordpress/',
            CoreLocator::locate(
                $this->root . '/.wp/wordpress',
                static fn(): ?string => null,
            ),
        );
    }

    public function testRejectsAConfiguredDirectoryWithoutCore(): void
    {
        $this->expectException(SetupFailed::class);
        $this->expectExceptionMessage('is not a WordPress core directory');

        CoreLocator::locate($this->root . '/vendor/johnpbloch/wordpress-core');
    }

    public function testRejectsAConfiguredCoreOlderThanTheMinimum(): void
    {
        self::writeVersion($this->root . '/.wp/wordpress', '6.3.5');

        $this->expectException(SetupFailed::class);
        $this->expectExceptionMessage(
            'is version 6.3.5; wp-test-support needs 6.4 or later.',
        );

        CoreLocator::locate($this->root . '/.wp/wordpress');
    }

    public function testRejectsACoreWithoutAVersion(): void
    {
        unlink($this->root . '/.wp/wordpress/wp-includes/version.php');

        $this->expectException(SetupFailed::class);
        $this->expectExceptionMessage('is version unknown;');

        CoreLocator::locate($this->root . '/.wp/wordpress');
    }

    public function testRejectsAnInstalledCoreOlderThanTheMinimum(): void
    {
        self::writeVersion($this->root . '/.wp/wordpress', '6.3.5');

        $this->expectException(SetupFailed::class);
        $this->expectExceptionMessage('is version 6.3.5;');

        CoreLocator::locate(
            null,
            fn(string $package): string => $this->root . '/.wp/wordpress',
        );
    }

    public function testFollowsTheInstallPathComposerReports(): void
    {
        // johnpbloch/wordpress-core-installer with extra.wordpress-install-dir:
        // Composer reports a path relative to vendor/composer.
        $installPath = fn(string $package): ?string => $package ===
        'johnpbloch/wordpress-core'
            ? $this->root . '/vendor/composer/../../.wp/wordpress'
            : null;

        $this->assertSame(
            $this->root . '/.wp/wordpress/',
            CoreLocator::locate(null, $installPath),
        );
    }

    public function testExplainsWhatToDoWhenNothingIsInstalled(): void
    {
        $this->expectException(SetupFailed::class);
        $this->expectExceptionMessage(
            'composer require --dev johnpbloch/wordpress-core',
        );

        CoreLocator::locate(null, static fn(): ?string => null);
    }

    public function testFindsTheCoreThisPackageIsDevelopedWith(): void
    {
        $this->assertFileExists(CoreLocator::locate(null) . 'wp-settings.php');
    }

    /** wp-includes/version.php as core has it: $wp_version, read without loading core. */
    private static function writeVersion(string $core, string $version): void
    {
        @mkdir($core . '/wp-includes', 0777, true);
        file_put_contents(
            $core . '/wp-includes/version.php',
            "<?php\n\$wp_version = '{$version}';\n",
        );
    }
}
