<?php
/**
 * Overview screen: score cards, trend and the problems that matter most.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Admin\Pages;

use WPShieldSpeed\Admin\Ui;
use WPShieldSpeed\Checks\CheckInterface;
use WPShieldSpeed\Modules\Scheduler;
use WPShieldSpeed\Scan\Finding;
use WPShieldSpeed\Scan\ScanStore;
use WPShieldSpeed\Settings\Options;

/**
 * Read-only summary of the latest scan with a button to run a new one.
 */
final class OverviewPage {

	public const TOP_PROBLEMS = 5;
	public const TREND_SCANS  = 20;

	/**
	 * Constructor.
	 *
	 * @param ScanStore $store   Scan history.
	 * @param Options   $options Settings.
	 */
	public function __construct( private ScanStore $store, private Options $options ) {
	}

	/**
	 * Data the screen shows.
	 *
	 * @return array<string, mixed>
	 */
	public function data(): array {
		$scan = $this->store->latest_completed( 'full' ) ?? $this->store->latest_completed();
		if ( null === $scan ) {
			return array(
				'scan'     => null,
				'problems' => array(),
				'trend'    => array(),
			);
		}

		$findings = $this->store->findings( (int) $scan['id'] );
		$problems = array_values( array_filter( $findings, static fn( Finding $f ) => $f->status->is_problem() ) );
		usort(
			$problems,
			static fn( Finding $a, Finding $b ) => array( $b->penalty(), $a->check_id ) <=> array( $a->penalty(), $b->check_id )
		);

		$history = $this->store->paginate( 1, self::TREND_SCANS )['items'];
		$trend   = array();
		foreach ( array_reverse( $history ) as $row ) {
			if ( 'done' === $row['status'] && 'full' === $row['type'] && null !== $row['score'] ) {
				$trend[] = (int) $row['score'];
			}
		}

		return array(
			'scan'     => $scan,
			'problems' => $problems,
			'trend'    => $trend,
		);
	}

