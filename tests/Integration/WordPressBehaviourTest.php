<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Integration;

use Gebruederheitz\WpTestSupport\Exception\WordPressDied;
use Gebruederheitz\WpTestSupport\TestCase;
use PHPUnit\Framework\Attributes\Depends;
use WP_Error;

/**
 * How WordPress behaves differently in tests: wp_die() throws, requests stay
 * in the process, and script, style and settings registrations are undone.
 */
final class WordPressBehaviourTest extends TestCase
{
    public function testWpDieThrowsInsteadOfEndingTheProcess(): void
    {
        $this->expectException(WordPressDied::class);
        $this->expectExceptionMessage('Nope');
        $this->expectExceptionCode(403);

        try {
            wp_die('Nope', 'Stopped', ['response' => 403]);
        } catch (WordPressDied $e) {
            $this->assertSame('Stopped', $e->title);
            $this->assertSame(['response' => 403], $e->args);

            throw $e;
        }
    }

    public function testWpDieWithAnErrorObjectUsesItsMessage(): void
    {
        $this->expectException(WordPressDied::class);
        $this->expectExceptionMessage('Broken');

        wp_die(new WP_Error('broken', 'Broken'));
    }

    public function testBlocksHttpRequestsToAnyHost(): void
    {
        foreach (['http://example.test/', 'https://wordpress.org/'] as $url) {
            $response = wp_remote_get($url);

            $this->assertInstanceOf(WP_Error::class, $response);
            $this->assertSame(
                'http_request_blocked',
                $response->get_error_code(),
            );
        }
    }

    public function testRegistersScriptsAndSettings(): void
    {
        wp_enqueue_script('wpts-script', 'https://example.test/script.js');
        wp_enqueue_style('wpts-style', 'https://example.test/style.css');
        register_setting('general', 'wpts_setting');
        add_settings_section(
            'wpts_section',
            'Section',
            '__return_null',
            'general',
        );
        add_settings_error('general', 'wpts_error', 'Something');
        $_COOKIE['wpts'] = '1';

        $this->assertTrue(wp_script_is('wpts-script', 'enqueued'));
        $this->assertTrue(wp_style_is('wpts-style', 'enqueued'));
    }

    #[Depends('testRegistersScriptsAndSettings')]
    public function testFindsNoScriptsOrSettingsFromThePreviousTest(): void
    {
        $this->assertFalse(wp_script_is('wpts-script', 'registered'));
        $this->assertFalse(wp_style_is('wpts-style', 'registered'));
        $this->assertArrayNotHasKey('wpts_setting', get_registered_settings());
        $sections = $GLOBALS['wp_settings_sections'] ?? [];
        $this->assertIsArray($sections);
        $general = $sections['general'] ?? [];
        $this->assertIsArray($general);
        $this->assertArrayNotHasKey('wpts_section', $general);
        $this->assertSame([], get_settings_errors('general'));
        $this->assertArrayNotHasKey('wpts', $_COOKIE);
    }
}
