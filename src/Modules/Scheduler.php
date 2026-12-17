<?php
/**
 * Scheduled scans.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Modules;

use WPShieldSpeed\Core\Environment;
use WPShieldSpeed\Core\ModuleInterface;
use WPShieldSpeed\Scan\ScanEngine;
use WPShieldSpeed\Settings\Options;

/**
 * Keeps a WP-Cron event in line with the scan.schedule setting. When WP-Cron is
 * disabled or stuck, an overdue scan runs at the end of an administrator's
 * dashboard request instead (no Action Scheduler or external service needed).
 */
final class Scheduler implements ModuleInterface {

	public const HOOK = 'wpss_scheduled_scan';

	public const INTERVALS = array(
		'hourly'     => HOUR_IN_SECONDS,
		'twicedaily' => 12 * HOUR_IN_SECONDS,
		'daily'      => DAY_IN_SECONDS,
		'weekly'     => WEEK_IN_SECONDS,
	);

	/**
	 * Constructor.
	 *
	 * @param Options     $options Settings.
	 * @param ScanEngine  $engine  Scan engine.
	 * @param Environment $env     Environment.
	 */
	public function __construct( private Options $options, private ScanEngine $engine, private Environment $env ) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'scheduler';
	}

	/** {@inheritDoc} */
	public function register(): void {
		add_filter( 'cron_schedules', array( $this, 'add_weekly' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- weekly only.
		add_action( self::HOOK, array( $this, 'run_scheduled' ) );
		add_action( 'admin_init', array( $this, 'sync' ) );
		add_action( 'update_option_' . Options::OPTION_NAME, array( $this, 'sync' ), 20, 0 );
		add_action( 'admin_init', array( $this, 'maybe_queue_fallback' ), 20 );
	}

	/**
	 * Make sure a weekly recurrence exists (core has one since 5.4).
	 *
	 * @param array<string, array<string, mixed>> $schedules Schedules.
	 * @return array<string, array<string, mixed>>
	 */
	public function add_weekly( $schedules ): array {
		$schedules = is_array( $schedules ) ? $schedules : array();
		if ( ! isset( $schedules['weekly'] ) ) {
			$schedules['weekly'] = array(
				'interval' => WEEK_IN_SECONDS,
				'display'  => __( 'Once Weekly', 'wp-shield-speed' ),
			);
		}
		return $schedules;
	}

	/**
	 * Schedule, reschedule or unschedule the event to match settings.
	 */
	public function sync(): void {
		$wanted  = (string) $this->options->get( 'scan.schedule' );
		$current = wp_get_schedule( self::HOOK );

		if ( 'off' === $wanted ) {
			if ( false !== $current ) {
				wp_clear_scheduled_hook( self::HOOK );
			}
			return;
		}
		if ( $current === $wanted ) {
			return;
		}
		wp_clear_scheduled_hook( self::HOOK );
		// First run shortly after, not immediately, so saving settings stays fast.
		wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, $wanted, self::HOOK );
	}

	/**
	 * Cron callback.
	 */
	public function run_scheduled(): void {
		$this->run( 'cron' );
	}

	/**
	 * Queue an overdue scan for the end of this admin request.
	 */
	public function maybe_queue_fallback(): void {
		if ( ! current_user_can( 'manage_options' ) || wp_doing_ajax() ) {
			return;
		}
		$last = get_option( 'wpss_last_scan', 0 );
		$next = wp_next_scheduled( self::HOOK );
		if ( self::fallback_due(
			time(),
			is_numeric( $last ) ? (int) $last : 0,
			false === $next ? null : (int) $next,
			(bool) $this->env->constant( 'DISABLE_WP_CRON', false ),
			(string) $this->options->get( 'scan.schedule' )
		) ) {
			add_action( 'shutdown', array( $this, 'run_fallback' ) );
		}
	}

	/**
	 * Shutdown callback for the fallback path.
	 */
	public function run_fallback(): void {
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		}
		$this->run( 'fallback' );
	}

	/**
	 * Whether the fallback should run a scan now.
	 *
	 * @param int      $now           Current time.
	 * @param int      $last_scan     Last completed scan (0 = never).
	 * @param int|null $next_event    Next cron run, or null.
	 * @param bool     $cron_disabled DISABLE_WP_CRON.
	 * @param string   $schedule      scan.schedule.
	 */
	public static function fallback_due( int $now, int $last_scan, ?int $next_event, bool $cron_disabled, string $schedule ): bool {
		if ( ! isset( self::INTERVALS[ $schedule ] ) ) {
			return false;
		}
		$interval = self::INTERVALS[ $schedule ];
		if ( $last_scan > 0 && $now - $last_scan < $interval ) {
			return false;
		}
		// Cron is healthy when its next run is not more than an hour late.
		$cron_stuck = null === $next_event || $now - $next_event > HOUR_IN_SECONDS;
		return $cron_disabled || $cron_stuck;
	}

	/**
	 * Run a scan, swallowing "already running".
	 *
	 * @param string $trigger Trigger name.
	 */
	private function run( string $trigger ): void {
		try {
			$this->engine->run( 'full', $trigger );
		} catch ( \WPShieldSpeed\Scan\ScanInProgressException $e ) {
			unset( $e );
		}
	}
}
