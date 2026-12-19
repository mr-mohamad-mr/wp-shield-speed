<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Integration;

use WPShieldSpeed\Admin\ActionHandler;
use WPShieldSpeed\Admin\AdminModule;
use WPShieldSpeed\Admin\Notices;
use WPShieldSpeed\Admin\Pages\FindingsPage;
use WPShieldSpeed\Admin\Pages\HistoryPage;
use WPShieldSpeed\Admin\Pages\OverviewPage;
use WPShieldSpeed\Admin\Pages\ToolsPage;
use WPShieldSpeed\Admin\SettingsPage;
use WPShieldSpeed\Admin\Ui;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Core\Container;
use WPShieldSpeed\Core\Lifecycle;
use WPShieldSpeed\Plugin;
use WPShieldSpeed\Scan\Diff;
use WPShieldSpeed\Scan\Finding;
use WPShieldSpeed\Scan\ScanEngine;
use WPShieldSpeed\Scan\ScanReport;
use WPShieldSpeed\Scan\ScanStore;
use WPShieldSpeed\Settings\Options;

/**
 * The admin screens rendered by real WordPress with real data.
 */
final class AdminUiTest extends \WP_UnitTestCase {

	private static int $admin;
	private static int $subscriber;

	public static function wpSetUpBeforeClass( \WP_UnitTest_Factory $factory ): void {
		self::$admin      = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$subscriber = $factory->user->create( array( 'role' => 'subscriber' ) );
	}

	public function set_up(): void {
		parent::set_up();
		Lifecycle::activate();
		wp_set_current_user( self::$admin );
		set_current_screen( 'dashboard' );
	}

	public function tear_down(): void {
		$_GET  = array();
		$_POST = array();
		unset( $_REQUEST['_wpnonce'] );
		parent::tear_down();
	}

	private function container(): Container {
		return Plugin::instance()->container();
	}

	private function store(): ScanStore {
		return $this->container()->get( ScanStore::class );
	}

	/**
	 * Run a callable and return what it printed.
	 */
	private function capture( callable $fn ): string {
		ob_start();
		$fn();
		return (string) ob_get_clean();
	}

	/**
	 * Store a scan with hand-made findings.
	 *
	 * @param Finding[] $findings Findings.
	 */
	private function seed( array $findings, string $type = 'full', string $when = '2026-12-17 06:00:00' ): int {
		$scorer = $this->container()->get( \WPShieldSpeed\Scan\Scorer::class );
		$scores = $scorer->category_scores( $findings );
		$score  = $scorer->overall( $scores );
		$id     = $this->store()->create( $type, 'manual', $when );
		$prev   = $this->store()->latest_completed( $type, $id );
		$prevf  = null === $prev ? array() : $this->store()->findings( (int) $prev['id'] );
		$delta  = null !== $prev && null !== $prev['score'] && null !== $score ? $score - (int) $prev['score'] : null;
		$this->store()->complete(
			new ScanReport(
				$id,
				$type,
				'manual',
				$score,
				null === $score ? null : $scorer::grade( $score ),
				$scores,
				$findings,
				Diff::between( $findings, $prevf, null === $prev ? null : (int) $prev['id'], $delta ),
				$when,
				$when
			)
		);
		return $id;
	}

	private function xmlrpc_finding( Status $status = Status::FAIL, string $message = 'XML-RPC is open.' ): Finding {
		return new Finding( 'xmlrpc', 'security', Severity::MEDIUM, $status, 'XML-RPC', $message, true );
	}

	/**
	 * Register the Settings API pieces (core's admin_init does much more and calls wordpress.org).
	 */
	private function boot_settings(): void {
		$page = $this->container()->get( SettingsPage::class );
		$page->register();
		$page->register_settings();
	}

	// ---------------------------------------------------------------- menu & assets

	public function test_menu_is_registered_for_administrators_only(): void {
		global $menu, $submenu;
		$menu    = array();
		$submenu = array();
		$module  = $this->container()->get( AdminModule::class );

		$module->add_menu();
		$this->assertSame(
			array_keys( Ui::screens() ),
			array_column( $submenu['wp-shield-speed'], 2 )
		);
		$this->assertTrue( in_array( 'wp-shield-speed', array_column( $menu, 2 ), true ) );

		$menu    = array();
		$submenu = array();
		wp_set_current_user( self::$subscriber );
		$module->add_menu();
		$this->assertArrayNotHasKey( 'wp-shield-speed', $submenu, 'no capability, no menu' );
	}

