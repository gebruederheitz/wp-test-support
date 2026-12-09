<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Broken setups fail with a message that says what to fix, every time boot()
 * is called. Each scenario runs in a process of its own, since WordPress can
 * only be loaded once per process.
 */
final class SetupFailureTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function scenarios(): iterable
    {
        yield 'not configured' => [
            'not-configured',
            'WordPress is not configured: call',
        ];
        yield 'unknown theme' => [
            'unknown-theme',
            'The theme no-such-theme is not in any theme directory',
        ];
        yield 'unknown plugin' => [
            'unknown-plugin',
            'Could not activate the plugin nope/nope.php',
        ];
        yield 'deprecation while loading' => [
            'deprecation-while-loading',
            'raised 1 error(s) on PHP ' .
            PHP_VERSION .
            ":\nDeprecated: Something old in",
        ];
        yield 'deprecated WordPress API while loading' => [
            'deprecated-api-while-loading',
            ":\nDeprecated: Function get_page_by_title is ",
        ];
        yield 'exit during install' => [
            'exit-during-install',
            'failed with exit code 0',
        ];
        yield 'exception on init' => [
            'exception-on-init',
            'Loading WordPress failed: LogicException: Fixture broke on init',
        ];
        yield 'wp_die() on init' => [
            'wp-die-on-init',
            'Loading WordPress failed: Gebruederheitz\\WpTestSupport\\Exception\\WordPressDied: Died on init',
        ];
        yield 'exception after loading' => [
            'exception-after-load',
            'Loading WordPress failed: LogicException: afterLoad broke',
        ];
        yield 'stand-ins for WordPress functions' => [
            'stand-ins',
            "WordPress functions are already defined before WordPress loads:\nadd_action() in",
        ];
        yield 'no core' => ['no-core', 'is not a WordPress core directory'];
        yield 'no SQLite integration' => [
            'no-sqlite',
            'is not the SQLite integration plugin',
        ];
    }

    #[DataProvider('scenarios')]
    public function testExplainsWhatWentWrong(
        string $scenario,
        string $expected,
    ): void {
        $output = self::runScenario($scenario);

        $this->assertStringContainsString('attempt 1: ', $output);
        $this->assertStringContainsString($expected, $output);
        $this->assertStringNotContainsString('booted', $output);
        $this->assertSame(
            substr_count($output, 'attempt 1: '),
            substr_count($output, 'attempt 2: '),
            'The second attempt fails the same way',
        );
    }

    public function testRemovesTempDirectoriesThatKilledRunsLeftBehind(): void
    {
        $stale =
            sys_get_temp_dir() .
            '/wp-test-support-stale' .
            bin2hex(random_bytes(4));
        $recent =
            sys_get_temp_dir() .
            '/wp-test-support-recent' .
            bin2hex(random_bytes(4));
        mkdir($stale . '/content', 0777, true);
        mkdir($recent);
        touch($stale, time() - 2 * 86400);

        try {
            $this->assertSame("booted\nbooted\n", self::runScenario('working'));
            $this->assertDirectoryDoesNotExist($stale);
            $this->assertDirectoryExists(
                $recent,
                'A run that may still be going is left alone',
            );
        } finally {
            @rmdir($stale . '/content');
            @rmdir($stale);
            @rmdir($recent);
        }
    }

    private static function runScenario(string $scenario): string
    {
        $command = [
            PHP_BINARY,
            __DIR__ . '/../Fixtures/processes/boot.php',
            $scenario,
        ];
        $log = tmpfile();
        self::assertIsResource($log);
        $process = proc_open($command, [1 => $log, 2 => $log], $pipes);
        self::assertIsResource($process);
        proc_close($process);
        rewind($log);
        $output = (string) stream_get_contents($log);
        fclose($log);

        return $output;
    }
}
