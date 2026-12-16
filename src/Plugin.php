<?php
/**
 * Plugin composition root.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed;

use WPShieldSpeed\Checks\CheckRegistry;
use WPShieldSpeed\Checks\Security;
use WPShieldSpeed\Core\Container;
use WPShieldSpeed\Core\Environment;
use WPShieldSpeed\Core\ModuleInterface;
use WPShieldSpeed\Database\Migrator;
use WPShieldSpeed\Database\Schema;
use WPShieldSpeed\Modules\Hardening;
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
		return array( Hardening::class );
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

		foreach ( self::modules() as $id ) {
			$module = $this->container->get( $id );
			if ( $module instanceof ModuleInterface ) {
				$module->register();
			}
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

		$c->set(
			CheckRegistry::class,
			static function ( Container $c ) {
				global $wpdb;
				$registry = new CheckRegistry();
				$env      = $c->get( Environment::class );
				$options  = $c->get( Options::class );

				$registry->add( new Security\CoreVersionCheck() );
				$registry->add( new Security\FileEditCheck( $env, $options ) );
				$registry->add( new Security\XmlRpcCheck( $options ) );
				$registry->add( new Security\DebugExposureCheck( $env ) );
				$registry->add( new Security\AdminUsernameCheck() );
				$registry->add( new Security\TablePrefixCheck( (string) $wpdb->base_prefix ) );

				/**
				 * Lets extensions register extra checks.
				 *
				 * @param CheckRegistry $registry The registry.
				 */
				do_action( 'wpss_register_checks', $registry );

				return $registry;
			}
		);

		$c->set(
			Hardening::class,
			static fn( Container $c ) => new Hardening( $c->get( Options::class ), $c->get( Environment::class ) )
		);
	}
}
