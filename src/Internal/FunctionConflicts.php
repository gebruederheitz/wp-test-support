<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Internal;

use Gebruederheitz\WpTestSupport\Exception\SetupFailed;
use ReflectionFunction;

/**
 * Finds WordPress functions that are already defined before WordPress
 * loads, typically stand-ins from a unit-test bootstrap. Loading WordPress
 * would then end the process with "Cannot redeclare". Pluggable functions
 * (declared inside function_exists() checks) may be defined beforehand.
 *
 * @internal
 */
final class FunctionConflicts
{
    /**
     * @throws SetupFailed
     */
    public static function check(string $coreDirectory): void
    {
        $defined = get_defined_functions()['user'];

        if ($defined === []) {
            return;
        }

        $conflicts = array_intersect(
            $defined,
            self::coreFunctions($coreDirectory),
        );

        if ($conflicts === []) {
            return;
        }

        $where = array_map(static function (string $name): string {
            $function = new ReflectionFunction($name);

            return sprintf(
                '%s() in %s:%d',
                $function->getName(),
                $function->getFileName(),
                $function->getStartLine(),
            );
        }, array_values($conflicts));

        throw new SetupFailed(
            "WordPress functions are already defined before WordPress loads:\n" .
                implode("\n", $where) .
                "\nStand-ins for WordPress functions must stay out of the process that runs the " .
                'integration tests: load them in the unit suite only.',
        );
    }

    /**
     * Lower-case names of the functions WordPress declares unconditionally:
     * at the start of a line, unlike pluggable functions.
     *
     * @return list<string>
     */
    private static function coreFunctions(string $coreDirectory): array
    {
        $files = [
            ...(array) glob($coreDirectory . 'wp-includes/*.php'),
            ...(array) glob($coreDirectory . 'wp-includes/*/*.php'),
            ...(array) glob($coreDirectory . 'wp-admin/includes/*.php'),
        ];
        $names = [];

        foreach ($files as $file) {
            $source = is_string($file) ? (string) file_get_contents($file) : '';

            if (
                preg_match_all(
                    '/^function\s+&?\s*(\w+)\s*\(/m',
                    $source,
                    $matches,
                ) > 0
            ) {
                foreach ($matches[1] as $name) {
                    $names[] = strtolower($name);
                }
            }
        }

        return $names;
    }
}
