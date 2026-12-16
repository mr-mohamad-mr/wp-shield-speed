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
