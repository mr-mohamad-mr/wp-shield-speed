<?php
/**
 * Persistent object cache check.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks\Performance;

use WPShieldSpeed\Checks\AbstractCheck;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;

/**
 * Detects a persistent object cache and which backends the server could use.
 */
final class ObjectCacheCheck extends AbstractCheck {

	/** {@inheritDoc} */
	public function id(): string {
		return 'object_cache';
	}

	/** {@inheritDoc} */
	public function title(): string {
		return __( 'Persistent object cache', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	public function category(): string {
		return self::CATEGORY_PERFORMANCE;
	}

	/** {@inheritDoc} */
	public function severity(): Severity {
		return Severity::LOW;
	}

	/** {@inheritDoc} */
	public function run(): CheckResult {
		$available = array_values(
			array_filter(
				array( 'redis', 'memcached', 'memcache', 'apcu' ),
				static fn( string $ext ) => extension_loaded( $ext )
			)
		);

		if ( wp_using_ext_object_cache() ) {
			return CheckResult::pass( __( 'A persistent object cache is in use.', 'wp-shield-speed' ), array( 'available' => $available ) );
		}

		if ( array() !== $available ) {
			return CheckResult::warn(
				sprintf(
					/* translators: %s: PHP extension names. */
					__( 'No persistent object cache, although the server supports %s. A drop-in for it would cut repeated database queries.', 'wp-shield-speed' ),
					implode( ', ', $available )
				),
				array( 'available' => $available )
			);
		}

		return CheckResult::warn(
			__( 'No persistent object cache. Ask your host about Redis or Memcached for busy sites.', 'wp-shield-speed' ),
			array( 'available' => array() ),
			Severity::INFO
		);
	}
}
