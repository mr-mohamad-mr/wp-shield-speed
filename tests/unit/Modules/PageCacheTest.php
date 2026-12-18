<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Modules;

use Brain\Monkey\Functions;
use WPShieldSpeed\Modules\PageCache;
use WPShieldSpeed\Performance\PageCacheStore;
use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\Doubles\FakeEnvironment;
use WPShieldSpeed\Tests\Unit\TestCase;

final class PageCacheTest extends TestCase {

	private function module( Options $options, array $constants = array() ): PageCache {
		return new PageCache( $options, new PageCacheStore( sys_get_temp_dir() . '/wpss-none' ), new FakeEnvironment( $constants ) );
	}

	public function test_flush_hooks_always_registered_but_serving_only_when_enabled(): void {
		$module = $this->module( new Options() );
		$module->register();
		$this->assertNotFalse( has_action( 'save_post', array( $module, 'on_content_changed' ) ) );
		$this->assertNotFalse( has_action( 'update_option_wpss_settings', array( $module, 'on_content_changed' ) ) );
		$this->assertFalse( has_action( 'template_redirect', array( $module, 'start' ) ) );
	}

	public function test_content_change_callback_flushes_and_returns_nothing(): void {
		\Brain\Monkey\Functions\when( 'wp_mkdir_p' )->alias( fn( $d ) => is_dir( $d ) || mkdir( $d, 0755, true ) );
		\Brain\Monkey\Functions\when( 'wp_delete_file' )->alias( fn( $f ) => unlink( $f ) );
		$dir   = sys_get_temp_dir() . '/wpss-flush-' . uniqid();
		$store = new PageCacheStore( $dir );
		$this->assertTrue( $store->put( 'example.test', '/hello/', '<html>' . str_repeat( 'x', 300 ) . '</html>' ) );
		$module = new PageCache( new Options(), $store, new FakeEnvironment( array() ) );

		$this->assertNull( $module->on_content_changed() );
		$this->assertSame( 0, $store->flush(), 'The callback already removed every cached page.' );
	}

	public function test_timing_value_uses_request_start(): void {
		$this->assertSame( 'wpss-cache;desc="hit";dur=12.5', PageCache::timing_value( 'hit', array( 'REQUEST_TIME_FLOAT' => 100.0 ), 100.0125 ) );
		$this->assertSame( 'wpss-cache;desc="bypass"', PageCache::timing_value( 'bypass', array(), 100.0 ) );
	}

	public function test_enabled_registers_template_redirect(): void {
		$options = new Options();
		$options->set( 'cache.enabled', true );
		$module = $this->module( $options );
		$module->register();
		$this->assertSame( 0, has_action( 'template_redirect', array( $module, 'start' ) ) );
	}

	public function test_never_serves_under_wp_cli(): void {
		$options = new Options();
		$options->set( 'cache.enabled', true );
		$module = $this->module( $options, array( 'WP_CLI' => true ) );
		$module->register();
		$this->assertFalse( has_action( 'template_redirect', array( $module, 'start' ) ) );
	}

	public function test_should_store_rules(): void {
		$module = $this->module( new Options() );
		$page   = '<!doctype html><html><body>' . str_repeat( 'x', 300 ) . '</body></html>';

		$this->assertTrue( $module->should_store( $page, 200, false ) );
		$this->assertTrue( $module->should_store( $page, false, false ), 'CLI-like contexts report no status' );
		$this->assertFalse( $module->should_store( $page, 404, false ) );
		$this->assertFalse( $module->should_store( $page, 200, true ), 'DONOTCACHEPAGE' );
		$this->assertFalse( $module->should_store( '<html></html>', 200, false ), 'too short' );
		$this->assertFalse( $module->should_store( str_repeat( 'x', 400 ), 200, false ), 'not a full page' );
	}

	public function test_context_bypass(): void {
		foreach ( array( 'is_admin', 'is_preview', 'is_404', 'is_search', 'is_feed', 'is_trackback', 'is_robots', 'post_password_required' ) as $fn ) {
			Functions\when( $fn )->justReturn( false );
		}
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		$this->assertSame( 'context', $this->module( new Options() )->bypass_reason() );
		$this->assertSame( 'constant', $this->module( new Options(), array( 'DONOTCACHEPAGE' => true ) )->bypass_reason() );
	}
}
