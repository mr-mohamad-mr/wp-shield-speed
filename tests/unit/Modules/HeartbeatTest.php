<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Modules;

use Brain\Monkey\Functions;
use WPShieldSpeed\Modules\Heartbeat;
use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\TestCase;

final class HeartbeatTest extends TestCase {

	private function module( string $mode ): Heartbeat {
		$options = new Options();
		$options->set( 'heartbeat.mode', $mode );
		$module = new Heartbeat( $options );
		$module->register();
		return $module;
	}

	public function test_default_mode_changes_nothing(): void {
		$module = $this->module( 'default' );
		$this->assertFalse( has_filter( 'heartbeat_settings', array( $module, 'slow_down' ) ) );
	}

	public function test_slow_mode_only_slows(): void {
		$module = $this->module( 'slow' );
		$this->assertNotFalse( has_filter( 'heartbeat_settings', array( $module, 'slow_down' ) ) );
		$this->assertFalse( has_action( 'wp_enqueue_scripts', array( $module, 'deregister' ) ) );
	}

	public function test_disable_frontend(): void {
		$module = $this->module( 'disable_frontend' );
		$this->assertSame( 100, has_action( 'wp_enqueue_scripts', array( $module, 'deregister' ) ) );
		$this->assertFalse( has_action( 'admin_enqueue_scripts', array( $module, 'deregister_outside_editor' ) ) );
	}

	public function test_disable_keeps_editor(): void {
		$module = $this->module( 'disable' );
		$this->assertNotFalse( has_action( 'admin_enqueue_scripts', array( $module, 'deregister_outside_editor' ) ) );

		Functions\expect( 'wp_deregister_script' )->once()->with( 'heartbeat' );
		$module->deregister_outside_editor( 'post.php' );
		$module->deregister_outside_editor( 'index.php' );
	}

	public function test_slow_down_never_speeds_up(): void {
		$module = new Heartbeat( new Options() );
		$this->assertSame( 60, $module->slow_down( array( 'interval' => 15 ) )['interval'] );
		$this->assertSame( 120, $module->slow_down( array( 'interval' => 120 ) )['interval'] );
		$this->assertSame( 60, $module->slow_down( null )['interval'] );
		$this->assertTrue( Heartbeat::editor_screen( 'post-new.php' ) );
	}
}
