<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Demo;

use WPShieldSpeed\Checks\CheckRegistry;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Demo\DemoSeeder;
use WPShieldSpeed\Scan\Scorer;
use WPShieldSpeed\Tests\Unit\Doubles\InMemoryScanStore;
use WPShieldSpeed\Tests\Unit\Doubles\StubCheck;
use WPShieldSpeed\Tests\Unit\TestCase;

final class DemoSeederTest extends TestCase {

	private InMemoryScanStore $store;

	protected function setUp(): void {
		parent::setUp();
		$this->store = new InMemoryScanStore();
	}

	private function seeder(): DemoSeeder {
		$registry = new CheckRegistry();
		$registry->add( new StubCheck( 'xmlrpc', CheckResult::pass( 'x' ), 'security', Severity::MEDIUM ) );
		$registry->add( new StubCheck( 'login_limit', CheckResult::pass( 'x' ), 'security', Severity::HIGH ) );
		$registry->add( new StubCheck( 'page_cache', CheckResult::pass( 'x' ), 'performance', Severity::MEDIUM ) );
		$registry->add( new StubCheck( 'not_in_story', CheckResult::pass( 'x' ), 'performance', Severity::LOW ) );
		return new DemoSeeder( $registry, $this->store, new Scorer() );
	}

	public function test_stops_without_orphan_findings_when_the_store_cannot_create_a_scan(): void {
		$this->store->fail_create = true;
		$this->assertSame( array(), $this->seeder()->seed( 4, gmmktime( 12, 0, 0, 12, 18, 2026 ) ) );
		$this->assertSame( array(), $this->store->scans );
		$this->assertSame( array(), $this->store->findings );
	}

	public function test_seeds_eight_scans_oldest_first_two_days_apart(): void {
		$now = gmmktime( 12, 0, 0, 12, 18, 2026 );
		$ids = $this->seeder()->seed( 8, $now );

		$this->assertSame( range( 1, 8 ), $ids );
		$this->assertSame( gmdate( 'Y-m-d H:i:s', $now - 14 * 86400 ), $this->store->scans[1]['started_at'] );
		$this->assertSame( gmdate( 'Y-m-d H:i:s', $now - 3600 ), $this->store->scans[8]['started_at'] );
		foreach ( $this->store->scans as $scan ) {
			$this->assertSame( 'done', $scan['status'] );
			$this->assertSame( 'demo', $scan['trigger'] );
			$this->assertSame( 'full', $scan['type'] );
		}
	}

	public function test_story_improves_and_scores_match_the_scorer(): void {
		$this->seeder()->seed( 8, 1_800_000_000 );

		// Step 1: xmlrpc fail (8) + login_limit fail (15) + page_cache fail (8) = 31 points lost.
		$first = $this->store->scans[1];
		$this->assertSame( array( 'security' => 77, 'performance' => 92 ), $first['summary']['category_scores'] );
		$this->assertSame( 83, $first['score'] );
		$this->assertSame( 'B', $first['grade'] );

		$last = $this->store->scans[8];
		$this->assertSame( 100, $last['score'] );
		$this->assertSame( 'A', $last['grade'] );
		$this->assertGreaterThan( $first['score'], $last['score'] );
	}

	public function test_diff_between_steps_lists_resolved_checks(): void {
		$this->seeder()->seed( 8, 1_800_000_000 );

		$second = $this->store->scans[2]['summary']['diff'];
		$this->assertSame( 1, $second['previous_id'] );
		$this->assertSame( array(), $second['new'] );
		$this->assertSame( 0, $second['score_delta'] );

		$third = $this->store->scans[3]['summary']['diff'];
		$this->assertSame( array( 'xmlrpc' ), $third['resolved'] );
		$this->assertGreaterThan( 0, $third['score_delta'] );
		$this->assertNull( $this->store->scans[1]['summary']['diff']['previous_id'] );
	}

	public function test_findings_are_flagged_as_demo_and_unknown_checks_pass(): void {
		$this->seeder()->seed( 2, 1_800_000_000 );

		$findings = $this->store->findings( 1 );
		$this->assertCount( 4, $findings );
		foreach ( $findings as $finding ) {
			$this->assertSame( array( 'demo' => true ), $finding->data );
			$this->assertStringStartsWith( 'Sample data:', $finding->message );
		}
		$unknown = array_values( array_filter( $findings, static fn( $f ) => 'not_in_story' === $f->check_id ) );
		$this->assertSame( Status::PASS, $unknown[0]->status );
	}

	public function test_scan_count_is_clamped_and_uses_the_last_story_steps(): void {
		$this->assertCount( 2, $this->seeder()->seed( 0, 1_800_000_000 ) );
		$this->assertSame( array( 100, 100 ), array_column( $this->store->scans, 'score' ), 'the last two story steps are already clean' );

		$this->store = new InMemoryScanStore();
		$this->assertCount( 8, $this->seeder()->seed( 99, 1_800_000_000 ) );
		$this->assertSame( 83, $this->store->scans[1]['score'] );
	}

	public function test_clear_removes_only_demo_scans(): void {
		$real = $this->store->create( 'full', 'manual', '2026-12-18 00:00:00' );
		$this->seeder()->seed( 3, 1_800_000_000 );

		$this->assertSame( 3, $this->seeder()->clear() );
		$this->assertSame( array( $real ), array_keys( $this->store->scans ) );
		$this->assertSame( 0, $this->seeder()->clear() );
	}
}
