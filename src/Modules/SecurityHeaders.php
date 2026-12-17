<?php
/**
 * Sends HTTP security headers.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Modules;

use WPShieldSpeed\Core\ModuleInterface;
use WPShieldSpeed\Settings\Options;

/**
 * Adds conservative security headers to front-end, admin and login responses.
 * HSTS is opt-in and only sent over HTTPS, because it cannot be undone quickly.
 */
final class SecurityHeaders implements ModuleInterface {

	/**
	 * Constructor.
	 *
	 * @param Options $options Settings.
	 */
	public function __construct( private Options $options ) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'security_headers';
	}

	/** {@inheritDoc} */
	public function register(): void {
		if ( ! $this->options->get( 'headers.enabled' ) ) {
			return;
		}
		add_filter( 'wp_headers', array( $this, 'filter_headers' ) );
		add_action( 'admin_init', array( $this, 'send' ) );
		add_action( 'login_init', array( $this, 'send' ) );
	}

	/**
	 * Header map for this request.
	 *
	 * @return array<string, string>
	 */
	public function headers(): array {
		$headers = array(
			'X-Frame-Options'        => 'SAMEORIGIN',
			'X-Content-Type-Options' => 'nosniff',
			'Referrer-Policy'        => 'strict-origin-when-cross-origin',
			'Permissions-Policy'     => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
		);
		if ( $this->options->get( 'headers.hsts' ) && is_ssl() ) {
			$headers['Strict-Transport-Security'] = 'max-age=31536000';
		}
		/**
		 * Filters the security headers WP Shield & Speed sends.
		 *
		 * @param array<string, string> $headers Header name => value.
		 */
		return (array) apply_filters( 'wpss_security_headers', $headers );
	}

	/**
	 * Merge into front-end headers without overriding ones already set.
	 *
	 * @param array<string, string> $headers Core headers.
	 * @return array<string, string>
	 */
	public function filter_headers( array $headers ): array {
		return $headers + $this->headers();
	}

	/**
	 * Emit headers directly (admin and login screens skip wp_headers).
	 */
	public function send(): void {
		if ( headers_sent() ) {
			return;
		}
		foreach ( $this->headers() as $name => $value ) {
			header( $name . ': ' . $value );
		}
	}
}
