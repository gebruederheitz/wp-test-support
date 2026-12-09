<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Integration\Isolation;

use Gebruederheitz\WpTestSupport\TestCase;
use PHPUnit\Framework\Attributes\Depends;
use WP;
use WP_Query;
use WP_Rewrite;
use WP_Roles;
use WP_Scripts;
use wpdb;

/**
 * Objects WordPress changes in place are put back in place: the next test
 * sees the earlier state in the same objects.
 */
final class ObjectTest extends TestCase
{
    /** @var array<string, object> */
    private static array $objects = [];

    public static function setUpBeforeClass(): void
    {
        // The script registry exists before the first snapshot.
        wp_scripts();
    }

    public function testChangesObjects(): void
    {
        foreach (
            [
                'wp' => WP::class,
                'wp_query' => WP_Query::class,
                'wp_scripts' => WP_Scripts::class,
                'wp_rewrite' => WP_Rewrite::class,
                'wp_roles' => WP_Roles::class,
                'wpdb' => wpdb::class,
            ]
            as $name => $class
        ) {
            self::$objects[$name] = $this->globalObject($name, $class);
        }

        register_post_type('wpts_object', [
            'public' => true,
            'query_var' => 'wpts_object',
        ]);
        register_taxonomy_for_object_type('category', 'page');
        $this->globalObject('wp_query', WP_Query::class)->set(
            'wpts',
            'changed',
        );
        $this->globalObject('wpdb', wpdb::class)->suppress_errors(true);
        add_filter(
            'wp_theme_json_data_theme',
            static fn($data) => $data->update_with([
                'version' => 3,
                'settings' => ['custom' => ['wptsLeak' => 'yes']],
            ]),
        );

        $this->assertContains(
            'wpts_object',
            $this->globalObject('wp', WP::class)->public_query_vars,
        );
        $this->assertTrue(is_object_in_taxonomy('page', 'category'));
        $this->assertSame(
            'yes',
            wp_get_global_settings(['custom', 'wptsLeak']),
        );
    }

    #[Depends('testChangesObjects')]
    public function testFindsTheSameObjectsAsBefore(): void
    {
        foreach (self::$objects as $name => $object) {
            $this->assertSame(
                $object,
                $GLOBALS[$name],
                "\$$name is the same object",
            );
        }

        $this->assertNotContains(
            'wpts_object',
            $this->globalObject('wp', WP::class)->public_query_vars,
        );
        $this->assertFalse(is_object_in_taxonomy('page', 'category'));
        $this->assertSame(
            '',
            $this->globalObject('wp_query', WP_Query::class)->get('wpts'),
        );
        $this->assertFalse(
            $this->globalObject('wpdb', wpdb::class)->suppress_errors,
        );
        $custom = wp_get_global_settings(['custom']);
        $this->assertIsArray($custom);
        $this->assertArrayNotHasKey('wptsLeak', $custom);
        $this->assertArrayNotHasKey(
            'wptsLeak',
            \WP_Theme_JSON_Resolver::get_theme_data()->get_settings()[
                'custom'
            ] ?? [],
        );
    }

    /**
     * A global WordPress keeps an object in, checked to be of its class.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function globalObject(string $name, string $class): object
    {
        $object = $GLOBALS[$name] ?? null;
        $this->assertInstanceOf($class, $object, "\$$name is a $class");

        return $object;
    }
}
