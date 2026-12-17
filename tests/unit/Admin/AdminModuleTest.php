<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Admin;

use Brain\Monkey\Functions;
use Mockery;
use WPShieldSpeed\Admin\AdminModule;
use WPShieldSpeed\Admin\Notices;
use WPShieldSpeed\Admin\Pages\FindingsPage;
use WPShieldSpeed\Admin\Pages\HistoryPage;
use WPShieldSpeed\Admin\Pages\OverviewPage;
use WPShieldSpeed\Admin\Pages\ToolsPage;
use WPShieldSpeed\Admin\SettingsPage;
use WPShieldSpeed\Admin\Ui;
use WPShieldSpeed\Checks\CheckRegistry;
use WPShieldSpeed\Performance\DbCleaner;
use WPShieldSpeed\Performance\PageCacheStore;
use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\Doubles\InMemoryScanStore;
use WPShieldSpeed\Tests\Unit\TestCase;

final class AdminModuleTest extends TestCase {

	private Notices $notices;
	private AdminModule $module;

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'apply_filters' )->alias( fn( $hook, $value ) => $value );
		Functions\when( 'sanitize_key' )->alias( fn( $k ) => strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ) );
		Functions\when( 'plugin_basename' )->justReturn( 'wp-shield-speed/wp-shield-speed.php' );
		Functions\when( 'admin_url' )->alias( fn( $path ) => 'https://example.test/wp-admin/' . $path );
		Functions\when( 'add_query_arg' )->alias( fn( $args, $url ) => $url . '?' . http_build_query( $args ) );

		$store         = new InMemoryScanStore();
		$options       = new Options();
		$this->notices = new Notices();
		$this->module  = new AdminModule(
			new OverviewPage( $store, $options ),
			new FindingsPage( $store ),
			new HistoryPage( $store, new CheckRegistry() ),
			new ToolsPage( Mockery::mock( PageCacheStore::class ), Mockery::mock( DbCleaner::class ), $options ),
			new SettingsPage( $options ),
			$this->notices
		);
	}

	public function test_register_does_nothing_outside_the_admin(): void {
		Functions\when( 'is_admin' )->justReturn( false );
		$this->module->register();
		$this->assertFalse( has_action( 'admin_menu', array( $this->module, 'add_menu' ) ) );
	}

	public function test_register_hooks_in_the_admin(): void {
		Functions\when( 'is_admin' )->justReturn( true );
		$this->module->register();
		$this->assertNotFalse( has_action( 'admin_menu', array( $this->module, 'add_menu' ) ) );
		$this->assertNotFalse( has_action( 'admin_enqueue_scripts', array( $this->module, 'enqueue' ) ) );
		$this->assertNotFalse( has_action( 'admin_notices', array( $this->module, 'show_notice' ) ) );
		$this->assertNotFalse( has_filter( 'plugin_action_links_wp-shield-speed/wp-shield-speed.php', array( $this->module, 'action_links' ) ) );
	}

	public function test_menu_has_a_top_level_page_and_one_submenu_per_screen(): void {
		$pages = array();
		$subs  = array();
		Functions\when( 'add_menu_page' )->alias(
			function ( $title, $menu, $cap, $slug ) use ( &$pages ) {
				$pages[] = array( $cap, $slug );
				return 'toplevel_page_' . $slug;
			}
		);
		Functions\when( 'add_submenu_page' )->alias(
			function ( $parent, $title, $menu, $cap, $slug ) use ( &$subs ) {
				$subs[] = array( $parent, $cap, $slug );
				return 'shield-speed_page_' . $slug;
			}
		);

		$this->module->add_menu();

		$this->assertSame( array( array( 'manage_options', 'wp-shield-speed' ) ), $pages );
		$this->assertSame( array_keys( Ui::screens() ), array_column( $subs, 2 ) );
		foreach ( $subs as $sub ) {
			$this->assertSame( 'wp-shield-speed', $sub[0] );
			$this->assertSame( 'manage_options', $sub[1] );
		}
		$this->assertTrue( $this->module->is_our_screen( 'toplevel_page_wp-shield-speed' ) );
		$this->assertTrue( $this->module->is_our_screen( 'shield-speed_page_wpss-settings' ) );
		$this->assertFalse( $this->module->is_our_screen( 'edit.php' ) );
	}

	public function test_assets_are_not_loaded_on_other_screens(): void {
		Functions\when( 'add_menu_page' )->justReturn( 'toplevel_page_wp-shield-speed' );
		Functions\when( 'add_submenu_page' )->justReturn( 'toplevel_page_wp-shield-speed' );
		$this->module->add_menu();

		Functions\expect( 'wp_enqueue_style' )->never();
		Functions\expect( 'wp_enqueue_script' )->never();
		$this->module->enqueue( 'edit.php' );
		$this->module->enqueue( null );
		$this->assertTrue( true );
	}

	public function test_assets_load_on_our_screens(): void {
		Functions\when( 'add_menu_page' )->justReturn( 'toplevel_page_wp-shield-speed' );
		Functions\when( 'add_submenu_page' )->justReturn( 'toplevel_page_wp-shield-speed' );
		$this->module->add_menu();

		Functions\when( 'plugin_dir_url' )->justReturn( 'https://example.test/wp-content/plugins/wp-shield-speed/' );
		Functions\when( 'rest_url' )->alias( fn( $p ) => 'https://example.test/wp-json/' . $p );
		Functions\when( 'esc_url_raw' )->returnArg();
		Functions\when( 'wp_create_nonce' )->justReturn( 'abc123' );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'wp_enqueue_style' )->justReturn( true );
		$script = array();
		Functions\when( 'wp_enqueue_script' )->alias(
			function ( $handle, $src, $deps, $ver, $args ) use ( &$script ) {
				$script = compact( 'handle', 'src', 'args' );
				return true;
			}
		);
		Functions\expect( 'wp_add_inline_script' )->once()->with( 'wpss-admin', Mockery::pattern( '/^window\.wpssAdmin = \{.*"nonce":"abc123".*\};$/' ), 'before' );

		if ( ! defined( 'WPSS_VERSION' ) ) {
			define( 'WPSS_VERSION', '0.3.0-test' );
		}
		$this->module->enqueue( 'toplevel_page_wp-shield-speed' );

		$this->assertSame( 'https://example.test/wp-content/plugins/wp-shield-speed/assets/js/admin.js', $script['src'] );
		$this->assertSame( array( 'in_footer' => true ), $script['args'] );
	}

	public function test_script_data_has_rest_root_nonce_and_status_labels(): void {
		Functions\when( 'rest_url' )->alias( fn( $p ) => 'https://example.test/wp-json/' . $p );
		Functions\when( 'esc_url_raw' )->returnArg();
		Functions\when( 'wp_create_nonce' )->alias( fn( $action ) => 'nonce-for-' . $action );

		$data = AdminModule::script_data();
		$this->assertSame( 'https://example.test/wp-json/wp-shield-speed/v1/', $data['root'] );
		$this->assertSame( 'nonce-for-wp_rest', $data['nonce'] );
		$this->assertSame( array( 'pass', 'warn', 'fail', 'skipped', 'error' ), array_keys( $data['i18n']['status'] ) );
	}

	public function test_notice_shown_once_on_our_screens_only(): void {
		$this->notices->flash( 3, 'success', 'Done' );
		Functions\when( 'get_current_user_id' )->justReturn( 3 );

		$_GET['page'] = 'edit';
		Functions\when( 'wp_unslash' )->returnArg();
		ob_start();
		$this->module->show_notice();
		$this->assertSame( '', (string) ob_get_clean(), 'not our screen: notice stays queued' );

		$_GET['page'] = 'wpss-tools';
		ob_start();
		$this->module->show_notice();
		$html = (string) ob_get_clean();
		unset( $_GET['page'] );
		$this->assertStringContainsString( 'notice-success', $html );
		$this->assertStringContainsString( 'Done', $html );

		$_GET['page'] = 'wpss-tools';
		ob_start();
		$this->module->show_notice();
		$this->assertSame( '', (string) ob_get_clean(), 'shown once' );
		unset( $_GET['page'] );
	}

	public function test_action_links_are_prepended_and_escaped(): void {
		$links = $this->module->action_links( array( '<a href="#">Deactivate</a>' ) );
		$this->assertCount( 3, $links );
		$this->assertStringContainsString( 'page=wpss-settings', $links[0] );
		$this->assertStringContainsString( 'page=wp-shield-speed"', $links[1] );
		$this->assertStringContainsString( 'Deactivate', $links[2] );
		$this->assertCount( 2, $this->module->action_links( null ) );
	}
}
