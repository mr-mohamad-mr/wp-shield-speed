<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Checks;

use Brain\Monkey\Functions;
use WPShieldSpeed\Checks\Security\DirectoryListingCheck;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Http\ProbeResponse;
use WPShieldSpeed\Tests\Unit\Doubles\FakeHttpProbe;
use WPShieldSpeed\Tests\Unit\TestCase;

final class DirectoryListingCheckTest extends TestCase {

	private string $dir;

	protected function setUp(): void {
		parent::setUp();
		$this->dir = sys_get_temp_dir() . '/wpss-uploads-' . uniqid();
		mkdir( $this->dir );
		Functions\when( 'wp_upload_dir' )->justReturn(
			array(
				'basedir' => $this->dir,
				'baseurl' => 'https://example.test/wp-content/uploads',
				'error'   => false,
			)
		);
		Functions\when( 'trailingslashit' )->alias( fn( $s ) => rtrim( $s, '/\\' ) . '/' );
		Functions\when( 'wp_delete_file' )->alias( fn( $f ) => unlink( $f ) );
	}

	protected function tearDown(): void {
		foreach ( glob( $this->dir . '/*' ) as $file ) {
			unlink( $file );
		}
		rmdir( $this->dir );
		parent::tearDown();
	}

	private function check( ?string $body, int $code = 200 ): DirectoryListingCheck {
		$responses = null === $body ? array() : array( 'https://example.test/wp-content/uploads/' => new ProbeResponse( $code, array(), $body, 0.1 ) );
		return new DirectoryListingCheck( new FakeHttpProbe( $responses ) );
	}

	public function test_fails_on_listing_page(): void {
		$this->assertSame( Status::FAIL, $this->check( '<html><head><title>Index of /wp-content/uploads</title>' )->run()->status );
	}

	public function test_passes_on_forbidden_or_blank(): void {
		$this->assertSame( Status::PASS, $this->check( 'Forbidden', 403 )->run()->status );
		$this->assertSame( Status::PASS, $this->check( '' )->run()->status );
	}

	public function test_warns_when_unreachable_and_no_index_file(): void {
		$this->assertSame( Status::WARN, $this->check( null )->run()->status );
		touch( $this->dir . '/index.html' );
		$this->assertSame( Status::PASS, $this->check( null )->run()->status );
	}

	public function test_skipped_when_uploads_unavailable(): void {
		Functions\when( 'wp_upload_dir' )->justReturn( array( 'error' => 'nope' ) );
		$this->assertSame( Status::SKIPPED, $this->check( null )->run()->status );
	}

	public function test_fix_and_revert_manage_only_the_marker_file(): void {
		$check = $this->check( null );
		$this->assertTrue( $check->fix()->success );
		$this->assertSame( DirectoryListingCheck::MARKER, file_get_contents( $this->dir . '/index.php' ) );
		$this->assertTrue( $check->fix()->success, 'second fix is a no-op' );
		$this->assertTrue( $check->revert()->success );
		$this->assertFileDoesNotExist( $this->dir . '/index.php' );
	}

	public function test_revert_never_deletes_a_foreign_index(): void {
		file_put_contents( $this->dir . '/index.php', '<?php // theirs' );
		$this->assertFalse( $this->check( null )->revert()->success );
		$this->assertFileExists( $this->dir . '/index.php' );
	}

	public function test_listing_detection(): void {
		$this->assertTrue( DirectoryListingCheck::looks_like_listing( '<h1>Index of /files</h1>' ) );
		$this->assertTrue( DirectoryListingCheck::looks_like_listing( '<A HREF="/">[To Parent Directory]</A>' ) );
		$this->assertFalse( DirectoryListingCheck::looks_like_listing( '<p>Our index of recipes</p>' ) );
	}
}
