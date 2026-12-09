<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Unit;

use Gebruederheitz\WpTestSupport\Exception\SetupFailed;
use Gebruederheitz\WpTestSupport\Internal\ErrorCollector;
use Gebruederheitz\WpTestSupport\Internal\Filesystem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhp;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Fixtures/third-party/code.php';
require_once __DIR__ . '/../Fixtures/deprecations/first-party.php';

/**
 * While WordPress installs and loads, deprecations third-party code raises
 * from its own code are ignored; everything else fails the setup.
 */
final class ErrorCollectorTest extends TestCase
{
    private const string THIRD_PARTY = __DIR__ . '/../Fixtures/third-party';

    /**
     * @return iterable<string, array{callable(): void}>
     */
    public static function ignored(): iterable
    {
        yield 'PHP deprecation in third-party code' => [
            wpts_third_party_php_deprecation(...),
        ];
        yield 'third-party code calling deprecated third-party API' => [
            wpts_third_party_calls_deprecated_api(...),
        ];
    }

    /**
     * @param callable(): void $raise
     */
    #[DataProvider('ignored')]
    public function testIgnoresDeprecationsThirdPartyCodeRaisesItself(
        callable $raise,
    ): void {
        error_clear_last();

        self::collect($raise, [self::THIRD_PARTY]);

        $this->assertNull(error_get_last(), 'Not passed on to PHP either');
    }

    /**
     * @return iterable<string, array{callable(): void, string}>
     */
    public static function reported(): iterable
    {
        yield 'PHP deprecation in our code' => [
            wpts_first_party_php_deprecation(...),
            'Deprecated: strlen(): Passing null',
        ];
        yield 'deprecation raised by our code' => [
            wpts_first_party_user_deprecation(...),
            'Deprecated: wpts: raised in first-party code',
        ];
        yield 'our code calling deprecated third-party API' => [
            wpts_third_party_deprecated_api(...),
            'Deprecated: Deprecated third-party API in',
        ];
        yield 'the same, raised with user_error()' => [
            wpts_third_party_api_deprecated_with_user_error(...),
            'Deprecated: Deprecated through the alias in',
        ];
        yield 'our code run by third-party code' => [
            static fn() => wpts_third_party_runs(
                wpts_first_party_user_deprecation(...),
            ),
            'Deprecated: wpts: raised in first-party code',
        ];
        yield 'notice in third-party code' => [
            wpts_third_party_notice(...),
            'Notice: Third-party notice in',
        ];
    }

    /**
     * @param callable(): void $raise
     */
    #[DataProvider('reported')]
    public function testFailsOnEverythingElse(
        callable $raise,
        string $message,
    ): void {
        $this->expectException(SetupFailed::class);
        $this->expectExceptionMessage($message);

        self::collect($raise, [self::THIRD_PARTY]);
    }

    #[RequiresPhp('>= 8.4.0')]
    public function testIgnoresThirdPartyCodeCallingThirdPartyApiDeclaredDeprecated(): void
    {
        error_clear_last();

        self::collect(wpts_third_party_calls_attributed_deprecated_api(...), [
            self::THIRD_PARTY,
        ]);

        $this->assertNull(error_get_last(), 'Not passed on to PHP either');
    }

    #[RequiresPhp('>= 8.4.0')]
    public function testReportsOurCodeCallingThirdPartyApiDeclaredDeprecated(): void
    {
        $this->expectException(SetupFailed::class);
        $this->expectExceptionMessage(
            'Deprecated: Function wpts_third_party_attributed_deprecated_api() is deprecated',
        );

        self::collect(wpts_first_party_calls_attributed_deprecated_api(...), [
            self::THIRD_PARTY,
        ]);
    }

    public function testTakesSingleFilesAsThirdParty(): void
    {
        error_clear_last();

        self::collect(wpts_third_party_php_deprecation(...), [
            self::THIRD_PARTY . '/code.php',
        ]);

        $this->assertNull(error_get_last(), 'Not passed on to PHP either');
    }

    public function testTakesASingleFileAsNothingButItself(): void
    {
        $directory = sys_get_temp_dir() . '/wpts-' . bin2hex(random_bytes(4));
        mkdir($directory);

        try {
            // raise.ph is listed; raise.php only shares its path as a prefix.
            touch($directory . '/raise.ph');
            file_put_contents(
                $directory . '/raise.php',
                "<?php\nreturn static function (): void { strtolower(null); };\n",
            );
            $raise = require $directory . '/raise.php';

            if (!is_callable($raise)) {
                $this->fail('raise.php returns a closure');
            }

            $this->expectException(SetupFailed::class);
            $this->expectExceptionMessage(
                'Deprecated: strtolower(): Passing null',
            );

            self::collect(
                static function () use ($raise): void {
                    $raise();
                },
                [$directory . '/raise.ph'],
            );
        } finally {
            Filesystem::remove($directory);
        }
    }

    public function testTreatsNoCodeAsThirdPartyByDefault(): void
    {
        $this->expectException(SetupFailed::class);
        $this->expectExceptionMessage('Deprecated: strtolower(): Passing null');

        self::collect(wpts_third_party_php_deprecation(...), []);
    }

    /**
     * Runs the collector as it runs outside tests: inside a test, PHPUnit
     * lowers error_reporting and handles the errors itself.
     *
     * @param callable(): void $raise
     * @param list<string> $thirdParty
     */
    private static function collect(callable $raise, array $thirdParty): void
    {
        $level = error_reporting(E_ALL);

        try {
            ErrorCollector::run('Loading', $raise, $thirdParty);
        } finally {
            error_reporting($level);
        }
    }
}
