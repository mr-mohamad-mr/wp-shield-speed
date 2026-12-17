<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Checks;

use Brain\Monkey\Functions;
use WPShieldSpeed\Checks\Security\CoreIntegrityCheck;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Tests\Unit\Doubles\FakeHttpProbe;
use WPShieldSpeed\Tests\Unit\TestCase;

final class CoreIntegrityCheckTest extends TestCase {

	private string $root;

	protected function setUp(): void {
		parent::setUp();
		$this->root = sys_get_temp_dir() . '/wpss-core-' . uniqid();
		mkdir( $this->root . '/wp-includes', 0755, true );
		file_put_contents( $this->root . '/wp-login.php', 'login' );
		file_put_contents( $this->root . '/wp-includes/version.php', 'version' );

		Functions\when( 'get_bloginfo' )->justReturn( '7.2' );
		Functions\when( 'get_locale' )->justReturn( 'fa_IR' );
		Functions\when( 'add_query_arg' )->alias( fn( array $args, string $url ) => $url . '?' . http_build_query( $args ) );
		Functions\when( '_n' )->alias( fn( $single, $plural, $n ) => 1 === $n ? $single : $plural );
	}

	protected function tearDown(): void {
		foreach ( array( '/wp-login.php', '/wp-includes/version.php' ) as $file ) {
			if ( file_exists( $this->root . $file ) ) {
				unlink( $this->root . $file );
			}
		}
		rmdir( $this->root . '/wp-includes' );
		rmdir( $this->root );
		parent::tearDown();
	}

	private function sums( array $override = array() ): array {
		return array_merge(
			array(
				'wp-login.php'                       => md5( 'login' ),
				'wp-includes/version.php'            => md5( 'version' ),
				'wp-content/themes/index.php'        => 'ignored',
			),
			$override
		);
	}

	public function test_passes_when_every_file_matches(): void {
		$http   = new FakeHttpProbe( array(), array( 'locale=fa_IR' => array( 'checksums' => $this->sums() ) ) );
		$result = ( new CoreIntegrityCheck( $http, $this->root ) )->run();
		$this->assertSame( Status::PASS, $result->status );
		$this->assertSame( 2, $result->data['checked'] );
	}

	public function test_modified_file_is_critical(): void {
		file_put_contents( $this->root . '/wp-login.php', 'login<?php eval($_POST[1]);' );
		$http   = new FakeHttpProbe( array(), array( 'locale=fa_IR' => array( 'checksums' => $this->sums() ) ) );
		$result = ( new CoreIntegrityCheck( $http, $this->root ) )->run();
		$this->assertSame( Status::FAIL, $result->status );
		$this->assertSame( Severity::CRITICAL, $result->severity );
		$this->assertSame( array( 'wp-login.php' ), $result->data['modified'] );
	}

	public function test_missing_file_warns(): void {
		$http   = new FakeHttpProbe( array(), array( 'locale=fa_IR' => array( 'checksums' => $this->sums( array( 'xmlrpc.php' => md5( 'x' ) ) ) ) ) );
		$result = ( new CoreIntegrityCheck( $http, $this->root ) )->run();
		$this->assertSame( Status::WARN, $result->status );
		$this->assertSame( array( 'xmlrpc.php' ), $result->data['missing'] );
	}

	public function test_falls_back_to_en_us_and_caches(): void {
		$http  = new FakeHttpProbe( array(), array( 'locale=en_US' => array( 'checksums' => array( '7.2' => $this->sums() ) ) ) );
		$check = new CoreIntegrityCheck( $http, $this->root );
		$this->assertSame( Status::PASS, $check->run()->status );
		$this->assertCount( 2, $http->requests, 'fa_IR then en_US' );

		$check->run();
		$this->assertCount( 2, $http->requests, 'second run uses the cached checksums' );
	}

	public function test_skipped_when_api_unreachable(): void {
		$this->assertSame( Status::SKIPPED, ( new CoreIntegrityCheck( new FakeHttpProbe(), $this->root ) )->run()->status );
	}
}