	public function test_assets_are_enqueued_on_our_screens_only(): void {
		$module = $this->container()->get( AdminModule::class );
		$module->add_menu();
		global $admin_page_hooks;
		$suffix = get_plugin_page_hookname( 'wpss-findings', 'wp-shield-speed' );

		$module->enqueue( 'index.php' );
		$this->assertFalse( wp_script_is( 'wpss-admin', 'enqueued' ) );

		$module->enqueue( $suffix );
		$this->assertTrue( wp_script_is( 'wpss-admin', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'wpss-admin', 'enqueued' ) );
		$inline = implode( "\n", (array) wp_scripts()->get_data( 'wpss-admin', 'before' ) );
		$this->assertStringContainsString( 'window.wpssAdmin = {', $inline );
		$this->assertStringContainsString( rest_url( 'wp-shield-speed/v1/' ) === '' ? 'x' : 'wp-shield-speed', $inline );
		$this->assertNotEmpty( $admin_page_hooks );
	}

	public function test_shipped_asset_files_exist_and_are_dependency_free(): void {
		$js  = file_get_contents( WPSS_DIR . 'assets/js/admin.js' );
		$css = file_get_contents( WPSS_DIR . 'assets/css/admin.css' );
		$this->assertNotFalse( $js );
		$this->assertNotFalse( $css );
		$this->assertStringNotContainsString( 'innerHTML', $js, 'text is written with textContent only' );
		$this->assertStringNotContainsString( 'eval(', $js );
		$this->assertStringNotContainsString( 'jQuery', $js );
		$this->assertStringNotContainsString( '@import', $css );
		$this->assertStringNotContainsString( 'http', $css, 'no remote fonts or images' );
	}

	// ---------------------------------------------------------------- overview

	public function test_overview_without_scans_offers_the_first_scan(): void {
		$html = $this->capture( fn() => $this->container()->get( OverviewPage::class )->render() );
		$this->assertStringContainsString( 'No scan yet', $html );
		$this->assertStringContainsString( 'value="wpss_run_scan"', $html );
		$this->assertStringContainsString( 'name="_wpnonce"', $html );
		$this->assertStringContainsString( 'data-wpss-rest="scans"', $html );
		$this->assertStringContainsString( 'nav-tab-active', $html );
	}

	public function test_overview_after_a_real_scan_shows_score_cards(): void {
		$report = $this->container()->get( ScanEngine::class )->run( 'full', 'manual' );
		$html   = $this->capture( fn() => $this->container()->get( OverviewPage::class )->render() );

		$this->assertSame( 3, substr_count( $html, 'class="wpss-card wpss-score ' ) );
		$this->assertStringContainsString( 'Overall: score ' . $report->score . ', grade ' . $report->grade, $html );
		$this->assertStringContainsString( 'Security: score', $html );
		$this->assertStringContainsString( 'Performance: score', $html );
		$this->assertStringContainsString( 'Needs attention', $html );
		$this->assertStringContainsString( 'Manual', $html );
	}

	public function test_overview_links_problems_to_the_findings_screen(): void {
		$this->seed( array( $this->xmlrpc_finding() ) );
		$html = $this->capture( fn() => $this->container()->get( OverviewPage::class )->render() );
		$this->assertStringContainsString( 'page=wpss-findings&#038;check=xmlrpc', $html );
	}

	// ---------------------------------------------------------------- findings

