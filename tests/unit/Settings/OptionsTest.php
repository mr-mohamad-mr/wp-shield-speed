<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Settings;

use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\TestCase;

final class OptionsTest extends TestCase {

	public function test_returns_defaults_when_nothing_stored(): void {
		$options = new Options();
		$this->assertSame( Options::defaults(), $options->all() );
		$this->assertSame( 5, $options->get( 'login.max_attempts' ) );
		$this->assertSame( 'daily', $options->get( 'scan.schedule' ) );
	}

	public function test_unknown_key_throws(): void {
		$this->expectException( \InvalidArgumentException::class );
		( new Options() )->get( 'nope' );
	}

	public function test_set_unknown_key_throws(): void {
		$this->expectException( \InvalidArgumentException::class );
		( new Options() )->set( 'nope', 1 );
	}

	public function test_update_persists_and_ignores_unknown_keys(): void {
		$options = new Options();
		$saved   = $options->update(
			array(
				'hardening.disable_xmlrpc' => true,
				'evil'                     => 'x',
			)
		);

		$this->assertTrue( $saved['hardening.disable_xmlrpc'] );
		$this->assertArrayNotHasKey( 'evil', $saved );
		$this->assertTrue( $this->wp_options[ Options::OPTION_NAME ]['hardening.disable_xmlrpc'] );
	}

	/**
	 * @dataProvider bool_inputs
	 */
	public function test_bool_coercion( $input, bool $expected ): void {
		$clean = ( new Options() )->sanitize( array( 'cache.enabled' => $input ) );
		$this->assertSame( $expected, $clean['cache.enabled'] );
	}

	public static function bool_inputs(): array {
		return array(
			'true'        => array( true, true ),
			'string 1'    => array( '1', true ),
			'string on'   => array( 'on', true ),
			'string yes'  => array( 'yes', true ),
			'string 0'    => array( '0', false ),
			'string off'  => array( 'off', false ),
			'garbage'     => array( 'maybe', false ),
			'array input' => array( array( 1 ), false ),
		);
	}

	/**
	 * @dataProvider int_inputs
	 */
	public function test_int_is_clamped_and_validated( $input, int $expected ): void {
		$clean = ( new Options() )->sanitize( array( 'login.max_attempts' => $input ) );
		$this->assertSame( $expected, $clean['login.max_attempts'] );
	}

	public static function int_inputs(): array {
		return array(
			'in range'        => array( 7, 7 ),
			'numeric string'  => array( '12', 12 ),
			'below min'       => array( 0, 1 ),
			'above max'       => array( 999, 50 ),
			'float rejected'  => array( 3.5, 5 ),
			'text rejected'   => array( 'ten', 5 ),
			'bool rejected'   => array( true, 5 ),
			'negative string' => array( '-4', 1 ),
		);
	}

	public function test_enum_rejects_values_outside_choices(): void {
		$options = new Options();
		$this->assertSame( 'weekly', $options->sanitize( array( 'scan.schedule' => 'weekly' ) )['scan.schedule'] );
		$this->assertSame( 'daily', $options->sanitize( array( 'scan.schedule' => 'every-second' ) )['scan.schedule'] );
	}

	public function test_string_list_accepts_newline_or_comma_text_and_strips_unsafe_chars(): void {
		$clean = ( new Options() )->sanitize(
			array( 'cache.exclude_paths' => "/cart\n/shop/*, /x<script>\n\n/cart" )
		);
		$this->assertSame( array( '/cart', '/shop/*', '/xscript' ), $clean['cache.exclude_paths'] );
	}

	public function test_string_list_drops_invalid_utf8_without_deprecation_notice(): void {
		// preg_replace() with /u returns null for malformed UTF-8; trim( null ) is deprecated on PHP 8.1+.
		$clean = ( new Options() )->sanitize( array( 'cache.exclude_paths' => array( "/ok\xC3\x28", '/fine' ) ) );
		$this->assertSame( array( '/fine' ), $clean['cache.exclude_paths'] );
	}

	public function test_string_list_non_array_falls_back_to_default(): void {
		$clean = ( new Options() )->sanitize( array( 'cache.exclude_paths' => 42 ) );
		$this->assertSame( Options::defaults()['cache.exclude_paths'], $clean['cache.exclude_paths'] );
	}

	public function test_corrupt_stored_value_is_replaced_with_defaults(): void {
		$this->wp_options[ Options::OPTION_NAME ] = 'not-an-array';
		$this->assertSame( Options::defaults(), ( new Options() )->all() );
	}

	public function test_ensure_defaults_does_not_overwrite_existing(): void {
		$this->wp_options[ Options::OPTION_NAME ] = array( 'login.max_attempts' => 9 );
		$options                                  = new Options();
		$options->ensure_defaults();
		$this->assertSame( 9, $options->get( 'login.max_attempts' ) );
	}

	public function test_ensure_defaults_seeds_fresh_install(): void {
		( new Options() )->ensure_defaults();
		$this->assertSame( Options::defaults(), $this->wp_options[ Options::OPTION_NAME ] );
	}

	public function test_flush_rereads_storage(): void {
		$options = new Options();
		$this->assertFalse( $options->get( 'cache.enabled' ) );
		$this->wp_options[ Options::OPTION_NAME ] = array( 'cache.enabled' => true );
		$this->assertFalse( $options->get( 'cache.enabled' ) );
		$options->flush();
		$this->assertTrue( $options->get( 'cache.enabled' ) );
	}

	public function test_every_key_has_a_valid_default(): void {
		foreach ( Options::keys() as $key ) {
			$def = Options::definition( $key );
			$this->assertNotNull( $def, $key );
			$clean = ( new Options() )->sanitize( array( $key => $def['default'] ) );
			$this->assertSame( $def['default'], $clean[ $key ], $key );
		}
	}

	public function test_json_schema_mirrors_every_setting_and_its_rules(): void {
		$schema = Options::json_schema();
		$this->assertSame( array_keys( Options::defaults() ), array_keys( $schema ) );
		foreach ( $schema as $key => $property ) {
			$this->assertSame( Options::defaults()[ $key ], $property['default'], $key );
			$this->assertContains( $property['type'], array( 'boolean', 'integer', 'string', array( 'array', 'string' ) ), $key );
			if ( 'integer' === $property['type'] ) {
				$this->assertGreaterThanOrEqual( $property['minimum'], $property['default'], $key );
				$this->assertLessThanOrEqual( $property['maximum'], $property['default'], $key );
			}
			if ( isset( $property['enum'] ) ) {
				$this->assertContains( $property['default'], $property['enum'], $key );
			}
		}
		$this->assertSame( array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 5 ), $schema['login.max_attempts'] );
	}
}
