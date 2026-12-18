<?php
/**
 * Shared admin UI helpers: screens, labels, formatting and small partials.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Admin;

use WPShieldSpeed\Checks\CheckInterface;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Rest\RestController;
use WPShieldSpeed\Scan\ScanEngine;

/**
 * Stateless helpers. Everything that prints escapes at the point of output.
 */
final class Ui {

	public const SLUG_OVERVIEW = 'wp-shield-speed';
	public const SLUG_FINDINGS = 'wpss-findings';
	public const SLUG_HISTORY  = 'wpss-history';
	public const SLUG_TOOLS    = 'wpss-tools';
	public const SLUG_SETTINGS = 'wpss-settings';

	/**
	 * Screens in menu order: slug => label.
	 *
	 * @return array<non-falsy-string, string>
	 */
	public static function screens(): array {
		return array(
			self::SLUG_OVERVIEW => __( 'Overview', 'wp-shield-speed' ),
			self::SLUG_FINDINGS => __( 'Findings', 'wp-shield-speed' ),
			self::SLUG_HISTORY  => __( 'History', 'wp-shield-speed' ),
			self::SLUG_TOOLS    => __( 'Tools', 'wp-shield-speed' ),
			self::SLUG_SETTINGS => __( 'Settings', 'wp-shield-speed' ),
		);
	}

	/**
	 * Whether a slug is one of our screens.
	 *
	 * @param string $slug Page slug.
	 */
	public static function is_screen( string $slug ): bool {
		return array_key_exists( $slug, self::screens() );
	}

