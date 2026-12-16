<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Checks;

use Brain\Monkey\Functions;
use WPShieldSpeed\Checks\Security\CoreVersionCheck;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Tests\Unit\TestCase;

final class CoreVersionCheckTest extends TestCase {

	private function given( string $installed, $transient ): void {
		Functions\when( 'get_bloginfo' )->justReturn( $installed );
		Functions\when( 'get_site_transient' )->justReturn( $transient );
	}

	private static function updates( array $rows ): object {
		return (object) array(
			'updates' => array_map( static fn( $r ) => (object) $r, $rows ),
		);
	}

	public function test_skipped_without_update_data(): void {
		$this->given( '6.4.3', false );
		$this->assertSame( Status::SKIPPED, ( new CoreVersionCheck() )->run()->status );
	}

	public function test_up_to_date_passes(): void {
		$this->given(
			'6.7.1',
			self::updates(
				array(
					array(
						'response' => 'latest',
						'current'  => '6.7.1',
					),
				)
			)
		);
		$this->assertSame( Status::PASS, ( new CoreVersionCheck() )->run()->status );
	}

	public function test_security_release_on_same_branch_is_high(): void {
		$this->given(
			'6.7.0',
			self::updates(
				array(
					array(
						'response' => 'upgrade',
						'current'  => '6.7.1',
					),
				)
			)
		);
		$result = ( new CoreVersionCheck() )->run();
		$this->assertSame( Status::FAIL, $result->status );
		$this->assertSame( Severity::HIGH, $result->severity );
		$this->assertSame( '6.7.1', $result->data['latest'] );
	}

	public function test_new_major_branch_is_medium_and_picks_highest_offer(): void {
		$this->given(
			'6.5.5',
			self::updates(
				array(
					array(
						'response' => 'upgrade',
						'current'  => '6.6.2',
					),
					array(
						'response' => 'upgrade',
						'current'  => '6.7.1',
					),
					array(
						'response' => 'autoupdate',
						'current'  => '6.5.6',
					),
				)
			)
		);
		$result = ( new CoreVersionCheck() )->run();
		$this->assertSame( Severity::MEDIUM, $result->severity );
		$this->assertSame( '6.7.1', $result->data['latest'] );
	}
}
