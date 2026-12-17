<?php
/**
 * Hooks login limiting into the authentication flow.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Modules;

use WPShieldSpeed\Core\ModuleInterface;
use WPShieldSpeed\Security\LoginGuard;
use WPShieldSpeed\Settings\Options;

/**
 * Blocks authentication for locked-out IPs and counts failures.
 */
final class LoginProtection implements ModuleInterface {

	/**
	 * Constructor.
	 *
	 * @param Options    $options Settings.
	 * @param LoginGuard $guard   Lockout state.
	 */
	public function __construct( private Options $options, private LoginGuard $guard ) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'login_protection';
	}

	/** {@inheritDoc} */
	public function register(): void {
		if ( ! $this->options->get( 'login.limit_attempts' ) ) {
			return;
		}
		// After core's username/password handlers (20) so a correct password is still refused while locked.
		add_filter( 'authenticate', array( $this, 'block_locked' ), 30, 1 );
		add_action( 'wp_login_failed', array( $this, 'on_failure' ) );
		add_action( 'wp_login', array( $this, 'on_success' ) );
	}

	/**
	 * Refuse authentication while the client is locked out.
	 *
	 * @param mixed $user WP_User, WP_Error or null.
	 * @return mixed
	 */
	public function block_locked( $user ) {
		$remaining = $this->guard->lockout_remaining( LoginGuard::client_ip() );
		if ( $remaining <= 0 ) {
			return $user;
		}
		return new \WP_Error(
			'wpss_locked_out',
			sprintf(
				/* translators: %d: minutes. */
				_n( 'Too many failed login attempts. Try again in %d minute.', 'Too many failed login attempts. Try again in %d minutes.', (int) ceil( $remaining / 60 ), 'wp-shield-speed' ),
				(int) ceil( $remaining / 60 )
			)
		);
	}

	/**
	 * Count a failed login.
	 */
	public function on_failure(): void {
		$this->guard->record_failure( LoginGuard::client_ip() );
	}

	/**
	 * Reset the counter after a successful login.
	 */
	public function on_success(): void {
		$this->guard->clear( LoginGuard::client_ip() );
	}
}
