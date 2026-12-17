<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Admin;

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use Mockery;
use WPShieldSpeed\Admin\ActionHandler;
use WPShieldSpeed\Admin\Notices;
use WPShieldSpeed\Checks\CheckInterface;
use WPShieldSpeed\Checks\CheckRegistry;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\FixService;
use WPShieldSpeed\Checks\Security\XmlRpcCheck;
use WPShieldSpeed\Performance\DbCleaner;
use WPShieldSpeed\Performance\PageCacheStore;
use WPShieldSpeed\Scan\ScanEngine;
use WPShieldSpeed\Scan\Scorer;
use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\Doubles\InMemoryScanStore;
use WPShieldSpeed\Tests\Unit\Doubles\StubCheck;
use WPShieldSpeed\Tests\Unit\TestCase;

final class ActionHandlerTest extends TestCase {

	private Options $options;
	private InMemoryScanStore $store;
	private $cache;
	private $db;
	private ActionHandler $handler;

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'sanitize_key' )->alias( fn( $k ) => strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ) );
		Functions\when( '_n' )->alias( fn( $single, $plural, $n ) => 1 === $n ? $single : $plural );

		$this->options = new Options();
		$registry      = new CheckRegistry();
		$registry->add( new XmlRpcCheck( $this->options ) );
		$registry->add( new StubCheck( 'page_cache', CheckResult::warn( 'off' ), CheckInterface::CATEGORY_PERFORMANCE ) );

		$this->store = new InMemoryScanStore();
		$engine      = new ScanEngine( $registry, $this->store, new Scorer(), $this->options, static fn() => '2026-12-17 06:00:00' );
		$this->cache = Mockery::mock( PageCacheStore::class );
		$this->db    = Mockery::mock( DbCleaner::class );

		$this->handler = new ActionHandler( $engine, new FixService( $registry ), $this->cache, $this->db, new Notices() );
	}

	public function test_registers_one_admin_post_hook_per_action(): void {
		$this->handler->register();
		foreach ( ActionHandler::ACTIONS as $action ) {
			$this->assertNotFalse( has_action( 'admin_post_wpss_' . $action ), $action );
		}
	}

	public function test_nonce_actions_include_check_id_only_for_fixes(): void {
		$this->assertSame( 'wpss_fix_xmlrpc', ActionHandler::nonce_action( 'fix', 'xmlrpc' ) );
		$this->assertSame( 'wpss_revert_xmlrpc', ActionHandler::nonce_action( 'revert', 'xmlrpc' ) );
		$this->assertSame( 'wpss_run_scan', ActionHandler::nonce_action( 'run_scan', 'ignored' ) );
		$this->assertSame( 'wpss_fix', ActionHandler::nonce_action( 'fix' ) );
	}

	public function test_run_scan_reports_score_and_stores_the_scan(): void {
		Actions\expectDone( 'wpss_scan_completed' )->once();
		$notice = $this->handler->perform( 'run_scan', array( 'type' => 'full' ) );

		$this->assertSame( 'success', $notice['type'] );
		$this->assertStringContainsString( 'grade', $notice['message'] );
		$this->assertStringContainsString( '2 problems', $notice['message'] );
		$this->assertCount( 1, $this->store->scans );
	}

	public function test_run_scan_unknown_type_falls_back_to_full(): void {
		Actions\expectDone( 'wpss_scan_completed' )->once();
		$this->handler->perform( 'run_scan', array( 'type' => 'evil' ) );
		$this->assertSame( 'full', $this->store->scans[1]['type'] );
	}

	public function test_run_scan_warns_when_a_scan_is_already_running(): void {
		$this->transients[ 't:' . ScanEngine::LOCK ] = 1;
		$notice                                      = $this->handler->perform( 'run_scan', array() );
		$this->assertSame( 'warning', $notice['type'] );
		$this->assertCount( 0, $this->store->scans );
	}

	public function test_fix_and_revert_change_the_setting(): void {
		Actions\expectDone( 'wpss_fix_applied' )->once();
		Actions\expectDone( 'wpss_fix_reverted' )->once();

		$notice = $this->handler->perform( 'fix', array( 'check_id' => 'xmlrpc' ) );
		$this->assertSame( 'success', $notice['type'] );
		$this->assertTrue( $this->options->get( 'hardening.disable_xmlrpc' ) );

		$notice = $this->handler->perform( 'revert', array( 'check_id' => 'xmlrpc' ) );
		$this->assertSame( 'success', $notice['type'] );
		$this->assertFalse( $this->options->get( 'hardening.disable_xmlrpc' ) );
	}

	public function test_fix_of_unknown_or_unfixable_check_is_an_error_notice(): void {
		Actions\expectDone( 'wpss_fix_applied' )->never();
		$this->assertSame( 'error', $this->handler->perform( 'fix', array( 'check_id' => 'nope' ) )['type'] );
		$this->assertSame( 'error', $this->handler->perform( 'fix', array( 'check_id' => 'page_cache' ) )['type'] );
		$this->assertSame( 'error', $this->handler->perform( 'fix', array() )['type'], 'missing id' );
	}

	public function test_fix_all_with_nothing_to_fix_is_informational(): void {
		$this->options->set( 'hardening.disable_xmlrpc', true );
		$this->assertSame( 'info', $this->handler->perform( 'fix_all', array() )['type'] );
	}

	public function test_fix_all_applies_every_fixable_problem(): void {
		Actions\expectDone( 'wpss_fix_applied' )->once();
		$notice = $this->handler->perform( 'fix_all', array() );
		$this->assertSame( 'success', $notice['type'] );
		$this->assertStringContainsString( 'Applied 1 of 1', $notice['message'] );
		$this->assertTrue( $this->options->get( 'hardening.disable_xmlrpc' ) );
	}

	public function test_flush_cache_reports_count(): void {
		$this->cache->shouldReceive( 'flush' )->once()->andReturn( 3 );
		$notice = $this->handler->perform( 'flush_cache', array() );
		$this->assertSame( 'success', $notice['type'] );
		$this->assertStringContainsString( '3 pages', $notice['message'] );
	}

	public function test_clean_db_requires_known_items_only(): void {
		$this->db->shouldReceive( 'clean' )->never();
		$this->assertSame( 'warning', $this->handler->perform( 'clean_db', array( 'items' => array() ) )['type'] );
		$this->assertSame( 'warning', $this->handler->perform( 'clean_db', array( 'items' => array( 'wp_users', 'DROP' ) ) )['type'] );
	}

	public function test_clean_db_passes_only_whitelisted_items(): void {
		$this->db->shouldReceive( 'clean' )->once()->with( array( 'revisions', 'spam_comments' ) )->andReturn(
			array(
				'revisions'     => 4,
				'spam_comments' => 1,
			)
		);
		$notice = $this->handler->perform( 'clean_db', array( 'items' => array( 'spam_comments', 'bogus', 'revisions' ) ) );
		$this->assertSame( 'success', $notice['type'] );
		$this->assertStringContainsString( '5 rows', $notice['message'] );
	}

	public function test_unknown_action_is_an_error(): void {
		$this->assertSame( 'error', $this->handler->perform( 'format_disk', array() )['type'] );
	}

	public function test_dispatch_rejects_unknown_actions_and_missing_capability(): void {
		Functions\when( 'esc_html__' )->returnArg();
		Functions\when( 'rest_url' )->returnArg();
		Functions\expect( 'wp_die' )->once()->andReturnUsing(
			static function ( $message, $title, $args ) {
				throw new \RuntimeException( 'die:' . $args['response'] );
			}
		);
		try {
			$this->handler->dispatch( 'drop_tables' );
			$this->fail( 'expected wp_die' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'die:400', $e->getMessage() );
		}

		Functions\when( 'current_user_can' )->justReturn( false );
		Functions\when( 'apply_filters' )->returnArg( 2 );
		Functions\expect( 'wp_die' )->once()->andReturnUsing(
			static function ( $message, $title, $args ) {
				throw new \RuntimeException( 'die:' . $args['response'] );
			}
		);
		$this->expectExceptionMessage( 'die:403' );
		$this->handler->dispatch( 'run_scan' );
	}
}