	public function test_findings_show_fix_and_undo_forms_for_fixable_checks_only(): void {
		$this->seed(
			array(
				$this->xmlrpc_finding(),
				new Finding( 'core_version', 'security', Severity::HIGH, Status::FAIL, 'Core version', 'Outdated.', false ),
				new Finding( 'lazy_load', 'performance', Severity::LOW, Status::PASS, 'Lazy load', 'On.', true ),
			)
		);
		$html = $this->capture( fn() => $this->container()->get( FindingsPage::class )->render() );

		$this->assertSame( 2, substr_count( $html, 'data-wpss-rest="checks/xmlrpc/' ), 'fix and undo' );
		$this->assertStringContainsString( 'data-wpss-rest="checks/xmlrpc/fix" data-wpss-kind="fix">', $html, 'fix form is visible for a failing check' );
		$this->assertMatchesRegularExpression( '/data-wpss-rest="checks\/xmlrpc\/revert" data-wpss-kind="revert" hidden>/', $html );
		$this->assertMatchesRegularExpression( '/data-wpss-rest="checks\/lazy_load\/fix" data-wpss-kind="fix" hidden>/', $html, 'a passing check starts with Undo only' );
		$this->assertStringNotContainsString( 'checks/core_version/', $html, 'advisory checks have no buttons' );
		$this->assertStringContainsString( 'value="wpss_fix"', $html );
		$this->assertStringContainsString( 'name="check_id" value="xmlrpc"', $html );
		$this->assertSame( 0, substr_count( $html, 'wpss-finding--highlight' ) );
	}

	public function test_fix_buttons_name_the_check_they_act_on_for_screen_readers(): void {
		$this->seed( array( $this->xmlrpc_finding() ) );
		$html = $this->capture( fn() => $this->container()->get( FindingsPage::class )->render() );

		$this->assertMatchesRegularExpression( '/<h3 class="wpss-finding__title" id="check-xmlrpc-title">/', $html );
		$this->assertSame( 2, substr_count( $html, 'aria-describedby="check-xmlrpc-title"' ), 'both Fix it and Undo fix point at the title' );
	}

	public function test_findings_nonces_are_bound_to_the_check_and_action(): void {
		$this->seed( array( $this->xmlrpc_finding() ) );
		$html = $this->capture( fn() => $this->container()->get( FindingsPage::class )->render() );

		preg_match_all( '/name="_wpnonce" value="([a-f0-9]+)"/', $html, $m );
		$this->assertNotEmpty( $m[1] );
		$this->assertContains( wp_create_nonce( 'wpss_fix_xmlrpc' ), $m[1] );
		$this->assertContains( wp_create_nonce( 'wpss_revert_xmlrpc' ), $m[1] );
		$this->assertContains( wp_create_nonce( 'wpss_fix_all' ), $m[1] );
	}

	public function test_findings_escape_hostile_scan_content(): void {
		$this->seed( array( $this->xmlrpc_finding( Status::FAIL, '<script>alert("x")</script><img src=x onerror=1>' ) ) );
		$html = $this->capture( fn() => $this->container()->get( FindingsPage::class )->render() );

		$this->assertStringNotContainsString( '<script>alert', $html );
		$this->assertStringNotContainsString( '<img src=x', $html );
		$this->assertStringContainsString( '&lt;script&gt;alert', $html );
	}

	public function test_findings_filters_apply_and_highlight(): void {
		$this->seed(
			array(
				$this->xmlrpc_finding(),
				new Finding( 'lazy_load', 'performance', Severity::LOW, Status::PASS, 'Lazy load', 'On.', true ),
			)
		);
		$_GET = array(
			'status' => 'pass',
			'check'  => 'lazy_load',
		);
		$html = $this->capture( fn() => $this->container()->get( FindingsPage::class )->render() );

		$this->assertStringContainsString( 'id="check-lazy_load"', $html );
		$this->assertStringNotContainsString( 'id="check-xmlrpc"', $html );
		$this->assertStringContainsString( 'wpss-finding--highlight', $html );
		$this->assertStringContainsString( '<option value="pass" selected=\'selected\'>', $html );
	}

	public function test_findings_without_scan_point_to_the_overview(): void {
		$html = $this->capture( fn() => $this->container()->get( FindingsPage::class )->render() );
		$this->assertStringContainsString( 'Findings appear here after your first scan.', $html );
	}

	// ---------------------------------------------------------------- history

	public function test_history_lists_scans_newest_first_with_change(): void {
		$first  = $this->seed( array( $this->xmlrpc_finding() ), 'full', '2026-12-16 06:00:00' );
		$second = $this->seed( array( $this->xmlrpc_finding( Status::PASS ) ), 'full', '2026-12-17 06:00:00' );

		$html = $this->capture( fn() => $this->container()->get( HistoryPage::class )->render() );
		$this->assertSame( 2, substr_count( $html, '>View</a>' ) );
		$this->assertLessThan( strpos( $html, 'scan=' . $first ), strpos( $html, 'scan=' . $second ), 'newest first' );
		$this->assertStringContainsString( '+', $html, 'score change is shown' );
		$this->assertStringContainsString( 'Full scan', $html );
	}

