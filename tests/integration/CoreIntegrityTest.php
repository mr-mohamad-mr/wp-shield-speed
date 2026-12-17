<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Integration;

use WPShieldSpeed\Checks\Security\CoreIntegrityCheck;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Http\HttpProbe;

/**
 * Checksums served through pre_http_request, hashing the real WordPress files.
 */
final class CoreIntegrityTest extends \WP_UnitTestCase {

	private function serve( array $checksums ): void {
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( $checksums ) {
				if ( ! str_starts_with( (string) $url, CoreIntegrityCheck::API ) ) {
					return $pre;
				}
				return array(
					'headers'  => array(),
					'body'     => (string) wp_json_encode( array( 'checksums' => $checksums ) ),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			10,
			3
		);
	}

	private function check(): CoreIntegrityCheck {
		return new CoreIntegrityCheck( new HttpProbe(), ABSPATH );
	}

	public function test_real_core_files_match_their_own_hashes(): void {
		$this->serve(
			array(
				'wp-login.php'            => md5_file( ABSPATH . 'wp-login.php' ),
				'wp-includes/version.php' => md5_file( ABSPATH . 'wp-includes/version.php' ),
			)
		);
		$result = $this->check()->run();
		$this->assertSame( Status::PASS, $result->status, $result->message );
		$this->assertSame( 2, $result->data['checked'] );
	}

	public function test_tampered_hash_is_reported(): void {
		$this->serve(
			array(
				'wp-login.php'  => md5( 'something else' ),
				'wp-cron.php'   => md5_file( ABSPATH . 'wp-cron.php' ),
				'not-there.php' => md5( 'x' ),
			)
		);
		$result = $this->check()->run();
		$this->assertSame( Status::FAIL, $result->status );
		$this->assertSame( array( 'wp-login.php' ), $result->data['modified'] );
		$this->assertSame( array( 'not-there.php' ), $result->data['missing'] );
	}

	public function test_offline_is_skipped_not_failed(): void {
		$this->assertSame( Status::SKIPPED, $this->check()->run()->status );
	}
}
