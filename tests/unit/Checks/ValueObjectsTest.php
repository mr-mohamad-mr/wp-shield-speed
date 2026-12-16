<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Checks;

use PHPUnit\Framework\TestCase;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\FixResult;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Checks\Status;

final class ValueObjectsTest extends TestCase {

	public function test_severity_weights_are_strictly_ordered(): void {
		$weights = array_map( static fn( Severity $s ) => $s->weight(), Severity::cases() );
		$sorted  = $weights;
		rsort( $sorted );
		$this->assertSame( $sorted, $weights );
		$this->assertSame( 0, Severity::INFO->weight() );
	}

	public function test_status_problem_flag(): void {
		$this->assertTrue( Status::FAIL->is_problem() );
		$this->assertTrue( Status::WARN->is_problem() );
		$this->assertFalse( Status::PASS->is_problem() );
		$this->assertFalse( Status::SKIPPED->is_problem() );
		$this->assertFalse( Status::ERROR->is_problem() );
	}

	public function test_named_constructors(): void {
		$this->assertSame( Status::PASS, CheckResult::pass( 'a' )->status );
		$this->assertSame( Status::SKIPPED, CheckResult::skipped( 'a' )->status );
		$this->assertSame( Status::ERROR, CheckResult::error( 'a' )->status );

		$warn = CheckResult::warn( 'w', array( 'k' => 1 ), Severity::LOW );
		$this->assertSame( Status::WARN, $warn->status );
		$this->assertSame( array( 'k' => 1 ), $warn->data );
		$this->assertSame( Severity::LOW, $warn->severity );

		$this->assertNull( CheckResult::fail( 'f' )->severity );
	}

	public function test_fix_result(): void {
		$this->assertTrue( FixResult::ok( 'y' )->success );
		$this->assertFalse( FixResult::failed( 'n' )->success );
		$this->assertSame( 'n', FixResult::failed( 'n' )->message );
	}
}
