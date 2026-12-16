<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Core;

use WPShieldSpeed\Tests\Unit\TestCase;
use WPShieldSpeed\Core\Container;
use WPShieldSpeed\Core\ContainerException;

final class ContainerTest extends TestCase {

	public function test_builds_service_once(): void {
		$c     = new Container();
		$calls = 0;
		$c->set(
			'svc',
			function () use ( &$calls ) {
				++$calls;
				return new \stdClass();
			}
		);

		$this->assertSame( $c->get( 'svc' ), $c->get( 'svc' ) );
		$this->assertSame( 1, $calls );
	}

	public function test_factory_receives_container_for_dependencies(): void {
		$c = new Container();
		$c->set( 'a', static fn() => 'A' );
		$c->set( 'b', static fn( Container $c ) => $c->get( 'a' ) . 'B' );

		$this->assertSame( 'AB', $c->get( 'b' ) );
	}

	public function test_has_reports_registration(): void {
		$c = new Container();
		$this->assertFalse( $c->has( 'x' ) );
		$c->set( 'x', static fn() => 1 );
		$this->assertTrue( $c->has( 'x' ) );
	}

	public function test_unknown_service_throws(): void {
		$this->expectException( ContainerException::class );
		( new Container() )->get( 'missing' );
	}

	public function test_circular_dependency_is_detected(): void {
		$c = new Container();
		$c->set( 'a', static fn( Container $c ) => $c->get( 'b' ) );
		$c->set( 'b', static fn( Container $c ) => $c->get( 'a' ) );

		$this->expectException( ContainerException::class );
		$this->expectExceptionMessage( 'Circular dependency' );
		$c->get( 'a' );
	}

	public function test_resetting_a_service_rebuilds_it(): void {
		$c = new Container();
		$c->set( 'v', static fn() => 1 );
		$this->assertSame( 1, $c->get( 'v' ) );
		$c->set( 'v', static fn() => 2 );
		$this->assertSame( 2, $c->get( 'v' ) );
	}

	public function test_failed_factory_can_be_retried(): void {
		$c     = new Container();
		$tries = 0;
		$c->set(
			'flaky',
			function () use ( &$tries ) {
				if ( 0 === $tries++ ) {
					throw new \RuntimeException( 'boom' );
				}
				return 'ok';
			}
		);

		try {
			$c->get( 'flaky' );
			$this->fail( 'Expected exception' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'boom', $e->getMessage() );
		}
		$this->assertSame( 'ok', $c->get( 'flaky' ) );
	}
}
