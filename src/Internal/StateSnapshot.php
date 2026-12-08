<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Internal;

use RuntimeException;
use WP_Dependencies;
use WP_Hook;
use WP_Rewrite;
use WP_Roles;

/**
 * WordPress state taken before a test and put back after it.
 *
 * @internal
 */
final class StateSnapshot
{
    /**
     * Superglobals are never removed, even if they appeared during the test:
     * PHP creates some of them on first use only.
     */
    private const array SUPERGLOBALS = [
        'GLOBALS',
        '_GET',
        '_POST',
        '_COOKIE',
        '_FILES',
        '_SERVER',
        '_ENV',
        '_REQUEST',
        '_SESSION',
    ];

    /**
     * @param array<string, WP_Hook> $filters
     * @param array<string, mixed> $globals
     */
    private function __construct(
        private readonly array $filters,
        private readonly array $globals,
        private readonly BlockRegistrySnapshot $blocks,
        private readonly bool $transaction,
    ) {}

    public static function take(bool $transaction): self
    {
        // Hooks are objects that add_filter() changes in place: keep copies.
        $filters = array_map(
            static fn(WP_Hook $hook): WP_Hook => clone $hook,
            $GLOBALS['wp_filter'],
        );

        // The REST server is built on first use, and fires rest_api_init
        // then: each test starts without one, so its routes are registered
        // in that test.
        unset($GLOBALS['wp_rest_server']);

        // Every global, by value: arrays are copied on write, so this is
        // cheap; objects keep their identity, except the few that WordPress
        // changes in place all the time (see copy()).
        $globals = [];

        foreach ($GLOBALS as $name => $value) {
            if ($name !== 'wp_filter') {
                $globals[$name] = self::copy($value);
            }
        }

        $snapshot = new self(
            $filters,
            $globals,
            BlockRegistrySnapshot::take(),
            $transaction,
        );

        if ($transaction) {
            self::query('START TRANSACTION');
        }

        return $snapshot;
    }

    public function restore(): void
    {
        try {
            if ($this->transaction) {
                self::query('ROLLBACK');
            }
        } finally {
            // Even if the rollback failed, so one broken test doesn't leave
            // its hooks and globals to all the tests after it.
            $this->restoreState();
        }
    }

    private function restoreState(): void
    {
        // Rolled-back rows may still sit in the object cache.
        wp_cache_flush();

        // Copies again, so this snapshot stays intact if it's restored twice.
        $GLOBALS['wp_filter'] = array_map(
            static fn(WP_Hook $hook): WP_Hook => clone $hook,
            $this->filters,
        );

        foreach (array_keys($GLOBALS) as $name) {
            if (
                $name !== 'wp_filter' &&
                !array_key_exists($name, $this->globals) &&
                !in_array($name, self::SUPERGLOBALS, true)
            ) {
                unset($GLOBALS[$name]);
            }
        }

        foreach ($this->globals as $name => $value) {
            $GLOBALS[$name] = self::copy($value);
        }

        // Roles live in an option (rolled back) and in this object, which
        // add_role() and remove_role() change in place. Reloading them fires
        // wp_roles_init, so the action counts are put back once more.
        if (($GLOBALS['wp_roles'] ?? null) instanceof WP_Roles) {
            $GLOBALS['wp_roles']->for_site();

            foreach (['wp_actions', 'wp_filters'] as $name) {
                if (array_key_exists($name, $this->globals)) {
                    $GLOBALS[$name] = $this->globals[$name];
                }
            }
        }

        $this->blocks->restore();
    }

    /**
     * The objects that WordPress changes in place on every registration are
     * copied: script and style registries (with each registered script or
     * style, which inline scripts and localisation change) and the rewrite
     * rules. Every other object is kept by identity.
     */
    private static function copy(mixed $value): mixed
    {
        if ($value instanceof WP_Dependencies) {
            $copy = clone $value;
            $copy->registered = array_map(
                static fn(object $dependency): object => clone $dependency,
                $copy->registered,
            );

            return $copy;
        }

        return $value instanceof WP_Rewrite ? clone $value : $value;
    }

    private static function query(string $sql): void
    {
        global $wpdb;

        if ($wpdb->query($sql) === false) {
            throw new RuntimeException(
                sprintf('%s failed: %s', $sql, $wpdb->last_error),
            );
        }
    }
}
