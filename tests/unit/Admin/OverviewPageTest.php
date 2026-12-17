<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Admin;

use WPShieldSpeed\Admin\Pages\OverviewPage;
use WPShieldSpeed\Checks\CheckInterface;
use WPShieldSpeed\Checks\CheckRegistry;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Scan\ScanEngine;
use WPShieldSpeed\Scan\Scorer;
use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\Doubles\InMemoryScanStore;
use WPShieldSpeed\Tests\Unit\Doubles\StubCheck;
use WPShieldSpeed\Tests\Unit\TestCase;
use Brain\Monkey\Functions;

final class OverviewPageTest extends TestCase {

	private InMemoryScanStore $store;
	private ScanEngine $engine;
	private StubCheck $xmlrpc;

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'sanitize_key' )->alias( fn( $k ) => strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ) );
		$registry     = new CheckRegistry();
		$this->xmlrpc = new StubCheck( 'xmlrpc', CheckResult::fail( 'open' ), CheckInterface::CATEGORY_SECURITY, Severity::MEDIUM );
		$registry->add( $this->xmlrpc );
		$registry->add( new StubCheck( 'core_version', CheckResult::fail( 'old' ), CheckInterface::CATEGORY_SECURITY, Severity::CRITICAL ) );
		$registry->add( new StubCheck( 'page_cache', CheckResult::warn( 'off' ), CheckInterface::CATEGORY_PERFORMANCE, Severity::MEDIUM ) );
		$registry->add( new StubCheck( 'lazy', CheckResult::pass( 'ok' ), CheckInterface::CATEGORY_PERFORMANCE, Severity::LOW ) );

		$this->store  = new InMemoryScanStore();
		$this->engine = new ScanEngine( $registry, $this->store, new Scorer(), new Options(), static fn() => '2026-12-17 06:00:00' );
	}

	public function test_without_scans_the_screen_has_no_data(): void {
		$data = ( new OverviewPage( $this->store, new Options() ) )->data();
		$this->assertNull( $data['scan'] );
		$this->assertSame( array(), $data['problems'] );
		$this->assertSame( array(), $data['trend'] );
	}

	public function test_data_lists_worst_problems_first_and_builds_trend(): void {
		$this->engine->run( 'full' );
		$this->xmlrpc->result = CheckResult::pass( 'closed' );
		$this->engine->run( 'full' );
		$this->engine->run( 'security' ); // Not part of the full-scan trend.

		$data = ( new OverviewPage( $this->store, new Options() ) )->data();

		$this->assertSame( 2, $data['scan']['id'], 'the latest FULL scan is shown, not the security-only one' );
		$this->assertSame( array( 'core_version', 'page_cache' ), array_map( static fn( $f ) => $f->check_id, $data['problems'] ) );
		$this->assertCount( 2, $data['trend'] );
		$this->assertGreaterThan( $data['trend'][0], $data['trend'][1], 'score rose after the fix' );
	}

	public function test_falls_back_to_any_completed_scan_when_no_full_scan_exists(): void {
		$this->engine->run( 'performance' );
		$data = ( new OverviewPage( $this->store, new Options() ) )->data();
		$this->assertSame( 'performance', $data['scan']['type'] );
		$this->assertSame( array( 'page_cache' ), array_map( static fn( $f ) => $f->check_id, $data['problems'] ) );
	}
}
