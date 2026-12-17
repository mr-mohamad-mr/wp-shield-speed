<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Scan;

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use WPShieldSpeed\Checks\CheckInterface;
use WPShieldSpeed\Checks\CheckRegistry;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Scan\ScanEngine;
use WPShieldSpeed\Scan\ScanInProgressException;
use WPShieldSpeed\Scan\ScanReport;
use WPShieldSpeed\Scan\Scorer;
use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\Doubles\InMemoryScanStore;
use WPShieldSpeed\Tests\Unit\Doubles\StubCheck;
use WPShieldSpeed\Tests\Unit\TestCase;

final class ScanEngineTest extends TestCase {

	private CheckRegistry $registry;
	private InMemoryScanStore $store;
	private Options $options;
	private StubCheck $xmlrpc;

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'sanitize_key' )->alias( fn( $k ) => strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', $k ) ) );

		$this->registry = new CheckRegistry();
		$this->xmlrpc   = new StubCheck( 'xmlrpc', CheckResult::fail( 'open' ), CheckInterface::CATEGORY_SECURITY, Severity::MEDIUM );
		$this->registry->add( $this->xmlrpc );
		$this->registry->add( new StubCheck( 'core_version', CheckResult::pass( 'ok' ), CheckInterface::CATEGORY_SECURITY, Severity::HIGH ) );
		$this->registry->add( new StubCheck( 'page_cache', CheckResult::warn( 'off' ), CheckInterface::CATEGORY_PERFORMANCE, Severity::MEDIUM ) );
		$this->store   = new InMemoryScanStore();
		$this->options = new Options();
	}

	private function engine(): ScanEngine {
		return new ScanEngine( $this->registry, $this->store, new Scorer(), $this->options, static fn() => '2026-12-17 06:00:00' );
	}

	public function test_full_scan_scores_stores_and_fires_hook(): void {
		Actions\expectDone( 'wpss_scan_completed' )->once()->with( \Mockery::type( ScanReport::class ) );

		$report = $this->engine()->run( 'full', 'manual' );

		$this->assertSame( 1, $report->id );
		$this->assertSame( array( 'security' => 92, 'performance' => 96 ), $report->category_scores );
		$this->assertSame( 94, $report->score );
		$this->assertSame( 'A', $report->grade );
		$this->assertCount( 3, $report->findings );
		$this->assertSame( array( 'xmlrpc', 'page_cache' ), $report->diff->added, 'first scan: every problem is new' );
		$this->assertNull( $report->diff->previous_id );

		$this->assertSame( 'done', $this->store->scans[1]['status'] );
		$this->assertSame( 94, $this->store->scans[1]['score'] );
		$this->assertSame( strtotime( '2026-12-17 06:00:00 UTC' ), $this->wp_options['wpss_last_scan'] );
		$this->assertArrayNotHasKey( 't:' . ScanEngine::LOCK, $this->transients, 'lock released' );
	}

	public function test_second_scan_diffs_against_previous_of_same_type(): void {
		$engine = $this->engine();
		$engine->run();
		$engine->run( 'performance' );

		$this->xmlrpc->result = CheckResult::pass( 'closed' );
		$report               = $engine->run();

		$this->assertSame( 1, $report->diff->previous_id, 'skips the performance-only scan' );
		$this->assertSame( array( 'xmlrpc' ), $report->diff->resolved );
		$this->assertSame( array( 'page_cache' ), $report->diff->persisting );
		$this->assertSame( 4, $report->diff->score_delta );
		$this->assertSame( 'A', $report->previous_grade );
	}

	public function test_category_scan_runs_only_that_category(): void {
		$report = $this->engine()->run( 'security', 'cli' );
		$this->assertSame( array( 'xmlrpc', 'core_version' ), array_map( static fn( $f ) => $f->check_id, $report->findings ) );
		$this->assertSame( array( 'security' => 92 ), $report->category_scores );
		$this->assertSame( 92, $report->score );
		$this->assertSame( 'cli', $report->trigger );
	}

	public function test_rejects_unknown_type(): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->engine()->run( 'everything' );
	}

	public function test_lock_blocks_concurrent_scans(): void {
		$this->transients[ 't:' . ScanEngine::LOCK ] = 1;
		$this->expectException( ScanInProgressException::class );
		$this->engine()->run();
	}

	public function test_failure_marks_scan_failed_and_releases_lock(): void {
		$store = new class() extends \WPShieldSpeed\Tests\Unit\Doubles\InMemoryScanStore {
			public function complete( ScanReport $report ): void {
				throw new \RuntimeException( 'disk full' );
			}
		};
		$engine = new ScanEngine( $this->registry, $store, new Scorer(), $this->options, static fn() => '2026-12-17 06:00:00' );

		try {
			$engine->run();
			$this->fail( 'exception expected' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'disk full', $e->getMessage() );
		}
		$this->assertSame( 'failed', $store->scans[1]['status'] );
		$this->assertSame( array( 'error' => 'disk full' ), $store->scans[1]['summary'] );
		$this->assertArrayNotHasKey( 't:' . ScanEngine::LOCK, $this->transients );
	}

	public function test_history_is_pruned_to_the_limit(): void {
		$this->options->set( 'scan.history_limit', 5 );
		$engine = $this->engine();
		for ( $i = 0; $i < 7; $i++ ) {
			$engine->run();
		}
		$this->assertSame( array( 7, 6, 5, 4, 3 ), array_keys( array_reverse( $this->store->scans, true ) ) );
	}

	public function test_report_summary_and_array(): void {
		$report = $this->engine()->run();
		$this->assertSame( 1, $report->status_counts()['fail'] );
		$this->assertSame( 1, $report->status_counts()['warn'] );
		$this->assertCount( 2, $report->problems() );
		$this->assertSame( array( 'category_scores', 'counts', 'diff' ), array_keys( $report->summary() ) );
		$this->assertSame( 'done', $report->to_array()['status'] );
		$this->assertCount( 3, $report->to_array()['findings'] );
	}
}
