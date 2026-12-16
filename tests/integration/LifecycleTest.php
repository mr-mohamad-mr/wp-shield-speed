<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Integration;

use WPShieldSpeed\Core\Lifecycle;
use WPShieldSpeed\Database\Migrator;
use WPShieldSpeed\Database\Schema;
use WPShieldSpeed\Plugin;
use WPShieldSpeed\Settings\Options;

/**
 * Runs against a real WordPress + MySQL install.
 */
final class LifecycleTest extends \WP_UnitTestCase {

	public function test_plugin_booted_on_plugins_loaded(): void {
		$this->assertTrue( did_action( 'wpss_booted' ) > 0 );
		$this->assertInstanceOf( Plugin::class, Plugin::instance() );
	}

	public function test_activation_creates_tables_and_seeds_defaults(): void {
		global $wpdb;
		delete_option( Migrator::VERSION_OPTION );
		delete_option( Options::OPTION_NAME );
		Plugin::instance()->container()->get( Options::class )->flush();

		Lifecycle::activate();

		$schema = Plugin::instance()->container()->get( Schema::class );
		foreach ( $schema->tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->assertSame( $table, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) );
		}
		$this->assertSame( Migrator::CURRENT, get_option( Migrator::VERSION_OPTION ) );
		$this->assertSame( Options::defaults(), get_option( Options::OPTION_NAME ) );
	}

	public function test_scans_table_accepts_a_row(): void {
		global $wpdb;
		Lifecycle::activate();
		$table = Plugin::instance()->container()->get( Schema::class )->scans_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$inserted = $wpdb->insert(
			$table,
			array(
				'scan_type'  => 'full',
				'status'     => 'done',
				'score'      => 87,
				'grade'      => 'B',
				'started_at' => current_time( 'mysql', true ),
			)
		);
		$this->assertSame( 1, $inserted );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->assertSame( '87', $wpdb->get_var( "SELECT score FROM {$table} WHERE id = " . (int) $wpdb->insert_id ) );
	}

	public function test_options_round_trip_through_real_option_api(): void {
		$options = Plugin::instance()->container()->get( Options::class );
		$options->set( 'login.max_attempts', 8 );
		$options->flush();
		$this->assertSame( 8, $options->get( 'login.max_attempts' ) );
		$this->assertSame( 8, get_option( Options::OPTION_NAME )['login.max_attempts'] );
	}
}
