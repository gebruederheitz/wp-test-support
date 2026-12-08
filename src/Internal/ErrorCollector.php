<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Internal;

use Gebruederheitz\WpTestSupport\Exception\SetupFailed;

/**
 * Collects every PHP error, warning, notice and deprecation raised while a
 * callback runs. PHPUnit only handles errors inside tests, so without this,
 * a deprecation WordPress raises while loading would pass unnoticed.
 *
 * @internal
 */
final class ErrorCollector
{
    /**
     * Runs the callback and throws SetupFailed listing everything raised
     * (errors suppressed with @ excepted).
     *
     * @param callable(): void $callback
     */
    public static function run(string $what, callable $callback): void
    {
        $errors = [];
        set_error_handler(static function (
            int $level,
            string $message,
            string $file,
            int $line,
        ) use (&$errors): bool {
            if ((error_reporting() & $level) === 0) {
                return false;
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
