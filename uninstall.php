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

$wpss_tables = array( $wpdb->prefix . 'wpss_findings', $wpdb->prefix . 'wpss_scans' );
foreach ( $wpss_tables as $wpss_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS `{$wpss_table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- fixed plugin table names.
}

foreach ( array( 'wpss_settings', 'wpss_db_version' ) as $wpss_option ) {
	delete_option( $wpss_option );
}

wp_clear_scheduled_hook( 'wpss_scheduled_scan' );
