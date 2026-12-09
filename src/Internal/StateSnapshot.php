<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Internal;

use RuntimeException;
use Throwable;
use WP_Hook;
use wpdb;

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
     * Globals that WordPress files create when they are first loaded with
     * require_once, which happens only once per process: kept when a test
     * creates them.
     */
    private const array KEPT_WHEN_NEW = [
        'wp_queries',
        'charset_collate',
        '_old_files',
        '_old_requests_files',
        '_new_bundled_files',
    ];

    /**
     * Objects held in globals that WordPress changes in place, put back in
     * place (same object, earlier properties), with the array properties
     * whose object members are copied as well.
     *
     * @var array<string, list<string>>
     */
    private const array OBJECTS_RESTORED_IN_PLACE = [
        'wp_scripts' => ['registered'],
        'wp_styles' => ['registered'],
        'wp_roles' => ['role_objects'],
        'wp_rewrite' => [],
        'wp' => [],
        'wp_query' => [],
        'wp_the_query' => [],
        'wp_script_modules' => [],
        'wp_interactivity' => [],
        'wp_widget_factory' => [],
        'wp_embed' => [],
        'wp_locale' => [],
        'wp_locale_switcher' => [],
        'wp_textdomain_registry' => [],
    ];

    /** Globals holding arrays of objects that WordPress changes in place. */
    private const array ARRAYS_OF_COPIED_OBJECTS = [
        'wp_post_types',
        'wp_taxonomies',
    ];

    /**
     * Registries kept in singletons rather than globals.
     *
     * @var list<class-string>
     */
    private const array SINGLETONS = [
        'WP_Block_Type_Registry',
        'WP_Block_Styles_Registry',
        'WP_Block_Patterns_Registry',
        'WP_Block_Pattern_Categories_Registry',
        'WP_Block_Bindings_Registry',
        'WP_Block_Templates_Registry',
        'WP_Block_Supports',
        'WP_Font_Library',
        'WP_Icons_Registry',
        'WP_Icon_Collections_Registry',
        'WP_Abilities_Registry',
        'WP_Ability_Categories_Registry',
        // Loaded translation files (WordPress 6.5+), besides $l10n.
        'WP_Translation_Controller',
    ];

    /** The option written inside each test's transaction, which must not survive it. */
    private const string SENTINEL = '_wp_test_support_transaction';

    /** The snapshot taken but not restored yet. */
    private static ?self $pending = null;

    /**
     * @param array<array-key, WP_Hook> $filters keys are hook names; numeric ones are ints
     * @param array<string, mixed> $globals
     * @param array<string, array{object, array<string, mixed>}> $objects
     * @param array<class-string, ?array{object, array<string, mixed>}> $singletons
     * @param array{show_errors: mixed, suppress_errors: mixed} $databaseFlags
     */
    private function __construct(
        private readonly array $filters,
        private readonly array $globals,
        private readonly array $objects,
        private readonly array $singletons,
        private readonly wpdb $database,
        private readonly array $databaseFlags,
        private readonly bool $transaction,
    ) {}

    public static function take(bool $transaction): self
    {
        // A snapshot that wasn't restored, because an earlier after-test hook
        // (a tearDown() that threw) ended the chain before the restore: put
        // it back now, before its leftovers become the next baseline.
        self::$pending?->restore();

        // The REST server is built on first use, and fires rest_api_init
        // then: each test starts without one, so its routes are registered
        // in that test.
        unset($GLOBALS['wp_rest_server']);

        $filters = array_map(
            static fn(WP_Hook $hook): WP_Hook => clone $hook,
            self::hooks(),
        );

        // Every global, by value: arrays are copied on write, so this is
        // cheap; objects keep their identity.
        $globals = [];

        foreach ($GLOBALS as $name => $value) {
            if ($name !== 'wp_filter') {
                $globals[$name] = in_array(
                    $name,
                    self::ARRAYS_OF_COPIED_OBJECTS,
                    true,
                )
                    ? self::copyMembers($value)
                    : $value;
            }
        }

        $objects = [];

        foreach (self::OBJECTS_RESTORED_IN_PLACE as $name => $copyMembers) {
            if (is_object($globals[$name] ?? null)) {
                $objects[$name] = [
                    $globals[$name],
                    ObjectState::capture($globals[$name], $copyMembers),
                ];
            }
        }

        $singletons = [];

        foreach (self::SINGLETONS as $class) {
            $instance = ObjectState::singleton($class);

            $singletons[$class] =
                $instance === null
                    ? null
                    : [$instance, ObjectState::capture($instance)];
        }

        $database = $GLOBALS['wpdb'] ?? null;

        if (!($database instanceof wpdb)) {
            throw new RuntimeException(
                'The global $wpdb is not a wpdb object: WordPress is not loaded.',
            );
        }

        $snapshot = new self(
            $filters,
            $globals,
            $objects,
            $singletons,
            $database,
            [
                'show_errors' => $database->show_errors,
                'suppress_errors' => $database->suppress_errors,
            ],
            $transaction,
        );

        if ($transaction) {
            self::query($database, 'START TRANSACTION');
            $database->insert($database->options, [
                'option_name' => self::SENTINEL,
                'option_value' => '1',
                'autoload' => 'no',
            ]);
        }

        return self::$pending = $snapshot;
    }

    /**
     * Puts the state back. Every step runs even if an earlier one fails; the
     * first failure is thrown at the end. Restoring a snapshot that was
     * restored already, or superseded by a newer one, does nothing.
     */
    public function restore(): void
    {
        if (self::$pending !== $this) {
            return;
        }

        self::$pending = null;
        $failure = null;

        // State the test controls first, so the rollback and the cache flush
        // go through WordPress as it was before the test.
        foreach (
            [
                $this->restoreHooks(...),
                $this->restoreGlobals(...),
                $this->restoreObjects(...),
                $this->rollBack(...),
                self::flushCaches(...),
                $this->restoreSingletons(...),
            ]
            as $step
        ) {
            try {
                $step();
            } catch (Throwable $e) {
                $failure ??= $e;
            }
        }

        if ($failure !== null) {
            throw $failure;
        }
    }

    /**
     * WordPress's hooks, as WordPress keeps them: a WP_Hook per hook name.
     *
     * @return array<array-key, WP_Hook>
     */
    private static function hooks(): array
    {
        $hooks = $GLOBALS['wp_filter'] ?? null;

        if (!is_array($hooks)) {
            throw new RuntimeException(
                'The global $wp_filter is not an array: WordPress is not loaded.',
            );
        }

        $checked = [];

        foreach ($hooks as $name => $hook) {
            if (!($hook instanceof WP_Hook)) {
                throw new RuntimeException(
                    sprintf(
                        'The global $wp_filter[%s] is not a WP_Hook object.',
                        $name,
                    ),
                );
            }

            $checked[$name] = $hook;
        }

        return $checked;
    }

    private function restoreHooks(): void
    {
        // Copies again, so this snapshot stays intact.
        $GLOBALS['wp_filter'] = array_map(
            static fn(WP_Hook $hook): WP_Hook => clone $hook,
            $this->filters,
        );
    }

    private function restoreGlobals(): void
    {
        foreach (array_keys($GLOBALS) as $name) {
            if (
                $name !== 'wp_filter' &&
                !array_key_exists($name, $this->globals) &&
                !in_array($name, self::SUPERGLOBALS, true) &&
                !in_array($name, self::KEPT_WHEN_NEW, true)
            ) {
                unset($GLOBALS[$name]);
            }
        }

        foreach ($this->globals as $name => $value) {
            $GLOBALS[$name] = in_array(
                $name,
                self::ARRAYS_OF_COPIED_OBJECTS,
                true,
            )
                ? self::copyMembers($value)
                : $value;
        }
    }

    private function restoreObjects(): void
    {
        foreach ($this->objects as $name => [$object, $properties]) {
            ObjectState::apply(
                $object,
                $properties,
                self::OBJECTS_RESTORED_IN_PLACE[$name],
            );
        }

        $this->database->show_errors =
            (bool) $this->databaseFlags['show_errors'];
        $this->database->suppress_errors =
            (bool) $this->databaseFlags['suppress_errors'];
    }

    /**
     * Rolls back through the database object of the snapshot, whatever the
     * test did to the global, and checks that the transaction lasted.
     */
    private function rollBack(): void
    {
        if (!$this->transaction) {
            return;
        }

        $database = $this->database;
        self::query($database, 'ROLLBACK');

        $survived = $database->get_var(
            $database->prepare(
                'SELECT COUNT(*) FROM %i WHERE option_name = %s',
                $database->options,
                self::SENTINEL,
            ),
        );

        if ((int) $survived > 0) {
            $database->delete($database->options, [
                'option_name' => self::SENTINEL,
            ]);

            throw new RuntimeException(
                'The database transaction of this test was committed, so its writes were not rolled back ' .
                    'and remain for the tests that follow. Code under test probably ran START TRANSACTION or ' .
                    'COMMIT; such a test class should override isolatesDatabase() to return false and clean up itself.',
            );
        }
    }

    /**
     * Caches of what was rolled back or restored: the object cache, and the
     * theme.json and style engine caches, which keep results computed with
     * a test's filters.
     */
    private static function flushCaches(): void
    {
        wp_cache_flush();
        wp_clean_theme_json_cache();
        \WP_Style_Engine_CSS_Rules_Store::remove_all_stores();
    }

    private function restoreSingletons(): void
    {
        foreach ($this->singletons as $class => $state) {
            if ($state === null) {
                // Created during the test: dropped, as before it.
                ObjectState::forgetSingleton($class);
            } else {
                ObjectState::apply(...$state);
            }
        }
    }

    private static function copyMembers(mixed $value): mixed
    {
        return is_array($value)
            ? array_map(
                static fn(mixed $member): mixed => is_object($member)
                    ? clone $member
                    : $member,
                $value,
            )
            : $value;
    }

    private static function query(wpdb $database, string $sql): void
    {
        if ($database->query($sql) === false) {
            throw new RuntimeException(
                sprintf('%s failed: %s', $sql, $database->last_error),
            );
        }
    }
}
