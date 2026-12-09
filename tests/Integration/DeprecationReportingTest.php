<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * phpunit.xml.dist reports the deprecations we can act on, and only those:
 * runs the fixture suite tests/Fixtures/deprecations with it, in a process
 * of its own, and compares what was raised with what PHPUnit reported.
 */
final class DeprecationReportingTest extends TestCase
{
    /**
     * Each fixture test, with the message of the deprecation it raises.
     */
    private const array REPORTED = [
        // Our own code.
        'testPhpDeprecationInTheTest' => 'str_contains(): Passing null',
        'testPhpDeprecationInFirstPartyCode' => 'strlen(): Passing null',
        'testUserDeprecationInFirstPartyCode' =>
            'wpts: raised in first-party code',
        // Our code calling deprecated third-party API directly.
        'testCallingDeprecatedThirdPartyApi' =>
            'wpts: deprecated API our code calls',
    ];

    private const array IGNORED = [
        // Third-party code on its own, e.g. WordPress core on a newer PHP.
        'testPhpDeprecationInThirdPartyCode' => 'strtolower(): Passing null',
        'testThirdPartyCodeCallingDeprecatedThirdPartyApi' =>
            'wpts: deprecated API third-party code calls',
    ];

    public function testReportsOnlyDeprecationsOfOurOwnCodeOrItsCalls(): void
    {
        [$exitCode, $output, $events] = $this->runFixtureSuite();

        preg_match_all(
            '/^Test Triggered (?:PHP )?Deprecation \([^)]*::(\w+),/m',
            $events,
            $raised,
        );
        $raisedIn = array_values(array_unique($raised[1]));
        sort($raisedIn);
        $all = array_keys([...self::REPORTED, ...self::IGNORED]);
        sort($all);
        $this->assertSame($all, $raisedIn, 'Every fixture test raises one');

        foreach (self::REPORTED as $test => $message) {
            $this->assertStringContainsString($message, $output, $test);
        }

        foreach (self::IGNORED as $test => $message) {
            $this->assertStringContainsString($message, $events, $test);
            $this->assertStringNotContainsString($message, $output, $test);
        }

        $this->assertMatchesRegularExpression(
            '/^Tests: 6, Assertions: 6, Deprecations: 4\.$/m',
            $output,
        );
        $this->assertSame(1, $exitCode, $output);
    }

    /**
     * @return array{int, string, string} exit code, output, event log
     */
    private function runFixtureSuite(): array
    {
        $root = dirname(__DIR__, 2);
        $events = tempnam(sys_get_temp_dir(), 'wpts-events-');
        $log = tmpfile();
        $this->assertIsString($events);
        $this->assertIsResource($log);

        try {
            $process = proc_open(
                [
                    PHP_BINARY,
                    $root . '/vendor/bin/phpunit',
                    '--configuration',
                    $root . '/phpunit.xml.dist',
                    '--do-not-cache-result',
                    '--colors=never',
                    '--log-events-text',
                    $events,
                    $root . '/tests/Fixtures/deprecations/DeprecationsTest.php',
                ],
                [1 => $log, 2 => $log],
                $pipes,
                $root,
            );
            $this->assertIsResource($process);
            $exitCode = proc_close($process);
            rewind($log);

            return [
                $exitCode,
                (string) stream_get_contents($log),
                (string) file_get_contents($events),
            ];
        } finally {
            fclose($log);
            @unlink($events);
        }
    }
}
