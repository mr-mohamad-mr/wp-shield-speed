<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Modules;

use Brain\Monkey\Functions;
use WPShieldSpeed\Modules\Scheduler;
use WPShieldSpeed\Scan\ScanEngine;
use WPShieldSpeed\Scan\ScanInProgressException;
use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\Doubles\FakeEnvironment;
use WPShieldSpeed\Tests\Unit\TestCase;

final class SchedulerTest extends TestCase {

	private function scheduler( Options $options, ?ScanEngine $engine = null, array $constants = array() ): Scheduler {
		return new Scheduler( $options, $engine ?? \Mockery::mock( ScanEngine::class ), new FakeEnvironment( $constants ) );
	}

	public function test_registers_hooks(): void {
		$s = $this->scheduler( new Options() );
		$s->register();
		$this->assertNotFalse( has_action( Scheduler::HOOK, array( $s, 'run_scheduled' ) ) );
		$this->assertNotFalse( has_filter( 'cron_schedules', array( $s, 'add_weekly' ) ) );
		$this->assertNotFalse( has_action( 'update_option_wpss_settings', array( $s, 'sync' ) ) );
		$this->assertSame( 20, has_action( 'admin_init', array( $s, 'maybe_queue_fallback' ) ) );
	}

	public function test_weekly_schedule_added_once(): void {
		$s = $this->scheduler( new Options() );
		$this->assertSame( WEEK_IN_SECONDS, $s->add_weekly( array() )['weekly']['interval'] );
		$existing = array( 'weekly' => array( 'interval' => 1, 'display' => 'x' ) );
		$this->assertSame( $existing, $s->add_weekly( $existing ) );
	}

	public function test_sync_schedules_reschedules_and_clears(): void {
		$options = new Options();

		Functions\when( 'wp_get_schedule' )->justReturn( false );
		Functions\expect( 'wp_clear_scheduled_hook' )->once()->with( Scheduler::HOOK );
		Functions\expect( 'wp_schedule_event' )->once()->with( \Mockery::type( 'int' ), 'daily', Scheduler::HOOK );
		$this->scheduler( $options )->sync();
	}

	public function test_sync_is_noop_when_matching(): void {
		Functions\when( 'wp_get_schedule' )->justReturn( 'daily' );
		Functions\expect( 'wp_schedule_event' )->never();
		Functions\expect( 'wp_clear_scheduled_hook' )->never();
		$this->scheduler( new Options() )->sync();
	}

	public function test_sync_off_unschedules(): void {
		$options = new Options();
		$options->set( 'scan.schedule', 'off' );
		Functions\when( 'wp_get_schedule' )->justReturn( 'weekly' );
		Functions\expect( 'wp_clear_scheduled_hook' )->once();
		Functions\expect( 'wp_schedule_event' )->never();
		$this->scheduler( $options )->sync();
	}

	/**
	 * @return array<string, array{int, int, ?int, bool, string, bool}>
	 */
	public static function fallback_cases(): array {
		$now = 10_000_000;
		return array(
			'schedule off'            => array( $now, 0, null, true, 'off', false ),
			'recent scan'             => array( $now, $now - 100, null, true, 'daily', false ),
			'cron healthy'            => array( $now, $now - DAY_IN_SECONDS - 1, $now + 60, false, 'daily', false ),
			'cron disabled'           => array( $now, $now - DAY_IN_SECONDS - 1, $now + 60, true, 'daily', true ),
			'cron event missing'      => array( $now, 0, null, false, 'hourly', true ),
			'cron late over an hour'  => array( $now, $now - WEEK_IN_SECONDS, $now - 2 * HOUR_IN_SECONDS, false, 'weekly', true ),
			'cron late under an hour' => array( $now, $now - WEEK_IN_SECONDS, $now - 600, false, 'weekly', false ),
		);
	}

	/**
	 * @dataProvider fallback_cases
	 */
	public function test_fallback_due( int $now, int $last, ?int $next, bool $disabled, string $schedule, bool $expected ): void {
		$this->assertSame( $expected, Scheduler::fallback_due( $now, $last, $next, $disabled, $schedule ) );
	}

	public function test_fallback_queued_for_admins_when_due(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'wp_doing_ajax' )->justReturn( false );
		Functions\when( 'wp_next_scheduled' )->justReturn( false );
		$s = $this->scheduler( new Options(), null, array( 'DISABLE_WP_CRON' => true ) );
		$s->maybe_queue_fallback();
		$this->assertNotFalse( has_action( 'shutdown', array( $s, 'run_fallback' ) ) );
	}

	public function test_fallback_not_queued_for_other_users(): void {
		Functions\when( 'current_user_can' )->justReturn( false );
		Functions\when( 'wp_doing_ajax' )->justReturn( false );
		$s = $this->scheduler( new Options() );
		$s->maybe_queue_fallback();
		$this->assertFalse( has_action( 'shutdown', array( $s, 'run_fallback' ) ) );
	}

	public function test_cron_run_uses_engine_and_tolerates_running_scan(): void {
		$engine = \Mockery::mock( ScanEngine::class );
		$engine->shouldReceive( 'run' )->once()->with( 'full', 'cron' )->andThrow( new ScanInProgressException( 'busy' ) );
		$this->scheduler( new Options(), $engine )->run_scheduled();
		$this->addToAssertionCount( 1 );
	}
}
