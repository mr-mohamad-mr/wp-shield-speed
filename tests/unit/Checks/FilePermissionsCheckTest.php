<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Checks;

use WPShieldSpeed\Checks\Security\FilePermissionsCheck;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Tests\Unit\TestCase;

final class FilePermissionsCheckTest extends TestCase {

	private string $root;

	protected function setUp(): void {
		parent::setUp();
		$this->root = sys_get_temp_dir() . '/wpss-root-' . uniqid();
		foreach ( array( '', '/wp-admin', '/wp-includes', '/wp-content' ) as $dir ) {
			mkdir( $this->root . $dir );
			chmod( $this->root . $dir, 0755 );
		}
		file_put_contents( $this->root . '/index.php', '<?php' );
		chmod( $this->root . '/index.php', 0644 );
	}

	protected function tearDown(): void {
		foreach ( array( '/wp-config.php', '/index.php' ) as $file ) {
			if ( file_exists( $this->root . $file ) ) {
				unlink( $this->root . $file );
			}
		}
		foreach ( array( '/wp-admin', '/wp-includes', '/wp-content', '' ) as $dir ) {
			rmdir( $this->root . $dir );
		}
		parent::tearDown();
	}

	private function check(): FilePermissionsCheck {
		return new FilePermissionsCheck( $this->root, $this->root . '/wp-content' );
	}

	private function config( int $mode ): void {
		file_put_contents( $this->root . '/wp-config.php', '<?php' );
		chmod( $this->root . '/wp-config.php', $mode );
	}

	public function test_world_writable_paths_fail(): void {
		$this->config( 0640 );
		chmod( $this->root . '/wp-content', 0777 );
		$result = $this->check()->run();
		$this->assertSame( Status::FAIL, $result->status );
		$this->assertSame( array( 'wp-content' => '0777' ), $result->data['world_writable'] );
	}

	public function test_world_readable_config_warns(): void {
		$this->config( 0644 );
		$result = $this->check()->run();
		$this->assertSame( Status::WARN, $result->status );
		$this->assertSame( Severity::LOW, $result->severity );
		$this->assertSame( '0644', $result->data['wp_config_mode'] );
	}

	public function test_private_config_passes(): void {
		$this->config( 0600 );
		$this->assertSame( Status::PASS, $this->check()->run()->status );
	}

	public function test_missing_config_still_checks_other_paths(): void {
		$result = $this->check()->run();
		$this->assertSame( Status::PASS, $result->status );
		$this->assertNull( $result->data['wp_config_mode'] );
	}
}
