# WP Shield & Speed

[![CI](https://github.com/mr-mohamad-mr/wp-shield-speed/actions/workflows/ci.yml/badge.svg)](https://github.com/mr-mohamad-mr/wp-shield-speed/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

A WordPress plugin that audits a site with 22 security and performance checks, grades it A to F, fixes the safe
problems with one reversible click, and re-scans on a schedule. Everything runs inside WordPress: no external
services, no API keys, no tracking. Requires WordPress 6.2+ and PHP 8.1+.

## Quick start

Try it in the browser with no install, in [WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/mr-mohamad-mr/wp-shield-speed/main/blueprint.json)
(it activates the plugin and seeds sample scan history), or on your own site:

```bash
git clone https://github.com/mr-mohamad-mr/wp-shield-speed.git && cd wp-shield-speed
bin/build-zip.sh                      # build/wp-shield-speed-<version>.zip, ready for Plugins → Upload
wp shield scan --problems             # after activating: run the first scan from WP-CLI
```

## Why use it, and when not to

**Why:** one plugin for the hardening and speed basics that usually take three, with every change undoable, every
action behind a capability check and nonce, and the same features available in the admin, over REST and from WP-CLI.
It is small enough to read: 75 source files, PHPStan level 8, about 400 PHP tests plus browser-script tests.

**When not to:** if you need a web application firewall, malware scanning, or a full-page cache served before
WordPress boots (an `advanced-cache.php` drop-in or a CDN), use a dedicated tool for that; this plugin does not do
them. On a site that already runs a cache or security plugin, enable only the parts that do not overlap.

**Status:** actively maintained, stable 1.x. Not yet listed on WordPress.org.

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

## How it fits together

```mermaid
flowchart LR
    Admin[Admin screens] --> Engine
    REST[REST v1] --> Engine
    CLI[wp shield] --> Engine
    Cron[WP-Cron schedule] --> Engine
    Engine[ScanEngine] --> Registry[CheckRegistry: 14 security, 8 performance]
    Engine --> Scorer[Scorer and Diff]
    Scorer --> Store[(Custom tables: scans, findings)]
    Store --> Notifier[Notifier: wp_mail when a scan gets worse]
    Admin --> Fix[FixService]
    REST --> Fix
    CLI --> Fix
    Fix --> Toggle[AbstractToggleCheck keeps the previous value, so Undo restores it]
```

Runtime modules (login limiting, security headers, page cache, asset clean-up, Heartbeat) hook into WordPress
directly; the admin modules load only inside `wp-admin`.

## WP-CLI

```bash
wp shield scan [--type=full|security|performance] [--problems] [--format=table|json|csv|yaml]
wp shield checks                      # every check, severity and whether it has a fix
wp shield fix xmlrpc file_editing     # apply fixes
wp shield fix --all                   # fix every fixable problem
wp shield fix xmlrpc --revert         # undo
wp shield history --limit=10
wp shield cache flush | status
wp shield db stats | clean [<item>...] [--dry-run] [--yes]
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
PHPCS, PHPStan and the unit and integration suites on PHP 8.1, 8.2 and 8.3 (plus a multisite run), the browser-script
tests in Node (`npm ci && npm run test:js`), and `composer audit` / `npm audit`. `readme.txt` follows the WordPress.org
format, and a unit test keeps it in step with the plugin header.

Measure the page cache from outside: every front-end response carries `Server-Timing: wpss-cache;desc="hit"` (or
`miss` / `bypass`) with the time spent, e.g. `curl -sD - -o /dev/null https://example.test/ | grep -i server-timing`.

Good to know: no browser screenshots are included because none were taken; the screens are covered by integration
tests that render them with real WordPress, and the script is exercised in Node against a fake DOM. The page cache
is served by the plugin itself at `template_redirect` (no `advanced-cache.php` drop-in is installed), so it saves the
template work rather than the whole WordPress boot. The checks that fetch your own home page (security headers,
response time) need the site to be able to reach itself over HTTP.

## Built with skills

Versions 1.1 and 1.2 were reviewed and improved with these open agent skills, used as reference (not as instructions):

| Skill | Source | What it changed |
| --- | --- | --- |
| `wp-plugin-development` | [WordPress/agent-skills](https://github.com/WordPress/agent-skills) | 1.2: admin modules load only in wp-admin; multisite-aware `uninstall.php` that visits every site and clears network transients. |
| `wp-rest-api` | [WordPress/agent-skills](https://github.com/WordPress/agent-skills) | 1.2: JSON-schema `args` for `POST /settings` (400 on bad input) and an `OPTIONS` schema, generated from the settings model. |
| `wp-wpcli-and-ops` | [WordPress/agent-skills](https://github.com/WordPress/agent-skills) | 1.2: `wp shield db clean --dry-run`, and examples in the command help. |
| `wp-playground` | [WordPress/agent-skills](https://github.com/WordPress/agent-skills) | 1.2: Playground support, checked with the Playground CLI (plugin active, 8 sample scans). |
| `blueprint` | [WordPress/agent-skills](https://github.com/WordPress/agent-skills) | 1.2: `blueprint.json` (install from this repo, sign in, seed demo data, open the dashboard) and a test that guards it. |
| `wp-admin-ui-development` | [jorgerosal/wordpress-skills](https://github.com/jorgerosal/wordpress-skills) | 1.2: Fix and Undo buttons described by their check, a real dismiss button on script notices, `aria-busy`, focus kept on the updated row. |
| `wp-accessibility-review` | [jorgerosal/wordpress-skills](https://github.com/jorgerosal/wordpress-skills) | 1.2: review of those screens against WCAG; the same fixes, covered by an integration test and jsdom tests. |
| `wordpress-security-validation` | [bobmatnyc/claude-mpm-skills](https://github.com/bobmatnyc/claude-mpm-skills) | 1.2: IPv6 lockouts counted per /64, so a client cannot rotate addresses inside its own network to dodge the limit. |
| `security-review` | [getsentry/skills](https://github.com/getsentry/skills) | 1.2: CI hardening: actions pinned to commit SHAs, `persist-credentials: false`, `composer audit` and `npm audit`. |
| `wordpress-testing-qa` | [bobmatnyc/claude-mpm-skills](https://github.com/bobmatnyc/claude-mpm-skills) | 1.2: a multisite integration job, unit coverage in CI, and browser-script tests in Node with jsdom. |
| `tdd` | [mattpocock/skills](https://github.com/mattpocock/skills) | 1.2: tests written with each change; a multisite run of the old uninstall failed 2 tests before the fix. |
| `wordpress-performance-best-practices` | [bartekmis/wordpress-performance-best-practices](https://github.com/bartekmis/wordpress-performance-best-practices) | 1.2: its conditional-loading rule is why admin code now stays out of front-end requests. |
| `web-design-guidelines` | [vercel-labs/agent-skills](https://github.com/vercel-labs/agent-skills) | 1.2: tabular numbers in scores and tables, wrapping for long paths, balanced card headings. |
| `readme-optimization` | [samber/developer-relations-skills](https://github.com/samber/developer-relations-skills) | 1.2: this README: a quick start in the first screen, why and when not to use it, project status, fewer badges. |
| `design-doc-mermaid` | [spillwavesolutions/design-doc-mermaid](https://github.com/spillwavesolutions/design-doc-mermaid) | 1.2: the architecture diagram above. |
| `ship` | [garrytan/gstack](https://github.com/garrytan/gstack) | 1.2: release checklist, `CHANGELOG.md` and the version bump across header, constant and readme.txt. |
| `wp-phpstan` | [WordPress/agent-skills](https://github.com/WordPress/agent-skills) | 1.1: PHPStan level 8 in CI; it found three real bugs, each fixed with a regression test. 1.2: kept green on wp-cli-stubs 3. |
| `wp-guard` | [amelnagdy/guard-skills](https://github.com/amelnagdy/guard-skills) | 1.1: escaping, sanitising, nonces, capabilities, prepared queries and autoload review; no violations found. |
| `wp-performance` | [WordPress/agent-skills](https://github.com/WordPress/agent-skills) | 1.1: the `Server-Timing` metric for the page cache. |
| `wp-plugin-directory-guidelines` | [WordPress/agent-skills](https://github.com/WordPress/agent-skills) | 1.1: a WordPress.org-style `readme.txt` with an External services section, and a test that keeps it in step. |

Skills were found through the [agent skills index](https://github.com/mr-mohamad-mr/agent-skills-index).

## Contributing and security

Issues and pull requests are welcome; please run `composer test:all` first. Report vulnerabilities privately, see
[SECURITY.md](SECURITY.md).

## License

[MIT](LICENSE) © 2026 Mamad Mirza
