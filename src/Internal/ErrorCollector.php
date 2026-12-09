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
 * when it is raised in one of the given paths, and, for one raised with
 * trigger_error(), the code calling the function that raised it is in one of
 * them too.
 *
 * @internal
 */
final class ErrorCollector
{
    /**
     * Runs the callback and throws SetupFailed listing everything raised
     * (errors suppressed with @, and deprecations third-party code raises
     * from its own code, excepted).
     *
     * @param callable(): void $callback
     * @param list<string> $thirdPartyPaths directories, or single files
     */
    public static function run(
        string $what,
        callable $callback,
        array $thirdPartyPaths = [],
    ): void {
        $thirdParty = self::normalise($thirdPartyPaths);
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

        // The trace from the trigger_error() call outwards: the function
        // that raised the deprecation, then the code that called it.
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);

        while (
            $trace !== [] &&
            !in_array(
                $trace[0]['function'],
                ['trigger_error', 'user_error'],
                true,
            )
        ) {
            array_shift($trace);
        }

        // None: PHP raised it for a function or method declared
        // #[\Deprecated], and $file is where that was called.
        if ($trace === []) {
            return self::isIn($file, $thirdParty);
        }

        $raisedIn = $trace[0]['file'] ?? null;
        $calledFrom = $trace[1]['file'] ?? null;

        return $raisedIn !== null &&
            $calledFrom !== null &&
            self::isIn($raisedIn, $thirdParty) &&
            self::isIn($calledFrom, $thirdParty);
    }

    /**
     * @param list<string> $paths
     *
     * @return list<string> each resolved, directories with a trailing
     *     separator
     */
    private static function normalise(array $paths): array
    {
        $normalised = [];

        foreach ($paths as $path) {
            $real = realpath($path);

            if ($real !== false) {
                $normalised[] = is_dir($real) ? rtrim($real, '/') . '/' : $real;
            }
        }

        return $normalised;
    }

    /**
     * @param list<string> $paths as normalise() returns them
     */
    private static function isIn(string $file, array $paths): bool
    {
        $real = realpath($file);

        if ($real === false) {
            return false;
        }

        foreach ($paths as $path) {
            if (
                $real === $path ||
                (str_ends_with($path, '/') && str_starts_with($real, $path))
            ) {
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
