<?php
/**
 * Optional scan e-mail.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Modules;

use WPShieldSpeed\Core\ModuleInterface;
use WPShieldSpeed\Scan\Finding;
use WPShieldSpeed\Scan\ScanReport;
use WPShieldSpeed\Settings\Options;

/**
 * E-mails the site admin through wp_mail() when an automatic scan finds new
 * problems or the grade drops. Manual scans never send mail.
 */
final class Notifier implements ModuleInterface {

	public const AUTOMATIC_TRIGGERS = array( 'cron', 'fallback' );

	/**
	 * Constructor.
	 *
	 * @param Options $options Settings.
	 */
	public function __construct( private Options $options ) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'notifier';
	}

	/** {@inheritDoc} */
	public function register(): void {
		add_action( 'wpss_scan_completed', array( $this, 'on_scan_completed' ) );
	}

	/**
	 * Action callback for `wpss_scan_completed`. Actions must not return a value.
	 *
	 * @param mixed $report Report passed by the action.
	 */
	public function on_scan_completed( $report ): void {
		$this->maybe_notify( $report );
	}

	/**
	 * Send the e-mail when it is warranted.
	 *
	 * @param ScanReport $report Report.
	 */
	public function maybe_notify( $report ): bool {
		if ( ! $report instanceof ScanReport || ! $this->should_notify( $report ) ) {
			return false;
		}
		$to = (string) get_option( 'admin_email' );
		if ( ! is_email( $to ) ) {
			return false;
		}
		return (bool) wp_mail( $to, $this->subject( $report ), $this->body( $report ) );
	}

	/**
	 * Whether a report deserves an e-mail.
	 *
	 * @param ScanReport $report Report.
	 */
	public function should_notify( ScanReport $report ): bool {
		if ( ! $this->options->get( 'scan.email_notice' ) || ! in_array( $report->trigger, self::AUTOMATIC_TRIGGERS, true ) ) {
			return false;
		}
		if ( array() !== $report->diff->added ) {
			return true;
		}
		return null !== $report->grade && null !== $report->previous_grade && strcmp( $report->grade, $report->previous_grade ) > 0;
	}

	/**
	 * Subject line.
	 *
	 * @param ScanReport $report Report.
	 */
	public function subject( ScanReport $report ): string {
		return sprintf(
			/* translators: 1: site name, 2: grade, 3: score. */
			__( '[%1$s] WP Shield & Speed scan: grade %2$s (%3$d/100)', 'wp-shield-speed' ),
			wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			(string) $report->grade,
			(int) $report->score
		);
	}

	/**
	 * Plain-text body.
	 *
	 * @param ScanReport $report Report.
	 */
	public function body( ScanReport $report ): string {
		$lines = array(
			sprintf(
				/* translators: 1: grade, 2: score. */
				__( 'The scheduled scan finished with grade %1$s (%2$d/100).', 'wp-shield-speed' ),
				(string) $report->grade,
				(int) $report->score
			),
			'',
		);

		$new = array_flip( $report->diff->added );
		if ( array() !== $new ) {
			$lines[] = __( 'New problems:', 'wp-shield-speed' );
			foreach ( $report->problems() as $finding ) {
				if ( isset( $new[ $finding->check_id ] ) ) {
					$lines[] = self::line( $finding );
				}
			}
			$lines[] = '';
		}

		if ( array() !== $report->diff->resolved ) {
			/* translators: %d: number of problems. */
			$lines[] = sprintf( __( 'Resolved since the last scan: %d', 'wp-shield-speed' ), count( $report->diff->resolved ) );
			$lines[] = '';
		}

		$lines[] = __( 'Open the report:', 'wp-shield-speed' ) . ' ' . admin_url( 'admin.php?page=wp-shield-speed' );
		$lines[] = '';
		$lines[] = __( 'You get this e-mail because scan notices are on in WP Shield & Speed settings.', 'wp-shield-speed' );

		return implode( "\n", $lines );
	}

	/**
	 * One finding as a text line.
	 *
	 * @param Finding $finding Finding.
	 */
	private static function line( Finding $finding ): string {
		return sprintf( '- [%s] %s: %s', strtoupper( $finding->severity->value ), $finding->title, $finding->message );
	}
}
