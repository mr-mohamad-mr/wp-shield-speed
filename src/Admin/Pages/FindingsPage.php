<?php
/**
 * Findings screen: the latest scan's results with filters and fix buttons.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Admin\Pages;

use WPShieldSpeed\Admin\Ui;
use WPShieldSpeed\Checks\CheckInterface;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Scan\Finding;
use WPShieldSpeed\Scan\ScanStore;

/**
 * Lists findings of the most recent completed scan.
 */
final class FindingsPage {

	public const STATUS_FILTERS = array( 'all', 'problems', 'pass', 'other' );

	/**
	 * Constructor.
	 *
	 * @param ScanStore $store Scan history.
	 */
	public function __construct( private ScanStore $store ) {
	}

	/**
	 * Validate raw filter input.
	 *
	 * @param array<string, mixed> $raw Raw query values.
	 * @return array{status: string, severity: string, category: string, check: string}
	 */
	public static function filters( array $raw ): array {
		$status   = isset( $raw['status'] ) ? sanitize_key( (string) $raw['status'] ) : 'all';
		$severity = isset( $raw['severity'] ) ? sanitize_key( (string) $raw['severity'] ) : '';
		$category = isset( $raw['category'] ) ? sanitize_key( (string) $raw['category'] ) : '';
		return array(
			'status'   => in_array( $status, self::STATUS_FILTERS, true ) ? $status : 'all',
			'severity' => null === Severity::tryFrom( $severity ) ? '' : $severity,
			'category' => in_array( $category, array( CheckInterface::CATEGORY_SECURITY, CheckInterface::CATEGORY_PERFORMANCE ), true ) ? $category : '',
			'check'    => isset( $raw['check'] ) ? sanitize_key( (string) $raw['check'] ) : '',
		);
	}

	/**
	 * Apply filters and sort problems first (biggest penalty first).
	 *
	 * @param Finding[]            $findings Findings.
	 * @param array<string, mixed> $filters  Output of filters().
	 * @return Finding[]
	 */
	public static function apply( array $findings, array $filters ): array {
		$out = array_values(
			array_filter(
				$findings,
				static function ( Finding $f ) use ( $filters ): bool {
					$status_ok = match ( $filters['status'] ) {
						'problems' => $f->status->is_problem(),
						'pass'     => Status::PASS === $f->status,
						'other'    => Status::SKIPPED === $f->status || Status::ERROR === $f->status,
						default    => true,
					};
					return $status_ok
						&& ( '' === $filters['severity'] || $f->severity->value === $filters['severity'] )
						&& ( '' === $filters['category'] || $f->category === $filters['category'] );
				}
			)
		);
		usort(
			$out,
			static fn( Finding $a, Finding $b ) => array( (int) ! $a->status->is_problem(), $b->penalty(), $a->check_id )
				<=> array( (int) ! $b->status->is_problem(), $a->penalty(), $b->check_id )
		);
		return $out;
	}

	/**
	 * Print the screen.
	 */
	public function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filters, sanitised in filters().
		$filters = self::filters( wp_unslash( $_GET ) );
		$scan    = $this->store->latest_completed();

		Ui::open( __( 'Findings', 'wp-shield-speed' ), Ui::SLUG_FINDINGS );

		if ( null === $scan ) {
			echo '<div class="wpss-card wpss-empty"><h2>' . esc_html__( 'No scan yet', 'wp-shield-speed' ) . '</h2><p>';
			echo esc_html__( 'Findings appear here after your first scan.', 'wp-shield-speed' ) . ' ';
			echo '<a href="' . esc_url( Ui::url( Ui::SLUG_OVERVIEW ) ) . '">' . esc_html__( 'Go to the overview to run one.', 'wp-shield-speed' ) . '</a></p></div>';
			Ui::close();
			return;
		}

		$all      = $this->store->findings( (int) $scan['id'] );
		$findings = self::apply( $all, $filters );

		echo '<div class="wpss-toolbar">';
		$this->filter_form( $filters );
		echo '<form method="post" action="' . esc_url( Ui::post_url() ) . '" class="wpss-inline-form">';
		Ui::form_fields( 'fix_all', Ui::SLUG_FINDINGS );
		echo '<button type="submit" class="button" formnovalidate>' . esc_html__( 'Fix everything fixable', 'wp-shield-speed' ) . '</button></form>';
		echo '</div>';

		echo '<p class="wpss-muted">';
		printf(
			/* translators: 1: relative time, 2: number of findings shown, 3: total findings. */
			esc_html__( 'From the scan finished %1$s. Showing %2$d of %3$d checks. After a fix, run a new scan to update the score.', 'wp-shield-speed' ),
			esc_html( Ui::ago( $scan['finished_at'] ) ),
			count( $findings ),
			count( $all )
		);
		echo '</p>';

		FindingsTable::render( $findings, true, Ui::SLUG_FINDINGS, $filters['check'] );
		Ui::close();
	}

	/**
	 * The GET filter form.
	 *
	 * @param array<string, string> $filters Current filters.
	 */
	private function filter_form( array $filters ): void {
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="wpss-inline-form wpss-filters">';
		echo '<input type="hidden" name="page" value="' . esc_attr( Ui::SLUG_FINDINGS ) . '">';

		$status_labels = array(
			'all'      => __( 'All statuses', 'wp-shield-speed' ),
			'problems' => __( 'Problems', 'wp-shield-speed' ),
			'pass'     => __( 'Passed', 'wp-shield-speed' ),
			'other'    => __( 'Skipped or errors', 'wp-shield-speed' ),
		);
		$severities    = array( '' => __( 'Any severity', 'wp-shield-speed' ) );
		foreach ( Severity::cases() as $severity ) {
			$severities[ $severity->value ] = Ui::severity_label( $severity );
		}
		$categories = array(
			''                                   => __( 'Security and performance', 'wp-shield-speed' ),
			CheckInterface::CATEGORY_SECURITY    => Ui::category_label( CheckInterface::CATEGORY_SECURITY ),
			CheckInterface::CATEGORY_PERFORMANCE => Ui::category_label( CheckInterface::CATEGORY_PERFORMANCE ),
		);

		self::select( 'status', __( 'Status', 'wp-shield-speed' ), $status_labels, $filters['status'] );
		self::select( 'severity', __( 'Severity', 'wp-shield-speed' ), $severities, $filters['severity'] );
		self::select( 'category', __( 'Category', 'wp-shield-speed' ), $categories, $filters['category'] );
		echo '<button type="submit" class="button">' . esc_html__( 'Filter', 'wp-shield-speed' ) . '</button>';
		echo '</form>';
	}

	/**
	 * A labelled select.
	 *
	 * @param string                $name     Field name.
	 * @param string                $label    Accessible label.
	 * @param array<string, string> $choices  value => label.
	 * @param string                $selected Selected value.
	 */
	private static function select( string $name, string $label, array $choices, string $selected ): void {
		echo '<label class="screen-reader-text" for="' . esc_attr( 'wpss-f-' . $name ) . '">' . esc_html( $label ) . '</label>';
		echo '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( 'wpss-f-' . $name ) . '">';
		foreach ( $choices as $value => $text ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( (string) $value, $selected, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select> ';
	}
}
