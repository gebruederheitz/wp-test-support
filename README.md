# wp-test-support

Run PHPUnit integration tests against **real WordPress**, in-process, on **SQLite**: no database server, no Docker,
no hand-written stand-ins for WordPress functions. A Composer dev package for the gebruederheitz WordPress libraries.

On first use in a PHPUnit run, the package installs WordPress into a fresh temporary SQLite database, loads it into
the test process and puts WordPress state back after every test. A run with a handful of tests takes about a second.

## Requirements

- PHP and PHPUnit as required in [`composer.json`](composer.json), with the `pdo_sqlite` extension. Even as a dev
  dependency, these constraints apply to your
  whole lock file: a library adopting this package first raises its minimum PHP (`require.php` and
  `config.platform.php`) to this package's and moves its tests to the same PHPUnit major version.
- Hand-made stand-ins for WordPress functions (e.g. `add_action()` defined in a unit-test bootstrap) must not be
  loaded in the process that runs the integration tests. If they are, the setup fails and says where they are
  defined.
- WordPress core installed through Composer, usually `johnpbloch/wordpress-core` as a dev dependency. WordPress 6.4
  is the oldest version supported (see [WordPress versions](#wordpress-versions)).
- The [SQLite integration](#sqlite-integration) plugin installed through Composer, 3.1.0 or later.

## Installation

Your project requires WordPress core and the SQLite integration plugin itself, next to this package. The plugin comes
from the [WP Packages](https://wp-packages.org) repository, which Composer only reads from your own `composer.json`.
Add the repository, allow `composer/installers` (the plugin requires it) and tell it where to put the plugin, so it
doesn't create a `wp-content/` directory in your project:

```json
{
    "repositories": [
        {
            "type": "composer",
            "url": "https://repo.wp-packages.org",
            "only": ["wp-plugin/*"]
        }
    ],
    "config": {
        "allow-plugins": {
            "composer/installers": true
        }
    },
    "extra": {
        "installer-paths": {
            "vendor/wp-plugins/{$name}/": ["wp-plugin/sqlite-database-integration"]
        }
    }
}
```

```bash
composer require --dev gebruederheitz/wp-test-support johnpbloch/wordpress-core wp-plugin/sqlite-database-integration
```

From [WPackagist](https://wpackagist.org) instead, use this repository entry and require
`wpackagist-plugin/sqlite-database-integration`, which also replaces the package name in `installer-paths`:

```json
{ "type": "composer", "url": "https://wpackagist.org", "only": ["wpackagist-plugin/*"] }
```

The package finds WordPress core and the plugin wherever Composer installed them, including the
`extra.wordpress-install-dir` of `johnpbloch/wordpress-core-installer`.

## Setup

Configure WordPress in the bootstrap file of your PHPUnit configuration. This loads nothing yet: WordPress is
installed and loaded when the first test that needs it runs.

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
```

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
| `sqliteDirectory` | env `WP_TEST_SUPPORT_SQLITE_DIR` | A copy of the SQLite integration plugin on disk, instead of the one Composer installed. |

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

Keep tests that need no WordPress in a suite of their own, and run each suite in its own process: once WordPress is
loaded, it stays loaded for the rest of the process.

```xml
<!-- phpunit.xml.dist -->
<phpunit bootstrap="tests/bootstrap.php" failOnDeprecation="true" failOnNotice="true" failOnWarning="true" ...>
    <testsuites>
        <testsuite name="unit">
            <directory>tests/Unit</directory>
        </testsuite>
        <testsuite name="integration">
            <directory>tests/Integration</directory>
        </testsuite>
    </testsuites>
    <source ignoreIndirectDeprecations="true">
        <include>
            <directory>src</directory>
            <directory>templates</directory>
            <directory>tests</directory>
        </include>
    </source>
</phpunit>
```

```bash
vendor/bin/phpunit --testsuite unit && vendor/bin/phpunit --testsuite integration
```

The unit suite never loads WordPress, because only the integration tests extend this package's `TestCase`.

### Deprecations

With `ignoreIndirectDeprecations`, only the deprecations you can act on fail the run: ones raised in your code, and
ones third-party code raises when your code calls it directly (deprecated API that calls `trigger_error()` itself).
Ones that WordPress core or other third-party code raises from its own code are ignored, e.g. an older WordPress on a
newer PHP line.

PHPUnit counts all code outside `<source>` as third-party. List every directory and file of your own code there, not
just `src`: a theme's `templates/`, a plugin's main file or `includes/`, and `tests` for the helpers tests share.
Deprecations raised in code left out pass inside tests.

Calls to deprecated WordPress API aren't reported at runtime: WordPress raises those notices from its own
`_deprecated_function()` and its siblings, so they count as raised by third-party code. Leave them to static
analysis with [`phpstan/phpstan-deprecation-rules`](https://github.com/phpstan/phpstan-deprecation-rules) and the
WordPress stubs, which [`szepeviktor/phpstan-wordpress`](https://github.com/szepeviktor/phpstan-wordpress) brings.
The rules flag calls to deprecated functions, classes and methods from the stubs' `@deprecated` tags, but not
deprecated hooks, nor deprecated arguments (except where the stubs' parameter types already rule them out). PHPStan's
paths must cover your templates too:

```neon
# phpstan.neon
includes:
    - vendor/szepeviktor/phpstan-wordpress/extension.neon
    - vendor/phpstan/phpstan-deprecation-rules/rules.neon
parameters:
    paths:
        - src/
        - templates/
        - tests/
```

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
`SetupFailed` exception that lists them, and so does any exception or `wp_die()` while it loads. Such a failure is
final: every later test class in the run fails with the same exception. PHPUnit itself only watches the tests, so
without this a deprecation in your fixtures would go unnoticed. As in the PHPUnit configuration above, deprecations
that WordPress core, the SQLite integration or Composer packages raise from their own code are ignored; here, all
other code counts as yours. Inside tests, your PHPUnit configuration decides; with `WP_DEBUG` on, WordPress reports
`_doing_it_wrong()` as a notice, and calls to deprecated WordPress API as deprecations that count as its own (see
[Deprecations](#deprecations)).

PHPUnit doesn't watch your own `setUpBeforeClass()` either: errors raised there don't fail the run, and PHP prints
them to the output (deprecations an older WordPress raises from its own code on a newer PHP line included), so keep
WordPress calls in `setUp()` or the tests. Data providers run before any test, before WordPress is loaded, so they
can't call WordPress functions.

`wp_die()` throws `Gebruederheitz\WpTestSupport\Exception\WordPressDied` (with the message, `title`, `args` and
the response code as exception code) instead of ending the PHPUnit process, so it can be asserted with
`expectException()`. Mail is never sent: `wp_mail()` reports success and `WordPress::sentMail()` returns what it was
asked to send in the current test. Every HTTP request fails with a `WP_Error` (`http_request_blocked`), and WP-Cron
doesn't run.

## SQLite integration

WordPress runs on the official [SQLite integration](https://github.com/WordPress/sqlite-database-integration), which
your project requires through Composer (see [Installation](#installation)). Its version lives in your
`composer.lock`, and Dependabot or `composer update` bump it. Releases before 3.1.0, which don't take the database
file from `DB_PATH`, conflict with this package; a copy configured by hand is checked for that version too.

To use another copy, point `Config::$sqliteDirectory` or `WP_TEST_SUPPORT_SQLITE_DIR` at the plugin directory (the
one holding `db.copy`, `load.php` and `wp-includes/sqlite/db.php`). The `db.php` drop-in WordPress needs is generated
from the plugin's own `db.copy` template in a temporary `wp-content` directory on every run.

## CI

The shared workflows of [gebruederheitz/actions](https://github.com/gebruederheitz/actions) run a library's tests on
every PHP line PHP still supports (the default of `php-versions` in its `php-library-test.yml`), crossed with the
WordPress versions you list, and its linters on the versions in `.tool-versions`. A caller, with the minimum WordPress
version and a row with the lowest dependencies on your oldest PHP line:

```yaml
jobs:
  test:
    uses: gebruederheitz/actions/.github/workflows/php-library-test.yml@v1
    with:
      wordpress-versions: '["locked", "6.4"]'
      include: '[{"php": "8.3", "dependencies": "lowest"}]'
  lint:
    uses: gebruederheitz/actions/.github/workflows/php-library-lint.yml@v1
```

`locked` keeps the WordPress in your `composer.lock`; any other version switches the row to that minor through
Composer, so your `require-dev` constraint must allow it (e.g. `>=6.4`). The workflows install and adjust the
dependencies, then run `task ci:test` and `task ci:lint` from your Taskfile, which must not undo the row: no
`composer update`, no reset of `composer.json` or `composer.lock`, no deleting `vendor/` (an install is redundant).
The lint job reads both PHP and Node.js from your `.tool-versions` and runs `npm ci` next to a root
`package-lock.json` (another path through its `node-dependency-path` input). Require `test / Result` and `lint / Lint`
in branch protection: the rows' names change with the PHP list. The README of gebruederheitz/actions describes the
inputs and the task contract; this repository's [`.github/workflows/test.yml`](.github/workflows/test.yml) and
`Taskfile.yaml` are a complete example.

## WordPress versions

The package is tested against the WordPress version in `composer.lock` and against the minimum, WordPress 6.4, on
every PHP line in the CI matrix. The lock follows the latest WordPress release, as Dependabot proposes each one; the
minimum is enforced by a `conflict` entry in `composer.json` and, for a configured core directory, at runtime, and
tested in CI, down to its first release. 6.4 is also the oldest version the SQLite integration supports. Older
WordPress versions raise PHP deprecations from their own code on newer PHP lines (up to 6.5 on PHP 8.4 and later, up
to 7.0 on PHP 8.6); the setup and the recommended PHPUnit configuration ignore them.

## License

This package is released under [the MIT License](LICENSE). It bundles neither WordPress nor the SQLite integration
plugin: both are licensed GPL-2.0-or-later, and your project installs them from upstream through Composer. Running the tests loads them, together with this package and your code, in one PHP process.
