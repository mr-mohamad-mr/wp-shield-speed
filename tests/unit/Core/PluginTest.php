<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Core;

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use WPShieldSpeed\Checks\CheckRegistry;
use WPShieldSpeed\Checks\FixableInterface;
use WPShieldSpeed\Core\Container;
use WPShieldSpeed\Core\Environment;
use WPShieldSpeed\Database\Migrator;
use WPShieldSpeed\Database\Schema;
use WPShieldSpeed\Modules\Hardening;
use WPShieldSpeed\Plugin;
use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\Doubles\FakeEnvironment;
use WPShieldSpeed\Tests\Unit\TestCase;

final class PluginTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['wpdb'] = new class() {
			public string $prefix      = 'wp_';
			public string $base_prefix = 'wp_';
			public function get_charset_collate(): string {
				return 'DEFAULT CHARSET=utf8mb4';
			}
		};
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		Plugin::set_instance( null );
		parent::tearDown();
	}

	public function test_core_services_are_registered(): void {
		$c = ( new Plugin( new Container() ) )->container();
		foreach ( array( Environment::class, Options::class, Schema::class, Migrator::class, CheckRegistry::class, Hardening::class ) as $id ) {
			$this->assertTrue( $c->has( $id ), $id );
		}
		$this->assertSame( 'wp_wpss_scans', $c->get( Schema::class )->scans_table() );
	}

	public function test_registry_contains_first_security_checks_and_fires_extension_hook(): void {
		Actions\expectDone( 'wpss_register_checks' )->once()->with( \Mockery::type( CheckRegistry::class ) );

		$registry = ( new Plugin( new Container() ) )->container()->get( CheckRegistry::class );
		$this->assertSame(
			array(
				'core_version',
				'plugin_updates',
				'theme_updates',
				'core_integrity',
				'file_editing',
				'xmlrpc',
				'user_enumeration',
				'login_limit',
				'security_headers',
				'debug_exposure',
				'admin_username',
				'table_prefix',
				'directory_listing',
				'file_permissions',
			),
			array_keys( $registry->all( 'security' ) )
		);
		$this->assertSame(
			array( 'page_cache', 'object_cache', 'asset_optimisation', 'lazy_load', 'heartbeat', 'autoload_size', 'database_bloat', 'response_probe' ),
			array_keys( $registry->all( 'performance' ) )
		);
		$this->assertSame(
			array( 'file_editing', 'xmlrpc', 'user_enumeration', 'login_limit', 'security_headers', 'directory_listing', 'page_cache', 'asset_optimisation', 'lazy_load', 'heartbeat' ),
			array_keys( $registry->fixable() )
		);
		foreach ( $registry->fixable() as $check ) {
			$this->assertInstanceOf( FixableInterface::class, $check );
		}
	}

	public function test_boot_migrates_registers_modules_once(): void {
		Functions\expect( 'load_plugin_textdomain' )->once();
		Functions\when( 'plugin_basename' )->justReturn( 'wp-shield-speed/wp-shield-speed.php' );
		Functions\when( 'is_admin' )->justReturn( false );
		Actions\expectDone( 'wpss_booted' )->once();

		$container = new Container();
		$plugin    = new Plugin( $container );
		$delta     = 0;
		$container->set(
			Migrator::class,
			static function ( Container $c ) use ( &$delta ) {
				return new Migrator(
					$c->get( Schema::class ),
					static function () use ( &$delta ) {
						++$delta;
					}
				);
			}
		);
		$container->set( Environment::class, static fn() => new FakeEnvironment() );

		$plugin->boot();
		$plugin->boot();

		$this->assertSame( 1, $delta );
		$this->assertSame( Migrator::CURRENT, $this->wp_options[ Migrator::VERSION_OPTION ] );
	}

	/**
	 * @dataProvider admin_context_cases
	 */
	public function test_admin_screens_only_load_in_wp_admin( bool $is_admin, int $expected ): void {
		Functions\when( 'load_plugin_textdomain' )->justReturn( true );
		Functions\when( 'plugin_basename' )->justReturn( 'wp-shield-speed/wp-shield-speed.php' );
		Functions\when( 'is_admin' )->justReturn( $is_admin );

		$container = new Container();
		$plugin    = new Plugin( $container );
		$built     = 0;
		$spy       = static function () use ( &$built ) {
			++$built;
			return new class() implements \WPShieldSpeed\Core\ModuleInterface {
				public function id(): string {
					return 'spy';
				}
				public function register(): void {}
			};
		};
		foreach ( Plugin::admin_modules() as $id ) {
			$container->set( $id, $spy );
		}
		$container->set( Environment::class, static fn() => new FakeEnvironment() );
		$container->set( Migrator::class, static fn( Container $c ) => new Migrator( $c->get( Schema::class ), static fn() => null ) );

		$plugin->boot();

		$this->assertSame( $expected, $built );
	}

	/**
	 * @return array<string, array{bool, int}>
	 */
	public static function admin_context_cases(): array {
		return array(
			'front end skips admin code' => array( false, 0 ),
			'wp-admin loads it'          => array( true, 2 ),
		);
	}

	public function test_instance_is_shared(): void {
		$this->assertSame( Plugin::instance(), Plugin::instance() );
		$this->assertSame( Hardening::class, Plugin::modules()[0] );
		$this->assertCount( 11, Plugin::modules() );
		$this->assertSame( array(), array_diff( Plugin::admin_modules(), Plugin::modules() ), 'admin modules are a subset' );
		$c = ( new Plugin( new Container() ) )->container();
		foreach ( Plugin::modules() as $id ) {
			$this->assertInstanceOf( \WPShieldSpeed\Core\ModuleInterface::class, $c->get( $id ), $id );
		}
	}
}
