<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport;

use Gebruederheitz\WpTestSupport\Internal\StateSnapshot;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\BeforeClass;

/**
 * Boots WordPress before the first test of a class, and puts WordPress
 * state back after every test: hooks, all globals, the block registries, and
 * the database (each test runs in a transaction that is rolled back).
 *
 * TestCase uses it; use it directly in a base class of your own. The hook
 * methods run before setUp() and after tearDown().
 */
trait IsolatesWordPressState
{
    private ?StateSnapshot $wordPressState = null;

    #[BeforeClass(1000)]
    final public static function bootWordPress(): void
    {
        WordPress::boot();
    }

    #[Before(1000)]
    final public function snapshotWordPressState(): void
    {
        $this->wordPressState = StateSnapshot::take(static::isolatesDatabase());
    }

    #[After(-1000)]
    final public function restoreWordPressState(): void
    {
        $this->wordPressState?->restore();
        $this->wordPressState = null;
    }

    /**
     * Whether each test runs in a database transaction that is rolled back
     * afterwards. Override to return false for tests that need to commit.
     */
    protected static function isolatesDatabase(): bool
    {
        return true;
    }
}
