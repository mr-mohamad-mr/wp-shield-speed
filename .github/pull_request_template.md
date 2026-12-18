## What changed

<!-- One or two sentences. Link the issue it closes, if any. -->

## Checklist

- [ ] `vendor/bin/phpcs` is clean
- [ ] `vendor/bin/phpunit` (unit) passes
- [ ] `vendor/bin/phpunit -c phpunit-integration.xml.dist` passes (needs the WordPress test library)
- [ ] New behaviour has tests
- [ ] User-facing strings use the `wp-shield-speed` text domain and are escaped on output
- [ ] Anything that changes a site setting can be reverted from the UI or WP-CLI
