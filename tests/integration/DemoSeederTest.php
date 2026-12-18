<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Integration;

use WPShieldSpeed\Admin\Pages\HistoryPage;
use WPShieldSpeed\Checks\CheckRegistry;
use WPShieldSpeed\Core\Lifecycle;
use WPShieldSpeed\Database\Schema;
use WPShieldSpeed\Demo\DemoSeeder;
use WPShieldSpeed\Plugin;
use WPShieldSpeed\Scan\ScanEngine;
use WPShieldSpeed\Scan\ScanStore;

/**
 * The demo seeder against the real registry and the real custom tables.
 */
final class DemoSeederTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Lifecycle::activate();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
	}

	public function tear_down(): void {
		$_GET = array();
		parent::tear_down();
	}

	private function seeder(): DemoSeeder {
		return Plugin::instance()->container()->get( DemoSeeder::class );
	}

	private function store(): ScanStore {
		return Plugin::instance()->container()->get( ScanStore::class );
	}

	private function count_rows( string $table ): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB
	}

	public function test_every_check_in_the_story_exists(): void {
		$story    = ( new \ReflectionClassConstant( DemoSeeder::class, 'STORY' ) )->getValue();
		$registry = Plugin::instance()->container()->get( CheckRegistry::class );
		foreach ( array_keys( $story ) as $id ) {
			$this->assertTrue( $registry->has( $id ), "Demo story names unknown check {$id}" );
		}
		foreach ( $story as $id => $letters ) {
			$this->assertSame( DemoSeeder::MAX_SCANS, strlen( $letters ), "Story for {$id} must cover every scan" );
			$this->assertMatchesRegularExpression( '/^[pwf]+$/', $letters );
		}
	}

	public function test_seed_stores_a_full_history_that_improves(): void {
		$ids = $this->seeder()->seed();
		$this->assertCount( 8, $ids );

		$page = $this->store()->paginate( 1, 20 );
		$this->assertSame( 8, $page['total'] );
		$this->assertSame( 'demo', $page['items'][0]['trigger'] );

		$first = $this->store()->find( $ids[0] );
		$last  = $this->store()->find( $ids[7] );
		$this->assertLessThan( $last['score'], $first['score'] );
		$this->assertSame( 'A', $last['grade'] );
		$this->assertCount( 22, $this->store()->findings( $ids[0] ) );
		$this->assertSame( 22 * 8, $this->count_rows( Plugin::instance()->container()->get( Schema::class )->findings_table() ) );
	}

	public function test_history_screen_renders_the_sample_scans(): void {
		$this->seeder()->seed();

		ob_start();
		Plugin::instance()->container()->get( HistoryPage::class )->render();
		$html = (string) ob_get_clean();

		$this->assertSame( 8, substr_count( $html, '>View</a>' ) );
	}

	public function test_clear_removes_sample_scans_and_findings_but_keeps_real_ones(): void {
		$schema = Plugin::instance()->container()->get( Schema::class );
		$real   = Plugin::instance()->container()->get( ScanEngine::class )->run( 'security', 'manual' );
		$real_findings = $this->count_rows( $schema->findings_table() );

		$this->seeder()->seed( 5 );
		$this->assertSame( 5, $this->seeder()->clear() );

		$this->assertSame( 1, $this->count_rows( $schema->scans_table() ) );
		$this->assertSame( $real_findings, $this->count_rows( $schema->findings_table() ) );
		$this->assertNotNull( $this->store()->find( $real->id ) );
		$this->assertSame( 0, $this->seeder()->clear() );
	}
}
