#!/usr/bin/env bash
# Installs WordPress and the WordPress PHPUnit test library for integration tests.
# Usage: bin/install-wp-tests.sh <db-name> <db-user> <db-pass> [db-host] [wp-version] [skip-database-creation]
# Same contract as `wp scaffold plugin-tests`, but fetches the test library from the
# wordpress-develop GitHub tarball so Subversion is not required.
set -euo pipefail

if [ $# -lt 3 ]; then
	echo "usage: $0 <db-name> <db-user> <db-pass> [db-host] [wp-version] [skip-database-creation]"
	exit 1
fi

DB_NAME=$1
DB_USER=$2
DB_PASS=$3
DB_HOST=${4-localhost}
WP_VERSION=${5-latest}
SKIP_DB_CREATE=${6-false}

TMPDIR=${TMPDIR-/tmp}
TMPDIR=$(echo "$TMPDIR" | sed -e "s/\/$//")
WP_TESTS_DIR=${WP_TESTS_DIR-$TMPDIR/wordpress-tests-lib}
WP_CORE_DIR=${WP_CORE_DIR-$TMPDIR/wordpress}

download() {
	curl -fsSL --retry 3 "$1" -o "$2"
}

resolve_version() {
	if [ "$WP_VERSION" = "latest" ]; then
		download https://api.wordpress.org/core/version-check/1.7/ "$TMPDIR/wp-latest.json"
		WP_VERSION=$(grep -o '"version":"[^"]*' "$TMPDIR/wp-latest.json" | head -1 | sed 's/"version":"//')
		if [ -z "$WP_VERSION" ]; then
			echo "Could not resolve latest WordPress version" >&2
			exit 1
		fi
	fi
	WP_TESTS_TAG=$WP_VERSION
}

install_wp() {
	if [ -f "$WP_CORE_DIR/wp-settings.php" ]; then
		return
	fi
	mkdir -p "$WP_CORE_DIR"
	download "https://wordpress.org/wordpress-${WP_VERSION}.tar.gz" "$TMPDIR/wordpress.tar.gz"
	tar --strip-components=1 -zxf "$TMPDIR/wordpress.tar.gz" -C "$WP_CORE_DIR"
}

install_test_suite() {
	if [ ! -d "$WP_TESTS_DIR/includes" ]; then
		mkdir -p "$WP_TESTS_DIR"
		# Releases are tagged "x.y" (older) or "x.y.0" (newer); try every spelling.
		local candidates=("$WP_VERSION")
		if [[ "$WP_VERSION" =~ ^[0-9]+\.[0-9]+$ ]]; then
			candidates+=("${WP_VERSION}.0")
		elif [[ "$WP_VERSION" =~ ^([0-9]+\.[0-9]+)\.0$ ]]; then
			candidates+=("${BASH_REMATCH[1]}")
		fi
		local found=""
		for tag in "${candidates[@]}"; do
			if download "https://codeload.github.com/WordPress/wordpress-develop/tar.gz/refs/tags/${tag}" "$TMPDIR/wp-develop.tar.gz" 2>/dev/null; then
				WP_TESTS_TAG=$tag
				found=1
				break
			fi
		done
		if [ -z "$found" ]; then
			echo "Could not download the wordpress-develop test library for $WP_VERSION" >&2
			exit 1
		fi
		tar -zxf "$TMPDIR/wp-develop.tar.gz" -C "$TMPDIR"
		cp -r "$TMPDIR/wordpress-develop-${WP_TESTS_TAG}/tests/phpunit/includes" "$WP_TESTS_DIR/"
		cp -r "$TMPDIR/wordpress-develop-${WP_TESTS_TAG}/tests/phpunit/data" "$WP_TESTS_DIR/"
		cp "$TMPDIR/wordpress-develop-${WP_TESTS_TAG}/wp-tests-config-sample.php" "$WP_TESTS_DIR/wp-tests-config.php"
	fi

	local config="$WP_TESTS_DIR/wp-tests-config.php"
	local core_dir
	core_dir=$(echo "$WP_CORE_DIR" | sed "s:/\+$::")
	sed -i "s:dirname( __FILE__ ) . '/src/':'$core_dir/':" "$config"
	sed -i "s:__DIR__ . '/src/':'$core_dir/':" "$config"
	sed -i "s/youremptytestdbnamehere/$DB_NAME/" "$config"
	sed -i "s/yourusernamehere/$DB_USER/" "$config"
	sed -i "s/yourpasswordhere/$DB_PASS/" "$config"
	sed -i "s|localhost|${DB_HOST}|" "$config"
}

install_db() {
	if [ "$SKIP_DB_CREATE" = "true" ]; then
		return
	fi
	local host="${DB_HOST%%:*}"
	local extra=""
	if [ "$host" != "$DB_HOST" ]; then
		local port="${DB_HOST#*:}"
		if [[ "$port" =~ ^[0-9]+$ ]]; then
			extra="--port=$port --protocol=tcp"
		else
			extra="--socket=$port"
		fi
	elif [ "$host" != "localhost" ]; then
		extra="--protocol=tcp"
	fi
	# shellcheck disable=SC2086
	mysql --user="$DB_USER" --password="$DB_PASS" --host="$host" $extra -e "DROP DATABASE IF EXISTS \`$DB_NAME\`; CREATE DATABASE \`$DB_NAME\`;"
}

resolve_version
install_wp
install_test_suite
install_db
echo "WordPress $WP_VERSION and its test library are ready in $WP_CORE_DIR and $WP_TESTS_DIR"
