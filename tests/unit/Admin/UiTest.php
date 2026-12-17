<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Admin;

use Brain\Monkey\Functions;
use WPShieldSpeed\Admin\Ui;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Tests\Unit\TestCase;

final class UiTest extends TestCase {

	public function test_screens_and_validation(): void {
		$this->assertSame(
			array( 'wp-shield-speed', 'wpss-findings', 'wpss-history', 'wpss-tools', 'wpss-settings' ),
			array_keys( Ui::screens() )
		);
		$this->assertTrue( Ui::is_screen( 'wpss-tools' ) );
		$this->assertFalse( Ui::is_screen( 'options-general' ) );
		$this->assertFalse( Ui::is_screen( '' ) );
	}

	public function test_url_falls_back_to_overview_for_unknown_slug(): void {
		Functions\when( 'admin_url' )->alias( fn( $path ) => 'https://example.test/wp-admin/' . $path );
		Functions\when( 'add_query_arg' )->alias( fn( $args, $url ) => $url . '?' . http_build_query( $args ) );

		$this->assertSame( 'https://example.test/wp-admin/admin.php?page=wpss-history&scan=7', Ui::url( 'wpss-history', array( 'scan' => 7 ) ) );
		$this->assertSame( 'https://example.test/wp-admin/admin.php?page=wp-shield-speed', Ui::url( 'evil-page' ) );
	}

	public function test_every_enum_case_has_a_label(): void {
		foreach ( Severity::cases() as $severity ) {
			$this->assertNotSame( '', Ui::severity_label( $severity ) );
		}
		foreach ( Status::cases() as $status ) {
			$this->assertNotSame( '', Ui::status_label( $status ) );
		}
		$this->assertSame( 'Security', Ui::category_label( 'security' ) );
		$this->assertSame( 'Custom', Ui::category_label( 'custom' ) );
		$this->assertSame( array( 'full', 'security', 'performance' ), array_keys( Ui::scan_types() ) );
		$this->assertSame( 'Scheduled', Ui::trigger_label( 'cron' ) );
		$this->assertSame( 'Odd', Ui::trigger_label( 'odd' ) );
	}

	/**
	 * @dataProvider grades
	 */
	public function test_grade_mapping( ?int $score, ?string $grade, string $class ): void {
		$this->assertSame( $grade, Ui::grade_for( $score ) );
		$this->assertSame( $class, Ui::grade_class( $grade ) );
	}

	public static function grades(): array {
		return array(
			'none' => array( null, null, 'none' ),
			'A'    => array( 95, 'A', 'good' ),
			'B'    => array( 82, 'B', 'ok' ),
			'C'    => array( 71, 'C', 'warn' ),
			'D'    => array( 60, 'D', 'warn' ),
			'F'    => array( 12, 'F', 'bad' ),
		);
	}

	public function test_delta_formatting(): void {
		$this->assertSame( '+4', Ui::format_delta( 4 ) );
		$this->assertSame( '−3', Ui::format_delta( -3 ) );
		$this->assertSame( '—', Ui::format_delta( 0 ) );
		$this->assertSame( '—', Ui::format_delta( null ) );
	}

	public function test_size_never_returns_false(): void {
		Functions\when( 'size_format' )->alias( fn( $b ) => $b < 0 ? false : $b . ' B' );
		$this->assertSame( '12 B', Ui::size( 12 ) );
		$this->assertSame( '0 B', Ui::size( -1 ) );
	}

	public function test_score_card_without_score_shows_placeholder(): void {
		ob_start();
		Ui::score_card( null, null, 'Overall' );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Overall: no score yet', $html );
		$this->assertStringContainsString( 'wpss-score--none', $html );
		$this->assertStringContainsString( 'stroke-dasharray="0.00 ', $html );
	}

	public function test_score_card_fills_ring_in_proportion_and_clamps(): void {
		ob_start();
		Ui::score_card( 50, 'D', 'Security', 'note' );
		$half = (string) ob_get_clean();
		$circ = number_format( 2 * M_PI * 44, 2, '.', '' );
		$this->assertStringContainsString( 'stroke-dasharray="' . number_format( 2 * M_PI * 44 / 2, 2, '.', '' ) . ' ' . $circ . '"', $half );
		$this->assertStringContainsString( 'Security: score 50, grade D', $half );
		$this->assertStringContainsString( 'wpss-score__note">note', $half );

		ob_start();
		Ui::score_card( 250, 'A', 'x' );
		$this->assertStringContainsString( 'stroke-dasharray="' . $circ . ' ' . $circ . '"', (string) ob_get_clean(), 'scores above 100 are clamped' );
	}

	public function test_score_card_escapes_labels(): void {
		ob_start();
		Ui::score_card( 80, 'B', '<img src=x onerror=alert(1)>' );
		$html = (string) ob_get_clean();
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringContainsString( '&lt;img', $html );
	}

	public function test_sparkline_needs_two_points(): void {
		ob_start();
		Ui::sparkline( array( 80 ) );
		$this->assertStringContainsString( 'after two scans', (string) ob_get_clean() );

		ob_start();
		Ui::sparkline( array( 0, 100, 50 ) );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'points="0,52 120,4 240,28"', $html );
		$this->assertStringContainsString( 'from 0 to 50 over 3 scans', $html );
	}

	public function test_badge_escapes_and_carries_data_attribute(): void {
		ob_start();
		Ui::badge( 'status', 'fail', 'Failed <b>' );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'wpss-badge--status-fail', $html );
		$this->assertStringContainsString( 'data-wpss-status', $html );
		$this->assertStringContainsString( 'Failed &lt;b&gt;', $html );
	}

	public function test_ago_and_datetime_handle_empty_values(): void {
		$this->assertSame( '—', Ui::format_datetime( null ) );
		$this->assertSame( '', Ui::ago( null ) );
		$this->assertSame( '', Ui::ago( 'not a date' ) );
	}
}
