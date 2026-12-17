<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Security;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use WPShieldSpeed\Modules\LoginProtection;
use WPShieldSpeed\Security\LoginGuard;
use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\TestCase;

final class LoginGuardTest extends TestCase {

	private int $now = 1000000;

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'wp_salt' )->justReturn( 'salt' );
		Functions\when( 'sanitize_text_field' )->returnArg();
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( '_n' )->alias( fn( $single, $plural, $n ) => 1 === $n ? $single : $plural );
	}

	private function guard( int $max = 3, int $minutes = 10 ): LoginGuard {
		$options = new Options();
		$options->update(
			array(
				'login.max_attempts'    => $max,
				'login.lockout_minutes' => $minutes,
			)
		);
		return new LoginGuard( $options, fn() => $this->now );
	}

	public function test_counts_down_then_locks(): void {
		Actions\expectDone( 'wpss_login_lockout' )->once()->with( '203.0.113.5', $this->now + 600 );
		$guard = $this->guard();

		$this->assertSame( 2, $guard->record_failure( '203.0.113.5' ) );
		$this->assertSame( 1, $guard->record_failure( '203.0.113.5' ) );
		$this->assertSame( 0, $guard->lockout_remaining( '203.0.113.5' ) );
		$this->assertSame( 0, $guard->record_failure( '203.0.113.5' ) );
		$this->assertSame( 600, $guard->lockout_remaining( '203.0.113.5' ) );
		$this->assertSame( 0, $guard->lockout_remaining( '198.51.100.1' ), 'other IPs are unaffected' );
	}

	public function test_lock_expires(): void {
		$guard = $this->guard( 1, 1 );
		$guard->record_failure( '203.0.113.5' );
		$this->assertSame( 60, $guard->lockout_remaining( '203.0.113.5' ) );
		$this->now += 61;
		$this->assertSame( 0, $guard->lockout_remaining( '203.0.113.5' ) );
	}

	public function test_clear_resets_counter(): void {
		$guard = $this->guard();
		$guard->record_failure( '203.0.113.5' );
		$guard->clear( '203.0.113.5' );
		$this->assertSame( 2, $guard->record_failure( '203.0.113.5' ) );
	}

	public function test_ip_is_hashed_in_storage(): void {
		$this->guard()->record_failure( '203.0.113.5' );
		$key = array_key_first( $this->transients );
		$this->assertStringStartsWith( 't:' . LoginGuard::TRANSIENT_PREFIX, $key );
		$this->assertStringNotContainsString( '203.0.113.5', $key );
	}

	public function test_client_ip_uses_remote_addr_and_validates(): void {
		$_SERVER['REMOTE_ADDR'] = '198.51.100.7';
		$this->assertSame( '198.51.100.7', LoginGuard::client_ip() );

		Filters\expectApplied( 'wpss_client_ip' )->once()->andReturn( 'not-an-ip' );
		$this->assertSame( '0.0.0.0', LoginGuard::client_ip() );
		unset( $_SERVER['REMOTE_ADDR'] );
	}

	public function test_module_blocks_locked_clients_only(): void {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
		$options                = new Options();
		$guard                  = new LoginGuard( $options, fn() => $this->now );
		$module                 = new LoginProtection( $options, $guard );
		$user                   = new \stdClass();

		$this->assertSame( $user, $module->block_locked( $user ) );
		for ( $i = 0; $i < 5; $i++ ) {
			$module->on_failure();
		}
		$error = $module->block_locked( $user );
		$this->assertInstanceOf( \WP_Error::class, $error );
		$this->assertSame( 'wpss_locked_out', $error->get_error_code() );
		$this->assertStringContainsString( '15 minutes', $error->get_error_message() );

		$module->on_success();
		$this->assertSame( $user, $module->block_locked( $user ) );
		unset( $_SERVER['REMOTE_ADDR'] );
	}

	public function test_module_registers_hooks_only_when_enabled(): void {
		$options = new Options();
		$module  = new LoginProtection( $options, new LoginGuard( $options ) );
		$module->register();
		$this->assertSame( 30, has_filter( 'authenticate', array( $module, 'block_locked' ) ) );
		$this->assertNotFalse( has_action( 'wp_login_failed', array( $module, 'on_failure' ) ) );
		$this->assertSame( 'login_protection', $module->id() );
	}

	public function test_module_disabled_registers_nothing(): void {
		$options = new Options();
		$options->set( 'login.limit_attempts', false );
		$off = new LoginProtection( $options, new LoginGuard( $options ) );
		$off->register();
		$this->assertFalse( has_filter( 'authenticate', array( $off, 'block_locked' ) ) );
	}
}
