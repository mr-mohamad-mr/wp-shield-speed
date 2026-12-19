<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Cli;

use Brain\Monkey\Functions;
use WPShieldSpeed\Checks\CheckRegistry;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\FixService;
use WPShieldSpeed\Checks\Security\XmlRpcCheck;
use WPShieldSpeed\Cli\ShieldCommand;
use WPShieldSpeed\Demo\DemoSeeder;
use WPShieldSpeed\Performance\DbCleaner;
use WPShieldSpeed\Performance\PageCacheStore;
use WPShieldSpeed\Scan\ScanEngine;
use WPShieldSpeed\Scan\Scorer;
use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\Doubles\CliHalt;
use WPShieldSpeed\Tests\Unit\Doubles\InMemoryScanStore;
use WPShieldSpeed\Tests\Unit\Doubles\StubCheck;
use WPShieldSpeed\Tests\Unit\TestCase;

final class ShieldCommandTest extends TestCase {

	private Options $options;
	private InMemoryScanStore $store;
	private DbCleaner $db;
	private PageCacheStore $cache;

	protected function setUp(): void {
		parent::setUp();
		\WP_CLI::reset();
		Functions\when( 'sanitize_key' )->returnArg();
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'size_format' )->alias( fn( $b ) => $b . ' B' );
		$this->options = new Options();
		$this->store   = new InMemoryScanStore();
		$this->db      = \Mockery::mock( DbCleaner::class );
		$this->cache   = \Mockery::mock( PageCacheStore::class );
	}

	private function command(): ShieldCommand {
		$registry = new CheckRegistry();
		$registry->add( new XmlRpcCheck( $this->options ) );
		$registry->add( new StubCheck( 'advisory', CheckResult::pass( 'fine' ) ) );
		$engine = new ScanEngine( $registry, $this->store, new Scorer(), $this->options, static fn() => '2026-12-17 06:00:00' );
		return new ShieldCommand( $engine, $this->store, $registry, new FixService( $registry ), $this->cache, $this->db, new DemoSeeder( $registry, $this->store, new Scorer() ) );
	}

	private static function last( string $type ): ?string {
		foreach ( array_reverse( \WP_CLI::$log ) as $entry ) {
			if ( $type === $entry[0] ) {
				return $entry[1];
			}
		}
		return null;
	}

	public function test_registers_all_subcommands(): void {
		ShieldCommand::register( $this->command() );
		$this->assertSame(
			array( 'shield scan', 'shield fix', 'shield checks', 'shield history', 'shield cache flush', 'shield cache status', 'shield db stats', 'shield db clean', 'shield demo seed', 'shield demo clear' ),
			array_keys( \WP_CLI::$commands )
		);
	}

	public function test_scan_prints_table_and_grade(): void {
		$this->command()->scan( array(), array( 'problems' => true ) );
		$this->assertSame( array( 'xmlrpc' ), array_column( \WP_CLI::$tables[0]['items'], 'check' ) );
		$this->assertSame( 'Scan #1 finished: grade A (92/100).', self::last( 'success' ) );
		$this->assertSame( 'Security: 92/100', self::last( 'log' ) );
	}

	public function test_scan_json_and_bad_type(): void {
		$this->command()->scan( array(), array( 'format' => 'json' ) );
		$this->assertSame( 92, json_decode( self::last( 'line' ), true )['score'] );

		$this->expectException( CliHalt::class );
		$this->command()->scan( array(), array( 'type' => 'bogus' ) );
	}

	public function test_fix_named_checks_and_revert(): void {
		$this->command()->fix( array( 'xmlrpc' ), array() );
		$this->assertTrue( $this->options->get( 'hardening.disable_xmlrpc' ) );
		$this->assertSame( '1 fixed.', self::last( 'success' ) );

		$this->command()->fix( array( 'xmlrpc' ), array( 'revert' => true ) );
		$this->assertFalse( $this->options->get( 'hardening.disable_xmlrpc' ) );
		$this->assertSame( '1 reverted.', self::last( 'success' ) );
	}

	public function test_fix_all_and_nothing_left(): void {
		$this->command()->fix( array(), array( 'all' => true ) );
		$this->assertSame( '1 fixed.', self::last( 'success' ) );
		$this->command()->fix( array(), array( 'all' => true ) );
		$this->assertSame( 'Nothing to fix: every fixable check passes.', self::last( 'success' ) );
	}

	public function test_fix_reports_failures(): void {
		try {
			$this->command()->fix( array( 'advisory', 'xmlrpc' ), array() );
			$this->fail( 'expected error' );
		} catch ( CliHalt $e ) {
			$this->assertSame( '1 of 2 failed.', $e->getMessage() );
		}
		$this->assertStringStartsWith( 'advisory:', self::last( 'warning' ) );
	}

	public function test_fix_without_ids_errors(): void {
		$this->expectException( CliHalt::class );
		$this->command()->fix( array(), array() );
	}

	public function test_checks_and_history(): void {
		$this->command()->checks( array(), array() );
		$this->assertSame( array( 'yes', 'no' ), array_column( \WP_CLI::$tables[0]['items'], 'fixable' ) );

		$this->command()->scan( array(), array() );
		$this->command()->history( array(), array( 'limit' => '5' ) );
		$this->assertSame( 'A', end( \WP_CLI::$tables )['items'][0]['grade'] );
	}

	public function test_cache_commands(): void {
		$this->cache->shouldReceive( 'flush' )->once()->andReturn( 4 );
		$this->cache->shouldReceive( 'stats' )->andReturn( array( 'files' => 2, 'bytes' => 10 ) );
		$this->cache->shouldReceive( 'base_dir' )->andReturn( '/cache' );
		$command = $this->command();
		$command->cache_flush();
		$this->assertSame( 'Page cache flushed (4 files removed).', self::last( 'success' ) );
		$command->cache_status();
		$this->assertSame( 'Cached pages: 2 (10 B) in /cache', self::last( 'log' ) );
	}

	public function test_db_commands(): void {
		$this->db->shouldReceive( 'stats' )->andReturn( array( 'revisions' => 3 ) );
		$this->db->shouldReceive( 'autoload_report' )->andReturn( array( 'count' => 1, 'bytes' => 2, 'largest' => array() ) );
		$this->db->shouldReceive( 'clean' )->once()->with( array( 'revisions' ) )->andReturn( array( 'revisions' => 3 ) );

		$command = $this->command();
		$command->db_stats();
		$this->assertSame( array( array( 'item' => 'revisions', 'count' => 3 ) ), \WP_CLI::$tables[0]['items'] );
		$command->db_clean( array( 'revisions' ), array( 'yes' => true ) );
		$this->assertSame( 'Database cleaned.', self::last( 'success' ) );

		$this->expectException( CliHalt::class );
		$command->db_clean( array( 'users' ), array() );
	}

	public function test_db_clean_dry_run_counts_without_deleting(): void {
		$this->db->shouldReceive( 'stats' )->once()->andReturn( array( 'revisions' => 3, 'spam_comments' => 2 ) );
		$this->db->shouldNotReceive( 'clean' );

		$this->command()->db_clean( array( 'revisions', 'spam_comments' ), array( 'dry-run' => true ) );

		$logs = array_column( array_filter( \WP_CLI::$log, static fn( $e ) => 'log' === $e[0] ), 1 );
		$this->assertSame( array( 'revisions: 3 would be removed', 'spam_comments: 2 would be removed' ), array_values( $logs ) );
		$this->assertSame( 'Dry run: nothing was deleted.', self::last( 'success' ) );
		$this->assertNotContains( 'confirm', array_column( \WP_CLI::$log, 0 ) );
	}

	public function test_demo_seed_and_clear(): void {
		$this->command()->demo_seed( array(), array( 'scans' => '3' ) );
		$this->assertCount( 3, $this->store->scans );
		$this->assertStringStartsWith( 'Created 3 sample scans (#1 to #3).', self::last( 'success' ) );

		$this->command()->demo_clear();
		$this->assertSame( array(), $this->store->scans );
		$this->assertSame( 'Removed 3 sample scans.', self::last( 'success' ) );
	}

	public function test_demo_seed_errors_cleanly_when_no_scan_could_be_created(): void {
		$this->store->fail_create = true;
		try {
			$this->command()->demo_seed( array(), array( 'scans' => '3' ) );
			$this->fail( 'Expected WP_CLI::error to halt.' );
		} catch ( CliHalt $halt ) {
			$this->assertStringStartsWith( 'No sample scans were created.', (string) self::last( 'error' ) );
		}
		$this->assertSame( array(), $this->store->scans );
		$this->assertSame( array(), $this->store->findings );
	}

	public function test_demo_seed_rejects_out_of_range_count(): void {
		$this->expectException( CliHalt::class );
		$this->command()->demo_seed( array(), array( 'scans' => '9' ) );
	}
}
