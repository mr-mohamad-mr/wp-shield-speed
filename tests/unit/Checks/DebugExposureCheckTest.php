<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Checks;

use WPShieldSpeed\Checks\Security\DebugExposureCheck;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Tests\Unit\Doubles\FakeEnvironment;
use WPShieldSpeed\Tests\Unit\TestCase;

final class DebugExposureCheckTest extends TestCase {

	public function test_debug_with_default_display_fails(): void {
		$check = new DebugExposureCheck( new FakeEnvironment( array( 'WP_DEBUG' => true ) ) );
		$this->assertSame( Status::FAIL, $check->run()->status );
	}

	public function test_debug_with_display_off_and_no_log_passes(): void {
		$env = new FakeEnvironment(
			array(
				'WP_DEBUG'         => true,
				'WP_DEBUG_DISPLAY' => false,
			)
		);
		$this->assertSame( Status::PASS, ( new DebugExposureCheck( $env ) )->run()->status );
	}

	public function test_public_debug_log_warns_medium(): void {
		$env    = new FakeEnvironment(
			array(
				'WP_DEBUG'         => true,
				'WP_DEBUG_DISPLAY' => false,
				'WP_DEBUG_LOG'     => true,
			)
		);
		$result = ( new DebugExposureCheck( $env ) )->run();
		$this->assertSame( Status::WARN, $result->status );
		$this->assertSame( Severity::MEDIUM, $result->severity );
	}

	public function test_custom_log_path_is_not_flagged(): void {
		$env = new FakeEnvironment(
			array(
				'WP_DEBUG'         => true,
				'WP_DEBUG_DISPLAY' => false,
				'WP_DEBUG_LOG'     => '/var/log/wp/debug.log',
			)
		);
		$this->assertSame( Status::PASS, ( new DebugExposureCheck( $env ) )->run()->status );
	}

	/**
	 * @dataProvider ini_values
	 */
	public function test_server_display_errors( $ini, Status $expected ): void {
		$env = new FakeEnvironment( array( 'WP_DEBUG' => false ), array( 'display_errors' => $ini ) );
		$this->assertSame( $expected, ( new DebugExposureCheck( $env ) )->run()->status );
	}

	public static function ini_values(): array {
		return array(
			'on'      => array( 'On', Status::WARN ),
			'1'       => array( '1', Status::WARN ),
			'stderr'  => array( 'stderr', Status::WARN ),
			'off'     => array( 'Off', Status::PASS ),
			'0'       => array( '0', Status::PASS ),
			'empty'   => array( '', Status::PASS ),
			'unknown' => array( false, Status::PASS ),
		);
	}
}
