# Build stages

WP Shield & Speed is built in four stages. Every stage must end with green tests and a clean PHPCS run.

| # | Stage | Status |
|---|-------|--------|
| 1 | Architecture + backend core | ✅ done (2026-12-16) |
| 2 | Key feature layer: full security checks + fixes, performance toolkit, scheduler + scan engine + scoring, REST + WP-CLI | ⏳ next |
| 3 | Admin UI: dashboard, findings, history, settings | ⬜ |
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

## Stage 2 plan

- Remaining security checks + fixes: plugin/theme updates, user enumeration (author archives, REST users) toggle, login limiting/lockout, security headers (HSTS opt-in), directory listing, wp-config/file permissions, core integrity via api.wordpress.org checksums.
- Performance toolkit: disk page cache with safe exclusions, asset tweaks (defer, emojis, embeds, query strings), lazy-load, DB cleanup + autoload report, heartbeat control, object-cache detection, TTFB/page-weight probe.
- Scan engine: runs registry, stores scans/findings, score + grade, diff vs previous scan, history pruning; WP-Cron schedule + fallback; optional wp_mail notice.
- REST API `wp-shield-speed/v1` with permission callbacks; WP-CLI `wp shield scan|fix|cache flush`.
