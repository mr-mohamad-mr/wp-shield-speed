<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Admin;

use Brain\Monkey\Functions;
use WPShieldSpeed\Admin\SettingsPage;
use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\TestCase;

final class SettingsPageTest extends TestCase {

	private Options $options;
	private SettingsPage $page;

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'checked' )->alias( fn( $a, $b = true, $echo = true ) => $a === $b ? ' checked="checked"' : '' );
		Functions\when( 'selected' )->alias( fn( $a, $b = true, $echo = true ) => $a === $b ? ' selected="selected"' : '' );
		Functions\when( 'esc_textarea' )->alias( fn( $t ) => htmlspecialchars( (string) $t, ENT_QUOTES ) );
		$this->options = new Options();
		$this->page    = new SettingsPage( $this->options );
	}

	public function test_every_setting_has_exactly_one_field(): void {
		$this->assertEqualsCanonicalizing( Options::keys(), array_keys( SettingsPage::fields() ) );
	}

	public function test_every_field_belongs_to_a_known_section_with_a_label(): void {
		foreach ( SettingsPage::fields() as $key => $field ) {
			$this->assertArrayHasKey( $field[0], SettingsPage::sections(), $key );
			$this->assertNotSame( '', $field[1], $key );
		}
		foreach ( SettingsPage::sections() as $id => $section ) {
			$used = array_filter( SettingsPage::fields(), static fn( $f ) => $f[0] === $id );
			$this->assertNotEmpty( $used, "section {$id} has no fields" );
		}
	}

	public function test_every_enum_choice_has_a_label(): void {
		foreach ( Options::keys() as $key ) {
			$def = Options::definition( $key );
			if ( 'enum' !== $def['type'] ) {
				continue;
			}
			foreach ( $def['choices'] as $choice ) {
				$this->assertArrayHasKey( $choice, SettingsPage::choice_labels()[ $key ] ?? array(), "{$key}={$choice}" );
			}
		}
	}

	public function test_field_ids_are_valid_dom_ids(): void {
		foreach ( Options::keys() as $key ) {
			$this->assertMatchesRegularExpression( '/^[a-z_]+$/', SettingsPage::field_id( $key ) );
		}
	}

	public function test_form_submission_treats_missing_checkboxes_as_off(): void {
		$clean = $this->page->sanitize(
			array(
				SettingsPage::FORM_MARKER   => '1',
				'hardening.disallow_file_edit' => '1',
				'login.max_attempts'        => '9',
				'scan.schedule'             => 'weekly',
				// login.limit_attempts (default true) and assets.lazy_load (default true) are unchecked.
			)
		);
		$this->assertTrue( $clean['hardening.disallow_file_edit'] );
		$this->assertFalse( $clean['login.limit_attempts'], 'unchecked box turns a default-on option off' );
		$this->assertFalse( $clean['assets.lazy_load'] );
		$this->assertFalse( $clean['cache.enabled'] );
		$this->assertSame( 9, $clean['login.max_attempts'] );
		$this->assertSame( 'weekly', $clean['scan.schedule'] );
		$this->assertArrayNotHasKey( SettingsPage::FORM_MARKER, $clean );
	}

	public function test_programmatic_updates_keep_false_values(): void {
		// Options::update() passes a full array with real booleans and no form marker.
		$clean = $this->page->sanitize(
			array_merge(
				Options::defaults(),
				array(
					'login.limit_attempts' => false,
					'assets.lazy_load'     => true,
					'cache.enabled'        => true,
				)
			)
		);
		$this->assertFalse( $clean['login.limit_attempts'] );
		$this->assertTrue( $clean['assets.lazy_load'] );
		$this->assertTrue( $clean['cache.enabled'] );
	}

	public function test_form_submission_rejects_invalid_values(): void {
		$clean = $this->page->sanitize(
			array(
				SettingsPage::FORM_MARKER => '1',
				'login.max_attempts'      => '99999',
				'scan.schedule'           => 'every-second',
				'heartbeat.mode'          => '<script>',
				'cache.exclude_paths'     => "/cart\n/a b<script>\n\n/shop/*",
				'cache.enabled'           => 'yes please',
			)
		);
		$this->assertSame( 50, $clean['login.max_attempts'], 'clamped to the schema maximum' );
		$this->assertSame( 'daily', $clean['scan.schedule'] );
		$this->assertSame( 'default', $clean['heartbeat.mode'] );
		$this->assertSame( array( '/cart', '/abscript', '/shop/*' ), $clean['cache.exclude_paths'] );
		$this->assertFalse( $clean['cache.enabled'], 'only the exact value 1 counts as checked' );
	}

	public function test_sanitize_ignores_non_array_input(): void {
		$this->options->set( 'cache.enabled', true );
		$this->assertTrue( $this->page->sanitize( 'garbage' )['cache.enabled'] );
	}

	public function test_render_field_for_each_type(): void {
		$this->options->update(
			array(
				'cache.enabled'       => true,
				'login.max_attempts'  => 7,
				'scan.schedule'       => 'weekly',
				'cache.exclude_paths' => array( '/a', '/b' ),
			)
		);

		$html = $this->field( 'cache.enabled' );
		$this->assertStringContainsString( 'type="checkbox"', $html );
		$this->assertStringContainsString( 'name="wpss_settings[cache.enabled]"', $html );
		$this->assertStringContainsString( 'checked="checked"', $html );

		$html = $this->field( 'login.max_attempts' );
		$this->assertStringContainsString( 'type="number"', $html );
		$this->assertStringContainsString( 'value="7"', $html );
		$this->assertStringContainsString( 'min="1" max="50"', $html );

		$html = $this->field( 'scan.schedule' );
		$this->assertStringContainsString( '<option value="weekly" selected="selected">Weekly</option>', $html );
		$this->assertSame( 5, substr_count( $html, '<option' ) );

		$html = $this->field( 'cache.exclude_paths' );
		$this->assertStringContainsString( "/a\n/b</textarea>", $html );
	}

	public function test_render_field_prints_help_text_escaped(): void {
		ob_start();
		$this->page->render_field(
			array(
				'key'  => 'cache.enabled',
				'help' => 'Use <b>care</b>',
			)
		);
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Use &lt;b&gt;care&lt;/b&gt;', $html );
	}

	public function test_render_field_ignores_unknown_keys(): void {
		ob_start();
		$this->page->render_field(
			array(
				'key'  => 'nope',
				'help' => 'x',
			)
		);
		$this->assertSame( '', (string) ob_get_clean() );
	}

	private function field( string $key ): string {
		ob_start();
		$this->page->render_field(
			array(
				'key'  => $key,
				'help' => '',
			)
		);
		return (string) ob_get_clean();
	}
}
