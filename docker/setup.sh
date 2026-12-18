#!/bin/sh
# Installs WordPress in the compose playground, activates the plugin and seeds sample scans.
# Run with: docker compose run --rm setup
set -eu

URL=${WPSS_URL:-http://localhost:8080}

echo "Waiting for WordPress files..."
i=0
until [ -f /var/www/html/wp-config.php ]; do
	i=$((i + 1))
	if [ "$i" -gt 60 ]; then
		echo "wp-config.php never appeared; is the wordpress service running? (docker compose up -d)" >&2
		exit 1
	fi
	sleep 2
done

if ! wp core is-installed 2>/dev/null; then
	wp core install \
		--url="$URL" \
		--title="WP Shield & Speed playground" \
		--admin_user=demo \
		--admin_password=demo-password \
		--admin_email=demo@example.test \
		--skip-email
fi

wp plugin activate wp-shield-speed
wp shield demo clear
wp shield demo seed
wp shield scan --problems

echo
echo "Ready: $URL/wp-admin  (user: demo, password: demo-password)"
echo "Open Shield & Speed in the admin menu."
