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
 * The block registries are singletons; registering the same block in two
 * tests would raise "already registered" if the first one leaked.
 */
final class BlockTest extends TestCase
{
    public function testRegistersBlocksStylesAndPatterns(): void
    {
        $this->registerAll();

        $this->assertTrue(
            WP_Block_Type_Registry::get_instance()->is_registered('wpts/leak'),
        );
        unregister_block_type('core/paragraph');
    }

    #[Depends('testRegistersBlocksStylesAndPatterns')]
    public function testCanRegisterTheSameAgain(): void
    {
        $this->assertFalse(
            WP_Block_Type_Registry::get_instance()->is_registered('wpts/leak'),
        );
        $this->assertFalse(
            WP_Block_Styles_Registry::get_instance()->is_registered(
                'core/quote',
                'wpts-leak',
            ),
        );
        $this->assertFalse(
            WP_Block_Patterns_Registry::get_instance()->is_registered(
                'wpts/leak',
            ),
        );
        $this->assertFalse(
            WP_Block_Pattern_Categories_Registry::get_instance()->is_registered(
                'wpts-leak',
            ),
        );
        $this->assertTrue(
            WP_Block_Type_Registry::get_instance()->is_registered(
                'core/paragraph',
            ),
            'A core block unregistered in a test is back',
        );

        $this->registerAll();
    }

    private function registerAll(): void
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
}
