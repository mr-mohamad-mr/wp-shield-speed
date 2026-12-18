<?php
/**
 * Scan persistence contract.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Scan;

/**
 * Where scans and their findings are stored.
 */
interface ScanStore {

	/**
	 * Open a running scan and return its id.
	 *
	 * @param string $type       Scan type.
	 * @param string $trigger    What started it.
	 * @param string $started_at UTC MySQL datetime.
	 */
	public function create( string $type, string $trigger, string $started_at ): int;

	/**
	 * Mark a scan done and store its findings.
	 *
	 * @param ScanReport $report Report.
	 */
	public function complete( ScanReport $report ): void;

	/**
	 * Mark a scan failed.
	 *
	 * @param int    $id          Scan id.
	 * @param string $message     Error message.
	 * @param string $finished_at UTC MySQL datetime.
	 */
	public function fail( int $id, string $message, string $finished_at ): void;

	/**
	 * One scan row (summary decoded), or null.
	 *
	 * @param int $id Scan id.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array;

	/**
	 * Most recent completed scan, optionally of one type and older than an id.
	 *
	 * @param string|null $type      Scan type filter.
	 * @param int|null    $before_id Only scans with a smaller id.
	 * @return array<string, mixed>|null
	 */
	public function latest_completed( ?string $type = null, ?int $before_id = null ): ?array;

	/**
	 * Findings of a scan.
	 *
	 * @param int $scan_id Scan id.
	 * @return list<Finding>
	 */
	public function findings( int $scan_id ): array;

	/**
	 * Page of scans, newest first.
	 *
	 * @param int $page     1-based page.
	 * @param int $per_page Rows per page.
	 * @return array{items: list<array<string, mixed>>, total: int}
	 */
	public function paginate( int $page, int $per_page ): array;

	/**
	 * Keep only the newest $keep scans. Returns how many were deleted.
	 *
	 * @param int $keep Scans to keep.
	 */
	public function prune( int $keep ): int;

	/**
	 * Delete every scan opened by one trigger, with its findings. Returns how many scans were deleted.
	 *
	 * @param string $trigger Trigger name.
	 */
	public function delete_by_trigger( string $trigger ): int;
}
