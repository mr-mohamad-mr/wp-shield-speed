<?php
/**
 * Integration test bootstrap: loads the real WordPress test suite.
 *
 * Run bin/install-wp-tests.sh first (or set WP_TESTS_DIR).
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

$wpss_root = dirname( __DIR__, 2 );
require_once $wpss_root . '/vendor/autoload.php';

$wpss_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $wpss_tests_dir ) {
	$wpss_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

if ( ! file_exists( $wpss_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "WordPress test library not found in {$wpss_tests_dir}. Run bin/install-wp-tests.sh.\n" );
	exit( 1 );
}

// The WP test suite needs the polyfills path.
if ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $wpss_root . '/vendor/yoast/phpunit-polyfills' );
}

require_once $wpss_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $wpss_root ): void {
		require $wpss_root . '/wp-shield-speed.php';
	}
);

// No real network in tests: anything a test does not answer itself fails fast like an offline server.
tests_add_filter(
	'pre_http_request',
	static function ( $pre ) {
		return false === $pre ? new WP_Error( 'wpss_http_blocked', 'Outbound HTTP is disabled in the integration tests.' ) : $pre;
	},
	99
);

require $wpss_tests_dir . '/includes/bootstrap.php';