	public function test_history_detail_shows_diff_by_check_title(): void {
		$this->seed( array( $this->xmlrpc_finding() ), 'full', '2026-12-16 06:00:00' );
		$second = $this->seed( array( $this->xmlrpc_finding( Status::PASS ) ), 'full', '2026-12-17 06:00:00' );

		$_GET = array( 'scan' => (string) $second );
		$html = $this->capture( fn() => $this->container()->get( HistoryPage::class )->render() );

		$this->assertStringContainsString( 'Changes since the previous scan', $html );
		$this->assertStringContainsString( 'Resolved', $html );
		$this->assertStringContainsString( 'XML-RPC', $html, 'diff lists the check title' );
		$this->assertStringContainsString( 'All scans', $html );
		$this->assertStringNotContainsString( 'wpss_fix', $html, 'history is read-only' );
	}

	public function test_history_detail_of_missing_scan_is_a_friendly_message(): void {
		$_GET = array( 'scan' => '99999' );
		$html = $this->capture( fn() => $this->container()->get( HistoryPage::class )->render() );
		$this->assertStringContainsString( 'Scan not found', $html );
	}

	public function test_history_first_scan_has_nothing_to_compare(): void {
		$id   = $this->seed( array( $this->xmlrpc_finding() ) );
		$_GET = array( 'scan' => (string) $id );
		$html = $this->capture( fn() => $this->container()->get( HistoryPage::class )->render() );
		$this->assertStringContainsString( 'nothing to compare with', $html );
	}

	public function test_history_paginates(): void {
		for ( $i = 0; $i < HistoryPage::PER_PAGE + 3; $i++ ) {
			$this->seed( array( $this->xmlrpc_finding() ), 'security', gmdate( 'Y-m-d H:i:s', 1800000000 + $i * 60 ) );
		}
		$page1 = $this->capture( fn() => $this->container()->get( HistoryPage::class )->render() );
		$this->assertSame( HistoryPage::PER_PAGE, substr_count( $page1, '>View</a>' ) );
		$this->assertStringContainsString( 'paged=2', $page1 );

		$_GET  = array( 'paged' => '2' );
		$page2 = $this->capture( fn() => $this->container()->get( HistoryPage::class )->render() );
		$this->assertSame( 3, substr_count( $page2, '>View</a>' ) );
	}

	// ---------------------------------------------------------------- tools

	public function test_tools_screen_lists_cleanup_items_and_cache_form(): void {
		$html = $this->capture( fn() => $this->container()->get( ToolsPage::class )->render() );

		foreach ( \WPShieldSpeed\Performance\DbCleaner::ITEMS as $item ) {
			$this->assertStringContainsString( 'value="' . $item . '"', $html, $item );
		}
		$this->assertStringContainsString( 'data-wpss-rest="cache/flush"', $html );
		$this->assertStringContainsString( 'data-wpss-rest="database/clean"', $html );
		$this->assertStringContainsString( 'value="wpss_clean_db"', $html );
		$this->assertStringContainsString( 'Autoloaded options', $html );
	}

	public function test_tools_counts_reflect_the_database(): void {
		$post = self::factory()->post->create();
		wp_update_post(
			array(
				'ID'           => $post,
				'post_content' => 'changed to create a revision',
			)
		);
		wp_save_post_revision( $post );
		$html = $this->capture( fn() => $this->container()->get( ToolsPage::class )->render() );
		$this->assertMatchesRegularExpression( '/data-wpss-count="revisions">[1-9]/', $html );
		$this->assertMatchesRegularExpression( '/value="spam_comments" disabled>/', $html, 'nothing to clean: checkbox is disabled' );
	}

	// ---------------------------------------------------------------- settings

	public function test_settings_screen_renders_every_setting(): void {
		$this->boot_settings();
		$html = $this->capture( fn() => $this->container()->get( SettingsPage::class )->render() );

		foreach ( Options::keys() as $key ) {
			$this->assertStringContainsString( 'name="wpss_settings[' . $key . ']"', $html, $key );
		}
		$this->assertStringContainsString( "name='option_page' value='wpss_settings_group'", $html );
		$this->assertStringContainsString( 'name="_wpnonce"', $html );
		$this->assertStringContainsString( 'name="wpss_settings[' . SettingsPage::FORM_MARKER . ']"', $html );
		foreach ( SettingsPage::sections() as $section ) {
			$this->assertStringContainsString( esc_html( $section[0] ), $html );
		}
	}

