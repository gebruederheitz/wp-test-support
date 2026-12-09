<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Internal;

use Gebruederheitz\WpTestSupport\Exception\SetupFailed;

/**
 * Collects every PHP error, warning, notice and deprecation raised while a
 * callback runs. PHPUnit only handles errors inside tests, so without this,
 * a deprecation WordPress raises while loading would pass unnoticed.
 *
 * Deprecations that third-party code raises from its own code are ignored,
 * as PHPUnit's ignoreIndirectDeprecations does inside tests: WordPress core
 * on a newer PHP line, for instance. A deprecation counts as third-party
 * when it is raised in one of the given directories, and, for one raised
 * with trigger_error(), its caller is in one of them too. WordPress's own
 * deprecation functions (_deprecated_function() and its siblings) are
 * skipped, so calling deprecated WordPress API from your code is reported.
 *
 * @internal
 */
final class ErrorCollector
{
    /**
     * The functions WordPress raises its deprecation notices through; also
     * the deprecationTrigger functions of the PHPUnit configuration.
     */
    public const array WORDPRESS_DEPRECATION_TRIGGERS = [
        '_deprecated_function',
        '_deprecated_argument',
        '_deprecated_hook',
        '_deprecated_file',
        '_deprecated_class',
        '_deprecated_constructor',
        'wp_trigger_error',
    ];

    /**
     * Runs the callback and throws SetupFailed listing everything raised
     * (errors suppressed with @, and deprecations third-party code raises
     * from its own code, excepted).
     *
     * @param callable(): void $callback
     * @param list<string> $thirdPartyDirectories
     */
    public static function run(
        string $what,
        callable $callback,
        array $thirdPartyDirectories = [],
    ): void {
        $thirdParty = self::normalise($thirdPartyDirectories);
        $errors = [];
        set_error_handler(static function (
            int $level,
            string $message,
            string $file,
            int $line,
        ) use (&$errors, $thirdParty): bool {
            if ((error_reporting() & $level) === 0) {
                return false;
            }

            if (self::isThirdPartyDeprecation($level, $file, $thirdParty)) {
                return true;
            }

            $errors[] = sprintf(
                '%s: %s in %s:%d',
                self::levelName($level),
                $message,
                $file,
                $line,
            );

            return true;
        });

        try {
            $callback();
        } finally {
            restore_error_handler();
        }

        if ($errors !== []) {
            throw new SetupFailed(
                sprintf(
                    "%s raised %d error(s) on PHP %s:\n%s",
                    $what,
                    count($errors),
                    PHP_VERSION,
                    implode("\n", array_unique($errors)),
                ),
            );
        }
    }

    /**
     * @param list<string> $thirdParty
     */
    private static function isThirdPartyDeprecation(
        int $level,
        string $file,
        array $thirdParty,
    ): bool {
        if ($level === E_DEPRECATED) {
            return self::isIn($file, $thirdParty);
        }

        if ($level !== E_USER_DEPRECATED) {
            return false;
        }

        // The trace from the trigger_error() call outwards; the outermost of
        // WordPress's deprecation functions it went through, if any, is
        // where the deprecation was raised.
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);

        while ($trace !== [] && $trace[0]['function'] !== 'trigger_error') {
            array_shift($trace);
        }

        $position = 0;

        foreach ($trace as $index => $frame) {
            if (
                !isset($frame['class']) &&
                in_array(
                    $frame['function'],
                    self::WORDPRESS_DEPRECATION_TRIGGERS,
                    true,
                )
            ) {
                $position = $index;
            } elseif ($position > 0) {
                break;
            }
        }

        $raisedIn = $trace[$position]['file'] ?? null;
        $calledFrom = $trace[$position + 1]['file'] ?? null;

        return $raisedIn !== null &&
            $calledFrom !== null &&
            self::isIn($raisedIn, $thirdParty) &&
            self::isIn($calledFrom, $thirdParty);
    }

    /**
     * @param list<string> $directories
     *
     * @return list<string> each resolved, with a trailing separator
     */
    private static function normalise(array $directories): array
    {
        $normalised = [];

        foreach ($directories as $directory) {
            $real = realpath($directory);

            if ($real !== false) {
                $normalised[] = rtrim($real, '/') . '/';
            }
        }

        return $normalised;
    }

    /**
     * @param list<string> $directories
     */
    private static function isIn(string $file, array $directories): bool
    {
        $real = realpath($file);

        if ($real === false) {
            return false;
        }

        foreach ($directories as $directory) {
            if (str_starts_with($real, $directory)) {
                return true;
            }
        }

        return false;
    }

    private static function levelName(int $level): string
    {
        return match ($level) {
            E_DEPRECATED, E_USER_DEPRECATED => 'Deprecated',
            E_NOTICE, E_USER_NOTICE => 'Notice',
            E_WARNING,
            E_USER_WARNING,
            E_CORE_WARNING,
            E_COMPILE_WARNING
                => 'Warning',
            default => 'Error',
        };
    }
}
