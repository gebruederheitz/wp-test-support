<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Integration\Isolation;

use Gebruederheitz\WpTestSupport\TestCase;
use PHPUnit\Framework\Attributes\Depends;

/**
 * Translation files a test loads are unloaded afterwards; WordPress keeps
 * them in the WP_Translation_Controller singleton as well as in $l10n.
 */
final class TranslationTest extends TestCase
{
    private const string DIRECTORY = __DIR__ . '/../../Fixtures/languages/';

    public function testLoadsATranslation(): void
    {
        $this->assertTrue(
            load_textdomain('wpts', self::DIRECTORY . 'first.mo', 'en_US'),
        );

        $this->assertSame('Hallo', __('Hello', 'wpts'));
    }

    #[Depends('testLoadsATranslation')]
    public function testSeesOnlyItsOwnTranslations(): void
    {
        $this->assertTrue(
            load_textdomain('wpts', self::DIRECTORY . 'second.mo', 'en_US'),
        );

        $this->assertSame('Tschüss', __('Bye', 'wpts'));
        $this->assertSame(
            'Hello',
            __('Hello', 'wpts'),
            'The first test\'s file is unloaded',
        );
    }
}
