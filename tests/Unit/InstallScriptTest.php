<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * resources/install.php without the site description it expects: it stops
 * with its usage message and exit code 2. (The integration suite runs it
 * with a description on every boot.)
 */
final class InstallScriptTest extends TestCase
{
    private const string SCRIPT = __DIR__ . '/../../resources/install.php';

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function invocations(): iterable
    {
        yield 'run without arguments' => [[self::SCRIPT]];
        // No $argv in the scope the script runs in.
        yield 'included from a function' => [
            [
                '-r',
                sprintf(
                    '(static function () { include %s; })();',
                    var_export(self::SCRIPT, true),
                ),
            ],
        ];
    }

    /**
     * @param list<string> $arguments
     */
    #[DataProvider('invocations')]
    public function testPrintsItsUsageAndExitsWith2(array $arguments): void
    {
        $log = tmpfile();
        $this->assertIsResource($log);

        try {
            $process = proc_open(
                [PHP_BINARY, ...$arguments],
                [1 => $log, 2 => $log],
                $pipes,
            );
            $this->assertIsResource($process);
            $exitCode = proc_close($process);
            rewind($log);
            $output = (string) stream_get_contents($log);
        } finally {
            fclose($log);
        }

        $this->assertSame("Usage: php install.php <site JSON>\n", $output);
        $this->assertSame(2, $exitCode);
    }
}
