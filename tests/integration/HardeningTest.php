<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Integration;

use WPShieldSpeed\Core\Environment;
use WPShieldSpeed\Modules\Hardening;
use WPShieldSpeed\Modules\LoginProtection;
use WPShieldSpeed\Modules\SecurityHeaders;
use WPShieldSpeed\Plugin;
use WPShieldSpeed\Security\LoginGuard;
use WPShieldSpeed\Settings\Options;

/**
 * Hardening toggles acting on real core behaviour.
 */
final class HardeningTest extends \WP_UnitTestCase {

	private function options(): Options {
		return Plugin::instance()->container()->get( Options::class );
	}

	public function test_rest_users_listing_hidden_from_visitors(): void {
		$this->options()->set( 'hardening.block_user_enum', true );
		( new Hardening( $this->options(), new Environment() ) )->register();

		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );

		wp_set_current_user( 0 );
		$response = rest_get_server()->dispatch( new \WP_REST_Request( 'GET', '/wp/v2/users' ) );
		$this->assertSame( 404, $response->get_status() );

		$wp_rest_server = null;
	}

	public function test_oembed_author_is_stripped(): void {
		$this->options()->set( 'hardening.block_user_enum', true );
		( new Hardening( $this->options(), new Environment() ) )->register();
		$post = self::factory()->post->create_and_get();
		$data = get_oembed_response_data( $post, 600 );
		$this->assertArrayNotHasKey( 'author_name', $data );
		$this->assertArrayHasKey( 'title', $data );
	}

	public function test_login_lockout_refuses_even_the_right_password(): void {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.77';
		$this->options()->update(
			array(
				'login.limit_attempts' => true,
				'login.max_attempts'   => 2,
			)
		);
		$guard = new LoginGuard( $this->options() );
		$guard->clear( '203.0.113.77' );
		( new LoginProtection( $this->options(), $guard ) )->register();
		self::factory()->user->create(
			array(
				'user_login' => 'locktest',
				'user_pass'  => 'correct-horse',
			)
		);

		$this->assertWPError( wp_authenticate( 'locktest', 'wrong' ) );
		$this->assertWPError( wp_authenticate( 'locktest', 'wrong' ) );
		$locked = wp_authenticate( 'locktest', 'correct-horse' );
		$this->assertWPError( $locked );
		$this->assertSame( 'wpss_locked_out', $locked->get_error_code() );

		$guard->clear( '203.0.113.77' );
		$this->assertInstanceOf( \WP_User::class, wp_authenticate( 'locktest', 'correct-horse' ) );
		unset( $_SERVER['REMOTE_ADDR'] );
	}

	public function test_security_headers_reach_wp_headers(): void {
		$this->options()->set( 'headers.enabled', true );
		( new SecurityHeaders( $this->options() ) )->register();
		$headers = apply_filters( 'wp_headers', array() );
		$this->assertSame( 'nosniff', $headers['X-Content-Type-Options'] );
		$this->assertSame( 'SAMEORIGIN', $headers['X-Frame-Options'] );
		$this->assertArrayNotHasKey( 'Strict-Transport-Security', $headers );
	}
}
