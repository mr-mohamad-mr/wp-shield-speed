<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Meta;

use PHPUnit\Framework\TestCase;
use WPShieldSpeed\Admin\Ui;

/**
 * Keeps the WordPress Playground blueprint valid against the rules of the
 * Blueprint schema that are easy to get wrong, and in step with the plugin.
 */
final class BlueprintTest extends TestCase {

	/**
	 * @return array<string, mixed>
	 */
	private static function blueprint(): array {
		$data = json_decode( (string) file_get_contents( dirname( __DIR__, 3 ) . '/blueprint.json' ), true, 32, JSON_THROW_ON_ERROR );
		self::assertIsArray( $data );
		return $data;
	}

	public function test_uses_the_published_schema_and_only_documented_top_level_keys(): void {
		$bp = self::blueprint();
		$this->assertSame( 'https://playground.wordpress.net/blueprint-schema.json', $bp['$schema'] );
		$allowed = array( '$schema', 'landingPage', 'meta', 'preferredVersions', 'features', 'extraLibraries', 'constants', 'plugins', 'siteOptions', 'login', 'steps' );
		$this->assertSame( array(), array_diff( array_keys( $bp ), $allowed ) );
		$this->assertSame( array(), array_diff( array_keys( $bp['features'] ?? array() ), array( 'networking', 'intl' ) ) );
		$this->assertNotEmpty( $bp['meta']['title'] );
		$this->assertSame( 'Mamad Mirza', $bp['meta']['author'] );
	}

	public function test_php_version_meets_the_plugin_minimum(): void {
		$php = self::blueprint()['preferredVersions']['php'];
		$this->assertMatchesRegularExpression( '/^\d\.\d$/', $php, 'major.minor only' );
		$this->assertTrue( version_compare( $php, '8.1', '>=' ) );
	}

	public function test_installs_this_repository_into_the_right_folder(): void {
		$install = self::blueprint()['steps'][1];
		$this->assertSame( 'installPlugin', $install['step'] );
		$this->assertArrayNotHasKey( 'pluginZipFile', $install, 'deprecated key' );
		$this->assertSame( 'git:directory', $install['pluginData']['resource'] );
		$this->assertSame( 'https://github.com/mr-mohamad-mr/wp-shield-speed', $install['pluginData']['url'] );
		$this->assertArrayHasKey( 'refType', $install['pluginData'], 'a branch ref needs refType' );
		$this->assertSame( 'wp-shield-speed', $install['options']['targetFolderName'] );
		$this->assertTrue( $install['options']['activate'] );
	}

	public function test_lands_on_the_dashboard_with_demo_data(): void {
		$bp = self::blueprint();
		$this->assertSame( '/wp-admin/admin.php?page=' . Ui::SLUG_OVERVIEW, $bp['landingPage'] );
		$steps = array_column( $bp['steps'], 'step' );
		$this->assertSame( 'login', $steps[0] );
		$this->assertContains( 'wp-cli', $steps, 'step name is wp-cli, not cli' );
		$cli = array_values( array_filter( $bp['steps'], static fn( array $s ): bool => 'wp-cli' === $s['step'] ) )[0];
		$this->assertStringStartsWith( 'wp shield demo seed', $cli['command'] );
	}
}
