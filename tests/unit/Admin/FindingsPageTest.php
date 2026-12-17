<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Admin;

use Brain\Monkey\Functions;
use WPShieldSpeed\Admin\Pages\FindingsPage;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Scan\Finding;
use WPShieldSpeed\Tests\Unit\TestCase;

final class FindingsPageTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'sanitize_key' )->alias( fn( $k ) => strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ) );
	}

	private function finding( string $id, string $category, Severity $severity, Status $status ): Finding {
		return new Finding( $id, $category, $severity, $status, ucfirst( $id ), 'msg ' . $id );
	}

	/**
	 * @return Finding[]
	 */
	private function sample(): array {
		return array(
			$this->finding( 'zpass', 'security', Severity::HIGH, Status::PASS ),
			$this->finding( 'low_warn', 'performance', Severity::LOW, Status::WARN ),
			$this->finding( 'crit_fail', 'security', Severity::CRITICAL, Status::FAIL ),
			$this->finding( 'skipped', 'performance', Severity::MEDIUM, Status::SKIPPED ),
			$this->finding( 'med_fail', 'performance', Severity::MEDIUM, Status::FAIL ),
		);
	}

	public function test_filters_validate_input(): void {
		$this->assertSame(
			array(
				'status'   => 'all',
				'severity' => '',
				'category' => '',
				'check'    => '',
			),
			FindingsPage::filters( array() )
		);
		$this->assertSame(
			array(
				'status'   => 'problems',
				'severity' => 'high',
				'category' => 'security',
				'check'    => 'xmlrpc',
			),
			FindingsPage::filters(
				array(
					'status'   => 'problems',
					'severity' => 'HIGH',
					'category' => 'security',
					'check'    => 'xmlrpc',
				)
			)
		);
		$bad = FindingsPage::filters(
			array(
				'status'   => 'drop table',
				'severity' => 'apocalyptic',
				'category' => 'billing',
				'check'    => '<b>x</b>',
			)
		);
		$this->assertSame( 'all', $bad['status'] );
		$this->assertSame( '', $bad['severity'] );
		$this->assertSame( '', $bad['category'] );
		$this->assertSame( 'bxb', $bad['check'] );
	}

	public function test_default_order_is_problems_first_by_penalty(): void {
		$ids = array_map( static fn( Finding $f ) => $f->check_id, FindingsPage::apply( $this->sample(), FindingsPage::filters( array() ) ) );
		$this->assertSame( array( 'crit_fail', 'med_fail', 'low_warn', 'skipped', 'zpass' ), $ids );
	}

	public function test_status_filters(): void {
		$ids = static fn( array $f ) => array_map( static fn( Finding $x ) => $x->check_id, $f );
		$run = fn( string $status ) => $ids( FindingsPage::apply( $this->sample(), FindingsPage::filters( array( 'status' => $status ) ) ) );

		$this->assertSame( array( 'crit_fail', 'med_fail', 'low_warn' ), $run( 'problems' ) );
		$this->assertSame( array( 'zpass' ), $run( 'pass' ) );
		$this->assertSame( array( 'skipped' ), $run( 'other' ) );
	}

	public function test_severity_and_category_filters_combine(): void {
		$result = FindingsPage::apply( $this->sample(), FindingsPage::filters( array( 'category' => 'performance', 'severity' => 'medium' ) ) );
		$this->assertSame( array( 'med_fail', 'skipped' ), array_map( static fn( Finding $f ) => $f->check_id, $result ) );

		$this->assertSame( array(), FindingsPage::apply( $this->sample(), FindingsPage::filters( array( 'severity' => 'info' ) ) ) );
	}
}
