<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Database;

use WPShieldSpeed\Database\Migrator;
use WPShieldSpeed\Database\Schema;
use WPShieldSpeed\Tests\Unit\TestCase;

final class MigratorTest extends TestCase {

	/** @var list<list<string>> */
	private array $delta_calls = array();

	private function migrator(): Migrator {
		return new Migrator(
			new Schema( 'wp_' ),
			function ( array $sql ) {
				$this->delta_calls[] = $sql;
				return array();
			}
		);
	}

	public function test_fresh_install_runs_delta_and_records_version(): void {
		$m = $this->migrator();
		$this->assertSame( '0', $m->installed_version() );
		$this->assertTrue( $m->needs_migration() );

		$this->assertTrue( $m->migrate() );
		$this->assertCount( 1, $this->delta_calls );
		$this->assertCount( 2, $this->delta_calls[0] );
		$this->assertSame( Migrator::CURRENT, $this->wp_options[ Migrator::VERSION_OPTION ] );
	}

	public function test_up_to_date_schema_is_a_no_op(): void {
		$this->wp_options[ Migrator::VERSION_OPTION ] = Migrator::CURRENT;
		$this->assertFalse( $this->migrator()->migrate() );
		$this->assertSame( array(), $this->delta_calls );
	}

	public function test_older_version_is_upgraded(): void {
		$this->wp_options[ Migrator::VERSION_OPTION ] = '0.9.0';
		$this->assertTrue( $this->migrator()->migrate() );
		$this->assertSame( Migrator::CURRENT, $this->wp_options[ Migrator::VERSION_OPTION ] );
	}

	public function test_newer_stored_version_is_never_downgraded(): void {
		$this->wp_options[ Migrator::VERSION_OPTION ] = '9.0.0';
		$this->assertFalse( $this->migrator()->migrate() );
		$this->assertSame( '9.0.0', $this->wp_options[ Migrator::VERSION_OPTION ] );
	}

	public function test_drop_removes_tables_and_version(): void {
		$this->wp_options[ Migrator::VERSION_OPTION ] = Migrator::CURRENT;
		$wpdb = \Mockery::mock();
		$wpdb->shouldReceive( 'query' )->once()->with( 'DROP TABLE IF EXISTS `wp_wpss_scans`' );
		$wpdb->shouldReceive( 'query' )->once()->with( 'DROP TABLE IF EXISTS `wp_wpss_findings`' );

		$this->migrator()->drop( $wpdb );
		$this->assertArrayNotHasKey( Migrator::VERSION_OPTION, $this->wp_options );
	}
}
