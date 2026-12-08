<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Integration\Isolation;

use Gebruederheitz\WpTestSupport\TestCase;

/**
 * State a consumer's setUp() creates is undone after each test as well,
 * because the snapshot is taken before setUp() runs.
 */
final class SetUpTest extends TestCase
{
    protected function setUp(): void
    {
        // A new closure each time: if the previous test's one survived, the
        // hook would hold two callbacks.
        add_filter('wpts_set_up', static fn(int $calls): int => $calls + 1);
    }

    public function testHasOneCallbackFromSetUp(): void
    {
        $this->assertSame(1, apply_filters('wpts_set_up', 0));
    }

    public function testStillHasOneCallbackFromSetUp(): void
    {
        $this->assertSame(1, apply_filters('wpts_set_up', 0));
    }
}