	public function test_settings_form_saves_through_the_settings_api(): void {
		$this->boot_settings();
		( new Options() )->update( array( 'login.limit_attempts' => true ) );

		// What the browser posts: checkboxes that are off are simply absent.
		update_option(
			Options::OPTION_NAME,
			array(
				SettingsPage::FORM_MARKER      => '1',
				'hardening.disable_xmlrpc'     => '1',
				'login.max_attempts'           => '12',
				'scan.schedule'                => 'weekly',
				'cache.exclude_paths'          => "/cart\n/shop/*",
			)
		);

		$saved = ( new Options() )->all();
		$this->assertTrue( $saved['hardening.disable_xmlrpc'] );
		$this->assertFalse( $saved['login.limit_attempts'], 'unchecked on the form means off' );
		$this->assertFalse( $saved['assets.lazy_load'] );
		$this->assertSame( 12, $saved['login.max_attempts'] );
		$this->assertSame( 'weekly', $saved['scan.schedule'] );
		$this->assertSame( array( '/cart', '/shop/*' ), $saved['cache.exclude_paths'] );
		$this->assertArrayNotHasKey( SettingsPage::FORM_MARKER, (array) get_option( Options::OPTION_NAME ) );
	}

	public function test_programmatic_updates_are_not_mistaken_for_a_form(): void {
		$this->boot_settings();
		$options = new Options();
		$options->update(
			array(
				'login.limit_attempts' => false,
				'assets.lazy_load'     => false,
			)
		);
		$options->update( array( 'cache.enabled' => true ) );

		$fresh = new Options();
		$this->assertFalse( $fresh->get( 'login.limit_attempts' ) );
		$this->assertFalse( $fresh->get( 'assets.lazy_load' ) );
		$this->assertTrue( $fresh->get( 'cache.enabled' ) );
	}

	public function test_settings_page_capability_follows_the_plugin_filter(): void {
		$this->boot_settings();
		$this->assertSame( 'manage_options', apply_filters( 'option_page_capability_' . SettingsPage::GROUP, 'x' ) );
		add_filter( 'wpss_capability', static fn() => 'edit_pages' );
		$this->assertSame( 'edit_pages', apply_filters( 'option_page_capability_' . SettingsPage::GROUP, 'x' ) );
	}

	// ---------------------------------------------------------------- admin-post actions

	/**
	 * Run dispatch() and return the redirect location it ends with.
	 */
	private function dispatch( string $action, array $post, ?string $nonce_action = null ): string {
		$_POST                = $post;
		$_REQUEST['_wpnonce'] = wp_create_nonce( $nonce_action ?? ActionHandler::nonce_action( $action, (string) ( $post['check_id'] ?? '' ) ) );

		$catch = static function ( $location ) {
			throw new \RuntimeException( 'redirect:' . $location );
		};
		add_filter( 'wp_redirect', $catch );
		try {
			$this->container()->get( ActionHandler::class )->dispatch( $action );
		} catch ( \RuntimeException $e ) {
			return substr( $e->getMessage(), strlen( 'redirect:' ) );
		} finally {
			remove_filter( 'wp_redirect', $catch );
		}
		$this->fail( 'no redirect' );
	}

	public function test_fix_action_applies_the_fix_and_flashes_a_notice(): void {
		$location = $this->dispatch(
			'fix',
			array(
				'check_id'    => 'xmlrpc',
				'wpss_return' => Ui::SLUG_FINDINGS,
			)
		);

		$this->assertSame( Ui::url( Ui::SLUG_FINDINGS ), $location );
		$this->assertTrue( ( new Options() )->get( 'hardening.disable_xmlrpc' ) );
		$notice = $this->container()->get( Notices::class )->take( self::$admin );
		$this->assertSame( 'success', $notice[0] );

		$this->dispatch( 'revert', array( 'check_id' => 'xmlrpc' ) );
		$this->assertFalse( ( new Options() )->get( 'hardening.disable_xmlrpc' ) );
	}

