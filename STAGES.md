# Build stages

WP Shield & Speed is built in four stages. Every stage must end with green tests and a clean PHPCS run.

| # | Stage | Status |
|---|-------|--------|
| 1 | Architecture + backend core | ✅ done (2026-12-16) |
| 2 | Key feature layer: full security checks + fixes, performance toolkit, scheduler + scan engine + scoring, REST + WP-CLI | ✅ done (2026-12-17) |
| 3 | Admin UI: dashboard, findings, history, settings | ✅ done (2026-12-17) |
| 4 | Full tests, demo seed, Docker, README, CI, licence → publish | ✅ done (2026-12-18); published, CI green |

## Stage 1: Architecture + backend core ✅

- Plugin bootstrap (`wp-shield-speed.php`) with PHP version guard, Composer autoload and a no-Composer PSR-4 fallback.
- Service container (`Core\Container`) with lazy shared services and circular-dependency detection.
- Module contract (`Core\ModuleInterface`) and composition root (`Plugin`), activation/deactivation (`Core\Lifecycle`).
- `Core\Environment` wrapper around constants/ini so checks are unit-testable.
- Typed settings model (`Settings\Options`): schema with bool/int(min,max)/enum/string_list types, defaults, sanitisation, single autoloaded option.
- DB schema (`Database\Schema`): `wpss_scans` and `wpss_findings` tables; versioned `Database\Migrator` using dbDelta, never downgrades.
- Check/fix contracts: `CheckInterface`, `FixableInterface`, `CheckResult`, `FixResult`, `Severity` (weights), `Status`, `CheckRegistry` (id validation, category filter, exception isolation, `wpss_register_checks` hook).
- First security checks: core version (from WP's own update data), file editor (fixable), XML-RPC (fixable), debug exposure, default `admin` user, table prefix.
- `Modules\Hardening` applies the reversible toggles (DISALLOW_FILE_EDIT, XML-RPC + pingback methods/header).
- `uninstall.php` drops tables, options and cron hook.
- Tooling: PHPUnit 9.6 + Brain Monkey (unit), WP core test library via `bin/install-wp-tests.sh` (integration), PHPCS with WPCS 3 + PHPCompatibilityWP.

Test results at the end of stage 1 (run in the sandbox, PHP 8.4.28, WordPress 7.2, MariaDB):
- Unit: 93 tests, 229 assertions, all passing.
- Integration: 7 tests, 21 assertions, all passing.
- PHPCS (WordPress standard): 0 errors, 0 warnings.

## Stage 2: Key feature layer ✅

**Security checks (14 total, 6 fixable):** core version, plugin updates, theme updates, core file integrity (api.wordpress.org checksums, cached 24 h, locale → en_US fallback, wp-content skipped, modified = critical), file editor*, XML-RPC*, user enumeration*, login limiting*, security headers* (probes the home page; HSTS stays opt-in), debug exposure, default `admin` user, table prefix, directory listing* (probes uploads; fix adds a marked `index.php`, revert removes only that file), file permissions (advisory: world-writable paths, world-readable wp-config.php).

**Performance checks (8 total, 4 fixable):** page cache* (also detects another `advanced-cache.php`), persistent object cache, asset tweaks* (emojis, oEmbed discovery, `ver=` query strings), lazy-loading*, Heartbeat*, autoloaded options size, database clutter, home page response time + HTML weight probe.

\* = one-click fix. `AbstractToggleCheck` stores the previous setting values in `wpss_fix_backups`, so every revert restores exactly what was there before.

**Runtime modules:** `Hardening` (adds author-ID scan redirect, REST users list hidden from non-`list_users`, oEmbed author stripped), `LoginProtection` + `Security\LoginGuard` (per-IP counter in transients, IP hashed with the auth salt, REMOTE_ADDR only unless `wpss_client_ip` filter), `SecurityHeaders`, `PageCache` (disk cache under `wp-content/cache/wpss/{host}`; bypass for non-GET, logged-in/cart/comment cookies, query strings except utm/fbclid/gclid, system paths, feeds, user exclusions with wildcards, 404/search/preview/password posts, DONOTCACHEPAGE, Set-Cookie, non-HTML; host taken from `home_url()`, never the Host header; atomic writes; flushed on content/theme/plugin/settings changes), `Assets` (emojis, embeds, query strings, defer/async with exclusions and inline-script safety, forced native lazy-load), `Heartbeat` (slow / off on front end / off except post editor), `Scheduler`, `Notifier`, `RestController`.

**Scan engine:** `ScanEngine` runs full/security/performance scans behind a 10-minute lock, builds `Finding`s, scores them with `Scorer` (category = 100 − Σ penalty; penalty = `Severity::weight()` for fail, half rounded up for warn; overall = security 60 % / performance 40 %; grades A ≥ 90, B ≥ 80, C ≥ 70, D ≥ 60, F), diffs against the previous scan of the same type (`Diff`: added / resolved / persisting / score delta), stores via `WpdbScanStore`, prunes to `scan.history_limit`, fires `wpss_scan_completed`. Failures mark the scan failed and release the lock.

**Scheduling:** WP-Cron event `wpss_scheduled_scan` kept in sync with `scan.schedule`; fallback without Action Scheduler: when WP-Cron is disabled or more than an hour late and a scan is overdue, it runs at shutdown of an administrator's dashboard request. `Notifier` e-mails the admin with `wp_mail()` only for automatic scans with new problems or a lower grade, and only when `scan.email_notice` is on.

**REST (`/wp-json/wp-shield-speed/v1`, all routes need `manage_options`, filterable via `wpss_capability`):** `GET/POST /scans`, `GET /scans/latest`, `GET /scans/{id}`, `GET /checks` (`?category=`, `?run=1`), `POST /checks/{id}/fix|revert`, `GET/POST /settings`, `GET /cache`, `POST /cache/flush`, `GET /database`, `POST /database/clean`.

**WP-CLI:** `wp shield scan [--type] [--format] [--problems]`, `wp shield fix <id>... [--all] [--revert]`, `wp shield checks`, `wp shield history`, `wp shield cache flush|status`, `wp shield db stats|clean`.

Test results at the end of stage 2 (run in the sandbox, PHP 8.4.28, WordPress 7.2, MariaDB):
- Unit: 228 tests, 674 assertions, all passing.
- Integration: 31 tests, 178 assertions, all passing (outbound HTTP is blocked in the suite; checksum and REST tests use real WordPress APIs).
- PHPCS (WordPress standard): 0 errors, 0 warnings.

## Stage 3: Admin UI ✅

**Screens** (top-level menu "Shield & Speed", capability `manage_options`, filterable with `wpss_capability`):
- **Overview**: overall / security / performance score rings with grade and score change, last scan details, "Needs attention" (five worst problems, linked to the finding), score trend sparkline (inline SVG), pass/warn/fail counts, next scheduled scan, run-scan form (full / security / performance).
- **Findings**: findings of the latest scan, problems first ordered by penalty; GET filters for status, severity and category; fix / undo buttons only for fixable checks (fix shown for problems, undo for passing checks); "Fix everything fixable".
- **History**: paginated scan list with score, grade, change and problem count; scan detail with score cards, diff against the previous scan of the same type (new / resolved / still open by check title) and the full check list (read-only).
- **Tools**: page cache stats + clear, database cleanup with per-item counts and confirmation, autoloaded options report with the ten largest options.
- **Settings**: Settings API (`register_setting`, sections, fields) for every `Options` key; a form marker lets checkboxes mean "off when absent" without breaking programmatic `Options::update()` calls.

**How it works**
- `Admin\AdminModule` (menu, assets on our screens only, one-shot notices, Plugins-screen links), `Admin\ActionHandler` (admin-post handlers for scan / fix / revert / fix-all / flush / clean: capability + nonce bound to the action and check id, redirect target limited to our screens), `Admin\Notices`, `Admin\Ui` (labels, score card, sparkline, badges), `Admin\SettingsPage`, `Admin\Pages\{Overview,Findings,History,Tools}Page` and `FindingsTable`.
- Every form works without JavaScript (posts to admin-post.php). `assets/js/admin.js` (vanilla, no libraries, `textContent` only) intercepts the forms and calls the same REST v1 routes with the `wp_rest` nonce, updating a finding in place after a fix/undo; `assets/css/admin.css` uses logical properties (RTL-safe), no remote assets.
- Everything printed is escaped at output; inputs are sanitised (`sanitize_key`, allow-lists for screens, scan types and cleanup items).

Test results at the end of stage 3 (run in the sandbox, PHP 8.4.28, WordPress 7.2, MariaDB):
- Unit: 288 tests, 959 assertions, all passing.
- Integration: 63 tests, 326 assertions, all passing (screens rendered by real WordPress, nonce / capability refusal, settings round trip, JS-to-REST route contract).
- PHPCS (WordPress standard): 0 errors, 0 warnings.
- Not verified in a real browser (none available in the sandbox): the JS was exercised in Node against a fake DOM and the REST contract is covered by integration tests; the layout is checked for real in stage 4 (Docker / CI) and screenshots are only added if actually taken.

## Stage 4: Tests, demo data, Docker, README, CI, licence ✅

- **Demo seed:** `Demo\DemoSeeder` writes up to eight deterministic sample full scans (two days apart) that tell the story of a site hardened over two weeks (grade D to A, with one small regression). It builds findings from the real registry (real titles, severities, fixability), scores them with the real `Scorer`, diffs them with `Diff`, and labels every scan with the trigger `demo`. `wp shield demo seed [--scans=2..8]` and `wp shield demo clear` (clear removes only `demo` scans and their findings, via the new `ScanStore::delete_by_trigger()`).
- **Test gaps filled:** `uninstall.php` was untested; an integration test now runs it for real (tables dropped, options, transients, site transients, cron event and cache folder removed; other plugins' data kept). Demo seeder covered by unit tests (InMemory store) and integration tests (real registry, real tables, History screen, clear keeps real scans).
- **Docker:** `docker-compose.yml` (MariaDB 11, `wordpress:php8.3-apache` with this folder mounted as the plugin, a `setup` service on `wordpress:cli-php8.3` that installs WordPress, activates the plugin and seeds the demo history, and a `tests` service built from `docker/Dockerfile.test` that runs PHPCS + unit + integration). The compose file and scripts are syntax-checked only: **there is no Docker in the sandbox, so the containers were not started here.**
- **CI:** `.github/workflows/ci.yml`: PHPCS job, unit matrix PHP 8.1/8.2/8.3, integration matrix PHP 8.1/8.2/8.3 with a MySQL 8 service and the WordPress test library. First run on GitHub (2026-12-18, commit 8d2518e): PHPCS, unit 8.1/8.2/8.3 and integration 8.1/8.2/8.3 (MySQL 8) all green; integration job log shows `OK (69 tests, 394 assertions)`.
- **Repo files:** MIT `LICENSE` (Mamad Mirza), `README.md` (no screenshots: none were taken), `SECURITY.md`, Dependabot config (composer, actions, docker), issue forms, PR template, `bin/build-zip.sh` (release zip from `git archive`, honours `.gitattributes` export-ignore). Version 1.0.0.
- **Verified with real WP-CLI** (wp-cli.phar nightly build against WordPress 7.2 + MariaDB in the sandbox): `wp plugin activate`, `shield demo seed` (8 scans, D to A), `shield history`, `shield checks`, `shield scan --problems`, `shield fix xmlrpc` and `--revert`, `shield cache flush`, `shield demo clear`, and the `--scans=9` error.

Test results at the end of stage 4 (run in the sandbox, PHP 8.4.29, WordPress 7.2, MariaDB):
- Unit: 296 tests, 1020 assertions, all passing.
- Integration: 69 tests, 394 assertions, all passing.
- PHPCS (WordPress standard): 0 errors, 0 warnings.
- Not run in the sandbox: PHP 8.1 / 8.2 / 8.3 (only 8.4 is installed; PHPCompatibility with `testVersion 8.1-` is clean), MySQL 8 (MariaDB used here), Docker. These are what the GitHub Actions matrix is for.

## Publish checklist

Public repo `mr-mohamad-mr/wp-shield-speed`, push `main`, read back via API, first CI run green (fix anything it finds on 8.1/8.2/8.3/MySQL), About + topics, release v1.0.0 (attach `bin/build-zip.sh` zip), profile README featured entry, then tell the main chat and cancel the build task.
