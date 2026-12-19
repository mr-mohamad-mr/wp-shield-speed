<?php
/**
 * Minimal stand-ins for WordPress and WP-CLI classes used by unit tests.
 *
 * @package WPShieldSpeed
 */

// phpcs:ignoreFile -- test doubles mimic third-party APIs.

namespace {
	if ( ! class_exists( 'WP_Error' ) ) {
		class WP_Error {
			public function __construct( public string $code = '', public string $message = '', public $data = null ) {
			}
			public function get_error_code(): string {
				return $this->code;
			}
			public function get_error_message(): string {
				return $this->message;
			}
		}
	}

	if ( ! class_exists( 'WP_CLI' ) ) {
		/**
		 * Records WP-CLI output; error() throws so commands stop like the real one.
		 */
		class WP_CLI {
			public static array $log      = array();
			public static array $commands = array();
			public static array $tables   = array();

			public static function reset(): void {
				self::$log      = array();
				self::$commands = array();
				self::$tables   = array();
			}
			public static function add_command( string $name, $callable ): void {
				self::$commands[ $name ] = $callable;
			}
			public static function log( string $m ): void {
				self::$log[] = array( 'log', $m );
			}
			public static function line( string $m = '' ): void {
				self::$log[] = array( 'line', $m );
			}
			public static function success( string $m ): void {
				self::$log[] = array( 'success', $m );
			}
			public static function warning( string $m ): void {
				self::$log[] = array( 'warning', $m );
			}
			public static function confirm( string $m, array $assoc = array() ): void {
				self::$log[] = array( 'confirm', $m );
			}
			public static function error( string $m ): never {
				self::$log[] = array( 'error', $m );
				throw new \WPShieldSpeed\Tests\Unit\Doubles\CliHalt( $m );
			}
		}
	}
}

namespace WP_CLI\Utils {
	if ( ! function_exists( 'WP_CLI\Utils\format_items' ) ) {
		function format_items( string $format, array $items, array $fields ): void {
			\WP_CLI::$tables[] = array(
				'format' => $format,
				'items'  => $items,
				'fields' => $fields,
			);
		}
	}
}

namespace WPShieldSpeed\Tests\Unit\Doubles {
	if ( ! class_exists( CliHalt::class ) ) {
		final class CliHalt extends \RuntimeException {
		}
	}
}
