<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Integration;

use WPShieldSpeed\Performance\DbCleaner;

/**
 * Database statistics and cleanup on real tables.
 */
final class DbCleanerTest extends \WP_UnitTestCase {

	public function test_counts_and_cleans_each_item(): void {
		global $wpdb;
		$cleaner = new DbCleaner();
		$base    = $cleaner->stats();

		$post = self::factory()->post->create();
		wp_update_post(
			array(
				'ID'           => $post,
				'post_content' => 'v2',
			)
		);
		wp_update_post(
			array(
				'ID'           => $post,
				'post_content' => 'v3',
			)
		);
		self::factory()->post->create( array( 'post_status' => 'auto-draft' ) );
		self::factory()->post->create( array( 'post_status' => 'trash' ) );
		self::factory()->comment->create_many( 2, array( 'comment_approved' => 'spam' ) );
		self::factory()->comment->create( array( 'comment_approved' => 'trash' ) );
		set_transient( 'wpss_test_expired', 'x', 60 );
		update_option( '_transient_timeout_wpss_test_expired', time() - 10 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			$wpdb->postmeta,
			array(
				'post_id'    => 99999999,
				'meta_key'   => 'orphan', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value' => 'x', // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);

		$stats = $cleaner->stats();
		$this->assertSame( $base['revisions'] + 2, $stats['revisions'] );
		$this->assertSame( $base['auto_drafts'] + 1, $stats['auto_drafts'] );
		$this->assertSame( $base['trashed_posts'] + 1, $stats['trashed_posts'] );
		$this->assertSame( $base['spam_comments'] + 2, $stats['spam_comments'] );
		$this->assertSame( $base['trashed_comments'] + 1, $stats['trashed_comments'] );
		$this->assertGreaterThanOrEqual( 1, $stats['expired_transients'] );
		$this->assertSame( $base['orphan_postmeta'] + 1, $stats['orphan_postmeta'] );

		$done = $cleaner->clean( DbCleaner::ITEMS );
		$this->assertSame( DbCleaner::ITEMS, array_keys( $done ) );
		$this->assertSame( $stats['revisions'], $done['revisions'] );
		$this->assertSame( $stats['spam_comments'], $done['spam_comments'] );
		$this->assertGreaterThanOrEqual( 1, $done['orphan_postmeta'] );

		$after = $cleaner->stats();
		foreach ( DbCleaner::ITEMS as $item ) {
			$this->assertSame( 0, $after[ $item ], $item );
		}
		$this->assertNotNull( get_post( $post ), 'published content is untouched' );
	}

	public function test_unknown_items_are_ignored(): void {
		$this->assertSame( array(), ( new DbCleaner() )->clean( array( 'users', 'options' ) ) );
	}

	public function test_autoload_report(): void {
		update_option( 'wpss_big_autoload', str_repeat( 'x', 50000 ), true );
		$report = ( new DbCleaner() )->autoload_report();
		$this->assertGreaterThan( 50000, $report['bytes'] );
		$this->assertContains( 'wpss_big_autoload', array_column( $report['largest'], 'name' ) );
	}
}
