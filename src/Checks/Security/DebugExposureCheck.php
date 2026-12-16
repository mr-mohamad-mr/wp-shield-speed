<?php
/**
 * Debug output exposure check.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks\Security;

use WPShieldSpeed\Checks\AbstractCheck;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Core\Environment;

/**
 * Detects PHP errors being printed to visitors or logged to a public file.
 */
final class DebugExposureCheck extends AbstractCheck {

	/**
	 * Constructor.
	 *
	 * @param Environment $env Environment.
	 */
	public function __construct( private Environment $env ) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'debug_exposure';
	}

	/** {@inheritDoc} */
	public function title(): string {
		return __( 'Debug output exposure', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	public function severity(): Severity {
		return Severity::HIGH;
	}

	/** {@inheritDoc} */
	public function run(): CheckResult {
		$debug   = (bool) $this->env->constant( 'WP_DEBUG', false );
		$display = $this->env->is_defined( 'WP_DEBUG_DISPLAY' ) ? (bool) $this->env->constant( 'WP_DEBUG_DISPLAY' ) : true;
		$log     = $this->env->constant( 'WP_DEBUG_LOG', false );

		if ( $debug && $display ) {
			return CheckResult::fail(
				__( 'WP_DEBUG is on and errors are displayed, leaking paths and internals to visitors.', 'wp-shield-speed' ),
				array(
					'WP_DEBUG'         => true,
					'WP_DEBUG_DISPLAY' => true,
				)
			);
		}

		if ( $debug && true === $log ) {
			return CheckResult::warn(
				__( 'WP_DEBUG_LOG writes to wp-content/debug.log, which is usually publicly downloadable. Point it to a path outside the web root.', 'wp-shield-speed' ),
				array( 'WP_DEBUG_LOG' => true ),
				Severity::MEDIUM
			);
		}

		if ( ! $debug && self::ini_on( $this->env->ini( 'display_errors' ) ) ) {
			return CheckResult::warn(
				__( 'PHP display_errors is enabled at server level; errors can reach visitors.', 'wp-shield-speed' ),
				array( 'display_errors' => true ),
				Severity::MEDIUM
			);
		}

		return CheckResult::pass( __( 'Errors are not shown to visitors.', 'wp-shield-speed' ) );
	}

	/**
	 * Interpret an ini flag value.
	 *
	 * @param string|false $value Raw ini value.
	 */
	private static function ini_on( $value ): bool {
		if ( false === $value ) {
			return false;
		}
		return in_array( strtolower( trim( (string) $value ) ), array( '1', 'on', 'yes', 'true', 'stdout', 'stderr' ), true );
	}
}
