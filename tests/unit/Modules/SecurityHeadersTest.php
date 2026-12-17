<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Modules;

use Brain\Monkey\Functions;
use WPShieldSpeed\Modules\SecurityHeaders;
use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\TestCase;

final class SecurityHeadersTest extends TestCase {

	public function test_disabled_registers_nothing(): void {
		$module = new SecurityHeaders( new Options() );
		$module->register();
		$this->assertFalse( has_filter( 'wp_headers', array( $module, 'filter_headers' ) ) );
	}

	public function test_enabled_registers_front_admin_and_login(): void {
		$options = new Options();
		$options->set( 'headers.enabled', true );
		$module = new SecurityHeaders( $options );
		$module->register();
		$this->assertNotFalse( has_filter( 'wp_headers', array( $module, 'filter_headers' ) ) );
		$this->assertNotFalse( has_action( 'admin_init', array( $module, 'send' ) ) );
		$this->assertNotFalse( has_action( 'login_init', array( $module, 'send' ) ) );
	}

	public function test_hsts_requires_opt_in_and_https(): void {
		$options = new Options();
		$module  = new SecurityHeaders( $options );

		Functions\when( 'is_ssl' )->justReturn( true );
		$this->assertArrayNotHasKey( 'Strict-Transport-Security', $module->headers() );

		$options->set( 'headers.hsts', true );
		$this->assertSame( 'max-age=31536000', $module->headers()['Strict-Transport-Security'] );

		Functions\when( 'is_ssl' )->justReturn( false );
		$this->assertArrayNotHasKey( 'Strict-Transport-Security', $module->headers() );
	}

	public function test_existing_headers_win(): void {
		Functions\when( 'is_ssl' )->justReturn( false );
		$merged = ( new SecurityHeaders( new Options() ) )->filter_headers( array( 'X-Frame-Options' => 'DENY' ) );
		$this->assertSame( 'DENY', $merged['X-Frame-Options'] );
		$this->assertSame( 'nosniff', $merged['X-Content-Type-Options'] );
		$this->assertSame( 'strict-origin-when-cross-origin', $merged['Referrer-Policy'] );
		$this->assertArrayHasKey( 'Permissions-Policy', $merged );
	}
}
