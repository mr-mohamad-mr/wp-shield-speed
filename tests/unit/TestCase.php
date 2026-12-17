<?php
/**
 * Base unit test case.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;

/**
 * Sets up Brain Monkey and an in-memory options table.
 */
abstract class TestCase extends PHPUnitTestCase {

	use MockeryPHPUnitIntegration;

	/**
	 * Fake wp_options storage.
	 *
	 * @var array<string, mixed>
	 */
	protected array $wp_options = array();

	/**
	 * Fake transients (site and regular share one store, keyed with a prefix).
	 *
	 * @var array<string, mixed>
	 */
	protected array $transients = array();

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();

		$this->wp_options = array();
		Functions\when( 'get_option' )->alias(
			fn( $name, $fallback = false ) => array_key_exists( $name, $this->wp_options ) ? $this->wp_options[ $name ] : $fallback
		);
		Functions\when( 'update_option' )->alias(
			function ( $name, $value ) {
				$this->wp_options[ $name ] = $value;
				return true;
			}
		);
		Functions\when( 'add_option' )->alias(
			function ( $name, $value ) {
				if ( array_key_exists( $name, $this->wp_options ) ) {
					return false;
				}
				$this->wp_options[ $name ] = $value;
				return true;
			}
		);
		Functions\when( 'delete_option' )->alias(
			function ( $name ) {
				unset( $this->wp_options[ $name ] );
				return true;
			}
		);

		$this->transients = array();
		foreach ( array( '' => 't:', 'site_' => 's:' ) as $kind => $prefix ) {
			Functions\when( "get_{$kind}transient" )->alias(
				fn( $name ) => array_key_exists( $prefix . $name, $this->transients ) ? $this->transients[ $prefix . $name ] : false
			);
			Functions\when( "set_{$kind}transient" )->alias(
				function ( $name, $value ) use ( $prefix ) {
					$this->transients[ $prefix . $name ] = $value;
					return true;
				}
			);
			Functions\when( "delete_{$kind}transient" )->alias(
				function ( $name ) use ( $prefix ) {
					unset( $this->transients[ $prefix . $name ] );
					return true;
				}
			);
		}
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}
}
