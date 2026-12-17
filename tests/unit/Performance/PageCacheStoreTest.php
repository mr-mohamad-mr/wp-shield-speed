<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Performance;

use Brain\Monkey\Functions;
use WPShieldSpeed\Performance\PageCacheStore;
use WPShieldSpeed\Tests\Unit\TestCase;

final class PageCacheStoreTest extends TestCase {

	private string $dir;

	protected function setUp(): void {
		parent::setUp();
		$this->dir = sys_get_temp_dir() . '/wpss-cache-' . uniqid();
		Functions\when( 'wp_mkdir_p' )->alias( fn( $d ) => is_dir( $d ) || mkdir( $d, 0755, true ) );
		Functions\when( 'wp_delete_file' )->alias( fn( $f ) => unlink( $f ) );
	}

	protected function tearDown(): void {
		if ( is_dir( $this->dir ) ) {
			exec( 'rm -rf ' . escapeshellarg( $this->dir ) );
		}
		parent::tearDown();
	}

	public function test_put_get_and_ttl(): void {
		$store = new PageCacheStore( $this->dir . '/' );
		$this->assertTrue( $store->put( 'example.test', 'https:/a/', '<html>A</html>' ) );
		$this->assertSame( '<html>A</html>', $store->get( 'example.test', 'https:/a/', 60, time() ) );
		$this->assertNull( $store->get( 'example.test', 'https:/a/', 60, time() + 120 ), 'expired' );
		$this->assertNull( $store->get( 'example.test', 'https:/b/', 60, time() ), 'missing' );
		$this->assertFileExists( $this->dir . '/index.php', 'cache root is protected from listing' );
	}

	public function test_host_is_sanitised_into_one_folder(): void {
		$store = new PageCacheStore( $this->dir );
		$file  = $store->file( 'Evil.Test/../../etc', '/' );
		$this->assertStringStartsWith( $this->dir . '/evil.test....etc/', $file );
		$this->assertStringStartsWith( $this->dir . '/default/', $store->file( '%%%', '/' ) );
	}

	public function test_stats_and_flush(): void {
		$store = new PageCacheStore( $this->dir );
		$this->assertSame( array( 'files' => 0, 'bytes' => 0 ), $store->stats() );
		$store->put( 'a.test', '/1', '12345' );
		$store->put( 'b.test', '/2', '123' );
		$this->assertSame( array( 'files' => 2, 'bytes' => 8 ), $store->stats() );
		$this->assertSame( 2, $store->flush() );
		$this->assertSame( 0, $store->stats()['files'] );
		$this->assertSame( $this->dir, $store->base_dir() );
	}
}
