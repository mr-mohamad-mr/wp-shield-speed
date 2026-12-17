<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Integration;

use WPShieldSpeed\Core\Environment;
use WPShieldSpeed\Core\Lifecycle;
use WPShieldSpeed\Modules\PageCache;
use WPShieldSpeed\Modules\Scheduler;
use WPShieldSpeed\Performance\PageCacheStore;
use WPShieldSpeed\Plugin;
use WPShieldSpeed\Settings\Options;

/**
 * Page cache storage/flush and cron scheduling with real WordPress.
 */
final class PerformanceTest extends \WP_UnitTestCase {

	private PageCacheStore $store;

	public function set_up(): void {
		parent::set_up();
		$this->store = new PageCacheStore( get_temp_dir() . 'wpss-int-cache-' . uniqid() );
	}

	public function tear_down(): void {
		$this->store->flush();
		parent::tear_down();
	}

	public function test_saving_a_post_flushes_the_cache(): void {
		$module = new PageCache( Plugin::instance()->container()->get( Options::class ), $this->store, new Environment() );
		$module->register();

		$this->store->put( 'example.org', 'http:/hello/', '<html>cached</html>' );
		$this->assertSame( 1, $this->store->stats()['files'] );

		self::factory()->post->create();
		$this->assertSame( 0, $this->store->stats()['files'] );
	}

	public function test_capture_stores_full_pages_only(): void {
		$module = new PageCache( Plugin::instance()->container()->get( Options::class ), $this->store, new Environment() );
		$page   = '<!doctype html><html><body>' . str_repeat( 'Hello ', 100 ) . '</body></html>';

		$_SERVER['REQUEST_URI'] = '/sample-page/';
		$this->assertSame( $page, $module->capture( $page ) );
		$this->assertSame( 1, $this->store->stats()['files'] );
		$cached = $this->store->get( 'example.org', 'http:/sample-page/', 60, time() );
		$this->assertStringStartsWith( $page, (string) $cached );
		$this->assertStringContainsString( 'Cached by WP Shield & Speed', (string) $cached );

		$module->capture( 'partial output' );
		$this->assertSame( 1, $this->store->stats()['files'] );
	}

	public function test_scheduler_follows_settings(): void {
		Lifecycle::activate();
		$scheduler = Plugin::instance()->container()->get( Scheduler::class );
		$options   = Plugin::instance()->container()->get( Options::class );

		$scheduler->sync();
		$this->assertSame( 'daily', wp_get_schedule( Scheduler::HOOK ) );

		$options->set( 'scan.schedule', 'weekly' );
		$scheduler->sync();
		$this->assertSame( 'weekly', wp_get_schedule( Scheduler::HOOK ) );

		$options->set( 'scan.schedule', 'off' );
		$scheduler->sync();
		$this->assertFalse( wp_next_scheduled( Scheduler::HOOK ) );
	}

	public function test_cron_callback_runs_a_scan(): void {
		Lifecycle::activate();
		$before = (int) get_option( 'wpss_last_scan', 0 );
		do_action( Scheduler::HOOK );
		$latest = Plugin::instance()->container()->get( \WPShieldSpeed\Scan\ScanStore::class )->latest_completed();
		$this->assertSame( 'cron', $latest['trigger'] );
		$this->assertGreaterThanOrEqual( $before, (int) get_option( 'wpss_last_scan' ) );
	}
}
