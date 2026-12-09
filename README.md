# wp-test-support

Run PHPUnit integration tests against **real WordPress**, in-process, on **SQLite**: no database server, no Docker,
no hand-written stand-ins for WordPress functions. A Composer dev package for the gebruederheitz WordPress libraries.

Once per PHPUnit run, the package installs WordPress into a fresh temporary SQLite database, loads it into the test
process and puts WordPress state back after every test. A run with a handful of tests takes about a second.

## Requirements

- PHP and PHPUnit as required in [`composer.json`](composer.json), with the `pdo_sqlite`, `zip` and `openssl`
  extensions, and `allow_url_fopen` on for the download. Even as a dev dependency, these constraints apply to your
  whole lock file: a library adopting this package first raises its minimum PHP (`require.php` and
  `config.platform.php`) to this package's and moves its tests to the same PHPUnit major version.
- Hand-made stand-ins for WordPress functions (e.g. `add_action()` defined in a unit-test bootstrap) must not be
  loaded in the process that runs the integration tests. If they are, the setup fails and says where they are
  defined.
- WordPress core installed through Composer, usually `johnpbloch/wordpress-core` as a dev dependency. WordPress 6.4
  is the oldest version supported (see [WordPress versions](#wordpress-versions)).
- Network access on the first run, to download the SQLite integration (see [SQLite integration](#sqlite-integration)).

## Installation

```bash
composer require --dev gebruederheitz/wp-test-support johnpbloch/wordpress-core
```

The package finds WordPress core wherever Composer installed it, including the `extra.wordpress-install-dir` of
`johnpbloch/wordpress-core-installer`.

## Setup

Configure WordPress in the bootstrap file of your integration tests' PHPUnit configuration, and load it there:

```php
// tests/bootstrap.php
use Gebruederheitz\WpTestSupport\Config;
use Gebruederheitz\WpTestSupport\WordPress;

require __DIR__ . '/../vendor/autoload.php';

WordPress::configure(
    new Config(
        themeDirectories: [__DIR__ . '/Fixtures/themes'],
        theme: 'my-fixture-theme',
        admin: true,
    ),
);
WordPress::boot();
```

Without `WordPress::boot()`, WordPress is installed and loaded when the first test that needs it runs; but then
PHPUnit can't tell which deprecations are yours (see [Unit and integration suites](#unit-and-integration-suites)).

Every argument is optional:

| Argument | Default | Purpose |
|---|---|---|
| `wordPressDirectory` | env `WP_TEST_SUPPORT_WORDPRESS_DIR`, else Composer's `johnpbloch/wordpress-core` | WordPress core to load. |
| `themeDirectories` | `[]` | Directories holding fixture themes, registered with `register_theme_directory()`. Core's bundled themes are always available, e.g. as parent themes. |
| `theme` | the version's default theme | Theme (directory name) to activate. |
| `pluginDirectory` | an empty directory | `WP_PLUGIN_DIR`, for fixture plugins. |
| `plugins` | `[]` | Plugins to activate during the install, relative to `pluginDirectory` (`'demo/demo.php'`). Their activation hooks run. |
| `admin` | `false` | Load WordPress as an admin request: `WP_ADMIN` is set and `wp-admin/includes/admin.php` is loaded. WordPress's own admin menu (`wp-admin/menu.php`) is not built and no screen is set: fire `admin_menu` in the test. |
| `beforeLoad` | – | Closure run before `wp-settings.php`. Only the plugin API is loaded: use `add_action()` / `add_filter()` to act on hooks that fire while WordPress loads. |
| `afterLoad` | – | Closure run once WordPress is loaded (after `init` and `wp_loaded`). |
| `sqliteDirectory` | env `WP_TEST_SUPPORT_SQLITE_DIR` | A copy of the SQLite integration plugin on disk, instead of the download. |
| `cacheDirectory` | `vendor/.cache/wp-test-support` | Where the downloaded SQLite integration is kept. |

To act on a hook that fires while WordPress loads, add it before the load:

```php
new Config(
    beforeLoad: static function (): void {
        add_action('plugins_loaded', static function (): void {
            MyLibrary::register();
        });
    },
);
```

The install (theme switch, plugin activation) runs in a separate process, so `beforeLoad` and `afterLoad` don't run
there. Variables that fixture themes and plugins create at the top level of their files stay local to the loader;
declare them `global` if WordPress code reads them as globals.

### Unit and integration suites

Give the integration tests a PHPUnit configuration of their own, whose bootstrap loads WordPress, and keep tests that
need no WordPress in another one. Once WordPress is loaded, it stays loaded for the rest of the process.

```xml
<!-- phpunit.xml.dist: the integration tests -->
<phpunit bootstrap="tests/bootstrap.php" failOnDeprecation="true" failOnNotice="true" failOnWarning="true" ...>
    <testsuites>
        <testsuite name="integration">
            <directory>tests/Integration</directory>
        </testsuite>
    </testsuites>
    <source ignoreIndirectDeprecations="true">
        <include>
            <directory>src</directory>
            <directory>tests</directory>
        </include>
        <deprecationTrigger>
            <function>_deprecated_function</function>
            <function>_deprecated_argument</function>
            <function>_deprecated_hook</function>
            <function>_deprecated_file</function>
            <function>_deprecated_class</function>
            <function>_deprecated_constructor</function>
            <function>wp_trigger_error</function>
        </deprecationTrigger>
    </source>
</phpunit>
```

```xml
<!-- phpunit.unit.xml.dist: the unit tests, without WordPress -->
<phpunit bootstrap="vendor/autoload.php" failOnDeprecation="true" failOnNotice="true" failOnWarning="true" ...>
    <testsuites>
        <testsuite name="unit">
            <directory>tests/Unit</directory>
        </testsuite>
    </testsuites>
    <source ignoreIndirectDeprecations="true">
        <include>
            <directory>src</directory>
            <directory>tests</directory>
        </include>
    </source>
</phpunit>
```

```bash
vendor/bin/phpunit --configuration phpunit.unit.xml.dist && vendor/bin/phpunit
```

Only the deprecations you can act on fail the run: ones raised in your code (`<source>`), and ones raised by code
your code calls, such as deprecated WordPress API. `ignoreIndirectDeprecations` ignores the ones WordPress core or
other third-party code raises from its own code, e.g. an older WordPress on a newer PHP line. WordPress raises its
deprecation notices through `_deprecated_function()` and its siblings; as deprecation triggers, they make PHPUnit
attribute a notice to the code that called the deprecated API rather than to WordPress. PHPUnit only accepts them if
they are declared once the bootstrap has run: hence `WordPress::boot()` in the bootstrap, and the unit tests in a
configuration without them. One gap remains: when WordPress applies a deprecated hook, the callback your code hooked
into it isn't on the call stack, so PHPUnit ignores that `_deprecated_hook()` notice.

## Writing an integration test

Extend `Gebruederheitz\WpTestSupport\TestCase` and use WordPress as it is:

```php
use Gebruederheitz\WpTestSupport\TestCase;

final class HelpPageTest extends TestCase
{
    public function testAddsTheHelpPageToTheAppearanceMenu(): void
    {
        wp_set_current_user(1); // the administrator created by the install

        (new HelpPage())->register();
        do_action('admin_menu');

        $this->assertContains('help', array_column($GLOBALS['submenu']['themes.php'], 2));
    }
}
```

If your tests already have a base class, use the trait `Gebruederheitz\WpTestSupport\IsolatesWordPressState` in it
instead.

### What is reset after each test

The package takes a snapshot before each test (before `setUp()`) and restores it after the test (after
`tearDown()`, or before the next test if a `tearDown()` threw):

- **Hooks:** every filter and action added or removed, and the counts behind `did_action()` and `doing_filter()`.
- **The database:** each test runs in a transaction that is rolled back, and the object cache and the theme.json
  and style engine caches are flushed. If the code under test commits the transaction (its own `START TRANSACTION`
  or `COMMIT`), the test fails, because its writes would stay for the tests after it. Override `isolatesDatabase()`
  to return `false` for a test class that must commit, and clean up in it yourself. To detect such a commit, each
  test's transaction holds an extra row in the options table (`_wp_test_support_transaction`, not autoloaded); a
  test that counts or lists option rows sees it.
- **Globals:** every global is put back to its value before the test, and globals the test created are removed
  (superglobals stay). That covers the current user, admin menus, post types, taxonomies, meta, sidebars, menus,
  image sizes, theme features, shortcodes, the Settings API, `$_GET`, `$_POST` and the rest of the request.
- **Objects WordPress changes in place,** restored in place (the same objects, with their earlier properties):
  scripts and styles (inline scripts and localised data included), script modules, roles, rewrite rules, `$wp`
  (query vars), the main query, interactivity, widgets, embeds, the locale, the text domain registry; post type and
  taxonomy objects; `$wpdb`'s error display settings.
- **Registries kept in singletons:** block types, block styles, patterns, pattern categories, block bindings,
  block templates, block supports, font collections, icons, abilities and loaded translation files, whether a test
  added, removed or replaced entries.
- **REST:** each test starts without a REST server, so the first `rest_get_server()` or `rest_do_request()` in a
  test fires `rest_api_init` and registers that test's routes.
- **Mail:** `WordPress::sentMail()` lists the mail of the current test only.

Every other object a global holds keeps its identity: a global that a test reassigns is restored, but changes made
inside the object are not. Not reset:

- constants, static variables and properties, and defined functions and classes;
- changes inside objects held by the registries above (e.g. a property of a registered `WP_Block_Type`), oEmbed
  providers, the screen and its help tabs, capabilities added to a user object, and counters such as
  `wp_unique_id()`;
- singletons of your own. One that adds hooks in its constructor loses them after the first test, while the
  instance lives on. Reset it in `tearDown()` (`resetInstance()` with `gebruederheitz/simple-singleton` 2.x), so
  the next test builds a new one;
- globals set and hooks added by a file a test loads with `require_once`: they are removed after that test, and the
  file isn't loaded again, while its functions stay defined. Load such files with `admin: true` (for the admin
  includes) or in `Config::$afterLoad` (a few core files that set globals this way are handled);
- state created in `setUpBeforeClass()`, which runs before the first snapshot and becomes part of it for that class
  and every class after it;
- the active theme: switching themes in a test isn't fully undone, because WordPress caches theme lookups in static
  variables and constants. Use one theme per test run.

### Strictness

Any PHP error, warning, notice or deprecation raised while WordPress installs or loads fails the setup with a
`SetupFailed` exception that lists them, and so does any exception or `wp_die()` while it loads. Booted in the
bootstrap, such a failure stops the run with PHPUnit's "Error in bootstrap script"; booted by the first test, it is
final: every later test class in the run fails with the same exception. PHPUnit itself only watches the tests, so
without this a deprecation in your fixtures would go unnoticed. As in the PHPUnit configuration above, deprecations
that WordPress core, the SQLite integration or Composer packages raise from their own code are ignored; calls from
your code to deprecated WordPress API are not. Inside tests, your PHPUnit
configuration decides; with `WP_DEBUG` on, WordPress reports `_doing_it_wrong()` and deprecated calls as notices
and deprecations.

PHPUnit doesn't watch your own `setUpBeforeClass()` either: errors raised there pass unnoticed, so keep WordPress
calls in `setUp()` or the tests. Data providers run before any test: they can call WordPress functions only if the
bootstrap loads WordPress.

`wp_die()` throws `Gebruederheitz\WpTestSupport\Exception\WordPressDied` (with the message, `title`, `args` and
the response code as exception code) instead of ending the PHPUnit process, so it can be asserted with
`expectException()`. Mail is never sent: `wp_mail()` reports success and `WordPress::sentMail()` returns what it was
asked to send in the current test. Every HTTP request fails with a `WP_Error` (`http_request_blocked`), and WP-Cron
doesn't run.

## SQLite integration

WordPress runs on the official [SQLite integration](https://github.com/WordPress/sqlite-database-integration). The
package pins one release (`VERSION` and `SHA256` in [`src/Sqlite/SqliteIntegration.php`](src/Sqlite/SqliteIntegration.php)),
downloads it from GitHub on the first run, checks its SHA-256 checksum and keeps it in the cache directory
(`vendor/.cache/wp-test-support`). When an update of this package pins another release, the next run downloads it
and removes the older ones. In CI, cache that directory in a step of its own (see [CI](#ci)).

The download uses PHP's own HTTP client, which ignores `HTTPS_PROXY`. To work offline, behind a proxy, or with
another copy, point `Config::$sqliteDirectory` or `WP_TEST_SUPPORT_SQLITE_DIR` at an
extracted plugin directory (the one holding `db.copy` and `wp-includes/sqlite/db.php`). The `db.php` drop-in
WordPress needs is generated from the plugin's own `db.copy` template in a temporary `wp-content` directory on every run.

## CI

Run the integration suite once per WordPress version by changing the core dependency before the tests. In a GitHub
Actions matrix:

```yaml
strategy:
  matrix:
    php: ['8.3', '8.4']
    wordpress: ['locked', '6.4']
steps:
  # ... checkout, PHP, Composer cache, composer install
  - name: Use WordPress ${{ matrix.wordpress }}
    if: matrix.wordpress != 'locked'
    run: composer require --dev --no-interaction --update-with-all-dependencies "johnpbloch/wordpress-core:${{ matrix.wordpress }}.*"
  # The SQLite integration, keyed on the file that pins its version.
  - uses: actions/cache@v6
    with:
      path: vendor/.cache/wp-test-support
      key: wp-test-support-sqlite-${{ hashFiles('vendor/gebruederheitz/wp-test-support/src/Sqlite/SqliteIntegration.php') }}
  - run: vendor/bin/phpunit
```

A cache of `vendor/` alone isn't enough: it is saved once per `composer.lock`, possibly by a job that never ran the
integration tests and so holds no download.

This repository's own workflow, [`.github/workflows/test.yml`](.github/workflows/test.yml), is a complete example.

## WordPress versions

The package is tested against the WordPress version in `composer.lock` and against the minimum, WordPress 6.4, on
every PHP line in the CI matrix. 6.4 is also the oldest version the SQLite integration supports. Older WordPress
versions raise PHP deprecations from their own code on newer PHP lines (up to 6.5 on PHP 8.4 and later, up to 7.0
on PHP 8.6); the setup and the recommended PHPUnit configuration ignore them.

## License

This package is released under [the MIT License](LICENSE). It bundles neither WordPress nor the SQLite integration
plugin: both are licensed GPL-2.0-or-later and are installed from upstream (WordPress through Composer, the plugin as
its release download). Running the tests loads them, together with this package and your code, in one PHP process.
