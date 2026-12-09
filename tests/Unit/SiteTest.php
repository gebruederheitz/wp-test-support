<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Tests\Unit;

use Gebruederheitz\WpTestSupport\Internal\Site;
use PHPUnit\Framework\TestCase;

final class SiteTest extends TestCase
{
    /**
     * The drop-in is generated from the SQLite integration's template, so it
     * is third-party code although it lives among the test site's files; the
     * rest of the content directory is not (the plugin directory defaults to
     * a directory in it).
     */
    public function testCountsCoreTheSqliteIntegrationItsDropInAndVendorAsThirdParty(): void
    {
        $site = new Site(
            coreDirectory: '/core/',
            contentDirectory: '/tmp/site/content',
            databasePath: '/tmp/site/wordpress.sqlite',
            pluginDirectory: '/tmp/site/content/plugins',
            themeDirectories: [],
            theme: null,
            plugins: [],
            admin: false,
            autoloader: '/project/vendor/autoload.php',
            sqliteDirectory: '/cache/sqlite-database-integration',
        );

        $this->assertSame(
            [
                '/core/',
                '/cache/sqlite-database-integration',
                '/tmp/site/content/db.php',
                '/project/vendor',
            ],
            $site->thirdPartyPaths(),
        );
    }
}
