<?php
/**
 * WordPress core update check.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks\Security;

use WPShieldSpeed\Checks\AbstractCheck;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;

/**
 * Reads WordPress's own update data (no external calls) to spot an outdated core.
 */
final class CoreVersionCheck extends AbstractCheck {

	/** {@inheritDoc} */
	public function id(): string {
		return 'core_version';
	}

	/** {@inheritDoc} */
	public function title(): string {
		return __( 'WordPress core version', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	public function severity(): Severity {
		return Severity::HIGH;
	}

	/** {@inheritDoc} */
	public function run(): CheckResult {
		$current   = (string) get_bloginfo( 'version' );
		$transient = get_site_transient( 'update_core' );

		if ( ! is_object( $transient ) || empty( $transient->updates ) || ! is_array( $transient->updates ) ) {
			return CheckResult::skipped( __( 'WordPress has not fetched update information yet.', 'wp-shield-speed' ) );
		}

		$latest = null;
		foreach ( $transient->updates as $update ) {
			if ( is_object( $update ) && isset( $update->response, $update->current ) && 'upgrade' === $update->response ) {
				if ( null === $latest || version_compare( (string) $update->current, $latest, '>' ) ) {
					$latest = (string) $update->current;
				}
			}
		}

		if ( null !== $latest && version_compare( $current, $latest, '<' ) ) {
			$minor_behind = self::branch( $current ) === self::branch( $latest );
			return CheckResult::fail(
				sprintf(
					/* translators: 1: installed version, 2: available version. */
					__( 'WordPress %1$s is installed; %2$s is available.', 'wp-shield-speed' ),
					$current,
					$latest
				),
				array(
					'current' => $current,
					'latest'  => $latest,
				),
				$minor_behind ? Severity::HIGH : Severity::MEDIUM
			);
		}

		return CheckResult::pass(
			sprintf(
				/* translators: %s: installed version. */
				__( 'WordPress %s is up to date.', 'wp-shield-speed' ),
				$current
			),
			array( 'current' => $current )
		);
	}

	/**
	 * Major branch of a version, e.g. "6.4" for "6.4.3".
	 *
	 * @param string $version Version string.
	 */
	private static function branch( string $version ): string {
		$parts = explode( '.', $version );
		return $parts[0] . '.' . ( $parts[1] ?? '0' );
	}
}