	/**
	 * Print the screen.
	 */
	public function render(): void {
		$data = $this->data();
		Ui::open( __( 'WP Shield & Speed', 'wp-shield-speed' ), Ui::SLUG_OVERVIEW );

		echo '<div class="wpss-toolbar">';
		$this->scan_form();
		echo '</div>';

		if ( null === $data['scan'] ) {
			echo '<div class="wpss-card wpss-empty"><h2>' . esc_html__( 'No scan yet', 'wp-shield-speed' ) . '</h2>';
			echo '<p>' . esc_html__( 'Run your first scan to see how secure and fast this site is. It takes a few seconds.', 'wp-shield-speed' ) . '</p></div>';
			Ui::close();
			return;
		}

		$scan   = $data['scan'];
		$scores = is_array( $scan['summary']['category_scores'] ?? null ) ? $scan['summary']['category_scores'] : array();
		$counts = is_array( $scan['summary']['counts'] ?? null ) ? $scan['summary']['counts'] : array();
		$delta  = $scan['summary']['diff']['score_delta'] ?? null;

		echo '<p class="wpss-muted wpss-lastscan">';
		printf(
			/* translators: 1: scan type, 2: date and time, 3: relative time, 4: trigger. */
			esc_html__( '%1$s on %2$s (%3$s), started by: %4$s.', 'wp-shield-speed' ),
			esc_html( Ui::type_label( (string) $scan['type'] ) ),
			esc_html( Ui::format_datetime( $scan['finished_at'] ) ),
			esc_html( Ui::ago( $scan['finished_at'] ) ),
			esc_html( Ui::trigger_label( (string) $scan['trigger'] ) )
		);
		echo '</p>';

		echo '<div class="wpss-grid wpss-grid--scores">';
		$overall_note = null === $delta ? '' : sprintf(
			/* translators: %s: signed score change since the previous scan. */
			__( '%s since the previous scan', 'wp-shield-speed' ),
			Ui::format_delta( (int) $delta )
		);
		Ui::score_card( $scan['score'], $scan['grade'], __( 'Overall', 'wp-shield-speed' ), $overall_note );
		foreach ( array( CheckInterface::CATEGORY_SECURITY, CheckInterface::CATEGORY_PERFORMANCE ) as $category ) {
			$value = isset( $scores[ $category ] ) ? (int) $scores[ $category ] : null;
			Ui::score_card( $value, Ui::grade_for( $value ), Ui::category_label( $category ) );
		}
		echo '</div>';

		echo '<div class="wpss-grid wpss-grid--two">';

		echo '<section class="wpss-card"><h2>' . esc_html__( 'Needs attention', 'wp-shield-speed' ) . '</h2>';
		if ( array() === $data['problems'] ) {
			echo '<p class="wpss-ok">' . esc_html__( 'No problems found in the last scan. Nicely done.', 'wp-shield-speed' ) . '</p>';
		} else {
			echo '<ul class="wpss-list">';
			foreach ( array_slice( $data['problems'], 0, self::TOP_PROBLEMS ) as $finding ) {
				echo '<li>';
				Ui::badge( 'severity', $finding->severity->value, Ui::severity_label( $finding->severity ) );
				echo ' <a href="' . esc_url( Ui::url( Ui::SLUG_FINDINGS, array( 'check' => $finding->check_id ) ) ) . '">' . esc_html( $finding->title ) . '</a>';
				echo '</li>';
			}
			echo '</ul>';
			$total = count( $data['problems'] );
			echo '<p><a class="button" href="' . esc_url( Ui::url( Ui::SLUG_FINDINGS ) ) . '">';
			echo esc_html(
				sprintf(
					/* translators: %d: number of problems. */
					_n( 'See the %d problem', 'See all %d problems', $total, 'wp-shield-speed' ),
					$total
				)
			);
			echo '</a></p>';
		}
		echo '</section>';

		echo '<section class="wpss-card"><h2>' . esc_html__( 'Score trend', 'wp-shield-speed' ) . '</h2>';
		Ui::sparkline( $data['trend'] );
		echo '<dl class="wpss-facts">';
		foreach ( array( 'pass', 'warn', 'fail' ) as $status ) {
			printf(
				'<dt>%1$s</dt><dd>%2$d</dd>',
				esc_html( Ui::status_label( \WPShieldSpeed\Checks\Status::from( $status ) ) ),
				(int) ( $counts[ $status ] ?? 0 )
			);
		}
		$schedule = (string) $this->options->get( 'scan.schedule' );
		$next     = 'off' === $schedule ? false : wp_next_scheduled( Scheduler::HOOK );
		echo '<dt>' . esc_html__( 'Next scheduled scan', 'wp-shield-speed' ) . '</dt><dd>';
		echo esc_html(
			'off' === $schedule
				? __( 'Scheduled scans are off', 'wp-shield-speed' )
				: ( false === $next ? __( 'Not scheduled yet', 'wp-shield-speed' ) : (string) wp_date( get_option( 'date_format', 'Y-m-d' ) . ' ' . get_option( 'time_format', 'H:i' ), (int) $next ) )
		);
		echo '</dd></dl>';
		echo '</section>';

		echo '</div>';
		Ui::close();
	}

	/**
	 * The "run scan" form (works without JavaScript).
	 */
	private function scan_form(): void {
		echo '<form method="post" action="' . esc_url( Ui::post_url() ) . '" class="wpss-inline-form" data-wpss-rest="scans" data-wpss-kind="scan">';
		Ui::form_fields( 'run_scan', Ui::SLUG_OVERVIEW );
		echo '<label for="wpss-scan-type" class="screen-reader-text">' . esc_html__( 'Scan type', 'wp-shield-speed' ) . '</label>';
		echo '<select name="scan_type" id="wpss-scan-type">';
		foreach ( Ui::scan_types() as $type => $label ) {
			echo '<option value="' . esc_attr( $type ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select> ';
		echo '<button type="submit" class="button button-primary" data-wpss-busy="' . esc_attr__( 'Scanning…', 'wp-shield-speed' ) . '">' . esc_html__( 'Run scan', 'wp-shield-speed' ) . '</button>';
		echo '</form>';
	}
}
