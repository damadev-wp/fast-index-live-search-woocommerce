<?php
/**
 * Uninstall routine for Fast Index Live Search for WooCommerce.
 *
 * @package Fast_Index_Live_Search_For_WooCommerce
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes plugin tables, transients, options, and cron hooks for a single site.
 */
function filswc_uninstall_single_site() {
	global $wpdb;

	$table_index     = $wpdb->prefix . 'filswc_index';
	$table_analytics = $wpdb->prefix . 'filswc_analytics';

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query(
		$wpdb->prepare(
			'DROP TABLE IF EXISTS %i',
			$table_index
		)
	);
	$wpdb->query(
		$wpdb->prepare(
			'DROP TABLE IF EXISTS %i',
			$table_analytics
		)
	);
	// phpcs:enable

	wp_clear_scheduled_hook( 'filswc_analytics_cleanup_cron' );
	delete_transient( 'filswc_analytics_last_purge' );
	delete_transient( 'filswc_discovered_meta_keys' );

	delete_option( 'filswc_settings' );
	delete_option( 'filswc_db_version' );
	delete_option( 'filswc_last_indexed_at' );
}

if ( is_multisite() ) {
	$filswc_site_ids = function_exists( 'get_sites' )
		? get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		)
		: array();

	if ( ! empty( $filswc_site_ids ) && is_array( $filswc_site_ids ) ) {
		foreach ( $filswc_site_ids as $filswc_blog_id ) {
			switch_to_blog( (int) $filswc_blog_id );
			filswc_uninstall_single_site();
			restore_current_blog();
		}
	} else {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$filswc_blog_ids = $wpdb->get_col( "SELECT blog_id FROM {$wpdb->blogs}" );
		if ( is_array( $filswc_blog_ids ) ) {
			foreach ( $filswc_blog_ids as $filswc_blog_id ) {
				switch_to_blog( (int) $filswc_blog_id );
				filswc_uninstall_single_site();
				restore_current_blog();
			}
		}
	}
} else {
	filswc_uninstall_single_site();
}