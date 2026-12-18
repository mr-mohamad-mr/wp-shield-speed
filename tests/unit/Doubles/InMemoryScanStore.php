<?php
/**
 * Array-backed scan store.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Doubles;

use WPShieldSpeed\Scan\Finding;
use WPShieldSpeed\Scan\ScanReport;
use WPShieldSpeed\Scan\ScanStore;

/**
 * Keeps scans in memory with the same semantics as WpdbScanStore.
 */
class InMemoryScanStore implements ScanStore {

	/** @var array<int, array<string, mixed>> */
	public array $scans = array();

	/** @var array<int, list<Finding>> */
	public array $findings = array();

	private int $next = 1;

	/** When true, create() fails the way $wpdb->insert() does on a missing table (id 0). */
	public bool $fail_create = false;

	public function create( string $type, string $trigger, string $started_at ): int {
		if ( $this->fail_create ) {
			return 0;
		}
		$id                 = $this->next++;
		$this->scans[ $id ] = array(
			'id'          => $id,
			'type'        => $type,
			'trigger'     => $trigger,
			'status'      => 'running',
			'score'       => null,
			'grade'       => null,
			'summary'     => array(),
			'started_at'  => $started_at,
			'finished_at' => null,
		);
		return $id;
	}

	public function complete( ScanReport $report ): void {
		$this->scans[ $report->id ]    = array_merge(
			$this->scans[ $report->id ],
			array(
				'status'      => 'done',
				'score'       => $report->score,
				'grade'       => $report->grade,
				'summary'     => $report->summary(),
				'finished_at' => $report->finished_at,
			)
		);
		$this->findings[ $report->id ] = $report->findings;
	}

	public function fail( int $id, string $message, string $finished_at ): void {
		$this->scans[ $id ]['status']      = 'failed';
		$this->scans[ $id ]['summary']     = array( 'error' => $message );
		$this->scans[ $id ]['finished_at'] = $finished_at;
	}

	public function find( int $id ): ?array {
		return $this->scans[ $id ] ?? null;
	}

	public function latest_completed( ?string $type = null, ?int $before_id = null ): ?array {
		foreach ( array_reverse( $this->scans, true ) as $id => $scan ) {
			if ( 'done' === $scan['status'] && ( null === $type || $type === $scan['type'] ) && ( null === $before_id || $id < $before_id ) ) {
				return $scan;
			}
		}
		return null;
	}

	public function findings( int $scan_id ): array {
		return $this->findings[ $scan_id ] ?? array();
	}

	public function paginate( int $page, int $per_page ): array {
		$all = array_values( array_reverse( $this->scans ) );
		return array(
			'items' => array_slice( $all, ( max( 1, $page ) - 1 ) * $per_page, $per_page ),
			'total' => count( $all ),
		);
	}

	public function prune( int $keep ): int {
		$ids     = array_keys( $this->scans );
		rsort( $ids );
		$drop    = array_slice( $ids, $keep );
		foreach ( $drop as $id ) {
			unset( $this->scans[ $id ], $this->findings[ $id ] );
		}
		return count( $drop );
	}

	public function delete_by_trigger( string $trigger ): int {
		$count = 0;
		foreach ( $this->scans as $id => $scan ) {
			if ( $trigger === $scan['trigger'] ) {
				unset( $this->scans[ $id ], $this->findings[ $id ] );
				++$count;
			}
		}
		return $count;
	}
}
