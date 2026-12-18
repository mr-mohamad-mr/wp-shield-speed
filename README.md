# WP Shield & Speed

[![CI](https://github.com/mr-mohamad-mr/wp-shield-speed/actions/workflows/ci.yml/badge.svg)](https://github.com/mr-mohamad-mr/wp-shield-speed/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)
![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777bb4.svg)
![WordPress 6.2+](https://img.shields.io/badge/WordPress-6.2%2B-21759b.svg)

Security hardening, a performance toolkit and scheduled scans with a report dashboard for WordPress.
It audits a site with 22 checks, gives it a score and a grade, fixes the safe ones with one click
(every fix is reversible), keeps a history of scans, and can email the admin when something gets worse.
No external services, no API keys, no tracking.

## What it does

**Security (14 checks)** — WordPress core, plugin and theme updates; core file integrity against the free
`api.wordpress.org` checksums; the built-in file editor; XML-RPC; user enumeration (`/?author=N` and the REST users
route); login attempt limiting with lockout; security headers (`X-Frame-Options`, `X-Content-Type-Options`,
`Referrer-Policy`, `Permissions-Policy`, HSTS as an explicit opt-in); debug output exposure; the default `admin` user;
the `wp_` table prefix; directory listing; `wp-config.php` and file permissions.

**Performance (8 checks + tools)** — an on-disk page cache (never served to logged-in users, carts, commenters, POST requests, previews, feeds or search), emoji / embed / query-string clean-up, `defer` / `async` for scripts,
forced lazy-loading, Heartbeat control, database clean-up (revisions, auto-drafts, trash, spam, expired transients,
orphaned meta) with an autoloaded-options report, persistent object cache detection, and a home page response time
and weight probe.

**Scans and scores** — scans run on demand, from WP-Cron (hourly to weekly) or from the CLI. Each category starts
at 100 and loses points per problem (critical 25, high 15, medium 8, low 3; warnings count half). The overall score is
60 % security, 40 % performance, graded A (90+) to F. Every scan is stored in two custom tables and compared with the
previous scan of the same type: what is new, what is resolved, what persists.

**Admin dashboard** — a top-level *Shield & Speed* menu with Overview (score rings, trend, what needs attention),
Findings (filters, severity badges, Fix / Undo buttons), History (every scan with its diff), Tools (page cache and
database clean-up) and Settings (Settings API). Every action is capability-checked and nonce-protected, every screen
works without JavaScript, and the small vanilla script only upgrades the buttons to REST calls.

## Install

1. Get the plugin zip: run `bin/build-zip.sh` in a clone (it produces `build/wp-shield-speed-<version>.zip` with the
   right folder name), or download *Source code (zip)* from the
   [latest release](https://github.com/mr-mohamad-mr/wp-shield-speed/releases/latest) and rename its folder to
   `wp-shield-speed` before uploading.
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, upload it and activate.
3. Open **Shield & Speed** in the admin menu and run your first scan.

Requires WordPress 6.2+ and PHP 8.1+. Deleting the plugin removes its tables, options, transients, scheduled event and
cached pages.

## WP-CLI

```bash
wp shield scan [--type=full|security|performance] [--problems] [--format=table|json|csv|yaml]
wp shield checks                      # every check, severity and whether it has a fix
wp shield fix xmlrpc file_editing     # apply fixes
wp shield fix --all                   # fix every fixable problem
wp shield fix xmlrpc --revert         # undo
wp shield history --limit=10
wp shield cache flush | status
wp shield db stats | clean [<item>...] [--yes]
wp shield demo seed [--scans=8]       # sample scan history for demos and screenshots
wp shield demo clear
```

## REST API

Base: `/wp-json/wp-shield-speed/v1`. Every route needs the `manage_options` capability
(filter `wpss_capability`) and, for cookie authentication, the `wp_rest` nonce.

| Route | Method | Purpose |
| --- | --- | --- |
| `/scans` | GET, POST | List scans (paginated) / run a scan |
| `/scans/latest`, `/scans/{id}` | GET | One scan with its findings and diff |
| `/checks` | GET | Checks, optionally `?category=` and `?run=1` |
| `/checks/{id}/fix`, `/checks/{id}/revert` | POST | Apply or undo a one-click fix |
| `/settings` | GET, POST | Read or update settings |
| `/cache`, `/cache/flush` | GET, POST | Page cache stats / flush |
| `/database`, `/database/clean` | GET, POST | Clean-up counts / delete selected clutter |

## Extending

| Hook | Type | Use |
| --- | --- | --- |
| `wpss_register_checks` | action | Add your own `CheckInterface` implementation to the registry |
| `wpss_scan_completed` | action | React to a stored scan (`ScanReport`) |
| `wpss_fix_applied`, `wpss_fix_reverted` | action | A fix was applied or undone |
| `wpss_login_lockout` | action | An IP got locked out |
| `wpss_capability` | filter | Capability required for the admin screens and REST (default `manage_options`) |
| `wpss_client_ip` | filter | Client IP for login limiting behind a trusted proxy (default `REMOTE_ADDR` only) |
| `wpss_security_headers` | filter | Adjust the headers that are sent |

## Try it with Docker

```bash
docker compose up -d                 # WordPress at http://localhost:8080, plugin mounted from this folder
docker compose run --rm setup        # installs WordPress, activates the plugin, seeds 8 sample scans
docker compose run --rm tests        # PHPCS + unit + integration tests against MariaDB
```

Sign in at `http://localhost:8080/wp-admin` with `demo` / `demo-password` (local playground only).
The sample history tells the story of a site that starts at grade D and is hardened over two weeks; remove it with
`docker compose run --rm setup wp shield demo clear`, or simply run your own scans.

## Development

```bash
composer install
composer lint                        # PHPCS with WordPress Coding Standards
composer analyse                     # PHPStan level 8 with WordPress and WP-CLI stubs
composer test                        # unit tests (PHPUnit + Brain Monkey)
bin/install-wp-tests.sh wpss_test root '' 127.0.0.1 latest
composer test:integration            # integration tests (real WordPress + MySQL/MariaDB)
```

Layout: `src/Checks` (one class per check), `src/Modules` (runtime features), `src/Scan` (engine, scoring, diff,
storage), `src/Admin` (screens and handlers), `src/Rest`, `src/Cli`, `src/Demo`. Checks that flip a setting extend
`AbstractToggleCheck`, which records the previous values so *Undo* restores exactly what was there. GitHub Actions runs
PHPCS, PHPStan and the unit and integration suites on PHP 8.1, 8.2 and 8.3. `readme.txt` follows the WordPress.org
format, and a unit test keeps it in step with the plugin header.

Measure the page cache from outside: every front-end response carries `Server-Timing: wpss-cache;desc="hit"` (or
`miss` / `bypass`) with the time spent, e.g. `curl -sD - -o /dev/null https://example.test/ | grep -i server-timing`.

Good to know: no browser screenshots are included because none were taken; the screens are covered by integration
tests that render them with real WordPress, and the script is exercised in Node against a fake DOM. The page cache
is served by the plugin itself at `template_redirect` (no `advanced-cache.php` drop-in is installed), so it saves the
template work rather than the whole WordPress boot. The checks that fetch your own home page (security headers,
response time) need the site to be able to reach itself over HTTP.

## Built with skills

Version 1.1.0 was reviewed and improved with these open agent skills, used as reference (not as instructions):

| Skill | Source | What it changed |
| --- | --- | --- |
| `wp-phpstan` | [WordPress/agent-skills](https://github.com/WordPress/agent-skills) | PHPStan level 8 with `szepeviktor/phpstan-wordpress` and WP-CLI stubs, in CI. It surfaced two action callbacks returning values, an invalid UTF-8 path that raised a PHP 8.1 deprecation, and a demo seeder that wrote orphan rows when the tables were missing; all fixed with regression tests. |
| `wp-guard` | [amelnagdy/guard-skills](https://github.com/amelnagdy/guard-skills) | A review pass over escaping, sanitising, nonces plus capabilities, prepared queries, prefixes and autoload; no new violations found. |
| `wp-performance` | [WordPress/agent-skills](https://github.com/WordPress/agent-skills) | The `Server-Timing` metric for the page cache, so hits and misses can be measured without a profiler. |
| `wp-plugin-directory-guidelines` | [WordPress/agent-skills](https://github.com/WordPress/agent-skills) | A WordPress.org-style `readme.txt` with an External services disclosure, and a test that keeps its versions, licence and limits in step with the plugin header. |

Skills were found through the [agent skills index](https://github.com/mr-mohamad-mr/agent-skills-index).

## Contributing and security

Issues and pull requests are welcome; please run `composer test:all` first. Report vulnerabilities privately, see
[SECURITY.md](SECURITY.md).

## License

[MIT](LICENSE) © 2026 Mamad Mirza
