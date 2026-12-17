<?php
/**
 * History screen: past scans and the detail of one scan with its diff.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Admin\Pages;

use WPShieldSpeed\Admin\Ui;
use WPShieldSpeed\Checks\CheckRegistry;
use WPShieldSpeed\Scan\Finding;
use WPShieldSpeed\Scan\ScanStore;

/**
 * Paginated scan list and a read-only scan detail view.
 */
final class HistoryPage {

	public const PER_PAGE = 20;

	/**
	 * Constructor.
	 *
	 * @param ScanStore     $store    Scan history.
	 * @param CheckRegistry $registry Checks (for titles in the diff).
	 */
	public function __construct( private ScanStore $store, private CheckRegistry $registry ) {
	}

	/**
	 * Print the screen.
	 */
	public function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view parameters.
		$scan_id = isset( $_GET['scan'] ) ? absint( wp_unslash( $_GET['scan'] ) ) : 0;
		$paged   = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		Ui::open( __( 'Scan history', 'wp-shield-speed' ), Ui::SLUG_HISTORY );
		if ( $scan_id > 0 ) {
			$this->detail( $scan_id );
		} else {
			$this->listing( $paged );
		}
		Ui::close();
	}

	/**
	 * The scan list.
	 *
	 * @param int $paged Page number.
	 */
	private function listing( int $paged ): void {
		$result = $this->store->paginate( $paged, self::PER_PAGE );
		if ( array() === $result['items'] ) {
			echo '<div class="wpss-card wpss-empty"><h2>' . esc_html__( 'No scans yet', 'wp-shield-speed' ) . '</h2><p>';
			echo esc_html__( 'Every scan you run, manual or scheduled, is listed here.', 'wp-shield-speed' ) . '</p></div>';
			return;
		}

		$trend = array();
		foreach ( array_reverse( $result['items'] ) as $row ) {
			if ( 'done' === $row['status'] && null !== $row['score'] && 'full' === $row['type'] ) {
				$trend[] = (int) $row['score'];
			}
		}
		echo '<div class="wpss-card"><h2>' . esc_html__( 'Score trend (full scans on this page)', 'wp-shield-speed' ) . '</h2>';
		Ui::sparkline( $trend );
		echo '</div>';

		echo '<table class="widefat striped wpss-table"><thead><tr>';
		foreach ( array( __( 'Date', 'wp-shield-speed' ), __( 'Type', 'wp-shield-speed' ), __( 'Started by', 'wp-shield-speed' ), __( 'Score', 'wp-shield-speed' ), __( 'Change', 'wp-shield-speed' ), __( 'Problems', 'wp-shield-speed' ), '' ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $result['items'] as $row ) {
			$this->list_row( $row );
		}
		echo '</tbody></table>';

		$pages = (int) ceil( $result['total'] / self::PER_PAGE );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post(
				(string) paginate_links(
					array(
						'base'      => add_query_arg( 'paged', '%#%', Ui::url( Ui::SLUG_HISTORY ) ),
						'format'    => '',
						'current'   => $paged,
						'total'     => $pages,
						'prev_text' => '&laquo;',
						'next_text' => '&raquo;',
					)
				)
			);
			echo '</div></div>';
		}
	}

	/**
	 * One list row.
	 *
	 * @param array<string, mixed> $row Scan row.
	 */
	private function list_row( array $row ): void {
		$done     = 'done' === $row['status'];
		$counts   = is_array( $row['summary']['counts'] ?? null ) ? $row['summary']['counts'] : array();
		$problems = (int) ( $counts['warn'] ?? 0 ) + (int) ( $counts['fail'] ?? 0 );
		$delta    = $row['summary']['diff']['score_delta'] ?? null;

		echo '<tr>';
		echo '<td>' . esc_html( Ui::format_datetime( $row['finished_at'] ?? $row['started_at'] ) ) . '</td>';
		echo '<td>' . esc_html( Ui::type_label( (string) $row['type'] ) ) . '</td>';
		echo '<td>' . esc_html( Ui::trigger_label( (string) $row['trigger'] ) ) . '</td>';
		echo '<td>';
		if ( $done && null !== $row['score'] ) {
			echo esc_html( (string) $row['score'] ) . ' <span class="wpss-grade wpss-grade--' . esc_attr( Ui::grade_class( $row['grade'] ) ) . '">' . esc_html( (string) $row['grade'] ) . '</span>';
		} else {
			echo '<span class="wpss-muted">' . esc_html( $done ? '—' : __( 'Failed', 'wp-shield-speed' ) ) . '</span>';
		}
		echo '</td>';
		echo '<td>' . esc_html( Ui::format_delta( null === $delta ? null : (int) $delta ) ) . '</td>';
		echo '<td>' . ( $done ? esc_html( (string) $problems ) : '—' ) . '</td>';
		echo '<td>';
		if ( $done ) {
			echo '<a href="' . esc_url( Ui::url( Ui::SLUG_HISTORY, array( 'scan' => (int) $row['id'] ) ) ) . '">' . esc_html__( 'View', 'wp-shield-speed' ) . '</a>';
		}
		echo '</td></tr>';
	}

	/**
	 * Detail of one scan.
	 *
	 * @param int $scan_id Scan id.
	 */
	private function detail( int $scan_id ): void {
		$scan = $this->store->find( $scan_id );
		echo '<p><a href="' . esc_url( Ui::url( Ui::SLUG_HISTORY ) ) . '">&larr; ' . esc_html__( 'All scans', 'wp-shield-speed' ) . '</a></p>';
		if ( null === $scan || 'done' !== $scan['status'] ) {
			echo '<div class="wpss-card wpss-empty"><h2>' . esc_html__( 'Scan not found', 'wp-shield-speed' ) . '</h2>';
			echo '<p>' . esc_html__( 'This scan does not exist anymore, it may have been pruned, or it did not finish.', 'wp-shield-speed' ) . '</p></div>';
			return;
		}

		$scores = is_array( $scan['summary']['category_scores'] ?? null ) ? $scan['summary']['category_scores'] : array();
		$diff   = is_array( $scan['summary']['diff'] ?? null ) ? $scan['summary']['diff'] : array();

		echo '<p class="wpss-muted">';
		printf(
			/* translators: 1: scan type, 2: date and time, 3: trigger. */
			esc_html__( '%1$s on %2$s, started by: %3$s.', 'wp-shield-speed' ),
			esc_html( Ui::type_label( (string) $scan['type'] ) ),
			esc_html( Ui::format_datetime( $scan['finished_at'] ) ),
			esc_html( Ui::trigger_label( (string) $scan['trigger'] ) )
		);
		echo '</p><div class="wpss-grid wpss-grid--scores">';
		Ui::score_card( $scan['score'], $scan['grade'], __( 'Overall', 'wp-shield-speed' ) );
		foreach ( array( 'security', 'performance' ) as $category ) {
			$value = isset( $scores[ $category ] ) ? (int) $scores[ $category ] : null;
			Ui::score_card( $value, Ui::grade_for( $value ), Ui::category_label( $category ) );
		}
		echo '</div>';

		echo '<section class="wpss-card"><h2>' . esc_html__( 'Changes since the previous scan', 'wp-shield-speed' ) . '</h2>';
		if ( empty( $diff['previous_id'] ) ) {
			echo '<p class="wpss-muted">' . esc_html__( 'This was the first scan of its type, so there is nothing to compare with.', 'wp-shield-speed' ) . '</p>';
		} else {
			echo '<p>' . esc_html(
				sprintf(
					/* translators: 1: scan id, 2: signed score change. */
					__( 'Compared with scan #%1$d. Score change: %2$s.', 'wp-shield-speed' ),
					(int) $diff['previous_id'],
					Ui::format_delta( isset( $diff['score_delta'] ) ? (int) $diff['score_delta'] : null )
				)
			) . '</p>';
			$this->diff_list( __( 'New problems', 'wp-shield-speed' ), (array) ( $diff['new'] ?? array() ), 'bad' );
			$this->diff_list( __( 'Resolved', 'wp-shield-speed' ), (array) ( $diff['resolved'] ?? array() ), 'good' );
			$this->diff_list( __( 'Still open', 'wp-shield-speed' ), (array) ( $diff['persisting'] ?? array() ), 'none' );
		}
		echo '</section>';

		echo '<h2>' . esc_html__( 'All checks in this scan', 'wp-shield-speed' ) . '</h2>';
		$findings = $this->store->findings( $scan_id );
		usort(
			$findings,
			static fn( Finding $a, Finding $b ) => array( (int) ! $a->status->is_problem(), $b->penalty(), $a->check_id )
				<=> array( (int) ! $b->status->is_problem(), $a->penalty(), $b->check_id )
		);
		FindingsTable::render( $findings, false, Ui::SLUG_HISTORY );
	}

	/**
	 * A titled list of check ids shown by title.
	 *
	 * @param string   $heading Heading.
	 * @param string[] $ids     Check ids.
	 * @param string   $tone    good, bad or none.
	 */
	private function diff_list( string $heading, array $ids, string $tone ): void {
		if ( array() === $ids ) {
			return;
		}
		echo '<h3 class="wpss-diff-heading wpss-diff-heading--' . esc_attr( $tone ) . '">' . esc_html( $heading ) . '</h3><ul class="wpss-list">';
		foreach ( $ids as $id ) {
			$check = $this->registry->get( (string) $id );
			echo '<li>' . esc_html( null === $check ? (string) $id : $check->title() ) . '</li>';
		}
		echo '</ul>';
	}
}
