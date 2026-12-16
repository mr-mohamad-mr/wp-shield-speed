<?php
/**
 * Database table prefix check.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks\Security;

use WPShieldSpeed\Checks\AbstractCheck;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;

/**
 * The default wp_ prefix makes blind SQL injection payloads easier to write.
 */
final class TablePrefixCheck extends AbstractCheck {

	/**
	 * Constructor.
	 *
	 * @param string $prefix Base table prefix ($wpdb->base_prefix).
	 */
	public function __construct( private string $prefix ) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'table_prefix';
	}

	/** {@inheritDoc} */
	public function title(): string {
		return __( 'Database table prefix', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	public function severity(): Severity {
		return Severity::LOW;
	}

	/** {@inheritDoc} */
	public function run(): CheckResult {
		if ( 'wp_' === strtolower( $this->prefix ) ) {
			return CheckResult::warn(
				__( 'Tables use the default "wp_" prefix. This is defence in depth only; change it on new installs.', 'wp-shield-speed' ),
				array( 'prefix' => $this->prefix )
			);
		}
		return CheckResult::pass(
			__( 'Tables use a custom prefix.', 'wp-shield-speed' ),
			array( 'prefix' => $this->prefix )
		);
	}
}
