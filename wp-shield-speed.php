<?php
/**
 * Plugin Name:       WP Shield & Speed
 * Plugin URI:        https://github.com/mr-mohamad-mr/wp-shield-speed
 * Description:       Security hardening, a performance toolkit and scheduled scans with a report dashboard.
 * Version:           0.3.0
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Author:            Mamad Mirza
 * Author URI:        https://github.com/mr-mohamad-mr
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       wp-shield-speed
 * Domain Path:       /languages
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPSS_VERSION', '0.3.0' );
define( 'WPSS_FILE', __FILE__ );
define( 'WPSS_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPSS_MIN_PHP', '8.1' );

if ( version_compare( PHP_VERSION, WPSS_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %s: required PHP version. */
						__( 'WP Shield & Speed requires PHP %s or newer.', 'wp-shield-speed' ),
						WPSS_MIN_PHP
					)
				)
			);
		}
	);
	return;
}

$wpss_autoload = WPSS_DIR . 'vendor/autoload.php';
if ( is_readable( $wpss_autoload ) ) {
	require_once $wpss_autoload;
} else {
	// Fallback PSR-4 loader so the plugin also runs from a release zip without Composer.
	spl_autoload_register(
		static function ( string $class_name ): void {
			$prefix = 'WPShieldSpeed\\';
			if ( 0 !== strncmp( $class_name, $prefix, strlen( $prefix ) ) ) {
				return;
			}
			$relative = substr( $class_name, strlen( $prefix ) );
			$path     = WPSS_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
			if ( is_readable( $path ) ) {
				require_once $path;
			}
		}
	);
}

register_activation_hook( __FILE__, array( \WPShieldSpeed\Core\Lifecycle::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \WPShieldSpeed\Core\Lifecycle::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function (): void {
		\WPShieldSpeed\Plugin::instance()->boot();
	}
);
