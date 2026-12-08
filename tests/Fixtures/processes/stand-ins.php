<?php

// What a unit-test bootstrap with hand-made stand-ins defines.
if (!function_exists('add_action')) {
    function add_action(string $hook, callable $callback): bool
    {
        return true;
    }
}

// Pluggable in WordPress: defining it beforehand is allowed.
if (!function_exists('wp_mail')) {
    function wp_mail(): bool
    {
        return true;
    }
}
