<?php

/**
 * Code of our own outside the test file: first-party, because tests/ is in
 * the <source> of phpunit.xml.dist.
 */

// No strict_types: passing null to a string parameter of a PHP function is a
// deprecation then, not a TypeError.

function wpts_first_party_php_deprecation(): void
{
    strlen(null);
}

function wpts_first_party_user_deprecation(): void
{
    trigger_error('wpts: raised in first-party code', E_USER_DEPRECATED);
}

function wpts_first_party_calls_attributed_deprecated_api(): void
{
    wpts_third_party_attributed_deprecated_api();
}
