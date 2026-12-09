<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Integration\Isolation;

use Gebruederheitz\WpTestSupport\TestCase;
use PHPUnit\Framework\Attributes\Depends;
use WP_Block_Pattern_Categories_Registry;
use WP_Block_Patterns_Registry;
use WP_Block_Styles_Registry;
use WP_Block_Type_Registry;

/**
 * The block registries are singletons. What a test registers, unregisters
 * or replaces there is undone, in the original order; registering the same
 * block in two tests would otherwise raise "already registered".
 */
final class BlockTest extends TestCase
{
    /** @var array<string, mixed> */
    private static array $before = [];

    public static function setUpBeforeClass(): void
    {
        register_block_style('core/quote', [
            'name' => 'wpts-base',
            'label' => 'Base',
        ]);
        register_block_pattern('wpts/base', [
            'title' => 'Base',
            'content' => '<p>Base</p>',
        ]);
        register_block_pattern_category('wpts-base', ['label' => 'Base']);
        self::$before = self::registered();
    }

    public function testChangesTheRegistries(): void
    {
        $this->registerNew();
        unregister_block_type('core/paragraph');
        unregister_block_style('core/quote', 'wpts-base');
        register_block_style('core/quote', [
            'name' => 'wpts-base',
            'label' => 'Replaced',
        ]);
        unregister_block_pattern('wpts/base');
        unregister_block_pattern_category('wpts-base');

        $this->assertNotSame(self::$before, self::registered());
    }

    #[Depends('testChangesTheRegistries')]
    public function testFindsThemAsBefore(): void
    {
        $this->assertSame(self::$before, self::registered());
        $this->assertSame(
            'Base',
            WP_Block_Styles_Registry::get_instance()->get_registered(
                'core/quote',
                'wpts-base',
            )['label'] ?? null,
        );

        $this->registerNew();
    }

    private function registerNew(): void
    {
        $this->assertNotFalse(
            register_block_type('wpts/leak', [
                'render_callback' => '__return_empty_string',
            ]),
        );
        $this->assertTrue(
            register_block_style('core/quote', [
                'name' => 'wpts-leak',
                'label' => 'Leak',
            ]),
        );
        $this->assertTrue(
            register_block_pattern('wpts/leak', [
                'title' => 'Leak',
                'content' => '<p>Leak</p>',
            ]),
        );
        $this->assertTrue(
            register_block_pattern_category('wpts-leak', ['label' => 'Leak']),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function registered(): array
    {
        return [
            'types' => array_keys(
                WP_Block_Type_Registry::get_instance()->get_all_registered(),
            ),
            'quote styles' => array_keys(
                WP_Block_Styles_Registry::get_instance()->get_registered_styles_for_block(
                    'core/quote',
                ),
            ),
            'patterns' => array_column(
                WP_Block_Patterns_Registry::get_instance()->get_all_registered(),
                'name',
            ),
            'categories' => array_column(
                WP_Block_Pattern_Categories_Registry::get_instance()->get_all_registered(),
                'name',
            ),
        ];
    }
}
