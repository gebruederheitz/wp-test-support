# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

`gebruederheitz/wp-test-support` is a Composer **dev** package that lets the gebruederheitz WordPress libraries run
PHPUnit integration tests against real WordPress, in-process, on SQLite. Root namespace
`Gebruederheitz\WpTestSupport\` → `src/`. The README is the user documentation; keep it in step with the public API.

Public API: `Config`, `WordPress` (`configure()`, `boot()`, `isLoaded()`, `sentMail()`), `TestCase`, the trait
`IsolatesWordPressState`, `Exception\SetupFailed`, `Exception\WordPressDied`, and `Sqlite\SqliteIntegration` (its
version pin). Everything in `src/Internal/` is `@internal` and may change in any release.

## Licence constraint

The package is MIT. **Never commit WordPress core files, files of the SQLite integration plugin (including its
`db.copy` drop-in template), or code from wordpress-develop's test framework (`wp-phpunit`)**, copied or modified:
they are GPL, and GPL code can't be relicensed as MIT. The `db.php` drop-in is generated at runtime from the installed plugin's `db.copy`
(`SqliteIntegration::writeDropIn()`, into the temp `wp-content`), and the per-test isolation is written against
WordPress's public API without the upstream test framework as a source. Use the plugin's built release (the GitHub
release zip), not its source tree, where `wp-includes/database` is a symlink into another package. Composite actions
are our own YAML; don't paste upstream scripts (e.g. `wp-setup.sh`) into them.

## Commands

Tooling runs through [go-task](https://taskfile.dev) (`Taskfile.yaml`). Node and PHP versions are pinned in
`.tool-versions` (asdf; resolved from `util/` too).

```bash
task install    # composer install + npm install in util/
task test       # php -l, then the unit suite, then the integration suite (separate processes)
task lint       # prettier check on src/, resources/, tests/ + phpstan
task prettier   # prettier --write on the same paths
task release    # lint, then release-it (see Releases)
vendor/bin/phpunit --filter BlockTest                    # integration suite (phpunit.xml.dist)
vendor/bin/phpunit -c phpunit.unit.xml.dist             # unit suite
WP_TEST_SUPPORT_WORDPRESS_DIR=/path/to/other/core vendor/bin/phpunit  # another WordPress
```

CI (`.github/workflows/test.yml`) runs `task test` on every supported PHP line × {WordPress in `composer.lock`,
the minimum WordPress version}, and `task lint` on the versions in `.tool-versions`.

## PHP versions

- **Minimum supported:** `require.php` in `composer.json`; `config.platform.php` matches it, and the CI `php` matrix
  starts there. Raise them together. Code in `src/` and `resources/` must run on the minimum (e.g. no
  `new Foo()->bar()` without parentheses before PHP 8.4); prettier reads the version from `composer.json`.
- **Development:** `.tool-versions`.

## Architecture

- `WordPress::boot()` (called from `tests/bootstrap.php`, or else from the `#[BeforeClass]` hook of
  `IsolatesWordPressState`; once per process) resolves
  core (`Internal\CoreLocator`: config → env → `Composer\InstalledVersions`), the SQLite integration
  (`Sqlite\SqliteIntegration`: pinned GitHub release, SHA-256 checked, cached in `vendor/.cache/wp-test-support`),
  creates a temp dir with `content/` (`WP_CONTENT_DIR`, `db.php` generated from `db.copy`) and the database file, runs the install
  subprocess, then loads WordPress in-process. Any `Throwable` is wrapped in `SetupFailed`, memoised and rethrown:
  a half-loaded WordPress can't be loaded again. `Internal\FunctionConflicts` refuses to load when WordPress
  functions (not pluggable ones) are already defined, e.g. unit-test stand-ins.
- `resources/install.php` + `Internal\Installer` run `wp_install()`, `switch_theme()` and `activate_plugin()` in a
  subprocess (WordPress must be in installing mode for that). Success is the exact line `Installer::SUCCESS`; any
  other output or exit code fails the setup (a `wp_die()` there exits 0 with HTML). `Internal\Site` is the
  JSON-serialisable description both sides share; it defines the `wp-config.php` constants and the early hooks
  (theme roots on `muplugins_loaded`, no mail, every HTTP request blocked).
