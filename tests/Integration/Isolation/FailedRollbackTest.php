<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Integration\Isolation;

use Gebruederheitz\WpTestSupport\Internal\StateSnapshot;
use Gebruederheitz\WpTestSupport\TestCase;
use RuntimeException;

/**
 * A rollback that fails still restores hooks and globals, and then
 * reports the failure.
 */
final class FailedRollbackTest extends TestCase
{
    protected static function isolatesDatabase(): bool
    {
        // This test manages the transaction of its own snapshot.
        return false;
    }

    public function testRestoresHooksAndGlobalsWhenTheRollbackFails(): void
    {
        $wpdb = $GLOBALS['wpdb'];

        $snapshot = StateSnapshot::take(true);
        add_filter('wpts_failed_rollback', '__return_true');
        $GLOBALS['wpts_failed_rollback'] = true;
        // A database that rejects every query, until the restore puts the
        // real one back.
        $GLOBALS['wpdb'] = new class {
            public string $last_error = 'rejected';

            public function query(string $query): bool
            {
                return false;
            }
        };

        try {
            $snapshot->restore();
            $this->fail('The failed rollback was not reported');
        } catch (RuntimeException $e) {
            $this->assertStringStartsWith('ROLLBACK failed', $e->getMessage());
        }

        $this->assertFalse(has_filter('wpts_failed_rollback'));
        $this->assertArrayNotHasKey('wpts_failed_rollback', $GLOBALS);
        $this->assertSame($wpdb, $GLOBALS['wpdb']);

        // End the transaction the snapshot started on the real database.
        $this->assertNotFalse($wpdb->query('ROLLBACK'));
    }
}
