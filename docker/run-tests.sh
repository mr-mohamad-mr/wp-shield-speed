#!/usr/bin/env bash
# Runs the whole quality gate inside the test container.
set -euo pipefail

DB_HOST=${DB_HOST:-db}
DB_ROOT_PASSWORD=${DB_ROOT_PASSWORD:-root}

composer install --no-interaction --no-progress --prefer-dist

echo "== PHPCS =="
vendor/bin/phpcs

echo "== Unit tests =="
vendor/bin/phpunit

echo "== Integration tests =="
bash bin/install-wp-tests.sh wpss_test root "$DB_ROOT_PASSWORD" "$DB_HOST" latest
vendor/bin/phpunit -c phpunit-integration.xml.dist
