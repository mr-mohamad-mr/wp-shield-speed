<?php
/**
 * Removes every trace of the plugin when it is deleted from the Plugins screen.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

/**
 * Remove the plugin's tables, options, transients and scheduled event from the
 * current site. On multisite it runs once per site.
 */
$wpss_uninstall_site = static function (): void {
	global $wpdb;

	$tables = array( $wpdb->prefix . 'wpss_findings', $wpdb->prefix . 'wpss_scans' );
	foreach ( $tables as $table ) {
		$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange -- fixed plugin table names.
	}

	foreach ( array( 'wpss_settings', 'wpss_db_version', 'wpss_fix_backups', 'wpss_last_scan' ) as $option ) {
		delete_option( $option );
	}

	// Login counters, checksum cache and the scan lock live in transients.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_wpss_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_wpss_' ) . '%',
			$wpdb->esc_like( '_site_transient_wpss_' ) . '%',
			$wpdb->esc_like( '_site_transient_timeout_wpss_' ) . '%'
		)
	);

	wp_clear_scheduled_hook( 'wpss_scheduled_scan' );
};

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $wpss_site_id ) {
		switch_to_blog( (int) $wpss_site_id );
		$wpss_uninstall_site();
		restore_current_blog();
	}

	// On multisite, site transients (the core checksum cache) live in the network table.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s OR meta_key LIKE %s",
			$wpdb->esc_like( '_site_transient_wpss_' ) . '%',
			$wpdb->esc_like( '_site_transient_timeout_wpss_' ) . '%'
		)
	);
} else {
	$wpss_uninstall_site();
}

// Cached pages.
$wpss_cache_dir = ( defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : ABSPATH . 'wp-content' ) . '/cache/wpss';
if ( is_dir( $wpss_cache_dir ) ) {
	$wpss_items = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $wpss_cache_dir, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $wpss_items as $wpss_item ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- plugin-owned cache folder.
		$wpss_item->isDir() ? rmdir( $wpss_item->getPathname() ) : wp_delete_file( $wpss_item->getPathname() );
	}
	rmdir( $wpss_cache_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- plugin-owned cache folder.
}
