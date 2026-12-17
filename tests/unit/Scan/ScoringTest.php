<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Scan;

use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Scan\Diff;
use WPShieldSpeed\Scan\Finding;
use WPShieldSpeed\Scan\Scorer;
use WPShieldSpeed\Tests\Unit\Doubles\StubCheck;
use WPShieldSpeed\Tests\Unit\TestCase;

final class ScoringTest extends TestCase {

	private static function finding( string $id, Status $status, Severity $severity = Severity::MEDIUM, string $category = 'security' ): Finding {
		return new Finding( $id, $category, $severity, $status, $id, 'msg' );
	}

	public function test_penalties_follow_severity_weights(): void {
		$this->assertSame( 25, self::finding( 'a', Status::FAIL, Severity::CRITICAL )->penalty() );
		$this->assertSame( 8, self::finding( 'a', Status::WARN, Severity::HIGH )->penalty(), 'half of 15, rounded up' );
		$this->assertSame( 0, self::finding( 'a', Status::PASS, Severity::CRITICAL )->penalty() );
		$this->assertSame( 0, self::finding( 'a', Status::ERROR, Severity::CRITICAL )->penalty() );
		$this->assertSame( 0, self::finding( 'a', Status::FAIL, Severity::INFO )->penalty() );
	}

	public function test_category_scores_and_weighted_overall(): void {
		$scorer   = new Scorer();
		$findings = array(
			self::finding( 'a', Status::FAIL, Severity::CRITICAL ),
			self::finding( 'b', Status::FAIL, Severity::HIGH ),
			self::finding( 'c', Status::PASS ),
			self::finding( 'd', Status::WARN, Severity::MEDIUM, 'performance' ),
		);
		$scores   = $scorer->category_scores( $findings );
		$this->assertSame(
			array(
				'security'    => 60,
				'performance' => 96,
			),
			$scores
		);
		$this->assertSame( 74, $scorer->overall( $scores ), '60*0.6 + 96*0.4 = 74.4' );
		$this->assertNull( $scorer->overall( array() ) );
	}

	public function test_score_never_negative(): void {
		$findings = array();
		for ( $i = 0; $i < 6; $i++ ) {
			$findings[] = self::finding( "c{$i}", Status::FAIL, Severity::CRITICAL );
		}
		$this->assertSame( array( 'security' => 0 ), ( new Scorer() )->category_scores( $findings ) );
	}

	public function test_grades(): void {
		$this->assertSame( 'A', Scorer::grade( 100 ) );
		$this->assertSame( 'A', Scorer::grade( 90 ) );
		$this->assertSame( 'B', Scorer::grade( 89 ) );
		$this->assertSame( 'C', Scorer::grade( 70 ) );
		$this->assertSame( 'D', Scorer::grade( 60 ) );
		$this->assertSame( 'F', Scorer::grade( 59 ) );
	}

	public function test_diff_between_scans(): void {
		$previous = array(
			self::finding( 'stays', Status::FAIL ),
			self::finding( 'goes', Status::WARN ),
			self::finding( 'perf', Status::FAIL, Severity::LOW, 'performance' ),
		);
		$current  = array(
			self::finding( 'stays', Status::FAIL ),
			self::finding( 'goes', Status::PASS ),
			self::finding( 'appears', Status::FAIL ),
		);
		$diff     = Diff::between( $current, $previous, 7, -5 );
		$this->assertSame( array( 'appears' ), $diff->added );
		$this->assertSame( array( 'goes' ), $diff->resolved, 'performance finding ignored: not covered by this scan' );
		$this->assertSame( array( 'stays' ), $diff->persisting );
		$this->assertFalse( $diff->is_empty() );
		$this->assertSame( 7, $diff->to_array()['previous_id'] );
		$this->assertSame( -5, $diff->to_array()['score_delta'] );

		$this->assertTrue( Diff::between( $current, $current )->is_empty() );
	}

	public function test_finding_round_trips_through_row(): void {
		$check   = new StubCheck( 'demo', CheckResult::warn( 'Careful', array( 'k' => 'v' ), Severity::LOW ), 'performance', Severity::HIGH );
		$finding = Finding::from_result( $check, $check->run() );
		$this->assertSame( Severity::LOW, $finding->severity, 'result override wins' );
		$this->assertFalse( $finding->fixable );

		$row         = $finding->to_array();
		$row['data'] = json_encode( $row['data'] );
		$row['fixable'] = '0';
		$this->assertEquals( $finding, Finding::from_row( $row ) );

		$broken = Finding::from_row( array_merge( $row, array( 'severity' => 'bogus', 'status' => 'bogus', 'data' => 'not json' ) ) );
		$this->assertSame( Severity::INFO, $broken->severity );
		$this->assertSame( Status::ERROR, $broken->status );
		$this->assertSame( array(), $broken->data );
	}
}
