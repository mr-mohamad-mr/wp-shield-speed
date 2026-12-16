# Project log

## 2026-12-16: Stage 1

- Sandbox had no PHP: installed php8.4-cli, composer, mariadb-server and php-mysql from Debian packages.
- Composer could not download from api.github.com zipballs through the sandbox proxy (401); installed by pointing the lock's dist URLs at codeload.github.com temporarily, then restored the canonical lock.
- `bin/install-wp-tests.sh` downloads the test library from the wordpress-develop tarball on codeload.github.com (no Subversion). Newer WordPress releases are tagged `x.y.0`, older ones `x.y`; the script tries both.
- PHPUnit pinned to ^9.6 because the WordPress core test library targets PHPUnit 9 (with yoast/phpunit-polyfills); works on PHP 8.1 through 8.4.
- PHPCompatibility reports `$this` inside enum methods as a false positive; excluded for the two enum files only.
- Results: unit 93 tests / 229 assertions; integration 7 tests / 21 assertions (WordPress 7.2 + MariaDB, PHP 8.4.28); PHPCS clean.
