# Build stages

WP Shield & Speed is built in four stages. Every stage must end with green tests and a clean PHPCS run.

| # | Stage | Status |
|---|-------|--------|
| 1 | Architecture + backend core | ✅ done (2026-12-16) |
| 2 | Key feature layer: full security checks + fixes, performance toolkit, scheduler + scan engine + scoring, REST + WP-CLI | ✅ done (2026-12-17) |
| 3 | Admin UI: dashboard, findings, history, settings | ⏳ next |
| 4 | Full tests, demo seed, Docker, README, CI, licence → publish | ⬜ |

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

## Stage 3 plan

- Top-level admin menu with overview (score cards per category, grade, last scan, run-scan button).
- Findings list with severity/status filters and fix/revert buttons (nonces + capability checks, REST or admin-post handlers).
- Scan history with diff view; settings page on the Settings API with every `Options` key; database cleanup and cache flush tools.
- Lightweight vanilla JS/CSS, everything escaped and sanitised, i18n-ready.