- `Internal\Loader` requires `wp-includes/plugin.php` before `wp-settings.php` (which loads it with `require_once`),
  so early hooks and `Config::$beforeLoad` use plain `add_action()`. The test process also routes every `wp_die()`
  handler to `Exception\WordPressDied`.
- `Internal\Loader` includes `wp-settings.php` from inside a function (PHPUnit includes bootstraps from a method, so
  there is no global scope to use). It declares `$table_prefix` global (older WordPress reads it as a local) and
  copies variables WordPress files leave in the local scope to `$GLOBALS` afterwards.
- `Internal\ErrorCollector` turns any PHP error/deprecation during install or load into `SetupFailed`: PHPUnit's
  error handler is only active inside tests, so they would otherwise pass silently. Like `ignoreIndirectDeprecations`,
  it ignores deprecations raised in third-party code (`Site::thirdPartyDirectories()`: core, the SQLite integration,
  Composer's vendor directory) when called from there too, skipping WordPress's `_deprecated_*()` frames, so calls
  to deprecated WordPress API from first-party code still fail.
- Deprecations (decision on epic #1): `phpunit.xml.dist` ignores indirect deprecations and lists WordPress's
  deprecation functions as `<deprecationTrigger>`s. PHPUnit drops triggers that aren't declared after the bootstrap,
  so `tests/bootstrap.php` boots WordPress and the unit suite has its own `phpunit.unit.xml.dist`. The PHPUnit
  constraint's floor is the first release whose classification passes `DeprecationReportingTest` (earlier 12.5
  releases count PHP deprecations in third-party code called from ours as direct).
- `IsolatesWordPressState` snapshots before `setUp()` and restores after `tearDown()` via `Internal\StateSnapshot`
  (an un-restored snapshot is restored before the next is taken): cloned `WP_Hook`s; every global by value, with
  globals added during the test unset (superglobals and a few `require_once`-created core globals excepted); the
  objects WordPress changes in place restored in place through `Internal\ObjectState` (bound closures reading and
  writing all properties); post type and taxonomy objects copied; core singleton registries (incl. `WP_Translation_Controller`) restored wholesale
  (ones created during the test dropped); `$wp_rest_server` dropped at the start of each test; and a database
  transaction with a sentinel row that must not survive the rollback. Restore order: hooks, globals, objects, then
  the rollback through the snapshot's `$wpdb`, cache flushes, singletons; every step runs, the first failure is
  rethrown. The temp directory is removed by a shutdown function registered from a shutdown function (so it runs
  after WordPress's own); directories a day old are swept on boot.

## Tests

`phpunit.xml.dist` (integration) and `phpunit.unit.xml.dist` (unit) share the strict settings used across the
libraries (deprecations, notices, warnings and risky tests fail; deprecations only when first-party, see
Architecture).

- `tests/Unit/`: logic that runs without WordPress (locator, SQLite download/verify/extract with an injected
  downloader, which deprecations `ErrorCollector` ignores).
- `tests/Integration/`: boots WordPress through the package itself with the fixtures in `tests/Fixtures/` (a classic
  theme, a plugin with an activation hook and an admin page). `SetupFailureTest` runs broken configurations in
  subprocesses (`tests/Fixtures/processes/boot.php`), since WordPress loads only once per process.
  `DeprecationReportingTest` runs the fixture suite `tests/Fixtures/deprecations/` with `phpunit.xml.dist` in a
  subprocess and pins which deprecations are reported and which are ignored.
  `tests/Integration/Isolation/` pairs a test that changes state with a `#[Depends]` test that must not see it;
  every restore mechanism has such a pair (check by disabling the mechanism: its pair must fail). Tests that take
  snapshots of their own (`SnapshotTest`) set up their state in `setUpBeforeClass()`, because taking a snapshot
  first restores the one the test case took.

## Releases and commits

- Commit messages follow Conventional Commits (`feat:`, `fix:`, `chore:`, `docs:`, `style:`, `test:`, `ci:`).
- `task release` runs release-it from `util/` (config `util/.release-it.yaml`): it must run on `main`, asks for the
  version, bumps `util/package.json`, commits, tags, **pushes** and opens a GitHub release in the browser. Only run it
  when the user asks for a release. Composer versions come from the git tags.
- Bumping the SQLite integration: change `VERSION` and `SHA256` in `src/Sqlite/SqliteIntegration.php` together (the
  checksum GitHub lists for the release asset `plugin-sqlite-database-integration.zip`), then run the suites.
