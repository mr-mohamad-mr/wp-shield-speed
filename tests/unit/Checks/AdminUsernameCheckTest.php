<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Checks;

use Brain\Monkey\Functions;
use WPShieldSpeed\Checks\Security\AdminUsernameCheck;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Tests\Unit\TestCase;

final class AdminUsernameCheckTest extends TestCase {

	public function test_fails_when_admin_exists(): void {
		Functions\expect( 'username_exists' )->once()->with( 'admin' )->andReturn( 1 );
		$result = ( new AdminUsernameCheck() )->run();
		$this->assertSame( Status::FAIL, $result->status );
		$this->assertSame( 1, $result->data['user_id'] );
	}

	public function test_passes_when_admin_missing(): void {
		Functions\expect( 'username_exists' )->once()->with( 'admin' )->andReturn( false );
		$this->assertSame( Status::PASS, ( new AdminUsernameCheck() )->run()->status );
	}
}
