<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Integration;

use Gebruederheitz\WpTestSupport\Internal\CoreLocator;
use Gebruederheitz\WpTestSupport\TestCase;
use Gebruederheitz\WpTestSupport\WordPress;
use PHPUnit\Framework\Attributes\Depends;

final class BootTest extends TestCase
{
    public function testLoadsTheInstalledWordPressCore(): void
    {
        $this->assertTrue(WordPress::isLoaded());
        $configured = getenv('WP_TEST_SUPPORT_WORDPRESS_DIR');

        $this->assertSame(
            CoreLocator::locate($configured === false ? null : $configured),
            ABSPATH,
        );
        $this->assertSame(
            CoreLocator::version(ABSPATH),
            get_bloginfo('version'),
        );
    }

    public function testRunsOnAFreshSqliteDatabase(): void
    {
        global $wpdb;

        $this->assertSame('WP_SQLite_DB', $wpdb::class);
        $this->assertSame('sqlite', constant('DB_ENGINE'));
        $this->assertStringStartsWith(
            sys_get_temp_dir() . '/wp-test-support-',
            (string) constant('DB_PATH'),
        );
        $this->assertFileExists((string) constant('DB_PATH'));
        // Defined by the drop-in generated from db.copy.
        $this->assertIsString(constant('SQLITE_DB_DROPIN_VERSION'));
        $this->assertStringStartsWith(
            "<?php\n// Generated from db.copy by gebruederheitz/wp-test-support.",
            (string) file_get_contents(WP_CONTENT_DIR . '/db.php'),
        );
        $this->assertSame('Test Site', get_option('blogname'));
        $this->assertTrue(is_blog_installed());
    }

    public function testActivatesTheConfiguredThemeFromItsDirectory(): void
    {
        $this->assertSame('fixture-theme', get_stylesheet());
        $this->assertSame(
            realpath(__DIR__ . '/../Fixtures/themes/fixture-theme'),
            get_stylesheet_directory(),
        );
        $this->assertTrue(
            apply_filters('wpts_fixture_theme_loaded', false),
            'functions.php ran',
        );
        $this->assertSame(
            get_stylesheet_directory() . '/template-parts/greeting.php',
            locate_template('template-parts/greeting.php'),
        );
    }

    public function testKeepsCoreBundledThemesAvailable(): void
    {
        $default = wp_get_theme(WP_DEFAULT_THEME);

        $this->assertTrue($default->exists());
        $this->assertDirectoryExists($default->get_stylesheet_directory());
        $this->assertStringStartsWith(
            ABSPATH . 'wp-content/themes/',
            $default->get_stylesheet_directory(),
        );
    }

    public function testActivatesTheConfiguredPlugins(): void
    {
        $this->assertTrue(
            is_plugin_active('fixture-plugin/fixture-plugin.php'),
        );
        $this->assertSame(
            'yes',
            get_option('wpts_fixture_plugin_activated'),
            'activation hook ran',
        );
        $this->assertSame(
            realpath(__DIR__ . '/../Fixtures/plugins'),
            WP_PLUGIN_DIR,
        );
    }

    public function testLoadsTheAdmin(): void
    {
        $this->assertTrue(is_admin());
        $this->assertTrue(function_exists('add_submenu_page'));
        // Set at file scope by wp-admin/includes/file.php, without declaring
        // it global: it must still end up global.
        $descriptions = $GLOBALS['wp_file_descriptions'] ?? null;
        $this->assertIsArray($descriptions);
        $this->assertSame(
            'Theme Functions',
            $descriptions['functions.php'] ?? null,
        );
    }

    public function testRunsTheConfiguredCallbacks(): void
    {
        $this->assertTrue(
            $GLOBALS['wpts_early_hook_ran'] ?? null,
            'early hook ran on muplugins_loaded',
        );
        $this->assertTrue(
            $GLOBALS['wpts_after_load_ran'] ?? null,
            'afterLoad ran after init',
        );
    }

    public function testRecordsMailInsteadOfSendingIt(): void
    {
        $this->assertSame([], WordPress::sentMail());

        $this->assertTrue(wp_mail('someone@example.test', 'Subject', 'Body'));

        $this->assertSame(
            [
                [
                    'to' => 'someone@example.test',
                    'subject' => 'Subject',
                    'message' => 'Body',
                    'headers' => '',
                    'attachments' => [],
                ],
            ],
            array_map(
                static fn(array $mail): array => array_intersect_key(
                    $mail,
                    array_flip([
                        'to',
                        'subject',
                        'message',
                        'headers',
                        'attachments',
                    ]),
                ),
                WordPress::sentMail(),
            ),
        );
    }

    #[Depends('testRecordsMailInsteadOfSendingIt')]
    public function testStartsEachTestWithAnEmptyMailbox(): void
    {
        $this->assertSame([], WordPress::sentMail());
    }
}
