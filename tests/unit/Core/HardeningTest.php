<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Core;

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use WPShieldSpeed\Modules\Hardening;
use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\Doubles\FakeEnvironment;
use WPShieldSpeed\Tests\Unit\TestCase;

final class HardeningTest extends TestCase {

	public function test_nothing_happens_with_toggles_off(): void {
		$env    = new FakeEnvironment();
		$module = new Hardening( new Options(), $env );
		$module->register();

		$this->assertFalse( has_filter( 'xmlrpc_enabled', '__return_false' ) );
		$this->assertFalse( $env->is_defined( 'DISALLOW_FILE_EDIT' ) );
		$this->assertSame( 'hardening', $module->id() );
	}

	public function test_file_edit_toggle_defines_constant(): void {
		$options = new Options();
		$options->set( 'hardening.disallow_file_edit', true );
		$env = new FakeEnvironment();

		( new Hardening( $options, $env ) )->register();
		$this->assertTrue( $env->constant( 'DISALLOW_FILE_EDIT' ) );
	}

	public function test_file_edit_toggle_respects_existing_constant(): void {
		$options = new Options();
		$options->set( 'hardening.disallow_file_edit', true );
		$env = new FakeEnvironment( array( 'DISALLOW_FILE_EDIT' => false ) );

		( new Hardening( $options, $env ) )->register();
		$this->assertFalse( $env->constant( 'DISALLOW_FILE_EDIT' ) );
	}

	public function test_xmlrpc_toggle_registers_filters(): void {
		$options = new Options();
		$options->set( 'hardening.disable_xmlrpc', true );
		Functions\expect( 'remove_action' )->once()->with( 'wp_head', 'rsd_link' );

		$module = new Hardening( $options, new FakeEnvironment() );
		$module->register();

		$this->assertNotFalse( has_filter( 'xmlrpc_enabled', '__return_false' ) );
		$this->assertNotFalse( has_filter( 'xmlrpc_methods', array( $module, 'remove_pingback_methods' ) ) );
		$this->assertNotFalse( has_filter( 'wp_headers', array( $module, 'remove_pingback_header' ) ) );
	}

	public function test_pingback_methods_and_header_are_removed(): void {
		$module  = new Hardening( new Options(), new FakeEnvironment() );
		$methods = $module->remove_pingback_methods(
			array(
				'pingback.ping'                    => 'x',
				'pingback.extensions.getPingbacks' => 'x',
				'system.multicall'                 => 'x',
				'wp.getPosts'                      => 'keep',
			)
		);
		$this->assertSame( array( 'wp.getPosts' => 'keep' ), $methods );

		$headers = $module->remove_pingback_header(
			array(
				'X-Pingback'   => 'https://example.com/xmlrpc.php',
				'Content-Type' => 'text/html',
			)
		);
		$this->assertSame( array( 'Content-Type' => 'text/html' ), $headers );
	}
}
