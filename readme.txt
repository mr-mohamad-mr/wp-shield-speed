=== WP Shield & Speed ===
Tags: security, hardening, performance, cache, scanner
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.2.0
License: MIT
License URI: https://opensource.org/licenses/MIT

Security hardening with reversible one-click fixes, a page cache and performance toolkit, and scheduled scans with a report dashboard.

== Description ==

WP Shield & Speed checks a site for common security and performance problems, explains each finding, and fixes the safe ones with one click. Every fix can be undone.

* 14 security checks: core, plugin and theme updates, file editing, XML-RPC, user enumeration, login limiting, security headers, debug exposure, the default "admin" user, table prefix, directory listing, file permissions and core file integrity.
* 8 performance checks and tools: an on-disk page cache, emoji, embed and query-string clean-up, defer and async scripts, lazy-loading, heartbeat control, database clean-up, an autoloaded-options report, object cache detection and a response-time probe.
* Scheduled scans through WP-Cron with a score, a grade, history and a diff against the previous scan, plus an optional e-mail to the site admin.
* An admin dashboard, a REST API under `wp-shield-speed/v1` and WP-CLI commands (`wp shield scan`, `wp shield fix`, `wp shield cache flush`).

The page cache sends a `Server-Timing: wpss-cache` metric (hit, miss or bypass, with the time spent), so its effect can be measured from the browser or with `curl -D -`.

= External services =

The core file integrity check downloads the official MD5 checksums for the installed WordPress version from the WordPress.org API (`https://api.wordpress.org/core/checksums/1.0/`). The request sends the WordPress version and locale, and nothing else. It runs only when a scan runs, and the result is cached. WordPress.org terms and privacy policy: https://wordpress.org/about/privacy/

The security headers and response-time checks request the site's own home page. No other remote service is contacted, and no data leaves the site.

= Development =

Source code, issue tracker and build instructions: https://github.com/mr-mohamad-mr/wp-shield-speed

== Installation ==

1. Upload the `wp-shield-speed` folder to `/wp-content/plugins/`, or install the release zip from the Plugins screen.
2. Activate the plugin.
3. Open "Shield & Speed" in the admin menu and run the first scan.

== Frequently Asked Questions ==

= Can a fix be undone? =

Yes. Every one-click fix stores the previous value and has an Undo button, a REST route and a WP-CLI command to restore it.

= Is the page cache served to logged-in users? =

No. Logged-in users, carts, commenters, POST requests, previews, feeds and search results always bypass the cache.

== Changelog ==

= 1.2.0 =
* Security: failed logins from IPv6 clients are counted per /64 network (filter `wpss_login_ipv6_prefix`), so rotating addresses no longer dodges the lockout.
* Multisite: uninstall cleans every site and the network-wide transients.
* REST: `POST /settings` validates against a JSON schema and returns 400 for bad values; `OPTIONS /settings` describes it.
* Accessibility: Fix and Undo buttons name their check, notices get a real dismiss button, busy buttons set `aria-busy`, and focus stays on the updated row.
* WP-CLI: `wp shield db clean --dry-run`.
* Admin screens load only in wp-admin.
* Try it in WordPress Playground with the bundled blueprint.

= 1.1.0 =
* Static analysis with PHPStan level 8 and WordPress stubs, in CI.
* Fixed: an invalid UTF-8 cache exclusion no longer triggers a PHP 8.1 deprecation notice.
* Fixed: `wp shield demo seed` stops cleanly when the plugin tables are missing instead of writing orphan rows.
* Action callbacks no longer return values.
* New `Server-Timing` metric for the page cache.
* Added this readme.txt.

= 1.0.0 =
* First release.
