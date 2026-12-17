<?php
/**
 * Autoloaded options size check.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks\Performance;

use WPShieldSpeed\Checks\AbstractCheck;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Performance\DbCleaner;

/**
 * Autoloaded options are read on every request; large totals slow every page.
 */
final class AutoloadSizeCheck extends AbstractCheck {

	public const WARN_BYTES = 800 * 1024;
	public const FAIL_BYTES = 2 * 1024 * 1024;

	/**
	 * Constructor.
	 *
	 * @param DbCleaner $db Database statistics.
	 */
	public function __construct( private DbCleaner $db ) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'autoload_size';
	}

	/** {@inheritDoc} */
	public function title(): string {
		return __( 'Autoloaded options size', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	public function category(): string {
		return self::CATEGORY_PERFORMANCE;
	}

	/** {@inheritDoc} */
	public function severity(): Severity {
		return Severity::MEDIUM;
	}

	/** {@inheritDoc} */
	public function run(): CheckResult {
		$report  = $this->db->autoload_report();
		$size    = size_format( $report['bytes'], 1 );
		$message = sprintf(
			/* translators: 1: size, 2: number of options. */
			__( 'Autoloaded options total %1$s across %2$d options.', 'wp-shield-speed' ),
			$size,
			$report['count']
		);

		if ( $report['bytes'] >= self::FAIL_BYTES ) {
			return CheckResult::fail( $message, $report );
		}
		if ( $report['bytes'] >= self::WARN_BYTES ) {
			return CheckResult::warn( $message, $report, Severity::LOW );
		}
		return CheckResult::pass( $message, $report );
	}
}
