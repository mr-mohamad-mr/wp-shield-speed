<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Integration;

use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Core\Lifecycle;
use WPShieldSpeed\Plugin;
use WPShieldSpeed\Scan\ScanEngine;
use WPShieldSpeed\Scan\ScanStore;
use WPShieldSpeed\Settings\Options;

/**
 * Full scans against real WordPress, stored in the real custom tables.
 */
final class ScanEngineTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Lifecycle::activate();
	}

	private function engine(): ScanEngine {
		return Plugin::instance()->container()->get( ScanEngine::class );
	}

	private function store(): ScanStore {
		return Plugin::instance()->container()->get( ScanStore::class );
	}

	public function test_full_scan_runs_every_check_and_persists(): void {
		$report = $this->engine()->run( 'full', 'manual' );

		$this->assertCount( 22, $report->findings );
		foreach ( $report->findings as $finding ) {
			$this->assertNotSame( Status::ERROR, $finding->status, "{$finding->check_id}: {$finding->message}" );
		}
		$this->assertArrayHasKey( 'security', $report->category_scores );
		$this->assertArrayHasKey( 'performance', $report->category_scores );
		$this->assertMatchesRegularExpression( '/^[ABCDF]$/', (string) $report->grade );

		$row = $this->store()->find( $report->id );
		$this->assertSame( 'done', $row['status'] );
		$this->assertSame( $report->score, $row['score'] );
		$this->assertSame( $report->category_scores, $row['summary']['category_scores'] );

		$stored = $this->store()->findings( $report->id );
		$this->assertCount( 22, $stored );
		$this->assertSame(
			array_map( static fn( $f ) => $f->to_array(), $report->findings ),
			array_map( static fn( $f ) => $f->to_array(), $stored )
		);
	}

	public function test_second_scan_reports_resolved_problem(): void {
		$first = $this->engine()->run();
		$this->assertContains( 'xmlrpc', $first->diff->added );

		Plugin::instance()->container()->get( Options::class )->set( 'hardening.disable_xmlrpc', true );
		$second = $this->engine()->run();

		$this->assertSame( $first->id, $second->diff->previous_id );
		$this->assertContains( 'xmlrpc', $second->diff->resolved );
		$this->assertGreaterThan( 0, $second->diff->score_delta );
		$this->assertSame( $first->id, $this->store()->latest_completed( 'full', $second->id )['id'] );
	}

	public function test_history_pagination_and_pruning(): void {
		Plugin::instance()->container()->get( Options::class )->set( 'scan.history_limit', 5 );
		$ids = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$ids[] = $this->engine()->run( 'security' )->id;
		}

		$page = $this->store()->paginate( 1, 3 );
		$this->assertSame( 5, $page['total'] );
		$this->assertSame( array_slice( array_reverse( $ids ), 0, 3 ), array_column( $page['items'], 'id' ) );
		$this->assertNull( $this->store()->find( $ids[0] ) );
		$this->assertSame( array(), $this->store()->findings( $ids[0] ), 'findings of pruned scans are deleted too' );
	}

	public function test_completed_hook_and_last_scan_option(): void {
		$seen = null;
		add_action(
			'wpss_scan_completed',
			static function ( $report ) use ( &$seen ) {
				$seen = $report;
			}
		);
		$report = $this->engine()->run( 'performance', 'cli' );
		$this->assertSame( $report, $seen );
		$this->assertEqualsWithDelta( time(), (int) get_option( 'wpss_last_scan' ), 120 );
	}
}
