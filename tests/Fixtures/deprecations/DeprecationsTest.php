<?php

// No strict_types: passing null to a string parameter of a PHP function is a
// deprecation then, not a TypeError.

namespace Gebruederheitz\WpTestSupport\Tests\Fixtures\Deprecations;

use Gebruederheitz\WpTestSupport\Internal\Filesystem;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/first-party.php';

/**
 * Raises deprecations in our own and in third-party code; run by
 * DeprecationReportingTest with phpunit.xml.dist, which checks which of them
 * PHPUnit reports. Not part of any test suite, and needs no WordPress.
 */
final class DeprecationsTest extends TestCase
{
    private static string $directory;

    /**
     * Third-party code: a file outside the repository, so outside <source>.
     */
    public static function setUpBeforeClass(): void
    {
        self::$directory =
            sys_get_temp_dir() . '/wpts-' . bin2hex(random_bytes(4));
        mkdir(self::$directory);
        file_put_contents(
            self::$directory . '/third-party.php',
            <<<'PHP'
            <?php
            function wpts_third_party_php_deprecation(): void {
                strtolower(null);
            }
            function wpts_third_party_user_deprecation(): void {
                wpts_third_party_internal_api();
            }
            function wpts_third_party_internal_api(): void {
                trigger_error('wpts: deprecated API third-party code calls', E_USER_DEPRECATED);
            }
            function wpts_third_party_deprecated_api(): void {
                trigger_error('wpts: deprecated API our code calls', E_USER_DEPRECATED);
            }
            PHP
            ,
        );
        require_once self::$directory . '/third-party.php';
    }

    public static function tearDownAfterClass(): void
    {
        Filesystem::remove(self::$directory);
    }

    public function testPhpDeprecationInTheTest(): void
    {
        str_contains(null, 'x');
        $this->addToAssertionCount(1);
    }

    public function testPhpDeprecationInFirstPartyCode(): void
    {
        wpts_first_party_php_deprecation();
        $this->addToAssertionCount(1);
    }

    public function testUserDeprecationInFirstPartyCode(): void
    {
        wpts_first_party_user_deprecation();
        $this->addToAssertionCount(1);
    }

    public function testPhpDeprecationInThirdPartyCode(): void
    {
        wpts_third_party_php_deprecation();
        $this->addToAssertionCount(1);
    }

    public function testThirdPartyCodeCallingDeprecatedThirdPartyApi(): void
    {
        wpts_third_party_user_deprecation();
        $this->addToAssertionCount(1);
    }

    public function testCallingDeprecatedThirdPartyApi(): void
    {
        wpts_third_party_deprecated_api();
        $this->addToAssertionCount(1);
    }
}
