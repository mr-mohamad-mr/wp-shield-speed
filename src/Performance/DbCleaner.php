<?php
/**
 * Database bloat statistics and cleanup.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Performance;

/**
 * Counts and removes revisions, auto-drafts, trash, spam, expired transients and
 * orphaned post meta, and reports the size of autoloaded options.
 *
 * Deletions go through core functions (wp_delete_post, wp_delete_comment) so
 * hooks fire and related rows are cleaned, in bounded batches.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery
 */
class DbCleaner {

	public const ITEMS = array( 'revisions', 'auto_drafts', 'trashed_posts', 'spam_comments', 'trashed_comments', 'expired_transients', 'orphan_postmeta' );

	public const BATCH = 500;

	/**
	 * Counts for every cleanup item.
	 *
	 * @return array<string, int>
	 */
	public function stats(): array {
		global $wpdb;
		$now = time();

		return array(
			'revisions'          => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" ),
			'auto_drafts'        => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft'" ),
			'trashed_posts'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash'" ),
			'spam_comments'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'spam'" ),
			'trashed_comments'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'trash'" ),
			'expired_transients' => (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d",
					$wpdb->esc_like( '_transient_timeout_' ) . '%',
					$now
				)
			),
			'orphan_postmeta'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL" ),
		);
	}

	/**
	 * Clean the given items. Unknown items are ignored.
	 *
	 * @param string[] $items Items from ITEMS.
	 * @return array<string, int> Rows removed per item.
	 */
	public function clean( array $items ): array {
		global $wpdb;
		$done = array();

		foreach ( array_values( array_intersect( self::ITEMS, $items ) ) as $item ) {
			switch ( $item ) {
				case 'revisions':
					$done[ $item ] = $this->delete_posts( 'post_type', 'revision' );
					break;
				case 'auto_drafts':
					$done[ $item ] = $this->delete_posts( 'post_status', 'auto-draft' );
					break;
				case 'trashed_posts':
					$done[ $item ] = $this->delete_posts( 'post_status', 'trash' );
					break;
				case 'spam_comments':
					$done[ $item ] = $this->delete_comments( 'spam' );
					break;
				case 'trashed_comments':
					$done[ $item ] = $this->delete_comments( 'trash' );
					break;
				case 'expired_transients':
					$before = $this->stats()['expired_transients'];
					delete_expired_transients( true );
					$done[ $item ] = max( 0, $before - $this->stats()['expired_transients'] );
					break;
				case 'orphan_postmeta':
					$done[ $item ] = (int) $wpdb->query(
						$wpdb->prepare(
							// Multi-table DELETE cannot take LIMIT, so select a bounded id list in a derived table.
							"DELETE FROM {$wpdb->postmeta} WHERE meta_id IN ( SELECT meta_id FROM ( SELECT pm.meta_id FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL LIMIT %d ) AS orphans )",
							self::BATCH * 10
						)
					);
					break;
			}
		}

		/**
		 * Fires after a database cleanup.
		 *
		 * @param array<string, int> $done Rows removed per item.
		 */
		do_action( 'wpss_db_cleaned', $done );
		return $done;
	}

	/**
	 * Size of autoloaded options and the ten largest.
	 *
	 * @return array{bytes: int, count: int, largest: list<array{name: string, bytes: int}>}
	 */
	public function autoload_report(): array {
		global $wpdb;
		$values       = function_exists( 'wp_autoload_values_to_autoload' ) ? wp_autoload_values_to_autoload() : array( 'yes' );
		$values       = array_values( array_map( 'strval', (array) $values ) );
		$placeholders = implode( ', ', array_fill( 0, count( $values ), '%s' ) );

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders built from a fixed list.
		$totals = $wpdb->get_row(
			$wpdb->prepare( "SELECT COUNT(*) AS c, COALESCE(SUM(LENGTH(option_value)), 0) AS b FROM {$wpdb->options} WHERE autoload IN ({$placeholders})", ...$values ),
			ARRAY_A
		);
		$rows   = $wpdb->get_results(
			$wpdb->prepare( "SELECT option_name, LENGTH(option_value) AS b FROM {$wpdb->options} WHERE autoload IN ({$placeholders}) ORDER BY b DESC LIMIT 10", ...$values ),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$largest = array();
		foreach ( (array) $rows as $row ) {
			$largest[] = array(
				'name'  => (string) $row['option_name'],
				'bytes' => (int) $row['b'],
			);
		}

		return array(
			'bytes'   => (int) ( $totals['b'] ?? 0 ),
			'count'   => (int) ( $totals['c'] ?? 0 ),
			'largest' => $largest,
		);
	}

	/**
	 * Permanently delete posts with a given type or status, one batch.
	 *
	 * @param string $column post_type or post_status.
	 * @param string $value  Value to match.
	 */
	private function delete_posts( string $column, string $value ): int {
		global $wpdb;
		if ( 'post_type' === $column ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s LIMIT %d", $value, self::BATCH ) );
		} else {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = %s LIMIT %d", $value, self::BATCH ) );
		}
		$deleted = 0;
		foreach ( $ids as $id ) {
			if ( wp_delete_post( (int) $id, true ) ) {
				++$deleted;
			}
		}
		return $deleted;
	}

	/**
	 * Permanently delete comments with a status, one batch.
	 *
	 * @param string $status spam or trash.
	 */
	private function delete_comments( string $status ): int {
		global $wpdb;
		$ids     = $wpdb->get_col( $wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_approved = %s LIMIT %d", $status, self::BATCH ) );
		$deleted = 0;
		foreach ( $ids as $id ) {
			if ( wp_delete_comment( (int) $id, true ) ) {
				++$deleted;
			}
		}
		return $deleted;
	}
}
