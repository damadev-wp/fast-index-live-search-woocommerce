<?php
/**
 * MySQL 8 / InnoDB schema manager for {$wpdb->prefix}filswc_index.
 *
 * @package Fast_Index_Live_Search_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FILSWC_Schema {

	/**
	 * Returns the prefixed index table name.
	 *
	 * @return string
	 */
	public static function get_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'filswc_index';
	}

	/**
	 * Returns the prefixed analytics table name.
	 *
	 * @return string
	 */
	public static function get_analytics_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'filswc_analytics';
	}

	/**
	 * Checks whether a table exists using SHOW TABLES LIKE.
	 *
	 * @param string $table_name Table name.
	 * @return bool
	 */
	private static function table_exists( $table_name ) {
		global $wpdb;

		if ( ! is_string( $table_name ) || '' === $table_name ) {
			return false;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checking custom table existence.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) );
		// phpcs:enable

		return $found === $table_name;
	}

	/**
	 * Checks schema version and runs table creation/upgrade if needed.
	 */
	public static function maybe_upgrade() {
		$installed = get_option( 'filswc_db_version', '' );
		if ( FILSWC_DB_VERSION !== $installed ) {
			self::create_table();
		}
	}

	/**
	 * Creates the InnoDB index and analytics tables compatible with MySQL 8.
	 */
	public static function create_table() {
		global $wpdb;

		$table_name      = self::get_table_name();
		$analytics_table = self::get_analytics_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql = "CREATE TABLE {$table_name} (
			product_id bigint(20) unsigned NOT NULL,
			title text NOT NULL,
			description longtext NOT NULL,
			short_desc text NOT NULL,
			sku varchar(255) NOT NULL DEFAULT '',
			categories text NOT NULL,
			tags text NOT NULL,
			tags_display text NOT NULL,
			attributes text NOT NULL,
			custom_fields text NOT NULL,
			taxonomies_text text NOT NULL,
			categories_json text NOT NULL,
			tags_json longtext NOT NULL,
			taxonomies_json longtext NOT NULL,
			meta_values longtext NOT NULL,
			stock_status varchar(32) NOT NULL DEFAULT 'instock',
			thumb_url text NOT NULL,
			price_html varchar(255) NOT NULL DEFAULT '',
			permalink text NOT NULL,
			add_to_cart_url text NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (product_id),
			KEY idx_stock_status (stock_status),
			KEY idx_sku (sku(64)),
			KEY idx_title_prefix (title(32)),
			KEY idx_updated_at (updated_at),
			FULLTEXT KEY ft_filswc_all (title, description, short_desc, sku, categories, tags, attributes, custom_fields, taxonomies_text, price_html)
		) ENGINE=InnoDB {$charset_collate};";

		$sql_analytics = "CREATE TABLE {$analytics_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			query_text varchar(190) NOT NULL DEFAULT '',
			normalized_query varchar(120) NOT NULL DEFAULT '',
			search_type varchar(20) NOT NULL DEFAULT 'autocomplete',
			results_count int(11) unsigned NOT NULL DEFAULT 0,
			hits bigint(20) unsigned NOT NULL DEFAULT 1,
			zero_results_hits bigint(20) unsigned NOT NULL DEFAULT 0,
			last_searched_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uniq_query_type (normalized_query, search_type),
			KEY idx_hits (hits),
			KEY idx_zero_hits (zero_results_hits),
			KEY idx_last_searched (last_searched_at)
		) ENGINE=InnoDB {$charset_collate};";

		dbDelta( $sql );
		dbDelta( $sql_analytics );
		self::ensure_fulltext_index();

		update_option( 'filswc_db_version', FILSWC_DB_VERSION, false );
	}

	/**
	 * Verifies via SHOW INDEX that the FULLTEXT index exists and includes all searchable columns,
	 * rebuilding it explicitly if missing or outdated.
	 *
	 * @return bool
	 */
	public static function ensure_fulltext_index() {
		global $wpdb;

		$table_name = self::get_table_name();
		if ( ! self::table_exists( $table_name ) ) {
			return false;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Managing custom FULLTEXT index on internal table.
		$has_ft   = $wpdb->get_results(
			$wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $table_name, 'ft_filswc_all' )
		);
		$expected = array( 'title', 'description', 'short_desc', 'sku', 'categories', 'tags', 'attributes', 'custom_fields', 'taxonomies_text', 'price_html' );
		$current  = array();

		if ( is_array( $has_ft ) ) {
			foreach ( $has_ft as $idx_row ) {
				if ( ! empty( $idx_row->Column_name ) ) {
					$current[] = (string) $idx_row->Column_name;
				}
			}
		}

		$missing_cols = array_diff( $expected, $current );
		if ( empty( $has_ft ) || ! empty( $missing_cols ) ) {
			if ( ! empty( $has_ft ) ) {
				$wpdb->query(
					$wpdb->prepare( 'ALTER TABLE %i DROP INDEX ft_filswc_all', $table_name )
				);
			}
			$result = $wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD FULLTEXT INDEX ft_filswc_all (title, description, short_desc, sku, categories, tags, attributes, custom_fields, taxonomies_text, price_html)',
					$table_name
				)
			);
			// phpcs:enable
			return false !== $result;
		}

		return true;
	}

	/**
	 * Empties the index table completely and clears the cached last-indexed timestamp.
	 *
	 * @return bool
	 */
	public static function truncate_table() {
		global $wpdb;
		$table_name = self::get_table_name();
		delete_option( 'filswc_last_indexed_at' );
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( 'filswc_last_indexed_at', 'options' );
		}

		if ( ! is_string( $table_name ) || '' === $table_name ) {
			return false;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Truncating internal index table.
		$truncated = ( false !== $wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $table_name ) ) );
		if ( ! $truncated ) {
			$truncated = ( false !== $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table_name ) ) );
		}
		// phpcs:enable

		return $truncated;
	}

	/**
	 * Returns published WooCommerce product count using WP's cached wp_count_posts() when available.
	 *
	 * @return int
	 */
	public static function get_catalog_product_count() {
		global $wpdb;

		if ( function_exists( 'wp_count_posts' ) ) {
			$counts = wp_count_posts( 'product' );
			if ( is_object( $counts ) && isset( $counts->publish ) ) {
				return max( 0, (int) $counts->publish );
			}
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fallback when wp_count_posts is unavailable.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE post_type = %s AND post_status = %s',
				$wpdb->posts,
				'product',
				'publish'
			)
		);
		// phpcs:enable
	}

	/**
	 * Returns lightweight live stats (row count + timestamp) without SHOW TABLE STATUS or SHOW INDEX queries.
	 * Suitable for intermediate AJAX indexing batches on 100k+ product catalogs.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_light_stats() {
		global $wpdb;
		$table_name   = self::get_table_name();
		$indexed_rows = 0;

		if ( self::table_exists( $table_name ) ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fast primary-index row count.
			$indexed_rows = (int) $wpdb->get_var(
				$wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table_name )
			);
			// phpcs:enable
		}

		return array(
			'table_name'   => $table_name,
			'indexed_rows' => $indexed_rows,
			'last_updated' => (string) get_option( 'filswc_last_indexed_at', '' ),
		);
	}

	/**
	 * Returns real index and WooCommerce catalog statistics.
	 *
	 * @param bool $include_heavy_checks Whether to run COUNT(*), SHOW INDEX, and SHOW TABLE STATUS.
	 * @return array<string, mixed>
	 */
	public static function get_stats( $include_heavy_checks = true ) {
		global $wpdb;

		if ( ! $include_heavy_checks ) {
			return self::get_light_stats();
		}

		$table_name     = self::get_table_name();
		$total_products = self::get_catalog_product_count();

		$table_exists = self::table_exists( $table_name );
		$indexed_rows = 0;
		$size_mb      = 0.0;
		$has_fulltext = false;
		$last_updated = (string) get_option( 'filswc_last_indexed_at', '' );

		if ( $table_exists ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Internal index statistics queries.
			$indexed_rows = (int) $wpdb->get_var(
				$wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table_name )
			);
			$max_dt = (string) $wpdb->get_var(
				$wpdb->prepare( 'SELECT MAX(updated_at) FROM %i', $table_name )
			);
			if ( '' !== $max_dt ) {
				$last_updated = $max_dt;
			}

			$ft_rows      = $wpdb->get_results(
				$wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $table_name, 'ft_filswc_all' )
			);
			$has_fulltext = ! empty( $ft_rows );

			$status_row = $wpdb->get_row(
				$wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $table_name ),
				ARRAY_A
			);
			// phpcs:enable

			if ( is_array( $status_row ) ) {
				$bytes   = (int) ( $status_row['Data_length'] ?? 0 ) + (int) ( $status_row['Index_length'] ?? 0 );
				$size_mb = round( $bytes / 1048576, 2 );
			}
		}

		return array(
			'table_name'     => $table_name,
			'table_exists'   => $table_exists,
			'has_fulltext'   => $has_fulltext,
			'total_products' => $total_products,
			'indexed_rows'   => $indexed_rows,
			'size_mb'        => $size_mb,
			'last_updated'   => $last_updated,
		);
	}
}