	public function test_scan_action_runs_a_scan(): void {
		$this->dispatch(
			'run_scan',
			array(
				'scan_type'   => 'performance',
				'wpss_return' => Ui::SLUG_OVERVIEW,
			)
		);
		$latest = $this->store()->latest_completed();
		$this->assertSame( 'performance', $latest['type'] );
		$this->assertSame( 'manual', $latest['trigger'] );
	}

	public function test_return_target_is_limited_to_our_screens(): void {
		$location = $this->dispatch(
			'flush_cache',
			array( 'wpss_return' => 'https://evil.example/phish' )
		);
		$this->assertSame( Ui::url( Ui::SLUG_OVERVIEW ), $location );
	}

	public function test_clean_action_ignores_tables_it_does_not_know(): void {
		$comment = self::factory()->comment->create( array( 'comment_approved' => 'spam' ) );
		$this->dispatch(
			'clean_db',
			array(
				'items'       => array( 'spam_comments', 'users', 'options' ),
				'wpss_return' => Ui::SLUG_TOOLS,
			)
		);
		$this->assertNull( get_comment( $comment ) );
		$this->assertGreaterThan( 0, count_users()['total_users'] );
	}

	public function test_actions_refuse_users_without_the_capability(): void {
		wp_set_current_user( self::$subscriber );
		$this->expectException( \WPDieException::class );
		$this->dispatch( 'fix', array( 'check_id' => 'xmlrpc' ) );
	}

	public function test_actions_refuse_a_missing_or_foreign_nonce(): void {
		$_POST = array( 'check_id' => 'xmlrpc' );
		unset( $_REQUEST['_wpnonce'] );
		try {
			$this->container()->get( ActionHandler::class )->dispatch( 'fix' );
			$this->fail( 'expected wp_die' );
		} catch ( \WPDieException $e ) {
			$this->assertFalse( ( new Options() )->get( 'hardening.disable_xmlrpc' ) );
		}

		// A nonce minted for another check must not work for this one.
		$this->expectException( \WPDieException::class );
		$this->dispatch( 'fix', array( 'check_id' => 'xmlrpc' ), 'wpss_fix_user_enumeration' );
	}

	public function test_unknown_action_is_rejected(): void {
		$this->expectException( \WPDieException::class );
		$this->container()->get( ActionHandler::class )->dispatch( 'delete_everything' );
	}

	public function test_admin_post_hooks_exist_for_every_action(): void {
		$module = $this->container()->get( ActionHandler::class );
		$module->register();
		foreach ( ActionHandler::ACTIONS as $action ) {
			$this->assertNotFalse( has_action( 'admin_post_wpss_' . $action ), $action );
		}
		$this->assertFalse( has_action( 'admin_post_nopriv_wpss_fix' ), 'never reachable while logged out' );
	}

	// ---------------------------------------------------------------- JS <-> REST contract

	public function test_every_rest_path_the_script_calls_is_a_registered_post_route(): void {
		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );

		$this->seed( array( $this->xmlrpc_finding() ) );
		$html  = $this->capture( fn() => $this->container()->get( OverviewPage::class )->render() );
		$html .= $this->capture( fn() => $this->container()->get( FindingsPage::class )->render() );
		$html .= $this->capture( fn() => $this->container()->get( ToolsPage::class )->render() );

		preg_match_all( '/data-wpss-rest="([^"]+)"/', $html, $m );
		$paths = array_unique( $m[1] );
		$this->assertGreaterThanOrEqual( 5, count( $paths ) );

		$routes = $wp_rest_server->get_routes( 'wp-shield-speed/v1' );
		foreach ( $paths as $path ) {
			$found = false;
			foreach ( $routes as $pattern => $handlers ) {
				if ( 1 !== preg_match( '#^' . $pattern . '$#', '/wp-shield-speed/v1/' . $path ) ) {
					continue;
				}
				foreach ( $handlers as $handler ) {
					$found = $found || isset( $handler['methods']['POST'] );
				}
			}
			$this->assertTrue( $found, "no POST route for {$path}" );
		}
		$wp_rest_server = null;
	}

	public function test_plugin_action_links_point_at_the_screens(): void {
		$links = $this->container()->get( AdminModule::class )->action_links( array( 'x' ) );
		$this->assertStringContainsString( 'page=wpss-settings', $links[0] );
		$this->assertSame( 'x', $links[2] );
	}
}
