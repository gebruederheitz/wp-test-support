<?php

// No strict_types: passing null to a string parameter of a PHP function is a
// deprecation then, not a TypeError.

namespace Gebruederheitz\WpTestSupport\Tests\Fixtures\Deprecations;

use Gebruederheitz\WpTestSupport\Internal\Filesystem;
use Gebruederheitz\WpTestSupport\TestCase;
use WP_User_Search;
use WP_Widget;

require_once __DIR__ . '/first-party.php';

/**
 * Raises deprecations of every kind; run by DeprecationReportingTest with
 * phpunit.xml.dist, which checks which of them PHPUnit reports. Not part of
 * any test suite.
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
            function wpts_third_party_applies_deprecated_hook(): void {
                apply_filters_deprecated('wpts_hook_applied_by_third_party', [1], '1.0.0');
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

    public function testDeprecatedWordPressFunction(): void
    {
        get_page_by_title('wpts');
        $this->addToAssertionCount(1);
    }

    public function testDeprecatedWordPressArgument(): void
    {
        get_the_author('wpts');
        $this->addToAssertionCount(1);
    }

    public function testDeprecatedWordPressFile(): void
    {
        require_once ABSPATH . WPINC . '/registration-functions.php';
        $this->addToAssertionCount(1);
    }

    public function testDeprecatedWordPressClass(): void
    {
        new WP_User_Search();
        $this->addToAssertionCount(1);
    }

    public function testDeprecatedWordPressConstructor(): void
    {
        (new WP_Widget('wpts', 'WPTS'))->WP_Widget('wpts', 'WPTS');
        $this->addToAssertionCount(1);
    }

    public function testApplyingDeprecatedHook(): void
    {
        add_filter('wpts_hook_applied_here', '__return_true');
        apply_filters_deprecated('wpts_hook_applied_here', [1], '1.0.0');
        $this->addToAssertionCount(1);
    }

    public function testHookingIntoDeprecatedHookThirdPartyApplies(): void
    {
        add_filter('wpts_hook_applied_by_third_party', '__return_true');
        wpts_third_party_applies_deprecated_hook();
        $this->addToAssertionCount(1);
    }
}
