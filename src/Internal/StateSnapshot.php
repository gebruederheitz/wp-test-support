<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Internal;

use WP_Dependencies;
use WP_Hook;

/**
 * WordPress state taken before a test and put back after it.
 *
 * @internal
 */
final class StateSnapshot
{
    /** Stands in for a global that didn't exist when the snapshot was taken. */
    private const string MISSING = "\0missing";

    /**
     * @param array<string, WP_Hook> $filters
     * @param array<string, mixed> $globals
     */
    private function __construct(
        private readonly array $filters,
        private readonly array $globals,
        private readonly bool $transaction,
    ) {}

    /**
     * @param list<string> $globalNames Globals to restore by value afterwards
     */
    public static function take(array $globalNames, bool $transaction): self
    {
        // Hooks are objects that add_filter() changes in place: keep copies.
        $filters = array_map(
            static fn(WP_Hook $hook): WP_Hook => clone $hook,
            $GLOBALS['wp_filter'],
        );

        $globals = [];

        foreach ($globalNames as $name) {
            $globals[$name] = array_key_exists($name, $GLOBALS)
                ? self::copy($GLOBALS[$name])
                : self::MISSING;
        }

        if ($transaction) {
            self::query('START TRANSACTION');
        }

        return new self($filters, $globals, $transaction);
    }

    public function restore(): void
    {
        if ($this->transaction) {
            self::query('ROLLBACK');
        }

        // Rolled-back rows may still sit in the object cache.
        wp_cache_flush();

        // Copies again, so this snapshot stays intact if it's restored twice.
        $GLOBALS['wp_filter'] = array_map(
            static fn(WP_Hook $hook): WP_Hook => clone $hook,
            $this->filters,
        );

        foreach ($this->globals as $name => $value) {
            if ($value === self::MISSING) {
                unset($GLOBALS[$name]);
            } else {
                $GLOBALS[$name] = self::copy($value);
            }
        }
    }

    /**
     * Script and style registries are changed in place by every
     * wp_register_*() and wp_enqueue_*() call, so they are copied; every
     * other object is kept by identity.
     */
    private static function copy(mixed $value): mixed
    {
        return $value instanceof WP_Dependencies ? clone $value : $value;
    }

    private static function query(string $sql): void
    {
        global $wpdb;

        if ($wpdb->query($sql) === false) {
            throw new \RuntimeException(
                sprintf('%s failed: %s', $sql, $wpdb->last_error),
            );
        }
    }
}
