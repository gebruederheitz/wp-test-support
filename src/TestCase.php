<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport;

/**
 * Base class for tests against the real WordPress: boots it on first use and
 * isolates the tests from each other (see IsolatesWordPressState).
 */
abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    use IsolatesWordPressState;
}
