<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Performance;

use Brain\Monkey\Functions;
use WPShieldSpeed\Performance\CacheRules;
use WPShieldSpeed\Tests\Unit\TestCase;

final class CacheRulesTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'wp_parse_url' )->alias( fn( $url, $component = -1 ) => parse_url( $url, $component ) ); // phpcs:ignore
	}

	private static function reason( string $uri, string $method = 'GET', array $cookies = array(), array $query = array(), array $exclude = array() ): ?string {
		return CacheRules::bypass_reason(
			array(
				'REQUEST_METHOD' => $method,
				'REQUEST_URI'    => $uri,
			),
			$cookies,
			$query,
			$exclude
		);
	}

	public function test_anonymous_get_is_cacheable(): void {
		$this->assertNull( self::reason( '/' ) );
		$this->assertNull( self::reason( '/hello-world/' ) );
		$this->assertNull( self::reason( '/about/', 'HEAD' ) );
	}

	public function test_non_get_methods_bypass(): void {
		$this->assertSame( 'method', self::reason( '/', 'POST' ) );
		$this->assertSame( 'method', self::reason( '/', 'put' ) );
	}

	public function test_personalising_cookies_bypass(): void {
		$this->assertSame( 'cookie', self::reason( '/', 'GET', array( 'wordpress_logged_in_abc' => 'x' ) ) );
		$this->assertSame( 'cookie', self::reason( '/', 'GET', array( 'woocommerce_items_in_cart' => '1' ) ) );
		$this->assertSame( 'cookie', self::reason( '/', 'GET', array( 'comment_author_123' => 'Ann' ) ) );
		$this->assertNull( self::reason( '/', 'GET', array( '_ga' => 'GA1.1' ) ) );
	}

	public function test_query_strings_bypass_except_marketing_tags(): void {
		$this->assertSame( 'query', self::reason( '/?s=x', 'GET', array(), array( 's' => 'x' ) ) );
		$this->assertNull( self::reason( '/?utm_source=x', 'GET', array(), array( 'utm_source' => 'x', 'fbclid' => 'y' ) ) );
	}

	public function test_system_paths_bypass(): void {
		foreach ( array( '/wp-admin/', '/wp-login.php', '/wp-json/wp/v2/posts', '/xmlrpc.php', '/wp-cron.php', '/feed/', '/category/news/feed', '/sitemap.xml', '/robots.txt', '/a/../b' ) as $uri ) {
			$this->assertNotNull( self::reason( $uri ), $uri );
		}
	}

	public function test_user_exclusions_with_wildcards(): void {
		$exclude = array( '/cart', 'shop/*/private' );
		$this->assertSame( 'excluded', self::reason( '/cart/', 'GET', array(), array(), $exclude ) );
		$this->assertSame( 'excluded', self::reason( '/shop/a/private', 'GET', array(), array(), $exclude ) );
		$this->assertNull( self::reason( '/shop/a/public', 'GET', array(), array(), $exclude ) );
	}

	public function test_path_normalisation(): void {
		$this->assertSame( '/', CacheRules::path( array() ) );
		$this->assertSame( '/x/', CacheRules::path( array( 'REQUEST_URI' => '/x/?a=1' ) ) );
		$this->assertNull( CacheRules::path( array( 'REQUEST_URI' => '/x/../y' ) ) );
	}
}
