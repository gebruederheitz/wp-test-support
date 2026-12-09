<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Integration\Isolation;

use Gebruederheitz\WpTestSupport\TestCase;
use PHPUnit\Framework\Attributes\Depends;

/**
 * Inline scripts and localisation change scripts that were registered
 * before the test; they are undone as well.
 */
final class ScriptTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        // The script registry exists before the first snapshot.
        wp_scripts();
    }

    public function testAddsInlineScriptAndData(): void
    {
        wp_add_inline_script('jquery-core', 'window.wptsLeak = 1;');
        wp_localize_script('jquery-core', 'wptsLeak', ['a' => 1]);
        wp_enqueue_script('jquery-core');

        $this->assertNotFalse(wp_scripts()->get_data('jquery-core', 'after'));
    }

    #[Depends('testAddsInlineScriptAndData')]
    public function testSeesNoneOfIt(): void
    {
        $this->assertFalse(wp_scripts()->get_data('jquery-core', 'after'));
        $this->assertFalse(wp_scripts()->get_data('jquery-core', 'data'));
        $this->assertFalse(wp_script_is('jquery-core', 'enqueued'));
    }
}
