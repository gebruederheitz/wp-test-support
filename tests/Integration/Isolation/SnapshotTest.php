<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Integration\Isolation;

use Gebruederheitz\WpTestSupport\Internal\StateSnapshot;
use Gebruederheitz\WpTestSupport\TestCase;
use RuntimeException;

/**
 * Restoring goes on when one step fails, and reports the failure; a
 * transaction the code under test committed is reported as well. These
 * tests drive snapshots of their own; taking one first restores the
 * snapshot the test case took, so state set up for them lives in
 * setUpBeforeClass().
 */
final class SnapshotTest extends TestCase
{
    /** Whether the filter added below makes ROLLBACK fail. */
    private static bool $failRollback = false;

    public static function setUpBeforeClass(): void
    {
        // Before the first snapshot, so the restore keeps it: a test's own
        // filters are gone by the time the restore rolls back.
        add_filter(
            'query',
            static fn(string $query): string => self::$failRollback &&
            $query === 'ROLLBACK'
                ? ''
                : $query,
        );
    }

    protected static function isolatesDatabase(): bool
    {
        return false;
    }

    public function testRestoresHooksAndGlobalsWhenTheRollbackFails(): void
    {
        global $wpdb;

        $snapshot = StateSnapshot::take(true);
        add_filter('wpts_failed_rollback', '__return_true');
        $GLOBALS['wpts_failed_rollback'] = true;
        self::$failRollback = true;

        try {
            $snapshot->restore();
            $this->fail('The failed rollback was not reported');
        } catch (RuntimeException $e) {
            $this->assertStringStartsWith('ROLLBACK failed', $e->getMessage());
        } finally {
            self::$failRollback = false;
            $wpdb->query('ROLLBACK');
        }

        $this->assertFalse(has_filter('wpts_failed_rollback'));
        $this->assertArrayNotHasKey('wpts_failed_rollback', $GLOBALS);
    }

    public function testRestoresASnapshotThatWasNotRestoredBeforeTakingTheNext(): void
    {
        // As when a tearDown() throws and PHPUnit skips the restore.
        StateSnapshot::take(true);
        add_filter('wpts_skipped_restore', '__return_true');
        update_option('wpts_skipped_restore', 'yes');

        $next = StateSnapshot::take(true);

        $this->assertFalse(has_filter('wpts_skipped_restore'));
        $this->assertFalse(get_option('wpts_skipped_restore'));
        $next->restore();
    }

    public function testReportsATransactionTheCodeUnderTestCommitted(): void
    {
        global $wpdb;

        $snapshot = StateSnapshot::take(true);
        update_option('wpts_committed', 'yes');
        $wpdb->query('COMMIT');

        try {
            $snapshot->restore();
            $this->fail('The committed transaction was not reported');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString(
                'transaction of this test was committed',
                $e->getMessage(),
            );
        } finally {
            delete_option('wpts_committed');
        }
    }

    public function testRollsBackThroughTheDatabaseOfTheSnapshot(): void
    {
        global $wpdb;

        $snapshot = StateSnapshot::take(true);
        update_option('wpts_swapped_database', 'yes');
        // A test that replaces the database object, or the object cache.
        $GLOBALS['wpdb'] = new \stdClass();
        $GLOBALS['wp_object_cache'] = null;

        $snapshot->restore();

        $this->assertSame($wpdb, $GLOBALS['wpdb']);
        $this->assertFalse(get_option('wpts_swapped_database'));
    }
}
