# Project log

## 2026-12-16: Stage 1

- Sandbox had no PHP: installed php8.4-cli, composer, mariadb-server and php-mysql from Debian packages.
- Composer could not download from api.github.com zipballs through the sandbox proxy (401); installed by pointing the lock's dist URLs at codeload.github.com temporarily, then restored the canonical lock.
- `bin/install-wp-tests.sh` downloads the test library from the wordpress-develop tarball on codeload.github.com (no Subversion). Newer WordPress releases are tagged `x.y.0`, older ones `x.y`; the script tries both.
- PHPUnit pinned to ^9.6 because the WordPress core test library targets PHPUnit 9 (with yoast/phpunit-polyfills); works on PHP 8.1 through 8.4.
- PHPCompatibility reports `$this` inside enum methods as a false positive; excluded for the two enum files only.
- Results: unit 93 tests / 229 assertions; integration 7 tests / 21 assertions (WordPress 7.2 + MariaDB, PHP 8.4.28); PHPCS clean.

## 2026-12-17: Stage 2

- Fresh sandbox again: reinstalled PHP 8.4, Composer, MariaDB with the same codeload.github.com lock workaround; stage 1 suite was green before any change (93/229, 7/21).
- Fixes that flip settings go through `AbstractToggleCheck`, which backs up the previous values so revert is exact. Cleanup that deletes data (database clutter) is deliberately not a "fix"; it is an explicit action in REST and WP-CLI.
- Page cache keys use the configured host from `home_url()`, not the request Host header, to avoid cache poisoning and disk filling with spoofed hosts.
- `DELETE ... JOIN ... LIMIT` is invalid in MySQL, so orphaned post meta is deleted through a bounded derived-table subquery.
- oEmbed REST routes are left alone when embeds are disabled, because the block editor's embed proxy needs them.
- WPCS's FunctionComment sniff rejects `list<T>` in `@param`; parameters use `T[]` while `@return` keeps `list<T>`.
- Integration bootstrap blocks outbound HTTP via `pre_http_request` so probes fail fast and tests stay deterministic.
- Results: unit 228 tests / 674 assertions; integration 31 tests / 178 assertions; PHPCS clean. Version bumped to 0.2.0.

## 2026-12-17 (evening): Stage 3

- Fresh sandbox once more; same apt + codeload.github.com lock workaround; stage 2 suite green before any change (228/674, 31/178).
- UI drives the existing REST v1 routes from JavaScript and admin-post handlers for the no-JavaScript path, so there is one set of business rules (`FixService`, `ScanEngine`, `DbCleaner`, `PageCacheStore`).
- Settings API pitfall: `Options::update()` also goes through the registered `sanitize_option` callback, and an unchecked checkbox is simply absent from a form post. The callback therefore only applies "missing checkbox = off" when the form marker `_wpss_form` is posted; programmatic updates (REST, CLI, one-click fixes) are untouched. Both paths have integration tests.
- Calling `do_action( 'admin_init' )` in integration tests triggers core's update checks (network); tests register the Settings API pieces directly instead.
- WPCS flags `$return` / `$class` parameter names; renamed. `Ui::size()` wraps `size_format()` which can return false.
- No browser in the sandbox: `admin.js` was syntax-checked and run in Node against a fake DOM (fix updates badge, message and buttons; request carries the REST nonce).
- Results: unit 288 tests / 959 assertions; integration 63 tests / 326 assertions; PHPCS clean. Version bumped to 0.3.0.

## 2026-12-18: Stage 4

