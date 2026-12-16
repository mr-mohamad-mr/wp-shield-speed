<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Checks;

use Brain\Monkey\Filters;
use WPShieldSpeed\Checks\Security\XmlRpcCheck;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\TestCase;

final class XmlRpcCheckTest extends TestCase {

	public function test_fails_by_default(): void {
		$this->assertSame( Status::FAIL, ( new XmlRpcCheck( new Options() ) )->run()->status );
	}

	public function test_passes_when_another_component_disables_it(): void {
		Filters\expectApplied( 'xmlrpc_enabled' )->once()->with( true )->andReturn( false );
		$this->assertSame( Status::PASS, ( new XmlRpcCheck( new Options() ) )->run()->status );
	}

	public function test_fix_and_revert(): void {
		$options = new Options();
		$check   = new XmlRpcCheck( $options );

		$this->assertTrue( $check->fix()->success );
		$this->assertSame( Status::PASS, $check->run()->status );
		$this->assertTrue( $check->revert()->success );
		$this->assertSame( Status::FAIL, $check->run()->status );
	}
}
