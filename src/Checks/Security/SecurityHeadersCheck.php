<?php
/**
 * HTTP security headers check.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks\Security;

use WPShieldSpeed\Checks\AbstractToggleCheck;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Http\HttpProbe;
use WPShieldSpeed\Settings\Options;

/**
 * Looks at the headers the home page actually sends.
 */
final class SecurityHeadersCheck extends AbstractToggleCheck {

	public const EXPECTED = array( 'x-frame-options', 'x-content-type-options', 'referrer-policy', 'permissions-policy' );

	/**
	 * Constructor.
	 *
	 * @param Options   $options Settings.
	 * @param HttpProbe $http    HTTP client.
	 */
	public function __construct( Options $options, private HttpProbe $http ) {
		parent::__construct( $options );
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'security_headers';
	}

	/** {@inheritDoc} */
	public function title(): string {
		return __( 'Security headers', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	public function severity(): Severity {
		return Severity::MEDIUM;
	}

	/** {@inheritDoc} */
	protected function target(): array {
		return array( 'headers.enabled' => true );
	}

	/** {@inheritDoc} */
	public function run(): CheckResult {
		$response = $this->http->get( home_url( '/' ) );

		if ( null === $response ) {
			if ( $this->is_applied() ) {
				return CheckResult::pass( __( 'Security headers are enabled (the home page could not be fetched to confirm).', 'wp-shield-speed' ) );
			}
			return CheckResult::fail( __( 'Security headers are not enabled and the home page could not be fetched to look for them.', 'wp-shield-speed' ) );
		}

		$missing = array();
		foreach ( self::EXPECTED as $header ) {
			if ( null === $response->header( $header ) ) {
				$missing[] = $header;
			}
		}

		$data = array(
			'missing' => $missing,
			'hsts'    => null !== $response->header( 'strict-transport-security' ),
		);

		if ( array() === $missing ) {
			return CheckResult::pass( __( 'The home page sends all recommended security headers.', 'wp-shield-speed' ), $data );
		}

		if ( $this->is_applied() ) {
			// Our headers are on, so something (a proxy or cache) strips them.
			return CheckResult::warn(
				sprintf(
					/* translators: %s: comma-separated header names. */
					__( 'Security headers are enabled but these are missing from the response, probably stripped by a proxy or cache: %s', 'wp-shield-speed' ),
					implode( ', ', $missing )
				),
				$data,
				Severity::LOW
			);
		}

		return CheckResult::fail(
			sprintf(
				/* translators: %s: comma-separated header names. */
				__( 'Missing security headers: %s', 'wp-shield-speed' ),
				implode( ', ', $missing )
			),
			$data
		);
	}

	/** {@inheritDoc} */
	protected function fixed_message(): string {
		return __( 'Security headers enabled. HSTS stays off until you opt in on the settings page.', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	protected function reverted_message(): string {
		return __( 'Security headers disabled.', 'wp-shield-speed' );
	}
}
