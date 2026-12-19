<?php
/**
 * Plugin composition root.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed;

use WPShieldSpeed\Admin\ActionHandler;
use WPShieldSpeed\Admin\AdminModule;
use WPShieldSpeed\Admin\Notices;
use WPShieldSpeed\Admin\Pages\FindingsPage;
use WPShieldSpeed\Admin\Pages\HistoryPage;
use WPShieldSpeed\Admin\Pages\OverviewPage;
use WPShieldSpeed\Admin\Pages\ToolsPage;
use WPShieldSpeed\Admin\SettingsPage;
use WPShieldSpeed\Checks\CheckRegistry;
use WPShieldSpeed\Checks\FixService;
use WPShieldSpeed\Checks\Performance;
use WPShieldSpeed\Checks\Security;
use WPShieldSpeed\Cli\ShieldCommand;
use WPShieldSpeed\Demo\DemoSeeder;
use WPShieldSpeed\Core\Container;
use WPShieldSpeed\Core\Environment;
use WPShieldSpeed\Core\ModuleInterface;
use WPShieldSpeed\Database\Migrator;
use WPShieldSpeed\Database\Schema;
use WPShieldSpeed\Http\HttpProbe;
use WPShieldSpeed\Modules\Assets;
use WPShieldSpeed\Modules\Hardening;
use WPShieldSpeed\Modules\Heartbeat;
use WPShieldSpeed\Modules\LoginProtection;
use WPShieldSpeed\Modules\Notifier;
use WPShieldSpeed\Modules\PageCache;
use WPShieldSpeed\Modules\Scheduler;
use WPShieldSpeed\Modules\SecurityHeaders;
use WPShieldSpeed\Performance\DbCleaner;
use WPShieldSpeed\Performance\PageCacheStore;
use WPShieldSpeed\Rest\RestController;
use WPShieldSpeed\Scan\ScanEngine;
use WPShieldSpeed\Scan\ScanStore;
use WPShieldSpeed\Scan\Scorer;
use WPShieldSpeed\Scan\WpdbScanStore;
use WPShieldSpeed\Security\LoginGuard;
use WPShieldSpeed\Settings\Options;

/**
 * Wires services into the container and boots modules.
 */
final class Plugin {

	/**
	 * Shared instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Whether boot() already ran.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Constructor.
	 *
	 * @param Container $container Service container.
	 */
	public function __construct( private Container $container ) {
		self::register_services( $this->container );
	}

	/**
	 * Shared instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self( new Container() );
		}
		return self::$instance;
	}

	/**
	 * Replace the shared instance (tests).
	 *
	 * @param Plugin|null $plugin Instance or null to reset.
	 */
	public static function set_instance( ?Plugin $plugin ): void {
		self::$instance = $plugin;
	}

	/**
	 * The container.
	 */
	public function container(): Container {
		return $this->container;
	}

	/**
	 * Module service ids, in boot order.
	 *
	 * @return list<string>
	 */
	public static function modules(): array {
		return array(
			Hardening::class,
			LoginProtection::class,
			SecurityHeaders::class,
			PageCache::class,
			Assets::class,
			Heartbeat::class,
			Scheduler::class,
			Notifier::class,
			RestController::class,
			AdminModule::class,
			ActionHandler::class,
		);
	}

	/**
	 * Modules that only serve wp-admin (menus, screens, admin-post handlers).
	 * They are not even built on front-end, REST or cron requests.
	 *
	 * @return list<string>
	 */
	public static function admin_modules(): array {
		return array( AdminModule::class, ActionHandler::class );
	}

