<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Checks;

use Brain\Monkey\Actions;
use WPShieldSpeed\Checks\CheckRegistry;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\FixResult;
use WPShieldSpeed\Checks\FixService;
use WPShieldSpeed\Checks\Security\XmlRpcCheck;
use WPShieldSpeed\Checks\Security\UserEnumerationCheck;
use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\Doubles\StubCheck;
use WPShieldSpeed\Tests\Unit\TestCase;

final class FixServiceTest extends TestCase {

	private Options $options;
	private CheckRegistry $registry;

	protected function setUp(): void {
		parent::setUp();
		$this->options  = new Options();
		$this->registry = new CheckRegistry();
		$this->registry->add( new XmlRpcCheck( $this->options ) );
		$this->registry->add( new UserEnumerationCheck( $this->options ) );
		$this->registry->add( new StubCheck( 'advisory', CheckResult::fail( 'manual' ) ) );
	}

	public function test_apply_and_revert_fire_hooks(): void {
		Actions\expectDone( 'wpss_fix_applied' )->once()->with( 'xmlrpc', \Mockery::type( FixResult::class ) );
		Actions\expectDone( 'wpss_fix_reverted' )->once();
		$service = new FixService( $this->registry );

		$this->assertTrue( $service->apply( 'xmlrpc' )->success );
		$this->assertTrue( $this->options->get( 'hardening.disable_xmlrpc' ) );
		$this->assertTrue( $service->revert( 'xmlrpc' )->success );
		$this->assertFalse( $this->options->get( 'hardening.disable_xmlrpc' ) );
	}

	public function test_unknown_and_unfixable_checks_fail_cleanly(): void {
		$service = new FixService( $this->registry );
		$this->assertFalse( $service->apply( 'nope' )->success );
		$this->assertStringContainsString( 'Unknown check', $service->apply( 'nope' )->message );
		$this->assertStringContainsString( 'no automatic fix', $service->apply( 'advisory' )->message );
	}

	public function test_exceptions_become_failed_results(): void {
		$registry = new CheckRegistry();
		$registry->add(
			new class() extends \WPShieldSpeed\Checks\AbstractCheck implements \WPShieldSpeed\Checks\FixableInterface {
				public function id(): string {
					return 'boom';
				}
				public function title(): string {
					return 'Boom';
				}
				public function severity(): \WPShieldSpeed\Checks\Severity {
					return \WPShieldSpeed\Checks\Severity::LOW;
				}
				public function run(): CheckResult {
					return CheckResult::fail( 'x' );
				}
				public function fix(): FixResult {
					throw new \RuntimeException( 'read-only filesystem' );
				}
				public function revert(): FixResult {
					return FixResult::ok( 'ok' );
				}
			}
		);
		$result = ( new FixService( $registry ) )->apply( 'boom' );
		$this->assertFalse( $result->success );
		$this->assertSame( 'read-only filesystem', $result->message );
	}

	public function test_apply_all_fixes_only_failing_checks(): void {
		$this->options->set( 'hardening.disable_xmlrpc', true );
		$results = ( new FixService( $this->registry ) )->apply_all();
		$this->assertSame( array( 'user_enumeration' ), array_keys( $results ) );
		$this->assertTrue( $this->options->get( 'hardening.block_user_enum' ) );
	}
}
