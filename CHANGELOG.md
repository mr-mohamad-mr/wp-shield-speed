# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [1.2.0] - 2026-12-19

### Added
- `blueprint.json` to try the plugin in WordPress Playground with sample scan history.
- `wp shield db clean --dry-run` reports what would be removed and deletes nothing.
- JSON schema for `/settings`: `POST` validates every field and returns 400 for bad values; `OPTIONS` describes it.
- Browser-script tests in Node with jsdom, and a `js` CI job with `npm audit`.
- Multisite integration run and unit coverage summary in CI; `composer audit` in the lint job.

### Changed
- Failed logins from IPv6 clients are counted per /64 network (filter `wpss_login_ipv6_prefix`, 32 to 128).
- Admin screens and their handlers load only in wp-admin.
- Fix and Undo buttons are described by their check's title; JS notices get a real dismiss button; busy buttons set `aria-busy`; focus moves to the replacement button after a row update.
- Score cards and tables use tabular numbers, and long paths wrap.
- CI actions are pinned to commit SHAs with `persist-credentials: false`.
- `php-stubs/wp-cli-stubs` 3.0; unreachable `return` statements after `WP_CLI::error()` removed.

### Fixed
- Uninstall on multisite now removes every site's tables and options and the network transients.

## [1.1.0] - 2026-12-18

### Added
- PHPStan level 8 with WordPress and WP-CLI stubs, in CI.
- `Server-Timing: wpss-cache` header for page cache hits, misses and bypasses.
- WordPress.org `readme.txt` with a test that keeps it in step with the plugin header.

### Fixed
- An invalid UTF-8 cache exclusion no longer raises a PHP 8.1 deprecation.
- `wp shield demo seed` stops cleanly when the plugin tables are missing.
- Action callbacks no longer return values.

## [1.0.0] - 2026-12-18

- First release.

[1.2.0]: https://github.com/mr-mohamad-mr/wp-shield-speed/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/mr-mohamad-mr/wp-shield-speed/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/mr-mohamad-mr/wp-shield-speed/releases/tag/v1.0.0
