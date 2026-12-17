<?php
/**
 * Unit test bootstrap: no WordPress, functions are stubbed with Brain Monkey.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/wordpress/' );
}
if ( ! defined( 'WPSS_FILE' ) ) {
	define( 'WPSS_FILE', dirname( __DIR__, 2 ) . '/wp-shield-speed.php' );
}

foreach (
	array(
		'MINUTE_IN_SECONDS' => 60,
		'HOUR_IN_SECONDS'   => 3600,
		'DAY_IN_SECONDS'    => 86400,
		'WEEK_IN_SECONDS'   => 604800,
		'ARRAY_A'           => 'ARRAY_A',
	) as $wpss_name => $wpss_value
) {
	if ( ! defined( $wpss_name ) ) {
		define( $wpss_name, $wpss_value );
	}
}

require_once __DIR__ . '/Doubles/wp-stubs.php';
