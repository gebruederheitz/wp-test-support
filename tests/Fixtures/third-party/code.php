<?php

/**
 * Stands in for third-party code (WordPress core, say) in ErrorCollectorTest,
 * which passes this directory as a third-party one.
 */

// No strict_types: passing null to a string parameter of a PHP function is a
// deprecation then, not a TypeError.

function wpts_third_party_php_deprecation(): void
{
    strtolower(null);
}

function wpts_third_party_calls_deprecated_api(): void
{
    wpts_third_party_deprecated_api();
}

function wpts_third_party_deprecated_api(): void
{
    trigger_error('Deprecated third-party API', E_USER_DEPRECATED);
}

function wpts_third_party_api_deprecated_with_user_error(): void
{
    user_error('Deprecated through the alias', E_USER_DEPRECATED);
}

function wpts_third_party_notice(): void
{
    trigger_error('Third-party notice', E_USER_NOTICE);
}

function wpts_third_party_runs(callable $callback): void
{
    $callback();
}

/**
 * PHP raises the deprecation itself, without trigger_error(); from PHP 8.4,
 * earlier versions ignore the attribute.
 */
#[\Deprecated('use something else', since: '1.0')]
function wpts_third_party_attributed_deprecated_api(): void {}

function wpts_third_party_calls_attributed_deprecated_api(): void
{
    wpts_third_party_attributed_deprecated_api();
}
