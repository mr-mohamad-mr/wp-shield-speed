<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Meta;

use PHPUnit\Framework\TestCase;

/**
 * Keeps readme.txt and the plugin header consistent (WordPress.org Plugin Directory guidelines).
 */
final class ReadmeTest extends TestCase {

	private static function root(): string {
		return dirname( __DIR__, 3 );
	}

	/**
	 * @return array<string, string>
	 */
	private static function headers( string $text ): array {
		$out = array();
		foreach ( preg_split( '/\R/', $text ) ?: array() as $line ) {
			if ( preg_match( '/^\s*\*?\s*([A-Za-z][A-Za-z ]+):\s*(.+?)\s*$/', $line, $m ) ) {
				$out[ $m[1] ] = $m[2];
			}
		}
		return $out;
	}

	private static function readme(): string {
		return (string) file_get_contents( self::root() . '/readme.txt' );
	}

	public function test_readme_matches_plugin_header(): void {
		$plugin = self::headers( (string) file_get_contents( self::root() . '/wp-shield-speed.php' ) );
		$readme = self::headers( self::readme() );

		$this->assertSame( $plugin['Version'], $readme['Stable tag'] );
		$this->assertSame( $plugin['Requires at least'], $readme['Requires at least'] );
		$this->assertSame( $plugin['Requires PHP'], $readme['Requires PHP'] );
		$this->assertSame( $plugin['License'], $readme['License'] );
		$this->assertSame( $plugin['License URI'], $readme['License URI'] );
		$this->assertStringStartsWith( '=== ' . $plugin['Plugin Name'] . ' ===', self::readme() );
	}

	public function test_version_constant_matches_header(): void {
		$source = (string) file_get_contents( self::root() . '/wp-shield-speed.php' );
		$this->assertMatchesRegularExpression( "/define\\( 'WPSS_VERSION', '" . preg_quote( self::headers( $source )['Version'], '/' ) . "' \\);/", $source );
	}

	public function test_readme_follows_directory_limits(): void {
		$readme = self::readme();
		$tags   = array_map( 'trim', explode( ',', self::headers( $readme )['Tags'] ) );
		$this->assertLessThanOrEqual( 5, count( $tags ), 'WordPress.org shows at most five tags.' );
		$this->assertNotSame( 'trunk', self::headers( $readme )['Stable tag'] );

		$this->assertSame( 1, preg_match( '/^License URI: .+\R\R(.+)\R/m', $readme, $m ) );
		$this->assertLessThanOrEqual( 150, strlen( $m[1] ), 'The short description is cut at 150 characters.' );
	}

	public function test_every_release_has_a_changelog_entry_and_external_services_are_disclosed(): void {
		$readme = self::readme();
		$this->assertStringContainsString( '= ' . self::headers( $readme )['Stable tag'] . ' =', $readme );
		$this->assertStringContainsString( '= External services =', $readme );
		$this->assertStringContainsString( 'api.wordpress.org/core/checksums', $readme );
	}
}
