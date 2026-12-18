<?php
/**
 * Scan persistence in the plugin's custom tables.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Scan;

use WPShieldSpeed\Database\Schema;

/**
 * Stores scans in {prefix}wpss_scans and findings in {prefix}wpss_findings.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom tables; names come from Schema.
 */
final class WpdbScanStore implements ScanStore {

	/**
	 * Constructor.
	 *
	 * @param Schema $schema Table names.
	 */
	public function __construct( private Schema $schema ) {
	}

	/**
	 * Open a running scan and return its id.
	 *
	 * @param string $type       Scan type.
	 * @param string $trigger    What started it.
	 * @param string $started_at UTC MySQL datetime.
	 */
	public function create( string $type, string $trigger, string $started_at ): int {
		global $wpdb;
		$wpdb->insert(
			$this->schema->scans_table(),
			array(
				'scan_type'      => $type,
				'trigger_source' => $trigger,
				'status'         => 'running',
				'started_at'     => $started_at,
			),
			array( '%s', '%s', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Mark a scan done and store its findings.
	 *
	 * @param ScanReport $report Report.
	 */
	public function complete( ScanReport $report ): void {
		global $wpdb;
		$findings_table = $this->schema->findings_table();

		foreach ( $report->findings as $finding ) {
			$wpdb->insert(
				$findings_table,
				array(
					'scan_id'  => $report->id,
					'check_id' => $finding->check_id,
					'category' => $finding->category,
					'severity' => $finding->severity->value,
					'status'   => $finding->status->value,
					'title'    => mb_substr( $finding->title, 0, 191 ),
					'message'  => $finding->message,
					'fixable'  => $finding->fixable ? 1 : 0,
					'data'     => wp_json_encode( $finding->data ),
				),
				array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' )
			);
		}

		$data    = array(
			'status'      => 'done',
			'summary'     => wp_json_encode( $report->summary() ),
			'finished_at' => $report->finished_at,
		);
		$formats = array( '%s', '%s', '%s' );
		if ( null !== $report->score ) {
			$data['score'] = $report->score;
			$data['grade'] = (string) $report->grade;
			array_push( $formats, '%d', '%s' );
		}
		$wpdb->update( $this->schema->scans_table(), $data, array( 'id' => $report->id ), $formats, array( '%d' ) );
	}

	/**
	 * Mark a scan failed.
	 *
	 * @param int    $id          Scan id.
	 * @param string $message     Error message.
	 * @param string $finished_at UTC MySQL datetime.
	 */
	public function fail( int $id, string $message, string $finished_at ): void {
		global $wpdb;
		$wpdb->update(
			$this->schema->scans_table(),
			array(
				'status'      => 'failed',
				'summary'     => wp_json_encode( array( 'error' => $message ) ),
				'finished_at' => $finished_at,
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * One scan, or null.
	 *
	 * @param int $id Scan id.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->schema->scans_table()} WHERE id = %d", $id ),
			ARRAY_A
		);
		return is_array( $row ) ? self::hydrate( $row ) : null;
	}

	/**
	 * Most recent completed scan.
	 *
	 * @param string|null $type      Scan type filter.
	 * @param int|null    $before_id Only scans with a smaller id.
	 * @return array<string, mixed>|null
	 */
	public function latest_completed( ?string $type = null, ?int $before_id = null ): ?array {
		global $wpdb;
		$where  = array( "status = 'done'" );
		$params = array();
		if ( null !== $type ) {
			$where[]  = 'scan_type = %s';
			$params[] = $type;
		}
		if ( null !== $before_id ) {
			$where[]  = 'id < %d';
			$params[] = $before_id;
		}
		$sql = "SELECT * FROM {$this->schema->scans_table()} WHERE " . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT 1';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared below when params exist.
		$row = $wpdb->get_row( array() === $params ? $sql : $wpdb->prepare( $sql, ...$params ), ARRAY_A );
		return is_array( $row ) ? self::hydrate( $row ) : null;
	}

	/**
	 * Findings of a scan.
	 *
	 * @param int $scan_id Scan id.
	 * @return list<Finding>
	 */
	public function findings( int $scan_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$this->schema->findings_table()} WHERE scan_id = %d ORDER BY id ASC", $scan_id ),
			ARRAY_A
		);
		return array_values( array_map( array( Finding::class, 'from_row' ), is_array( $rows ) ? $rows : array() ) );
	}

	/**
	 * Page of scans, newest first.
	 *
	 * @param int $page     1-based page.
	 * @param int $per_page Rows per page (max 100).
	 * @return array{items: list<array<string, mixed>>, total: int}
	 */
	public function paginate( int $page, int $per_page ): array {
		global $wpdb;
		$page     = max( 1, $page );
		$per_page = max( 1, min( 100, $per_page ) );
		$table    = $this->schema->scans_table();

		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, ( $page - 1 ) * $per_page ),
			ARRAY_A
		);
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );

		return array(
			'items' => array_values( array_map( array( self::class, 'hydrate' ), is_array( $rows ) ? $rows : array() ) ),
			'total' => $total,
		);
	}

	/**
	 * Keep only the newest scans.
	 *
	 * @param int $keep Scans to keep.
	 */
	public function prune( int $keep ): int {
		global $wpdb;
		$table  = $this->schema->scans_table();
		$cutoff = $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$table} ORDER BY id DESC LIMIT 1 OFFSET %d", max( 0, $keep - 1 ) )
		);
		if ( null === $cutoff ) {
			return 0;
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$this->schema->findings_table()} WHERE scan_id < %d", (int) $cutoff ) );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id < %d", (int) $cutoff ) );
	}

	/**
	 * Delete every scan opened by one trigger, with its findings.
	 *
	 * @param string $trigger Trigger name.
	 */
	public function delete_by_trigger( string $trigger ): int {
		global $wpdb;
		$scans    = $this->schema->scans_table();
		$findings = $this->schema->findings_table();

		$wpdb->query(
			$wpdb->prepare( "DELETE f FROM {$findings} f INNER JOIN {$scans} s ON s.id = f.scan_id WHERE s.trigger_source = %s", $trigger )
		);
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$scans} WHERE trigger_source = %s", $trigger ) );
	}

	/**
	 * Cast types and decode the summary.
	 *
	 * @param array<string, mixed> $row Raw row.
	 * @return array<string, mixed>
	 */
	public static function hydrate( array $row ): array {
		$summary = isset( $row['summary'] ) && is_string( $row['summary'] ) ? json_decode( $row['summary'], true ) : null;
		return array(
			'id'          => (int) $row['id'],
			'type'        => (string) $row['scan_type'],
			'trigger'     => (string) $row['trigger_source'],
			'status'      => (string) $row['status'],
			'score'       => null === $row['score'] ? null : (int) $row['score'],
			'grade'       => null === $row['grade'] ? null : (string) $row['grade'],
			'summary'     => is_array( $summary ) ? $summary : array(),
			'started_at'  => (string) $row['started_at'],
			'finished_at' => null === $row['finished_at'] ? null : (string) $row['finished_at'],
		);
	}
}
