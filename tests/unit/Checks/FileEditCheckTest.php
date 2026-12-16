<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Checks;

use WPShieldSpeed\Checks\Security\FileEditCheck;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\Doubles\FakeEnvironment;
use WPShieldSpeed\Tests\Unit\TestCase;

final class FileEditCheckTest extends TestCase {

	public function test_fails_when_editor_enabled(): void {
		$check = new FileEditCheck( new FakeEnvironment(), new Options() );
		$this->assertSame( Status::FAIL, $check->run()->status );
	}

	public function test_passes_when_constant_true(): void {
		$check  = new FileEditCheck( new FakeEnvironment( array( 'DISALLOW_FILE_EDIT' => true ) ), new Options() );
		$result = $check->run();
		$this->assertSame( Status::PASS, $result->status );
		$this->assertSame( 'constant', $result->data['source'] );
	}

	public function test_fails_when_constant_hardcoded_false_and_fix_refuses(): void {
		$options = new Options();
		$check   = new FileEditCheck( new FakeEnvironment( array( 'DISALLOW_FILE_EDIT' => false ) ), $options );
		$this->assertSame( Status::FAIL, $check->run()->status );

		$fix = $check->fix();
		$this->assertFalse( $fix->success );
		$this->assertFalse( $options->get( 'hardening.disallow_file_edit' ) );
	}

	public function test_fix_then_revert_round_trip(): void {
		$options = new Options();
		$check   = new FileEditCheck( new FakeEnvironment(), $options );

		$this->assertTrue( $check->fix()->success );
		$this->assertTrue( $options->get( 'hardening.disallow_file_edit' ) );
		$result = $check->run();
		$this->assertSame( Status::PASS, $result->status );
		$this->assertSame( 'plugin', $result->data['source'] );

		$this->assertTrue( $check->revert()->success );
		$this->assertFalse( $options->get( 'hardening.disallow_file_edit' ) );
		$this->assertSame( Status::FAIL, $check->run()->status );
	}

	public function test_metadata(): void {
		$check = new FileEditCheck( new FakeEnvironment(), new Options() );
		$this->assertSame( 'file_editing', $check->id() );
		$this->assertSame( 'security', $check->category() );
		$this->assertNotSame( '', $check->title() );
	}
}
