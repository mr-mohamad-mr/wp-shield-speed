<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Integration;

use WPShieldSpeed\Core\Lifecycle;
use WPShieldSpeed\Plugin;
use WPShieldSpeed\Settings\Options;

/**
 * Dispatches real REST requests through WP_REST_Server.
 */
final class RestApiTest extends \WP_UnitTestCase {

	private const NS = '/wp-shield-speed/v1';

	private static int $admin;
	private static int $subscriber;

	public static function wpSetUpBeforeClass( \WP_UnitTest_Factory $factory ): void {
		self::$admin      = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$subscriber = $factory->user->create( array( 'role' => 'subscriber' ) );
	}

	public function set_up(): void {
		parent::set_up();
		Lifecycle::activate();
		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tear_down();
	}

	private function request( string $method, string $route, array $params = array() ): \WP_REST_Response {
		$request = new \WP_REST_Request( $method, self::NS . $route );
		if ( 'GET' === $method ) {
			$request->set_query_params( $params );
		} elseif ( array() !== $params ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $params ) );
		}
		return rest_get_server()->dispatch( $request );
	}

	public function test_routes_are_registered(): void {
		$routes = rest_get_server()->get_routes( 'wp-shield-speed/v1' );
		foreach ( array( '/scans', '/scans/latest', '/scans/(?P<id>\d+)', '/checks', '/settings', '/cache', '/cache/flush', '/database', '/database/clean' ) as $route ) {
			$this->assertArrayHasKey( self::NS . $route, $routes, $route );
		}
	}

	public function test_permissions(): void {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->request( 'GET', '/checks' )->get_status() );
		wp_set_current_user( self::$subscriber );
		$this->assertSame( 403, $this->request( 'GET', '/checks' )->get_status() );
		$this->assertSame( 403, $this->request( 'POST', '/checks/xmlrpc/fix' )->get_status() );
	}

	public function test_scan_lifecycle(): void {
		wp_set_current_user( self::$admin );
		$this->assertSame( 404, $this->request( 'GET', '/scans/latest' )->get_status() );

		$created = $this->request( 'POST', '/scans', array( 'type' => 'security' ) );
		$this->assertSame( 201, $created->get_status() );
		$scan = $created->get_data();
		$this->assertSame( 'security', $scan['type'] );
		$this->assertSame( 'rest', $scan['trigger'] );
		$this->assertCount( 14, $scan['findings'] );

		$list = $this->request( 'GET', '/scans' );
		$this->assertSame( '1', $list->get_headers()['X-WP-Total'] );
		$this->assertSame( $scan['id'], $list->get_data()[0]['id'] );

		$one = $this->request( 'GET', '/scans/' . $scan['id'] )->get_data();
		$this->assertSame( $scan['score'], $one['score'] );
		$this->assertCount( 14, $one['findings'] );

		$this->assertSame( $scan['id'], $this->request( 'GET', '/scans/latest' )->get_data()['id'] );
		$this->assertSame( 404, $this->request( 'GET', '/scans/999999' )->get_status() );
		$this->assertSame( 400, $this->request( 'POST', '/scans', array( 'type' => 'everything' ) )->get_status() );
	}

	public function test_checks_and_fixes(): void {
		wp_set_current_user( self::$admin );
		$checks = $this->request( 'GET', '/checks', array( 'category' => 'performance' ) )->get_data();
		$this->assertCount( 8, $checks );
		$this->assertTrue( array_column( $checks, 'fixable', 'id' )['page_cache'] );

		$fixed = $this->request( 'POST', '/checks/xmlrpc/fix' );
		$this->assertSame( 200, $fixed->get_status() );
		$this->assertSame( 'pass', $fixed->get_data()['result']['status'] );
		$this->assertTrue( Plugin::instance()->container()->get( Options::class )->get( 'hardening.disable_xmlrpc' ) );

		$this->assertSame( 200, $this->request( 'POST', '/checks/xmlrpc/revert' )->get_status() );
		$this->assertFalse( Plugin::instance()->container()->get( Options::class )->get( 'hardening.disable_xmlrpc' ) );

		$this->assertSame( 404, $this->request( 'POST', '/checks/nope/fix' )->get_status() );
		$this->assertSame( 422, $this->request( 'POST', '/checks/admin_username/fix' )->get_status() );
	}

	public function test_settings(): void {
		wp_set_current_user( self::$admin );
		$this->assertSame( Options::defaults(), $this->request( 'GET', '/settings' )->get_data() );

		$saved = $this->request(
			'POST',
			'/settings',
			array(
				'login.max_attempts' => 9,
				'scan.schedule'      => 'weekly',
				'evil'               => 1,
			)
		)->get_data();
		$this->assertSame( 9, $saved['settings']['login.max_attempts'] );
		$this->assertSame( 'weekly', $saved['settings']['scan.schedule'] );
		$this->assertSame( array( 'evil' ), $saved['ignored'] );
		$this->assertSame( 400, $this->request( 'POST', '/settings' )->get_status() );
	}

	/**
	 * @dataProvider invalid_settings
	 *
	 * @param array<string, mixed> $body Request body.
	 */
	public function test_invalid_settings_are_rejected_with_the_failing_param( array $body, string $param ): void {
		wp_set_current_user( self::$admin );
		$before   = Options::defaults();
		$response = $this->request( 'POST', '/settings', $body );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_invalid_param', $response->get_data()['code'] );
		$this->assertArrayHasKey( $param, $response->get_data()['data']['params'] );
		$this->assertSame( $before, $this->request( 'GET', '/settings' )->get_data(), 'nothing was saved' );
	}

	/**
	 * @return array<string, array{array<string, mixed>, string}>
	 */
	public static function invalid_settings(): array {
		return array(
			'unknown schedule'     => array( array( 'scan.schedule' => 'not-a-schedule' ), 'scan.schedule' ),
			'attempts above max'   => array( array( 'login.max_attempts' => 999 ), 'login.max_attempts' ),
			'attempts below min'   => array( array( 'login.max_attempts' => 0 ), 'login.max_attempts' ),
			'not a boolean'        => array( array( 'cache.enabled' => 'sometimes' ), 'cache.enabled' ),
			'list must be strings' => array( array( 'cache.exclude_paths' => array( array( 'x' ) ) ), 'cache.exclude_paths' ),
		);
	}

	public function test_settings_route_describes_itself_for_options_requests(): void {
		wp_set_current_user( self::$admin );
		$data = $this->request( 'OPTIONS', '/settings' )->get_data();

		$this->assertSame( 'wpss-settings', $data['schema']['title'] );
		$props = $data['schema']['properties'];
		$this->assertSame( array_keys( Options::defaults() ), array_keys( $props ) );
		$this->assertSame( 'integer', $props['login.max_attempts']['type'] );
		$this->assertSame( 1, $props['login.max_attempts']['minimum'] );
		$this->assertSame( 50, $props['login.max_attempts']['maximum'] );
		$this->assertSame( array( 'off', 'hourly', 'twicedaily', 'daily', 'weekly' ), $props['scan.schedule']['enum'] );
		$this->assertSame( 'boolean', $props['cache.enabled']['type'] );
	}

	public function test_cache_and_database_endpoints(): void {
		wp_set_current_user( self::$admin );
		$cache = $this->request( 'GET', '/cache' )->get_data();
		$this->assertFalse( $cache['enabled'] );
		$this->assertArrayHasKey( 'files', $cache );
		$this->assertSame( 200, $this->request( 'POST', '/cache/flush' )->get_status() );

		self::factory()->comment->create( array( 'comment_approved' => 'spam' ) );
		$db = $this->request( 'GET', '/database' )->get_data();
		$this->assertSame( 1, $db['items']['spam_comments'] );
		$this->assertGreaterThan( 0, $db['autoload']['bytes'] );

		$clean = $this->request( 'POST', '/database/clean', array( 'items' => array( 'spam_comments' ) ) )->get_data();
		$this->assertSame( array( 'spam_comments' => 1 ), $clean['deleted'] );
		$this->assertSame( 400, $this->request( 'POST', '/database/clean', array( 'items' => array( 'users' ) ) )->get_status() );
	}
}
