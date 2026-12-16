<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Checks;

use WPShieldSpeed\Tests\Unit\TestCase;
use WPShieldSpeed\Checks\CheckInterface;
use WPShieldSpeed\Checks\CheckRegistry;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\FixableInterface;
use WPShieldSpeed\Checks\FixResult;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Checks\Status;

final class CheckRegistryTest extends TestCase {

	private function check( string $id, string $category = 'security', ?\Closure $run = null ): CheckInterface {
		return new class( $id, $category, $run ) implements CheckInterface {
			public function __construct( private string $id, private string $category, private ?\Closure $run ) {}
			public function id(): string { return $this->id; }
			public function title(): string { return $this->id; }
			public function category(): string { return $this->category; }
			public function severity(): Severity { return Severity::LOW; }
			public function run(): CheckResult {
				return $this->run ? ( $this->run )() : CheckResult::pass( 'ok' );
			}
		};
	}

	private function fixable( string $id ): FixableInterface {
		return new class( $id ) implements FixableInterface {
			public function __construct( private string $id ) {}
			public function id(): string { return $this->id; }
			public function title(): string { return $this->id; }
			public function category(): string { return 'security'; }
			public function severity(): Severity { return Severity::LOW; }
			public function run(): CheckResult { return CheckResult::fail( 'bad' ); }
			public function fix(): FixResult { return FixResult::ok( 'fixed' ); }
			public function revert(): FixResult { return FixResult::ok( 'reverted' ); }
		};
	}

	public function test_add_and_get(): void {
		$r = new CheckRegistry();
		$c = $this->check( 'alpha' );
		$r->add( $c );
		$this->assertTrue( $r->has( 'alpha' ) );
		$this->assertSame( $c, $r->get( 'alpha' ) );
		$this->assertNull( $r->get( 'beta' ) );
	}

	public function test_duplicate_id_rejected(): void {
		$r = new CheckRegistry();
		$r->add( $this->check( 'alpha' ) );
		$this->expectException( \InvalidArgumentException::class );
		$r->add( $this->check( 'alpha' ) );
	}

	/**
	 * @dataProvider bad_ids
	 */
	public function test_malformed_ids_rejected( string $id ): void {
		$this->expectException( \InvalidArgumentException::class );
		( new CheckRegistry() )->add( $this->check( $id ) );
	}

	public static function bad_ids(): array {
		return array(
			'empty'       => array( '' ),
			'uppercase'   => array( 'Alpha' ),
			'dash'        => array( 'file-edit' ),
			'leading num' => array( '1check' ),
			'too long'    => array( str_repeat( 'a', 65 ) ),
		);
	}

	public function test_filter_by_category_preserves_order(): void {
		$r = new CheckRegistry();
		$r->add( $this->check( 'sec_a' ) );
		$r->add( $this->check( 'perf_a', 'performance' ) );
		$r->add( $this->check( 'sec_b' ) );

		$this->assertSame( array( 'sec_a', 'perf_a', 'sec_b' ), array_keys( $r->all() ) );
		$this->assertSame( array( 'sec_a', 'sec_b' ), array_keys( $r->all( 'security' ) ) );
		$this->assertSame( array( 'perf_a' ), array_keys( $r->all( 'performance' ) ) );
	}

	public function test_fixable_lists_only_fixable_checks(): void {
		$r = new CheckRegistry();
		$r->add( $this->check( 'plain' ) );
		$r->add( $this->fixable( 'fixme' ) );
		$this->assertSame( array( 'fixme' ), array_keys( $r->fixable() ) );
	}

	public function test_exception_in_check_becomes_error_result(): void {
		$r = new CheckRegistry();
		$r->add(
			$this->check(
				'boom',
				'security',
				static function () {
					throw new \RuntimeException( 'db gone' );
				}
			)
		);
		$r->add( $this->check( 'fine' ) );

		$results = $r->run_all();
		$this->assertSame( Status::ERROR, $results['boom']->status );
		$this->assertSame( 'db gone', $results['boom']->message );
		$this->assertSame( Status::PASS, $results['fine']->status );
	}
}
