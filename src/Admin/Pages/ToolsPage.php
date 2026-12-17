<?php
/**
 * Tools screen: page cache, database cleanup and the autoload report.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Admin\Pages;

use WPShieldSpeed\Admin\Ui;
use WPShieldSpeed\Performance\DbCleaner;
use WPShieldSpeed\Performance\PageCacheStore;
use WPShieldSpeed\Settings\Options;

/**
 * One-click maintenance actions.
 */
final class ToolsPage {

	/**
	 * Constructor.
	 *
	 * @param PageCacheStore $cache   Page cache.
	 * @param DbCleaner      $db      Database cleanup.
	 * @param Options        $options Settings.
	 */
	public function __construct( private PageCacheStore $cache, private DbCleaner $db, private Options $options ) {
	}

	/**
	 * Labels of the cleanup items.
	 *
	 * @return array<string, string>
	 */
	public static function item_labels(): array {
		return array(
			'revisions'          => __( 'Post revisions', 'wp-shield-speed' ),
			'auto_drafts'        => __( 'Auto-drafts', 'wp-shield-speed' ),
			'trashed_posts'      => __( 'Posts in the trash', 'wp-shield-speed' ),
			'spam_comments'      => __( 'Spam comments', 'wp-shield-speed' ),
			'trashed_comments'   => __( 'Comments in the trash', 'wp-shield-speed' ),
			'expired_transients' => __( 'Expired transients', 'wp-shield-speed' ),
			'orphan_postmeta'    => __( 'Orphaned post meta', 'wp-shield-speed' ),
		);
	}

	/**
	 * Print the screen.
	 */
	public function render(): void {
		Ui::open( __( 'Tools', 'wp-shield-speed' ), Ui::SLUG_TOOLS );
		echo '<div class="wpss-grid wpss-grid--two">';
		$this->cache_card();
		$this->database_card();
		echo '</div>';
		$this->autoload_card();
		Ui::close();
	}

	/**
	 * Page cache card.
	 */
	private function cache_card(): void {
		$stats   = $this->cache->stats();
		$enabled = (bool) $this->options->get( 'cache.enabled' );

		echo '<section class="wpss-card"><h2>' . esc_html__( 'Page cache', 'wp-shield-speed' ) . '</h2>';
		echo '<p>' . esc_html( $enabled ? __( 'The page cache is on.', 'wp-shield-speed' ) : __( 'The page cache is off. Turn it on in Settings.', 'wp-shield-speed' ) ) . '</p>';
		echo '<dl class="wpss-facts"><dt>' . esc_html__( 'Cached pages', 'wp-shield-speed' ) . '</dt><dd data-wpss-cache-files>' . esc_html( (string) $stats['files'] ) . '</dd>';
		echo '<dt>' . esc_html__( 'Size on disk', 'wp-shield-speed' ) . '</dt><dd data-wpss-cache-size>' . esc_html( Ui::size( $stats['bytes'] ) ) . '</dd></dl>';
		echo '<form method="post" action="' . esc_url( Ui::post_url() ) . '" class="wpss-inline-form" data-wpss-rest="cache/flush" data-wpss-kind="flush">';
		Ui::form_fields( 'flush_cache', Ui::SLUG_TOOLS );
		echo '<button type="submit" class="button" data-wpss-busy="' . esc_attr__( 'Clearing…', 'wp-shield-speed' ) . '">' . esc_html__( 'Clear page cache', 'wp-shield-speed' ) . '</button></form>';
		echo '</section>';
	}

	/**
	 * Database cleanup card.
	 */
	private function database_card(): void {
		$stats  = $this->db->stats();
		$labels = self::item_labels();

		echo '<section class="wpss-card"><h2>' . esc_html__( 'Database cleanup', 'wp-shield-speed' ) . '</h2>';
		echo '<p class="wpss-muted">' . esc_html__( 'Deletes go through WordPress, so hooks and related data are handled. Back up before cleaning a production site.', 'wp-shield-speed' ) . '</p>';
		echo '<form method="post" action="' . esc_url( Ui::post_url() ) . '" data-wpss-rest="database/clean" data-wpss-kind="clean" data-wpss-confirm="' . esc_attr__( 'Delete the selected items permanently?', 'wp-shield-speed' ) . '">';
		Ui::form_fields( 'clean_db', Ui::SLUG_TOOLS );
		echo '<ul class="wpss-checklist">';
		foreach ( DbCleaner::ITEMS as $item ) {
			$count = (int) ( $stats[ $item ] ?? 0 );
			printf(
				'<li><label><input type="checkbox" name="items[]" value="%1$s"%2$s> %3$s</label> <span class="wpss-count" data-wpss-count="%1$s">%4$s</span></li>',
				esc_attr( $item ),
				0 === $count ? ' disabled' : '',
				esc_html( $labels[ $item ] ?? $item ),
				esc_html( number_format_i18n( $count ) )
			);
		}
		echo '</ul>';
		echo '<button type="submit" class="button" data-wpss-busy="' . esc_attr__( 'Cleaning…', 'wp-shield-speed' ) . '">' . esc_html__( 'Clean selected', 'wp-shield-speed' ) . '</button></form>';
		echo '</section>';
	}

	/**
	 * Autoload report card.
	 */
	private function autoload_card(): void {
		$report = $this->db->autoload_report();

		echo '<section class="wpss-card"><h2>' . esc_html__( 'Autoloaded options', 'wp-shield-speed' ) . '</h2>';
		echo '<p>';
		printf(
			/* translators: 1: number of options, 2: total size. */
			esc_html__( '%1$s options are loaded on every request, %2$s in total. Large autoloaded values slow every page.', 'wp-shield-speed' ),
			esc_html( number_format_i18n( (int) $report['count'] ) ),
			esc_html( Ui::size( (int) $report['bytes'] ) )
		);
		echo '</p>';
		if ( array() !== $report['largest'] ) {
			echo '<table class="widefat striped wpss-table"><thead><tr><th scope="col">' . esc_html__( 'Option', 'wp-shield-speed' ) . '</th><th scope="col">' . esc_html__( 'Size', 'wp-shield-speed' ) . '</th></tr></thead><tbody>';
			foreach ( $report['largest'] as $row ) {
				echo '<tr><td><code>' . esc_html( $row['name'] ) . '</code></td><td>' . esc_html( Ui::size( $row['bytes'] ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</section>';
	}
}
