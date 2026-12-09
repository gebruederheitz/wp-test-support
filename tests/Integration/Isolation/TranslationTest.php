<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Integration\Isolation;

use Gebruederheitz\WpTestSupport\Internal\Filesystem;
use Gebruederheitz\WpTestSupport\TestCase;
use MO;
use PHPUnit\Framework\Attributes\Depends;
use Translation_Entry;

/**
 * Translation files a test loads are unloaded afterwards; WordPress keeps
 * them in $l10n and, from 6.5, in the WP_Translation_Controller singleton.
 */
final class TranslationTest extends TestCase
{
    private static string $directory;

    public static function setUpBeforeClass(): void
    {
        // .mo files, the format every supported WordPress version reads,
        // written with WordPress's own MO class.
        self::$directory =
            sys_get_temp_dir() . '/wpts-' . bin2hex(random_bytes(4));
        mkdir(self::$directory);
        self::writeMo('first.mo', ['Hello' => 'Hallo']);
        self::writeMo('second.mo', ['Bye' => 'Tschüss']);
    }

    public static function tearDownAfterClass(): void
    {
        Filesystem::remove(self::$directory);
    }

    public function testLoadsATranslation(): void
    {
        $this->assertTrue(
            load_textdomain('wpts', self::$directory . '/first.mo', 'en_US'),
        );

        $this->assertSame('Hallo', __('Hello', 'wpts'));
    }

    #[Depends('testLoadsATranslation')]
    public function testSeesOnlyItsOwnTranslations(): void
    {
        $this->assertTrue(
            load_textdomain('wpts', self::$directory . '/second.mo', 'en_US'),
        );

        $this->assertSame('Tschüss', __('Bye', 'wpts'));
        $this->assertSame(
            'Hello',
            __('Hello', 'wpts'),
            'The first test\'s file is unloaded',
        );
    }

    /**
     * @param array<string, string> $translations
     */
    private static function writeMo(string $file, array $translations): void
    {
        $mo = new MO();

        foreach ($translations as $original => $translation) {
            $mo->add_entry(
                new Translation_Entry([
                    'singular' => $original,
                    'translations' => [$translation],
                ]),
            );
        }

        $mo->export_to_file(self::$directory . '/' . $file);
    }
}
