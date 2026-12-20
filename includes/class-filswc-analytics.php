<?php
/**
 * Lightweight Search Analytics logger, 30-day retention cleanup, reporting queries, and CSV exporter.
 *
 * Tracks completed autocomplete and submitted search queries in {$wpdb->prefix}filswc_analytics,
 * surfacing zero-result ("critical") searches and top queries.
 *
 * @package Fast_Index_Live_Search_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FILSWC_Analytics {

	const CRON_HOOK       = 'filswc_analytics_cleanup_cron';
	const PURGE_TRANSIENT = 'filswc_analytics_last_purge';
	const RETENTION_DAYS  = 30;

	/**
	 * Registers admin-post actions and daily 30-day retention cron hook.
	 */
	public static function init() {
		add_action( 'admin_post_filswc_export_analytics', array( __CLASS__, 'handle_export_csv' ) );
		add_action( 'admin_post_filswc_reset_analytics', array( __CLASS__, 'handle_reset' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'purge_old_records' ) );
		add_action( 'admin_init', array( __CLASS__, 'ensure_scheduled' ) );
	}

	/**
	 * Ensures daily cleanup cron is scheduled.
	 */
	public static function ensure_scheduled() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			self::schedule_cleanup();
		}
	}

	/**
	 * Schedules daily retention cleanup cron event.
	 */
	public static function schedule_cleanup() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Unschedules retention cleanup cron event.
	 */
	public static function unschedule_cleanup() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Checks whether the custom analytics table exists.
	 *
	 * @param string $table_name Table name.
	 * @return bool
	 */
	private static function table_exists( $table_name ) {
		global $wpdb;

		if ( ! is_string( $table_name ) || '' === $table_name ) {
			return false;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checking custom analytics table existence.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) );
		// phpcs:enable

		return $found === $table_name;
	}

	/**
	 * Deletes analytics rows older than 30 days.
	 *
	 * @return int Number of deleted rows.
	 */
	public static function purge_old_records() {
		global $wpdb;

		$table_name = FILSWC_Schema::get_analytics_table_name();
		if ( ! self::table_exists( $table_name ) ) {
			return 0;
		}

		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( self::RETENTION_DAYS * DAY_IN_SECONDS ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Parameterized cleanup over custom analytics table.
		$deleted = $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE last_searched_at < %s',
				$table_name,
				$cutoff
			)
		);
		// phpcs:enable

		return is_numeric( $deleted ) ? (int) $deleted : 0;
	}

	/**
	 * Runs automatic 30-day retention cleanup at most once every 24 hours as a cron safety net.
	 */
	public static function maybe_purge_old_records() {
		if ( false !== get_transient( self::PURGE_TRANSIENT ) ) {
			return;
		}
		set_transient( self::PURGE_TRANSIENT, '1', DAY_IN_SECONDS );
		self::purge_old_records();
	}

	/**
	 * Records a single completed or submitted search event atomically using INSERT ... ON DUPLICATE KEY UPDATE.
	 *
	 * @param string $query         Raw search text.
	 * @param int    $results_count Number of matched products.
	 * @param string $search_type   'autocomplete' or 'submit'.
	 */
	public static function log_query( $query, $results_count, $search_type = 'autocomplete' ) {
		global $wpdb;

		$settings = filswc_get_settings();
		if ( empty( $settings['enable_analytics'] ) ) {
			return;
		}

		$clean_query = trim( (string) preg_replace( '/\s+/u', ' ', sanitize_text_field( (string) $query ) ) );
		if ( '' === $clean_query ) {
			return;
		}

		$search_type = ( 'submit' === $search_type ) ? 'submit' : 'autocomplete';
		$min_log_len = ( 'autocomplete' === $search_type ) ? 3 : 2;
		$len         = function_exists( 'mb_strlen' ) ? mb_strlen( $clean_query, 'UTF-8' ) : strlen( $clean_query );
		if ( $len < $min_log_len ) {
			return;
		}

		self::maybe_purge_old_records();

		$normalized    = function_exists( 'mb_strtolower' ) ? mb_strtolower( $clean_query, 'UTF-8' ) : strtolower( $clean_query );
		$normalized    = function_exists( 'mb_substr' ) ? mb_substr( $normalized, 0, 120, 'UTF-8' ) : substr( $normalized, 0, 120 );
		$clean_query   = function_exists( 'mb_substr' ) ? mb_substr( $clean_query, 0, 190, 'UTF-8' ) : substr( $clean_query, 0, 190 );
		$results_count = max( 0, min( 500, absint( $results_count ) ) );
		$zero_hit      = ( 0 === $results_count ) ? 1 : 0;
		$table_name    = FILSWC_Schema::get_analytics_table_name();
		if ( ! is_string( $table_name ) || '' === $table_name ) {
			return;
		}
		$now = current_time( 'mysql', true );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Parameterized upsert over custom analytics table.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i
					(query_text, normalized_query, search_type, results_count, hits, zero_results_hits, last_searched_at)
				VALUES
					(%s, %s, %s, %d, 1, %d, %s)
				ON DUPLICATE KEY UPDATE
					query_text = VALUES(query_text),
					results_count = VALUES(results_count),
					hits = hits + 1,
					zero_results_hits = zero_results_hits + VALUES(zero_results_hits),
					last_searched_at = VALUES(last_searched_at)',
				$table_name,
				$clean_query,
				$normalized,
				$search_type,
				$results_count,
				$zero_hit,
				$now
			)
		);
		// phpcs:enable
	}

	/**
	 * Returns summary KPIs, critical zero-result queries, and top searches.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_report() {
		global $wpdb;

		self::maybe_purge_old_records();

		$table_name = FILSWC_Schema::get_analytics_table_name();
		if ( ! self::table_exists( $table_name ) ) {
			return array(
				'total_autocomplete' => 0,
				'total_submit'       => 0,
				'total_zero'         => 0,
				'success_rate'       => 100,
				'critical_queries'   => array(),
				'top_autocomplete'   => array(),
				'top_submit'         => array(),
			);
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Reporting queries over custom analytics table.
		$summary = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COALESCE(SUM(CASE WHEN search_type = 'autocomplete' THEN hits ELSE 0 END), 0) AS total_autocomplete,
					COALESCE(SUM(CASE WHEN search_type = 'submit' THEN hits ELSE 0 END), 0) AS total_submit,
					COALESCE(SUM(hits), 0) AS total_hits,
					COALESCE(SUM(zero_results_hits), 0) AS total_zero
				FROM %i",
				$table_name
			),
			ARRAY_A
		);

		$total_hits = (int) ( isset( $summary['total_hits'] ) ? $summary['total_hits'] : 0 );
		$total_zero = (int) ( isset( $summary['total_zero'] ) ? $summary['total_zero'] : 0 );
		$success    = $total_hits > 0 ? (int) round( ( ( $total_hits - $total_zero ) / $total_hits ) * 100 ) : 100;

		$critical = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT query_text, SUM(zero_results_hits) AS repetitions, MAX(last_searched_at) AS last_seen
				FROM %i
				WHERE zero_results_hits > 0 AND results_count = 0
				GROUP BY normalized_query, query_text
				ORDER BY repetitions DESC, last_seen DESC
				LIMIT %d',
				$table_name,
				25
			),
			ARRAY_A
		);

		$top_autocomplete = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT query_text, hits, results_count
				FROM %i
				WHERE search_type = 'autocomplete'
				ORDER BY hits DESC, last_searched_at DESC
				LIMIT %d",
				$table_name,
				25
			),
			ARRAY_A
		);

		$top_submit = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT query_text, hits, results_count
				FROM %i
				WHERE search_type = 'submit'
				ORDER BY hits DESC, last_searched_at DESC
				LIMIT %d",
				$table_name,
				25
			),
			ARRAY_A
		);
		// phpcs:enable

		return array(
			'total_autocomplete' => (int) ( isset( $summary['total_autocomplete'] ) ? $summary['total_autocomplete'] : 0 ),
			'total_submit'       => (int) ( isset( $summary['total_submit'] ) ? $summary['total_submit'] : 0 ),
			'total_zero'         => $total_zero,
			'success_rate'       => max( 0, min( 100, $success ) ),
			'critical_queries'   => is_array( $critical ) ? $critical : array(),
			'top_autocomplete'   => is_array( $top_autocomplete ) ? $top_autocomplete : array(),
			'top_submit'         => is_array( $top_submit ) ? $top_submit : array(),
		);
	}

	/**
	 * Exports analytics rows as CSV (manage_woocommerce + nonce required).
	 */
	public static function handle_export_csv() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'fast-index-live-search-for-woocommerce' ), 403 );
		}
		check_admin_referer( 'filswc_analytics_action' );

		global $wpdb;
		$table_name = FILSWC_Schema::get_analytics_table_name();
		if ( ! is_string( $table_name ) || '' === $table_name ) {
			wp_die( esc_html__( 'Analytics table unavailable.', 'fast-index-live-search-for-woocommerce' ), 500 );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- CSV export reads custom analytics table on demand.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT query_text, search_type, hits, results_count, zero_results_hits, last_searched_at
				FROM %i
				ORDER BY hits DESC
				LIMIT %d',
				$table_name,
				2000
			),
			ARRAY_A
		);
		// phpcs:enable

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="filswc-search-analytics-' . gmdate( 'Y-m-d' ) . '.csv"' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming CSV directly to php://output.
		$out = fopen( 'php://output', 'w' );
		if ( $out ) {
			fputcsv( $out, array( 'Query', 'Type', 'Hits', 'Last Results Count', 'Zero Result Hits', 'Last Searched At' ), ',', '"', '\\' );
			if ( is_array( $rows ) ) {
				foreach ( $rows as $row ) {
					fputcsv(
						$out,
						array(
							self::csv_safe_cell( (string) $row['query_text'] ),
							(string) $row['search_type'],
							(int) $row['hits'],
							(int) $row['results_count'],
							(int) $row['zero_results_hits'],
							(string) $row['last_searched_at'],
						),
						',',
						'"',
						'\\'
					);
				}
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing php://output stream.
			fclose( $out );
		}
		exit;
	}

	/**
	 * Prevents CSV formula injection when opening exported files in Excel/Sheets.
	 *
	 * @param string $value Raw cell text.
	 * @return string
	 */
	private static function csv_safe_cell( $value ) {
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * Truncates analytics table safely.
	 */
	public static function handle_reset() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'fast-index-live-search-for-woocommerce' ), 403 );
		}
		check_admin_referer( 'filswc_analytics_action' );

		global $wpdb;
		$table_name = FILSWC_Schema::get_analytics_table_name();
		if ( ! is_string( $table_name ) || '' === $table_name ) {
			return;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Truncating internal analytics table.
		$wpdb->query(
			$wpdb->prepare(
				'TRUNCATE TABLE %i',
				$table_name
			)
		);
		// phpcs:enable

		$redirect_url = add_query_arg(
			array(
				'page'            => FILSWC_Admin::MENU_SLUG,
				'tab'             => 'analytics',
				'analytics_reset' => '1',
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $redirect_url );
		exit;
	}
}