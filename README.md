# WP Shield & Speed

Security hardening, a performance toolkit and scheduled scans with a report dashboard for WordPress (PHP 8.1+).

> Work in progress. See [STAGES.md](STAGES.md) for what is built so far.

## Development

```bash
composer install
composer test                       # unit tests (Brain Monkey)
bin/install-wp-tests.sh wpss_test root '' 127.0.0.1 latest
composer test:integration           # integration tests (WordPress + MySQL)
composer lint                       # PHPCS, WordPress Coding Standards
```
