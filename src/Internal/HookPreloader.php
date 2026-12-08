<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Internal;

/**
 * Adds hook callbacks before WordPress is loaded, in the array form
 * WordPress turns into WP_Hook objects when its plugin API loads.
 *
 * @internal
 */
final class HookPreloader
{
    public static function add(
        string $hook,
        callable $callback,
        int $priority,
        int $acceptedArgs,
    ): void {
        if (function_exists('add_filter')) {
            add_filter($hook, $callback, $priority, $acceptedArgs);

            return;
        }

        $GLOBALS['wp_filter'] ??= [];
        $GLOBALS['wp_filter'][$hook][$priority][] = [
            'function' => $callback,
            'accepted_args' => $acceptedArgs,
        ];
    }
}
