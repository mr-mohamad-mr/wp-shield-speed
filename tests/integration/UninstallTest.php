<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Integration;

use WPShieldSpeed\Core\Lifecycle;
use WPShieldSpeed\Database\Migrator;
use WPShieldSpeed\Database\Schema;
use WPShieldSpeed\Plugin;

/**
 * Deleting the plugin removes tables, options, transients, cron events and cached pages.
 */
final class UninstallTest extends \WP_UnitTestCase {

	private string $cache_dir;

	public function set_up(): void {
		parent::set_up();
		Lifecycle::activate();
		$this->cache_dir = WP_CONTENT_DIR . '/cache/wpss';
	}

	public function tear_down(): void {
		// The drop in uninstall.php is real DDL, which commits: put the tables back and remove our fixtures.
		delete_option( 'unrelated_option' );
		delete_transient( 'other_plugin_transient' );
		Lifecycle::activate();
		if ( is_dir( $this->cache_dir ) ) {
			$this->remove_tree( $this->cache_dir );
		}
		parent::tear_down();
	}

	private function remove_tree( string $dir ): void {
		foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST ) as $item ) {
			$item->isDir() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
		}
		rmdir( $dir );
	}

	private function table_exists( string $table ): bool {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB
	}

	public function test_uninstall_refuses_to_run_outside_wordpress_uninstall(): void {
		$this->assertFalse( defined( 'WP_UNINSTALL_PLUGIN' ) );
		$this->assertStringContainsString( "defined( 'WP_UNINSTALL_PLUGIN' )", (string) file_get_contents( WPSS_DIR . 'uninstall.php' ) );
	}

	public function test_uninstall_removes_everything_the_plugin_stored(): void {
		$schema = Plugin::instance()->container()->get( Schema::class );
		$this->assertTrue( $this->table_exists( $schema->scans_table() ) );

		update_option( 'wpss_last_scan', time() );
		update_option( 'wpss_fix_backups', array( 'xmlrpc' => array( 'x' => true ) ) );
		set_transient( 'wpss_scan_lock', 1, 600 );
		set_transient( 'wpss_login_abc', 3, 600 );
		set_site_transient( 'wpss_core_checksums', array( 'a' => 'b' ), 600 );
		set_transient( 'other_plugin_transient', 'keep', 600 );
		update_option( 'unrelated_option', 'keep' );
		wp_schedule_event( time() + 3600, 'daily', 'wpss_scheduled_scan' );

		wp_mkdir_p( $this->cache_dir . '/example.test' );
		file_put_contents( $this->cache_dir . '/example.test/index.html', '<html></html>' ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		// The suite turns DROP TABLE into DROP TEMPORARY TABLE; this test needs the real thing.
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );

		$sub_site = $this->add_sub_site_with_plugin_data();

		define( 'WP_UNINSTALL_PLUGIN', 'wp-shield-speed/wp-shield-speed.php' );
		include WPSS_DIR . 'uninstall.php';
		wp_cache_flush(); // uninstall runs in its own request in real life; drop this request's object cache.

		$this->assertFalse( $this->table_exists( $schema->scans_table() ) );
		$this->assertFalse( $this->table_exists( $schema->findings_table() ) );
		foreach ( array( 'wpss_settings', 'wpss_db_version', 'wpss_fix_backups', 'wpss_last_scan' ) as $option ) {
			$this->assertFalse( get_option( $option, false ), $option );
		}
		$this->assertFalse( get_transient( 'wpss_scan_lock' ) );
		$this->assertFalse( get_transient( 'wpss_login_abc' ) );
		$this->assertFalse( get_site_transient( 'wpss_core_checksums' ) );
		$this->assertFalse( wp_next_scheduled( 'wpss_scheduled_scan' ) );
		$this->assertDirectoryDoesNotExist( $this->cache_dir );

		if ( null !== $sub_site ) {
			switch_to_blog( $sub_site );
			global $wpdb;
			$this->assertFalse( $this->table_usable( $wpdb->prefix . 'wpss_scans' ), 'sub-site table dropped' );
			$this->assertFalse( get_option( 'wpss_settings', false ), 'sub-site options removed' );
			restore_current_blog();
		}

		$this->assertSame( 'keep', get_transient( 'other_plugin_transient' ) );
		$this->assertSame( 'keep', get_option( 'unrelated_option' ) );
	}

	/**
	 * On multisite, give a second site its own tables and settings so the test
	 * proves uninstall visits every site. Returns null on single site.
	 */
	private function add_sub_site_with_plugin_data(): ?int {
		if ( ! is_multisite() ) {
			return null;
		}
		global $wpdb;
		$site_id = (int) self::factory()->blog->create();
		switch_to_blog( $site_id );
		( new Migrator( new Schema( $wpdb->prefix, $wpdb->get_charset_collate() ) ) )->migrate();
		update_option( 'wpss_settings', array( 'cache' => array( 'enabled' => true ) ) );
		$this->assertTrue( $this->table_usable( $wpdb->prefix . 'wpss_scans' ), 'sub-site table created' );
		restore_current_blog();
		return $site_id;
	}

	/**
	 * Whether a table can be queried. The test suite creates tables as TEMPORARY,
	 * which SHOW TABLES does not list.
	 */
	private function table_usable( string $table ): bool {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$result   = $wpdb->query( "SELECT 1 FROM `{$table}` LIMIT 1" ); // phpcs:ignore WordPress.DB
		$wpdb->suppress_errors( $suppress );
		return false !== $result;
	}
}
