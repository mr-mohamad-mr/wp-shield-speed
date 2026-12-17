<?php
/**
 * Database bloat check.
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
 * Counts removable rows. Cleanup deletes data, so it is an explicit action
 * (dashboard, REST or `wp shield db clean`), never a one-click "fix".
 */
final class DatabaseBloatCheck extends AbstractCheck {

	public const WARN_ROWS = 1000;
	public const FAIL_ROWS = 10000;

	/**
	 * Constructor.
	 *
	 * @param DbCleaner $db Database statistics.
	 */
	public function __construct( private DbCleaner $db ) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'database_bloat';
	}

	/** {@inheritDoc} */
	public function title(): string {
		return __( 'Database clutter', 'wp-shield-speed' );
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
		$stats   = $this->db->stats();
		$total   = array_sum( $stats );
		$message = sprintf(
			/* translators: %d: number of rows. */
			_n( '%d removable row (revisions, drafts, trash, spam, expired transients, orphaned meta).', '%d removable rows (revisions, drafts, trash, spam, expired transients, orphaned meta).', $total, 'wp-shield-speed' ),
			$total
		);
		$data = array(
			'items' => $stats,
			'total' => $total,
		);

		if ( $total >= self::FAIL_ROWS ) {
			return CheckResult::fail( $message, $data );
		}
		if ( $total >= self::WARN_ROWS ) {
			return CheckResult::warn( $message, $data, Severity::LOW );
		}
		return CheckResult::pass( $message, $data );
	}
}
