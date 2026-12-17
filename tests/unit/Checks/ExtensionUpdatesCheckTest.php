<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Checks;

use Brain\Monkey\Functions;
use WPShieldSpeed\Checks\Security\ExtensionUpdatesCheck;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Tests\Unit\TestCase;

final class ExtensionUpdatesCheckTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( '_n' )->alias( fn( $single, $plural, $n ) => 1 === $n ? $single : $plural );
	}

	public function test_rejects_unknown_kind(): void {
		$this->expectException( \InvalidArgumentException::class );
		new ExtensionUpdatesCheck( 'widgets' );
	}

	public function test_ids_differ_by_kind(): void {
		$this->assertSame( 'plugin_updates', ( new ExtensionUpdatesCheck( 'plugins' ) )->id() );
		$this->assertSame( 'theme_updates', ( new ExtensionUpdatesCheck( 'themes' ) )->id() );
	}

	public function test_skipped_without_update_data(): void {
		$this->assertSame( Status::SKIPPED, ( new ExtensionUpdatesCheck( 'plugins' ) )->run()->status );
	}

	public function test_passes_when_nothing_to_update(): void {
		$this->transients['s:update_plugins'] = (object) array(
			'last_checked' => 1,
			'response'     => array(),
		);
		$this->assertSame( Status::PASS, ( new ExtensionUpdatesCheck( 'plugins' ) )->run()->status );
	}

	public function test_lists_outdated_plugins_with_versions(): void {
		$this->transients['s:update_plugins'] = (object) array(
			'last_checked' => 1,
			'checked'      => array( 'akismet/akismet.php' => '5.0' ),
			'response'     => array(
				'akismet/akismet.php' => (object) array(
					'slug'        => 'akismet',
					'new_version' => '5.3',
				),
			),
		);
		$result = ( new ExtensionUpdatesCheck( 'plugins' ) )->run();
		$this->assertSame( Status::FAIL, $result->status );
		$this->assertSame( Severity::MEDIUM, $result->severity );
		$this->assertSame(
			array(
				array(
					'name'        => 'akismet',
					'current'     => '5.0',
					'new_version' => '5.3',
				),
			),
			$result->data['items']
		);
		$this->assertStringContainsString( '1 plugin has', $result->message );
	}

	public function test_three_or_more_themes_is_high(): void {
		$response = array();
		foreach ( array( 'one', 'two', 'three' ) as $theme ) {
			$response[ $theme ] = array( 'new_version' => '2.0' );
		}
		$this->transients['s:update_themes'] = (object) array(
			'last_checked' => 1,
			'response'     => $response,
		);
		$result = ( new ExtensionUpdatesCheck( 'themes' ) )->run();
		$this->assertSame( Severity::HIGH, $result->severity );
		$this->assertSame( 'one', $result->data['items'][0]['name'] );
		$this->assertStringContainsString( '3 themes have', $result->message );
	}
}
