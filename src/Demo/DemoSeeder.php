<?php
/**
 * Sample scan history for demos and screenshots.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Demo;

use WPShieldSpeed\Checks\CheckInterface;
use WPShieldSpeed\Checks\CheckRegistry;
use WPShieldSpeed\Checks\FixableInterface;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Scan\Diff;
use WPShieldSpeed\Scan\Finding;
use WPShieldSpeed\Scan\ScanReport;
use WPShieldSpeed\Scan\Scorer;
use WPShieldSpeed\Scan\ScanStore;

/**
 * Writes a believable story into the scan history: a site that starts with
 * several problems and gets hardened over two weeks, with one small regression.
 *
 * The data is deterministic, never calls a real check and is stored with the
 * trigger {@see self::TRIGGER}, so it can be removed again without touching real scans.
 */
final class DemoSeeder {

	public const TRIGGER   = 'demo';
	public const MAX_SCANS = 8;

	/**
	 * Check id => status per story step (oldest first). Missing checks pass.
	 * Letters: p = pass, w = warn, f = fail.
	 */
	private const STORY = array(
		'xmlrpc'             => 'ffpppppp',
		'file_editing'       => 'ffpppppp',
		'user_enumeration'   => 'fffppppp',
		'security_headers'   => 'ffffwppp',
		'login_limit'        => 'ffffffpp',
		'admin_username'     => 'wwwwwwww',
		'core_version'       => 'ppppwwpp',
		'page_cache'         => 'fffffppp',
		'asset_optimisation' => 'wwwwwppp',
		'heartbeat'          => 'wwwwwwpp',
		'database_bloat'     => 'pppwwwww',
		'autoload_size'      => 'wwwwwwwp',
		'response_probe'     => 'pwpppppp',
	);

	/**
	 * Constructor.
	 *
	 * @param CheckRegistry $registry Checks that supply ids, titles and severities.
	 * @param ScanStore     $store    Where the scans are written.
	 * @param Scorer        $scorer   Scoring.
	 */
	public function __construct(
		private CheckRegistry $registry,
		private ScanStore $store,
		private Scorer $scorer
	) {
	}

	/**
	 * Create sample full scans, one every two days, newest about an hour ago.
	 *
	 * @param int      $count Scans to create (2 to 8; the story's last steps are used).
	 * @param int|null $now   Unix time of "now" (defaults to the current time).
	 * @return int[] Ids of the new scans, oldest first (empty when the store could not create a scan).
	 */
	public function seed( int $count = self::MAX_SCANS, ?int $now = null ): array {
		$count = max( 2, min( self::MAX_SCANS, $count ) );
		$now ??= time();
		$first = self::MAX_SCANS - $count;

		$ids               = array();
		$previous          = null;
		$previous_findings = array();

		for ( $step = $first; $step < self::MAX_SCANS; $step++ ) {
			$age      = ( self::MAX_SCANS - 1 - $step ) * 2 * DAY_IN_SECONDS;
			$started  = $now - $age - ( 0 === $age ? HOUR_IN_SECONDS : 0 );
			$findings = $this->findings( $step );

			$id = $this->store->create( 'full', self::TRIGGER, gmdate( 'Y-m-d H:i:s', $started ) );
			if ( $id <= 0 ) {
				// The insert failed (for example the tables are missing); stop instead of writing orphan findings.
				break;
			}

			$category_scores = $this->scorer->category_scores( $findings );
			$score           = $this->scorer->overall( $category_scores );
			$grade           = null === $score ? null : Scorer::grade( $score );
			$delta           = null !== $previous && null !== $previous['score'] && null !== $score ? $score - (int) $previous['score'] : null;

			$this->store->complete(
				new ScanReport(
					$id,
					'full',
					self::TRIGGER,
					$score,
					$grade,
					$category_scores,
					$findings,
					Diff::between( $findings, $previous_findings, $previous['id'] ?? null, $delta ),
					gmdate( 'Y-m-d H:i:s', $started ),
					gmdate( 'Y-m-d H:i:s', $started + 4 ),
					$previous['grade'] ?? null
				)
			);

			$previous          = array(
				'id'    => $id,
				'score' => $score,
				'grade' => $grade,
			);
			$previous_findings = $findings;
			$ids[]             = $id;
		}

		return $ids;
	}

	/**
	 * Remove every sample scan and its findings.
	 *
	 * @return int Scans removed.
	 */
	public function clear(): int {
		return $this->store->delete_by_trigger( self::TRIGGER );
	}

	/**
	 * Findings for one step of the story.
	 *
	 * @param int $step 0-based step.
	 * @return Finding[]
	 */
	private function findings( int $step ): array {
		$findings = array();
		foreach ( $this->registry->all() as $check ) {
			$status     = $this->status_for( $check, $step );
			$findings[] = new Finding(
				$check->id(),
				$check->category(),
				$check->severity(),
				$status,
				$check->title(),
				self::message( $status ),
				$check instanceof FixableInterface,
				array( 'demo' => true )
			);
		}
		return $findings;
	}

	/**
	 * Status of a check at a story step.
	 *
	 * @param CheckInterface $check Check.
	 * @param int            $step  0-based step.
	 */
	private function status_for( CheckInterface $check, int $step ): Status {
		$letter = substr( self::STORY[ $check->id() ] ?? '', $step, 1 );
		return match ( $letter ) {
			'f'     => Status::FAIL,
			'w'     => Status::WARN,
			default => Status::PASS,
		};
	}

	/**
	 * Sample message.
	 *
	 * @param Status $status Status.
	 */
	private static function message( Status $status ): string {
		return match ( $status ) {
			Status::FAIL => 'Sample data: this check reported a problem.',
			Status::WARN => 'Sample data: this check reported something worth a look.',
			default      => 'Sample data: this check passed.',
		};
	}
}
