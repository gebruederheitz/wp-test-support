<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Integration\Isolation;

use Gebruederheitz\WpTestSupport\TestCase;
use PHPUnit\Framework\Attributes\Depends;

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
            ['wp', 'wp_query', 'wp_scripts', 'wp_rewrite', 'wp_roles', 'wpdb']
            as $name
        ) {
            self::$objects[$name] = $GLOBALS[$name];
        }

        register_post_type('wpts_object', [
            'public' => true,
            'query_var' => 'wpts_object',
        ]);
        register_taxonomy_for_object_type('category', 'page');
        $GLOBALS['wp_query']->set('wpts', 'changed');
        $GLOBALS['wpdb']->suppress_errors(true);
        add_filter(
            'wp_theme_json_data_theme',
            static fn($data) => $data->update_with([
                'version' => 3,
                'settings' => ['custom' => ['wptsLeak' => 'yes']],
            ]),
        );

        $this->assertContains('wpts_object', $GLOBALS['wp']->public_query_vars);
        $this->assertTrue(is_object_in_taxonomy('page', 'category'));
        $this->assertSame(
            'yes',
            wp_get_global_settings()['custom']['wptsLeak'] ?? null,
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
            $GLOBALS['wp']->public_query_vars,
        );
        $this->assertFalse(is_object_in_taxonomy('page', 'category'));
        $this->assertSame('', $GLOBALS['wp_query']->get('wpts'));
        $this->assertFalse($GLOBALS['wpdb']->suppress_errors);
        $this->assertArrayNotHasKey(
            'wptsLeak',
            wp_get_global_settings()['custom'] ?? [],
        );
        $this->assertArrayNotHasKey(
            'wptsLeak',
            \WP_Theme_JSON_Resolver::get_theme_data()->get_settings()[
                'custom'
            ] ?? [],
        );
    }
}
