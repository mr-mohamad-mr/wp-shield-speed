<?php
/**
 * Findings table shared by the Findings and History detail screens.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Admin\Pages;

use WPShieldSpeed\Admin\Ui;
use WPShieldSpeed\Scan\Finding;

/**
 * Renders findings; optionally with fix / undo forms.
 */
final class FindingsTable {

	/**
	 * Print the rows.
	 *
	 * @param Finding[] $findings    Findings.
	 * @param bool      $interactive Whether to show fix / undo forms.
	 * @param string    $return_to      Screen slug the forms return to.
	 * @param string    $highlight   Check id to highlight.
	 */
	public static function render( array $findings, bool $interactive, string $return_to, string $highlight = '' ): void {
		if ( array() === $findings ) {
			echo '<p class="wpss-muted">' . esc_html__( 'No findings match.', 'wp-shield-speed' ) . '</p>';
			return;
		}

		echo '<ul class="wpss-findings">';
		foreach ( $findings as $finding ) {
			self::row( $finding, $interactive, $return_to, $finding->check_id === $highlight );
		}
		echo '</ul>';
	}

	/**
	 * Print one row.
	 *
	 * @param Finding $finding     Finding.
	 * @param bool    $interactive Show forms.
	 * @param string  $return_to      Return screen.
	 * @param bool    $highlight   Highlight the row.
	 */
	private static function row( Finding $finding, bool $interactive, string $return_to, bool $highlight ): void {
		$problem = $finding->status->is_problem();
		printf(
			'<li class="wpss-finding%1$s" id="%2$s" data-check-id="%3$s" data-status="%4$s" data-fixable="%5$s">',
			$highlight ? ' wpss-finding--highlight' : '',
			esc_attr( 'check-' . $finding->check_id ),
			esc_attr( $finding->check_id ),
			esc_attr( $finding->status->value ),
			$finding->fixable ? '1' : '0'
		);
		echo '<div class="wpss-finding__head">';
		Ui::badge( 'status', $finding->status->value, Ui::status_label( $finding->status ) );
		echo ' ';
		Ui::badge( 'severity', $finding->severity->value, Ui::severity_label( $finding->severity ) );
		// The id lets every "Fix it" / "Undo fix" button say which check it acts on.
		echo '<h3 class="wpss-finding__title" id="' . esc_attr( self::title_id( $finding ) ) . '">' . esc_html( $finding->title ) . '</h3>';
		echo '<span class="wpss-finding__cat">' . esc_html( Ui::category_label( $finding->category ) ) . '</span>';
		echo '</div>';
		echo '<p class="wpss-finding__message">' . esc_html( $finding->message ) . '</p>';

		if ( $interactive && $finding->fixable ) {
			echo '<div class="wpss-finding__actions">';
			self::action_form( $finding, 'fix', __( 'Fix it', 'wp-shield-speed' ), 'button button-primary', ! $problem, $return_to );
			self::action_form( $finding, 'revert', __( 'Undo fix', 'wp-shield-speed' ), 'button', $problem, $return_to );
			echo '</div>';
		}
		echo '</li>';
	}

	/**
	 * One fix / undo form.
	 *
	 * @param Finding $finding Finding.
	 * @param string  $action  fix or revert.
	 * @param string  $label   Button label.
	 * @param string  $classes Button classes.
	 * @param bool    $hidden  Whether the form starts hidden.
	 * @param string  $return_to  Return screen.
	 */
	private static function action_form( Finding $finding, string $action, string $label, string $classes, bool $hidden, string $return_to ): void {
		printf(
			'<form method="post" action="%1$s" class="wpss-inline-form" data-wpss-rest="%2$s" data-wpss-kind="%3$s"%4$s>',
			esc_url( Ui::post_url() ),
			esc_attr( 'checks/' . $finding->check_id . '/' . $action ),
			esc_attr( $action ),
			$hidden ? ' hidden' : ''
		);
		Ui::form_fields( $action, $return_to, $finding->check_id );
		echo '<input type="hidden" name="check_id" value="' . esc_attr( $finding->check_id ) . '">';
		printf(
			'<button type="submit" class="%1$s" data-wpss-busy="%2$s" aria-describedby="%4$s">%3$s</button>',
			esc_attr( $classes ),
			esc_attr__( 'Working…', 'wp-shield-speed' ),
			esc_html( $label ),
			esc_attr( self::title_id( $finding ) )
		);
		echo '</form>';
	}

	/**
	 * Element id of a finding's title.
	 *
	 * @param Finding $finding Finding.
	 */
	private static function title_id( Finding $finding ): string {
		return 'check-' . $finding->check_id . '-title';
	}
}