- Fresh sandbox again (PHP 8.4.29); same apt + codeload.github.com lock workaround; stage 3 suite green before any change (288/959, 63/326).
- `ScanStore` gained `delete_by_trigger()` so demo data can be removed without touching real scans; the demo seeder labels scans with the trigger `demo`. A real scan run right after seeding diffs against the newest demo scan (it is just the previous scan of the same type); clearing the demo data avoids that.
- `uninstall.php` integration test: the WP test suite rewrites `DROP TABLE` into `DROP TEMPORARY TABLE`, so the test removes that filter, runs the real DDL, flushes the object cache (uninstall is its own request in real life) and re-activates the plugin in `tear_down` because DDL commits implicitly.
- wp-cli.phar is not downloadable from the GitHub releases URL through the sandbox proxy (404); the nightly build from `raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar` works and was used to run the real `wp shield` commands end to end.
- No Docker in the sandbox: compose, Dockerfile and scripts are only syntax/YAML-checked. CI on GitHub is the first real run of the matrix.
- Results: unit 296 tests / 1020 assertions; integration 69 tests / 394 assertions; PHPCS clean. Version 1.0.0.
- Published 2026-12-18: repo created through the browser (the GitHub connector has no repo-create endpoint; it does push, releases, contents and Actions). Topics also need the browser, and only work once the repo has a commit (an empty repo shows no About panel). The browser unticked Releases/Packages in the About dialog on its own; Releases was re-ticked. Dependabot opened its first PRs immediately (checkout 4 to 7, phpunit-polyfills 4.0.0, ...); left for review.
- First CI run on 8d2518e: 7/7 jobs green (PHPCS, unit 8.1/8.2/8.3, integration 8.1/8.2/8.3 on MySQL 8).

## 2026-12-18 — v1.1.0 upgrade with the skills library

- Fetched the agent skills index fresh (agent-skills-index, 8,943 skills) and searched it for WordPress/PHP security, performance and docs skills. Used as reference: `wp-phpstan`, `wp-performance`, `wp-plugin-directory-guidelines` (WordPress/agent-skills) and `wp-guard` (amelnagdy/guard-skills).
- PHPStan 2 at level 8 with `szepeviktor/phpstan-wordpress` and `php-stubs/wp-cli-stubs`; `treatPhpDocTypesAsCertain: false` because WordPress filters can return anything, so defensive runtime checks stay. New CI job and `composer analyse`.
- Real bugs it found, each with a regression test: action callbacks returning values (Notifier, PageCache now register void `on_*` callbacks); `preg_replace()` with `/u` returns null on invalid UTF-8, so `trim( null )` raised a PHP 8.1 deprecation in the cache exclusion sanitiser; `DemoSeeder` kept going with id 0 when the insert failed (missing tables) and the CLI then called `min()`/`max()` on an empty array.
- wp-guard self-check over output escaping, request handling, `$wpdb` usage, options autoload: nothing new to fix.
- Page cache sends `Server-Timing: wpss-cache;desc="hit|miss|bypass";dur=…` (appended, not replacing other metrics).
- `readme.txt` in WordPress.org format with External services disclosure; `tests/unit/Meta/ReadmeTest.php` keeps it in step with the plugin header. Not changed: Guideline 17 discourages "WP" at the start of a directory name; renaming the plugin is a public decision for Mamad.
- Results: unit 308 tests / 1058 assertions; integration 69 tests / 394 assertions (WP 7.2 + MariaDB, PHP 8.4.29); PHPCS clean; PHPStan level 8 no errors. Version 1.1.0.

## 2026-12-19 — v1.2.0 with 20 skills from the skills library

- Mamad asked for a wide set of skills (not one or two). 20 skills installed outside the repo and applied; the README "Built with skills" table lists each with its source and what it changed.
- Security: IPv6 lockout bucket per /64 (`wpss_login_ipv6_prefix`). CI: actions pinned to SHAs, persist-credentials false, composer/npm audit, js job, multisite integration job, pcov coverage on 8.3.
- Multisite uninstall loops `get_sites()` and clears `_site_transient_wpss_*`; a multisite run of the old uninstall failed 2 tests.
- REST `/settings` JSON schema (`Options::json_schema()`); `wp shield db clean --dry-run`; admin modules only when `is_admin()`.
- A11y/UI: aria-describedby on Fix/Undo, real notice dismiss button, aria-busy, focus management, tabular numbers.
- Playground `blueprint.json` verified with the Playground CLI (active, 8 scans).
- Dependabot #3 (wp-cli-stubs 3): stubs now type `WP_CLI::error()` as never, so the dead `return;` lines were removed; merged after CI went green.
- Results (PHP 8.4.29, WP latest, MariaDB): unit 325 tests / 1164 assertions; integration 76 / 423 (single site) and 76 / 426 (multisite); JS 7/7; PHPCS clean; PHPStan level 8 no errors. Version 1.2.0.