	/**
	 * Load translations, run pending migrations and register modules. Idempotent.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		load_plugin_textdomain( 'wp-shield-speed', false, dirname( plugin_basename( WPSS_FILE ) ) . '/languages' );

		$migrator = $this->container->get( Migrator::class );
		if ( $migrator->needs_migration() ) {
			$migrator->migrate();
		}

		$in_admin = is_admin();
		foreach ( self::modules() as $id ) {
			if ( ! $in_admin && in_array( $id, self::admin_modules(), true ) ) {
				continue;
			}
			$module = $this->container->get( $id );
			if ( $module instanceof ModuleInterface ) {
				$module->register();
			}
		}

		if ( $this->container->get( Environment::class )->constant( 'WP_CLI', false ) && class_exists( '\WP_CLI' ) ) {
			ShieldCommand::register( $this->container->get( ShieldCommand::class ) );
		}

		/**
		 * Fires after WP Shield & Speed has booted.
		 *
		 * @param Container $container The service container.
		 */
		do_action( 'wpss_booted', $this->container );
	}

	/**
	 * Register core services.
	 *
	 * @param Container $c Container.
	 */
	public static function register_services( Container $c ): void {
		$c->set( Environment::class, static fn() => new Environment() );
		$c->set( Options::class, static fn() => new Options() );

		$c->set(
			Schema::class,
			static function () {
				global $wpdb;
				return new Schema( $wpdb->prefix, $wpdb->get_charset_collate() );
			}
		);
		$c->set( Migrator::class, static fn( Container $c ) => new Migrator( $c->get( Schema::class ) ) );

		$c->set( HttpProbe::class, static fn() => new HttpProbe() );
		$c->set( LoginGuard::class, static fn( Container $c ) => new LoginGuard( $c->get( Options::class ) ) );
		$c->set( DbCleaner::class, static fn() => new DbCleaner() );
		$c->set( PageCacheStore::class, static fn() => new PageCacheStore( self::content_dir() . '/cache/wpss' ) );

		$c->set(
			CheckRegistry::class,
			static function ( Container $c ) {
				global $wpdb;
				$registry = new CheckRegistry();
				$env      = $c->get( Environment::class );
				$options  = $c->get( Options::class );
				$http     = $c->get( HttpProbe::class );
				$db       = $c->get( DbCleaner::class );

				// Security.
				$registry->add( new Security\CoreVersionCheck() );
				$registry->add( new Security\ExtensionUpdatesCheck( Security\ExtensionUpdatesCheck::PLUGINS ) );
				$registry->add( new Security\ExtensionUpdatesCheck( Security\ExtensionUpdatesCheck::THEMES ) );
				$registry->add( new Security\CoreIntegrityCheck( $http, ABSPATH ) );
				$registry->add( new Security\FileEditCheck( $env, $options ) );
				$registry->add( new Security\XmlRpcCheck( $options ) );
				$registry->add( new Security\UserEnumerationCheck( $options ) );
				$registry->add( new Security\LoginLimitCheck( $options ) );
				$registry->add( new Security\SecurityHeadersCheck( $options, $http ) );
				$registry->add( new Security\DebugExposureCheck( $env ) );
				$registry->add( new Security\AdminUsernameCheck() );
				$registry->add( new Security\TablePrefixCheck( (string) $wpdb->base_prefix ) );
				$registry->add( new Security\DirectoryListingCheck( $http ) );
				$registry->add( new Security\FilePermissionsCheck( ABSPATH, self::content_dir() ) );

				// Performance.
				$registry->add( new Performance\PageCacheCheck( $options, $env, self::content_dir() ) );
				$registry->add( new Performance\ObjectCacheCheck() );
				$registry->add( new Performance\AssetOptimisationCheck( $options ) );
				$registry->add( new Performance\LazyLoadCheck( $options ) );
				$registry->add( new Performance\HeartbeatCheck( $options ) );
				$registry->add( new Performance\AutoloadSizeCheck( $db ) );
				$registry->add( new Performance\DatabaseBloatCheck( $db ) );
				$registry->add( new Performance\ResponseProbeCheck( $http ) );

				/**
				 * Lets extensions register extra checks.
				 *
				 * @param CheckRegistry $registry The registry.
				 */
				do_action( 'wpss_register_checks', $registry );

				return $registry;
			}
		);

		$c->set( FixService::class, static fn( Container $c ) => new FixService( $c->get( CheckRegistry::class ) ) );
		$c->set( ScanStore::class, static fn( Container $c ) => new WpdbScanStore( $c->get( Schema::class ) ) );
		$c->set( Scorer::class, static fn() => new Scorer() );
		$c->set(
			ScanEngine::class,
			static fn( Container $c ) => new ScanEngine(
				$c->get( CheckRegistry::class ),
				$c->get( ScanStore::class ),
				$c->get( Scorer::class ),
				$c->get( Options::class )
			)
		);

		// Modules.
		$c->set( Hardening::class, static fn( Container $c ) => new Hardening( $c->get( Options::class ), $c->get( Environment::class ) ) );
		$c->set( LoginProtection::class, static fn( Container $c ) => new LoginProtection( $c->get( Options::class ), $c->get( LoginGuard::class ) ) );
		$c->set( SecurityHeaders::class, static fn( Container $c ) => new SecurityHeaders( $c->get( Options::class ) ) );
		$c->set(
			PageCache::class,
			static fn( Container $c ) => new PageCache( $c->get( Options::class ), $c->get( PageCacheStore::class ), $c->get( Environment::class ) )
		);
		$c->set( Assets::class, static fn( Container $c ) => new Assets( $c->get( Options::class ) ) );
		$c->set( Heartbeat::class, static fn( Container $c ) => new Heartbeat( $c->get( Options::class ) ) );
		$c->set(
			Scheduler::class,
			static fn( Container $c ) => new Scheduler( $c->get( Options::class ), $c->get( ScanEngine::class ), $c->get( Environment::class ) )
		);
		$c->set( Notifier::class, static fn( Container $c ) => new Notifier( $c->get( Options::class ) ) );
		$c->set(
			RestController::class,
			static fn( Container $c ) => new RestController(
				$c->get( CheckRegistry::class ),
				$c->get( FixService::class ),
				$c->get( ScanEngine::class ),
				$c->get( ScanStore::class ),
				$c->get( Options::class ),
				$c->get( PageCacheStore::class ),
				$c->get( DbCleaner::class )
			)
		);

		// Admin UI.
		$c->set( Notices::class, static fn() => new Notices() );
		$c->set( OverviewPage::class, static fn( Container $c ) => new OverviewPage( $c->get( ScanStore::class ), $c->get( Options::class ) ) );
		$c->set( FindingsPage::class, static fn( Container $c ) => new FindingsPage( $c->get( ScanStore::class ) ) );
		$c->set( HistoryPage::class, static fn( Container $c ) => new HistoryPage( $c->get( ScanStore::class ), $c->get( CheckRegistry::class ) ) );
		$c->set(
			ToolsPage::class,
			static fn( Container $c ) => new ToolsPage( $c->get( PageCacheStore::class ), $c->get( DbCleaner::class ), $c->get( Options::class ) )
		);
		$c->set( SettingsPage::class, static fn( Container $c ) => new SettingsPage( $c->get( Options::class ) ) );
		$c->set(
			AdminModule::class,
			static fn( Container $c ) => new AdminModule(
				$c->get( OverviewPage::class ),
				$c->get( FindingsPage::class ),
				$c->get( HistoryPage::class ),
				$c->get( ToolsPage::class ),
				$c->get( SettingsPage::class ),
				$c->get( Notices::class )
			)
		);
		$c->set(
			ActionHandler::class,
			static fn( Container $c ) => new ActionHandler(
				$c->get( ScanEngine::class ),
				$c->get( FixService::class ),
				$c->get( PageCacheStore::class ),
				$c->get( DbCleaner::class ),
				$c->get( Notices::class )
			)
		);

		$c->set(
			ShieldCommand::class,
			static fn( Container $c ) => new ShieldCommand(
				$c->get( ScanEngine::class ),
				$c->get( ScanStore::class ),
				$c->get( CheckRegistry::class ),
				$c->get( FixService::class ),
				$c->get( PageCacheStore::class ),
				$c->get( DbCleaner::class ),
				$c->get( DemoSeeder::class )
			)
		);
		$c->set(
			DemoSeeder::class,
			static fn( Container $c ) => new DemoSeeder(
				$c->get( CheckRegistry::class ),
				$c->get( ScanStore::class ),
				$c->get( Scorer::class )
			)
		);
	}

	/**
	 * The wp-content directory.
	 */
	private static function content_dir(): string {
		return defined( 'WP_CONTENT_DIR' ) ? (string) WP_CONTENT_DIR : rtrim( ABSPATH, '/' ) . '/wp-content';
	}
}
