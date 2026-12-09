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

function wpts_third_party_notice(): void
{
    trigger_error('Third-party notice', E_USER_NOTICE);
}