	/**
	 * Admin URL of a screen.
	 *
	 * @param string               $slug Screen slug (falls back to the overview).
	 * @param array<string, mixed> $args Extra query arguments.
	 */
	public static function url( string $slug = self::SLUG_OVERVIEW, array $args = array() ): string {
		$slug = self::is_screen( $slug ) ? $slug : self::SLUG_OVERVIEW;
		return add_query_arg( array_merge( array( 'page' => $slug ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * The screen slug being viewed, or an empty string.
	 */
	public static function current_slug(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing parameter, validated against an allow-list.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
		return self::is_screen( $page ) ? $page : '';
	}

	/**
	 * Human label of a severity.
	 *
	 * @param Severity $severity Severity.
	 */
	public static function severity_label( Severity $severity ): string {
		return match ( $severity ) {
			Severity::CRITICAL => __( 'Critical', 'wp-shield-speed' ),
			Severity::HIGH     => __( 'High', 'wp-shield-speed' ),
			Severity::MEDIUM   => __( 'Medium', 'wp-shield-speed' ),
			Severity::LOW      => __( 'Low', 'wp-shield-speed' ),
			Severity::INFO     => __( 'Info', 'wp-shield-speed' ),
		};
	}

	/**
	 * Human label of a status.
	 *
	 * @param Status $status Status.
	 */
	public static function status_label( Status $status ): string {
		return match ( $status ) {
			Status::PASS    => __( 'Passed', 'wp-shield-speed' ),
			Status::WARN    => __( 'Warning', 'wp-shield-speed' ),
			Status::FAIL    => __( 'Failed', 'wp-shield-speed' ),
			Status::SKIPPED => __( 'Skipped', 'wp-shield-speed' ),
			Status::ERROR   => __( 'Error', 'wp-shield-speed' ),
		};
	}

	/**
	 * Human label of a check category.
	 *
	 * @param string $category security or performance.
	 */
	public static function category_label( string $category ): string {
		return match ( $category ) {
			CheckInterface::CATEGORY_SECURITY    => __( 'Security', 'wp-shield-speed' ),
			CheckInterface::CATEGORY_PERFORMANCE => __( 'Performance', 'wp-shield-speed' ),
			default                              => ucfirst( $category ),
		};
	}

	/**
	 * Human label of a scan type.
	 *
	 * @param string $type full, security or performance.
	 */
	public static function type_label( string $type ): string {
		return match ( $type ) {
			'full'                               => __( 'Full scan', 'wp-shield-speed' ),
			CheckInterface::CATEGORY_SECURITY    => __( 'Security scan', 'wp-shield-speed' ),
			CheckInterface::CATEGORY_PERFORMANCE => __( 'Performance scan', 'wp-shield-speed' ),
			default                              => ucfirst( $type ),
		};
	}

	/**
	 * Human label of what started a scan.
	 *
	 * @param string $trigger Trigger id.
	 */
	public static function trigger_label( string $trigger ): string {
		return match ( $trigger ) {
			'manual'   => __( 'Manual', 'wp-shield-speed' ),
			'cron'     => __( 'Scheduled', 'wp-shield-speed' ),
			'fallback' => __( 'Scheduled (fallback)', 'wp-shield-speed' ),
			'cli'      => __( 'WP-CLI', 'wp-shield-speed' ),
			'rest'     => __( 'REST API', 'wp-shield-speed' ),
			'demo'     => __( 'Demo data', 'wp-shield-speed' ),
			default    => ucfirst( $trigger ),
		};
	}

	/**
	 * Letter grade for a score, or null.
	 *
	 * @param int|null $score Score.
	 */
	public static function grade_for( ?int $score ): ?string {
		return null === $score ? null : \WPShieldSpeed\Scan\Scorer::grade( $score );
	}

	/**
	 * CSS modifier for a grade.
	 *
	 * @param string|null $grade Letter grade.
	 */
	public static function grade_class( ?string $grade ): string {
		return match ( $grade ) {
			'A'     => 'good',
			'B'     => 'ok',
			'C', 'D' => 'warn',
			'F'     => 'bad',
			default => 'none',
		};
	}

	/**
	 * A stored UTC datetime in the site's format and time zone.
	 *
	 * @param string|null $utc UTC MySQL datetime.
	 */
	public static function format_datetime( ?string $utc ): string {
		if ( null === $utc || '' === $utc ) {
			return '—';
		}
		$format = get_option( 'date_format', 'Y-m-d' ) . ' ' . get_option( 'time_format', 'H:i' );
		return (string) get_date_from_gmt( $utc, $format );
	}

	/**
	 * "5 minutes ago" for a stored UTC datetime.
	 *
	 * @param string|null $utc UTC MySQL datetime.
	 */
	public static function ago( ?string $utc ): string {
		$time = null === $utc ? false : strtotime( $utc . ' UTC' );
		if ( false === $time ) {
			return '';
		}
		/* translators: %s: a time span such as "5 minutes". */
		return sprintf( __( '%s ago', 'wp-shield-speed' ), human_time_diff( $time, time() ) );
	}

	/**
	 * A byte count as text ("12 KB").
	 *
	 * @param int $bytes Bytes.
	 */
	public static function size( int $bytes ): string {
		$text = size_format( $bytes );
		return false === $text ? '0 B' : $text;
	}

	/**
	 * Signed score change as text, e.g. "+4" or "−2".
	 *
	 * @param int|null $delta Score change.
	 */
	public static function format_delta( ?int $delta ): string {
		if ( null === $delta || 0 === $delta ) {
			return '—';
		}
		return $delta > 0 ? '+' . $delta : '−' . abs( $delta );
	}

	/**
	 * Open the page wrapper, heading and screen tabs.
	 *
	 * @param string $title Page heading.
	 * @param string $slug  Current screen slug.
	 */
	public static function open( string $title, string $slug ): void {
		echo '<div class="wrap wpss" id="wpss-app">';
		echo '<h1 class="wp-heading-inline">' . esc_html( $title ) . '</h1>';
		echo '<hr class="wp-header-end">';
		echo '<nav class="nav-tab-wrapper wpss-tabs" aria-label="' . esc_attr__( 'WP Shield & Speed sections', 'wp-shield-speed' ) . '">';
		foreach ( self::screens() as $screen => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
				esc_url( self::url( $screen ) ),
				$screen === $slug ? ' nav-tab-active' : '',
				$screen === $slug ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';
		echo '<div id="wpss-live" class="screen-reader-text" role="status" aria-live="polite"></div>';
	}

	/**
	 * Close the page wrapper.
	 */
	public static function close(): void {
		echo '</div>';
	}

	/**
	 * Print the hidden fields and nonce for an admin-post form.
	 *
	 * @param string $action  Action without the wpss_ prefix.
	 * @param string $return_to  Screen to return to.
	 * @param string $extra   Suffix appended to the nonce action (check id).
	 */
	public static function form_fields( string $action, string $return_to, string $extra = '' ): void {
		echo '<input type="hidden" name="action" value="' . esc_attr( 'wpss_' . $action ) . '">';
		echo '<input type="hidden" name="wpss_return" value="' . esc_attr( $return_to ) . '">';
		wp_nonce_field( 'wpss_' . $action . ( '' === $extra ? '' : '_' . $extra ) );
	}

	/**
	 * URL of admin-post.php.
	 */
	public static function post_url(): string {
		return admin_url( 'admin-post.php' );
	}

	/**
	 * A score ring with the number and grade in the middle.
	 *
	 * @param int|null    $score Score.
	 * @param string|null $grade Grade.
	 * @param string      $label Card label.
	 * @param string      $note  Small text under the label.
	 */
	public static function score_card( ?int $score, ?string $grade, string $label, string $note = '' ): void {
		$radius = 44;
		$circ   = 2 * M_PI * $radius;
		$filled = null === $score ? 0.0 : $circ * max( 0, min( 100, $score ) ) / 100;
		$class  = self::grade_class( $grade );

		echo '<div class="wpss-card wpss-score wpss-score--' . esc_attr( $class ) . '">';
		echo '<svg class="wpss-ring" viewBox="0 0 100 100" width="96" height="96" role="img" aria-label="' . esc_attr(
			null === $score
				/* translators: %s: card label. */
				? sprintf( __( '%s: no score yet', 'wp-shield-speed' ), $label )
				/* translators: 1: card label, 2: score, 3: grade. */
				: sprintf( __( '%1$s: score %2$d, grade %3$s', 'wp-shield-speed' ), $label, $score, (string) $grade )
		) . '">';
		echo '<circle class="wpss-ring__track" cx="50" cy="50" r="' . esc_attr( (string) $radius ) . '" fill="none" stroke-width="8"></circle>';
		printf(
			'<circle class="wpss-ring__value" cx="50" cy="50" r="%1$s" fill="none" stroke-width="8" stroke-linecap="round" stroke-dasharray="%2$s %3$s" transform="rotate(-90 50 50)"></circle>',
			esc_attr( (string) $radius ),
			esc_attr( number_format( $filled, 2, '.', '' ) ),
			esc_attr( number_format( $circ, 2, '.', '' ) )
		);
		echo '<text x="50" y="54" text-anchor="middle" class="wpss-ring__text">' . esc_html( null === $score ? '—' : (string) $score ) . '</text>';
		echo '</svg>';
		echo '<div class="wpss-score__meta">';
		echo '<span class="wpss-score__label">' . esc_html( $label ) . '</span>';
		echo '<span class="wpss-grade wpss-grade--' . esc_attr( $class ) . '">' . esc_html( $grade ?? '—' ) . '</span>';
		if ( '' !== $note ) {
			echo '<span class="wpss-score__note">' . esc_html( $note ) . '</span>';
		}
		echo '</div></div>';
	}

	/**
	 * A tiny trend line of scores, oldest first.
	 *
	 * @param int[] $scores Scores.
	 */
	public static function sparkline( array $scores ): void {
		$scores = array_values( array_map( 'intval', $scores ) );
		$count  = count( $scores );
		if ( $count < 2 ) {
			echo '<p class="wpss-muted">' . esc_html__( 'The trend appears after two scans.', 'wp-shield-speed' ) . '</p>';
			return;
		}
		$width  = 240;
		$height = 56;
		$points = array();
		foreach ( $scores as $i => $score ) {
			$x        = round( $i * ( $width / ( $count - 1 ) ), 1 );
			$y        = round( $height - 4 - ( max( 0, min( 100, $score ) ) / 100 ) * ( $height - 8 ), 1 );
			$points[] = $x . ',' . $y;
		}
		printf(
			'<svg class="wpss-spark" viewBox="0 0 %1$d %2$d" width="%1$d" height="%2$d" role="img" aria-label="%3$s"><polyline fill="none" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" points="%4$s"></polyline></svg>',
			(int) $width,
			(int) $height,
			/* translators: 1: first score, 2: last score, 3: number of scans. */
			esc_attr( sprintf( __( 'Score trend: from %1$d to %2$d over %3$d scans', 'wp-shield-speed' ), $scores[0], $scores[ $count - 1 ], $count ) ),
			esc_attr( implode( ' ', $points ) )
		);
	}

	/**
	 * A severity or status badge.
	 *
	 * @param string $kind  severity or status.
	 * @param string $value Slug (critical, fail, ...).
	 * @param string $label Visible text.
	 */
	public static function badge( string $kind, string $value, string $label ): void {
		printf(
			'<span class="wpss-badge wpss-badge--%1$s-%2$s" data-wpss-%1$s>%3$s</span>',
			esc_attr( $kind ),
			esc_attr( $value ),
			esc_html( $label )
		);
	}

	/**
	 * Scan types offered in selects: slug => label.
	 *
	 * @return array<string, string>
	 */
	public static function scan_types(): array {
		$out = array();
		foreach ( ScanEngine::TYPES as $type ) {
			$out[ $type ] = self::type_label( $type );
		}
		return $out;
	}

	/**
	 * Capability needed to use the screens.
	 */
	public static function capability(): string {
		return RestController::capability();
	}
}
