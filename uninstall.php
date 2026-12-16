<?php
/**
 * Uninstall routine for Fast Index Live Search for WooCommerce.
 *
 * @package Fast_Index_Live_Search_For_WooCommerce
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$filswc_table_name     = $wpdb->prefix . 'filswc_index';
$filswc_analytics_name = $wpdb->prefix . 'filswc_analytics';

// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table names derived from $wpdb->prefix.
$wpdb->query( "DROP TABLE IF EXISTS `{$filswc_table_name}`" );
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table names derived from $wpdb->prefix.
$wpdb->query( "DROP TABLE IF EXISTS `{$filswc_analytics_name}`" );

wp_clear_scheduled_hook( 'filswc_analytics_cleanup_cron' );
delete_transient( 'filswc_analytics_last_purge' );
delete_transient( 'filswc_discovered_meta_keys' );

delete_option( 'filswc_settings' );
delete_option( 'filswc_db_version' );
delete_option( 'filswc_last_indexed_at' );
