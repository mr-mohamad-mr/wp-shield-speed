<?php
/**
 * Runs scans end to end.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Scan;

use WPShieldSpeed\Checks\CheckRegistry;
use WPShieldSpeed\Settings\Options;

/**
 * Runs the registry, scores the findings, diffs them against the previous scan
 * of the same type, stores everything and prunes old history.
 */
class ScanEngine {

	public const TYPES    = array( 'full', 'security', 'performance' );
	public const LOCK     = 'wpss_scan_lock';
	public const LOCK_TTL = 600;

	/**
	 * Clock returning a UTC MySQL datetime (injectable for tests).
	 *
	 * @var callable(): string
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param CheckRegistry            $registry Checks.
	 * @param ScanStore                $store    Persistence.
	 * @param Scorer                   $scorer   Scoring.
	 * @param Options                  $options  Settings.
	 * @param (callable():string)|null $clock    Clock.
	 */
	public function __construct(
		private CheckRegistry $registry,
		private ScanStore $store,
		private Scorer $scorer,
		private Options $options,
		?callable $clock = null
	) {
		$this->clock = $clock ?? static fn(): string => gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Run a scan.
	 *
	 * @param string $type    full, security or performance.
	 * @param string $trigger What started it (manual, cron, fallback, cli, rest).
	 * @throws \InvalidArgumentException For an unknown type.
	 * @throws ScanInProgressException   When another scan is running.
	 * @throws \Throwable                Re-thrown after the scan is marked failed.
	 */
	public function run( string $type = 'full', string $trigger = 'manual' ): ScanReport {
		if ( ! in_array( $type, self::TYPES, true ) ) {
			throw new \InvalidArgumentException( sprintf( 'Unknown scan type "%s".', esc_html( $type ) ) );
		}
		if ( false !== get_transient( self::LOCK ) ) {
			throw new ScanInProgressException( esc_html__( 'A scan is already running.', 'wp-shield-speed' ) );
		}
		set_transient( self::LOCK, 1, self::LOCK_TTL );

		$started = ( $this->clock )();
		$id      = $this->store->create( $type, sanitize_key( $trigger ), $started );

		try {
			$report = $this->execute( $id, $type, sanitize_key( $trigger ), $started );
			$this->store->complete( $report );
			$this->store->prune( (int) $this->options->get( 'scan.history_limit' ) );
			update_option( 'wpss_last_scan', strtotime( $report->finished_at . ' UTC' ), false );
		} catch ( \Throwable $e ) {
			$this->store->fail( $id, $e->getMessage(), ( $this->clock )() );
			throw $e;
		} finally {
			delete_transient( self::LOCK );
		}

		/**
		 * Fires after a scan is stored.
		 *
		 * @param ScanReport $report The report.
		 */
		do_action( 'wpss_scan_completed', $report );

		return $report;
	}

	/**
	 * Run checks and build the report.
	 *
	 * @param int    $id      Scan id.
	 * @param string $type    Scan type.
	 * @param string $trigger Trigger.
	 * @param string $started Start time.
	 */
	private function execute( int $id, string $type, string $trigger, string $started ): ScanReport {
		$category = 'full' === $type ? null : $type;
		$findings = array();
		foreach ( $this->registry->all( $category ) as $check ) {
			$findings[] = Finding::from_result( $check, $this->registry->run_one( $check ) );
		}

		$category_scores = $this->scorer->category_scores( $findings );
		$score           = $this->scorer->overall( $category_scores );
		$grade           = null === $score ? null : Scorer::grade( $score );

		$previous          = $this->store->latest_completed( $type, $id );
		$previous_findings = null === $previous ? array() : $this->store->findings( (int) $previous['id'] );
		$delta             = null !== $previous && null !== $previous['score'] && null !== $score ? $score - (int) $previous['score'] : null;

		return new ScanReport(
			$id,
			$type,
			$trigger,
			$score,
			$grade,
			$category_scores,
			$findings,
			Diff::between( $findings, $previous_findings, null === $previous ? null : (int) $previous['id'], $delta ),
			$started,
			( $this->clock )(),
			null === $previous ? null : $previous['grade']
		);
	}
}
