<?php
/**
 * 5-tab WooCommerce Admin Panel for Fast Index Live Search for WooCommerce.
 *
 * Tabs:
 * 1. Ricerca e Indice (campi indicizzati, tolleranza refusi, sinonimi, meta/ACF, prefissi, esclusi dall'indice)
 * 2. Tendina e Pannello Dettagli (testi, token universali, filtri solo visivi, elementi visibili, pannello dettagli)
 * 3. Aspetto, Lingua e Layout (lingue bacheca/frontend, temi chiaro/scuro, media, colori, anteprima live)
 * 4. Reindirizzamenti e Indicizzazione (redirect 302 rapidi, lotti server, shortcode, indicizzazione AJAX)
 * 5. Statistiche di Ricerca (riepilogo, query critiche a zero risultati, esportazione CSV)
 *
 * @package Fast_Index_Live_Search_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FILSWC_Admin {

	const MENU_SLUG       = 'filswc-settings';
	const AJAX_NONCE      = 'filswc_admin_ajax_nonce';
	const SETTINGS_NONCE  = 'filswc_save_settings_nonce';
	const SETTINGS_ACTION = 'filswc_save_settings';

	/**
	 * Registers admin hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_post_' . self::SETTINGS_ACTION, array( __CLASS__, 'handle_save_settings' ) );

		add_action( 'wp_ajax_filswc_prepare_reindex', array( __CLASS__, 'ajax_prepare_reindex' ) );
		add_action( 'wp_ajax_filswc_reindex_batch', array( __CLASS__, 'ajax_reindex_batch' ) );
		add_action( 'wp_ajax_filswc_cleanup_orphans', array( __CLASS__, 'ajax_cleanup_orphans' ) );
		add_action( 'wp_ajax_filswc_discover_meta_keys', array( __CLASS__, 'ajax_discover_meta_keys' ) );
		add_action( 'wp_ajax_filswc_search_terms', array( __CLASS__, 'ajax_search_terms' ) );
	}

	/**
	 * Registers plugin option group and sanitization callback with WordPress Settings API.
	 */
	public static function register_settings() {
		register_setting(
			'filswc_settings_group',
			FILSWC_OPTION_SETTINGS,
			array(
				'type'              => 'array',
				'sanitize_callback' => 'filswc_sanitize_settings',
				'default'           => filswc_get_default_settings(),
			)
		);
	}

	/**
	 * Adds submenu under WooCommerce.
	 */
	public static function register_submenu() {
		add_submenu_page(
			'woocommerce',
			__( 'Fast Index Search', 'fast-index-live-search-for-woocommerce' ),
			__( 'Fast Index Search', 'fast-index-live-search-for-woocommerce' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Enqueues local admin CSS/JS and native wp.media only on plugin settings page.
	 *
	 * @param string $hook_suffix Current admin hook suffix.
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( 'woocommerce_page_' . self::MENU_SLUG !== $hook_suffix ) {
			return;
		}

		wp_enqueue_media();

		wp_enqueue_style(
			'filswc-admin',
			FILSWC_URL . 'assets/css/filswc-admin.css',
			array(),
			FILSWC_VERSION
		);

		wp_enqueue_script(
			'filswc-admin',
			FILSWC_URL . 'assets/js/filswc-admin.js',
			array(),
			FILSWC_VERSION,
			true
		);

		$has_saved_settings = ( false !== get_option( FILSWC_OPTION_SETTINGS, false ) );
		$settings           = filswc_get_settings( true );
		$calibration        = FILSWC_Indexer::get_server_calibration( FILSWC_Schema::get_catalog_product_count() );
		$effective_batch    = $has_saved_settings ? (int) $settings['batch_size'] : (int) $calibration['recommended_batch_size'];
		$cached_meta        = get_transient( 'filswc_discovered_meta_keys' );
		$meta_keys          = is_array( $cached_meta ) ? $cached_meta : array();
		$selector_payload   = self::build_admin_selector_payload( $settings, $meta_keys );
		$front_defaults     = FILSWC_I18n::get_default_texts_for_locale( $settings['frontend_language'] );

		wp_localize_script(
			'filswc-admin',
			'filswcAdmin',
			array(
				'ajaxUrl'              => admin_url( 'admin-ajax.php' ),
				'nonce'                => wp_create_nonce( self::AJAX_NONCE ),
				'defaultBatchSize'     => $effective_batch,
				'recommendedBatchSize' => (int) $calibration['recommended_batch_size'],
				'placeholderImg'       => esc_url_raw( FILSWC_URL . 'assets/img/placeholder.svg' ),
				'siteLocale'           => FILSWC_I18n::resolve_locale( 'auto' ),
				'rtlLocales'           => array( 'ar', 'he', 'fa', 'ur' ),
				'defaultTextsByLang'   => FILSWC_I18n::get_default_texts_map(),
				'selectors'            => $selector_payload,
				'presets'              => array(
					'light' => array(
						'color_bar_bg'           => '#ffffff',
						'color_bar_text'         => '#0f172a',
						'color_search_btn_bg'    => '#0f172a',
						'color_search_btn_text'  => '#ffffff',
						'color_search_btn_hover' => '#1e293b',
						'color_dropdown_bg'      => '#ffffff',
						'color_row_hover_bg'     => '#f8fafc',
						'color_dropdown_text'    => '#0f172a',
						'color_highlight_text'   => '#0284c7',
						'color_border'           => '#e2e8f0',
						'color_details_bg'       => '#f8fafc',
						'color_details_text'     => '#0f172a',
						'color_action_bg'        => '#0284c7',
						'color_action_text'      => '#ffffff',
						'color_action_hover'     => '#0369a1',
					),
					'dark'  => array(
						'color_bar_bg'           => '#16161d',
						'color_bar_text'         => '#f8fafc',
						'color_search_btn_bg'    => '#0284c7',
						'color_search_btn_text'  => '#ffffff',
						'color_search_btn_hover' => '#0369a1',
						'color_dropdown_bg'      => '#16161d',
						'color_row_hover_bg'     => '#23232e',
						'color_dropdown_text'    => '#f8fafc',
						'color_highlight_text'   => '#38bdf8',
						'color_border'           => '#2e2e3d',
						'color_details_bg'       => '#1e1e27',
						'color_details_text'     => '#f8fafc',
						'color_action_bg'        => '#0284c7',
						'color_action_text'      => '#ffffff',
						'color_action_hover'     => '#0369a1',
					),
				),
				'i18n'                 => array(
					'starting'             => __( 'Inizializzazione indicizzazione...', 'fast-index-live-search-for-woocommerce' ),
					'processing'           => __( 'Indicizzazione in corso:', 'fast-index-live-search-for-woocommerce' ),
					'completed'            => __( 'Indicizzazione completata con successo!', 'fast-index-live-search-for-woocommerce' ),
					'paused'               => __( 'Indicizzazione in pausa.', 'fast-index-live-search-for-woocommerce' ),
					'cancelled'            => __( 'Operazione annullata.', 'fast-index-live-search-for-woocommerce' ),
					'pauseBtn'             => __( 'Pausa', 'fast-index-live-search-for-woocommerce' ),
					'resumeBtn'            => __( 'Riprendi', 'fast-index-live-search-for-woocommerce' ),
					'orphansRemoved'       => __( 'Righe orfane rimosse:', 'fast-index-live-search-for-woocommerce' ),
					'errorRetry'           => __( 'Errore temporaneo sul lotto, nuovo tentativo...', 'fast-index-live-search-for-woocommerce' ),
					'errorFatal'           => __( 'Errore durante la chiamata di rete.', 'fast-index-live-search-for-woocommerce' ),
					'cleaning'             => __( 'Rimozione righe orfane in corso...', 'fast-index-live-search-for-woocommerce' ),
					'confirmTrunc'         => __( 'Vuoi svuotare la tabella indice prima di ricostruire l’intero catalogo?', 'fast-index-live-search-for-woocommerce' ),
					'confirmReset'         => __( 'Vuoi azzerare tutte le statistiche di ricerca raccolte?', 'fast-index-live-search-for-woocommerce' ),
					'mediaTitle'           => __( 'Seleziona icona o logo per il pulsante Cerca', 'fast-index-live-search-for-woocommerce' ),
					'mediaButton'          => __( 'Usa immagine', 'fast-index-live-search-for-woocommerce' ),
					'removeRow'            => __( 'Rimuovi', 'fast-index-live-search-for-woocommerce' ),
					'kwPlaceholder'        => __( 'es. mp3', 'fast-index-live-search-for-woocommerce' ),
					'urlPlaceholder'       => __( 'es. /categoria/elettronica/', 'fast-index-live-search-for-woocommerce' ),
					'discoveringMeta'      => __( 'Analisi campione prodotti in corso...', 'fast-index-live-search-for-woocommerce' ),
					'discoverMetaEmpty'    => __( 'Nessun campo personalizzato pubblico rilevato nel campione.', 'fast-index-live-search-for-woocommerce' ),
					'discoverMetaError'    => __( 'Errore durante il rilevamento dei campi personalizzati.', 'fast-index-live-search-for-woocommerce' ),
					'discoverMetaDone'     => __( 'Campi rilevati dal campione:', 'fast-index-live-search-for-woocommerce' ),
					'never'                => __( 'Mai', 'fast-index-live-search-for-woocommerce' ),
					'selectPlaceholder'    => __( 'Cerca o seleziona...', 'fast-index-live-search-for-woocommerce' ),
					'ajaxSearchHint'       => __( 'Digita per cercare termini tra tutte le tassonomie (max 30 risultati)...', 'fast-index-live-search-for-woocommerce' ),
					'searchingTerms'       => __( 'Ricerca in corso...', 'fast-index-live-search-for-woocommerce' ),
					'noOptionsMatch'       => __( 'Nessuna opzione corrispondente.', 'fast-index-live-search-for-woocommerce' ),
					'addCustomPrefix'      => __( 'Aggiungi', 'fast-index-live-search-for-woocommerce' ),
					'prefixPlaceholder'    => __( 'Nuovo prefisso (es. Artista:) e premi Invio', 'fast-index-live-search-for-woocommerce' ),
					'moveLeft'             => __( 'Sposta prima', 'fast-index-live-search-for-woocommerce' ),
					'moveRight'            => __( 'Sposta dopo', 'fast-index-live-search-for-woocommerce' ),
					'tokenPlaceholder'     => __( 'Cerca segnaposto ({title}, {tax:...}, {meta:...}) per inserirlo nel campo attivo...', 'fast-index-live-search-for-woocommerce' ),
					'activeTargetLabel'    => __( 'Inserimento nel campo:', 'fast-index-live-search-for-woocommerce' ),
					'addCustomMeta'        => __( 'Aggiungi chiave meta:', 'fast-index-live-search-for-woocommerce' ),
					'optionsGroup'         => __( 'Opzioni', 'fast-index-live-search-for-woocommerce' ),
					'customGroup'          => __( 'Personalizzato', 'fast-index-live-search-for-woocommerce' ),
					'tokenGroup'           => __( 'Segnaposto', 'fast-index-live-search-for-woocommerce' ),
					'metaAcfGroup'         => __( 'Campi Meta / ACF', 'fast-index-live-search-for-woocommerce' ),
					'postMetaGroup'        => __( 'Post Meta', 'fast-index-live-search-for-woocommerce' ),
					'examplePrefix'        => __( 'es:', 'fast-index-live-search-for-woocommerce' ),
					'defaultPlaceholder'   => $front_defaults['search_placeholder'],
					'defaultSearchBtnText' => $front_defaults['search_btn_text'],
					'defaultActionBtnText' => $front_defaults['action_btn_text'],
					'langDefaultsApplied'  => __( 'Testi predefiniti della lingua applicati ai campi.', 'fast-index-live-search-for-woocommerce' ),
					'allQueries'           => __( 'Tutte', 'fast-index-live-search-for-woocommerce' ),
					'zeroOnly'             => __( 'Solo 0 risultati', 'fast-index-live-search-for-woocommerce' ),
					'noZeroRows'           => __( 'Nessuna ricerca a 0 risultati in questa tabella.', 'fast-index-live-search-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * Saves all settings across the 5 tabs safely.
	 */
	public static function handle_save_settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Permessi insufficienti.', 'fast-index-live-search-for-woocommerce' ), 403 );
		}

		check_admin_referer( self::SETTINGS_NONCE );

		$active_tab = isset( $_POST['filswc_active_tab'] ) ? sanitize_key( wp_unslash( $_POST['filswc_active_tab'] ) ) : 'scope';
		$reset      = isset( $_POST['filswc_reset_defaults'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['filswc_reset_defaults'] ) );

		if ( $reset ) {
			$sanitized = filswc_get_default_settings();
		} else {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized recursively inside filswc_sanitize_settings().
			$raw_input = isset( $_POST['filswc'] ) && is_array( $_POST['filswc'] ) ? wp_unslash( $_POST['filswc'] ) : array();
			$sanitized = filswc_sanitize_settings( $raw_input );
		}

		update_option( FILSWC_OPTION_SETTINGS, $sanitized, false );

		$redirect_url = add_query_arg(
			array(
				'page'             => self::MENU_SLUG,
				'tab'              => $active_tab,
				'settings_updated' => '1',
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( esc_url_raw( $redirect_url ) );
		exit;
	}

	/**
	 * AJAX: prepares batch reindexing.
	 */
	public static function ajax_prepare_reindex() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permessi insufficienti.', 'fast-index-live-search-for-woocommerce' ) ), 403 );
		}
		check_ajax_referer( self::AJAX_NONCE, 'nonce' );

		FILSWC_Schema::create_table();

		$truncate = isset( $_POST['truncate'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['truncate'] ) );
		if ( $truncate ) {
			FILSWC_Schema::truncate_table();
		}

		$stats = FILSWC_Schema::get_stats( true );
		wp_send_json_success(
			array(
				'total_products' => (int) $stats['total_products'],
				'indexed_rows'   => (int) $stats['indexed_rows'],
				'stats'          => $stats,
			)
		);
	}

	/**
	 * AJAX: processes one configurable batch of products without repeating heavy table stats on every batch.
	 */
	public static function ajax_reindex_batch() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permessi insufficienti.', 'fast-index-live-search-for-woocommerce' ) ), 403 );
		}
		check_ajax_referer( self::AJAX_NONCE, 'nonce' );

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		$settings   = filswc_get_settings();
		$last_id    = isset( $_POST['last_id'] ) ? absint( $_POST['last_id'] ) : 0;
		$batch_size = isset( $_POST['batch_size'] ) ? absint( $_POST['batch_size'] ) : (int) $settings['batch_size'];
		$batch_size = max( 25, min( 500, $batch_size ) );

		$result          = FILSWC_Indexer::index_batch( $last_id, $batch_size );
		$orphans_removed = 0;

		if ( empty( $result['has_more'] ) ) {
			$orphans_removed = FILSWC_Indexer::cleanup_orphans();
			$stats           = FILSWC_Schema::get_stats( true );
		} else {
			$stats = FILSWC_Schema::get_light_stats();
		}

		wp_send_json_success(
			array(
				'processed'       => (int) $result['processed'],
				'indexed'         => (int) $result['indexed'],
				'last_id'         => (int) $result['last_id'],
				'has_more'        => (bool) $result['has_more'],
				'orphans_removed' => (int) $orphans_removed,
				'stats'           => $stats,
			)
		);
	}

	/**
	 * AJAX: deletes orphan rows.
	 */
	public static function ajax_cleanup_orphans() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permessi insufficienti.', 'fast-index-live-search-for-woocommerce' ) ), 403 );
		}
		check_ajax_referer( self::AJAX_NONCE, 'nonce' );

		$removed = FILSWC_Indexer::cleanup_orphans();
		$stats   = FILSWC_Schema::get_stats( true );

		wp_send_json_success(
			array(
				'removed' => (int) $removed,
				'stats'   => $stats,
			)
		);
	}

	/**
	 * AJAX: discovers ACF and sample product postmeta keys strictly on demand.
	 */
	public static function ajax_discover_meta_keys() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permessi insufficienti.', 'fast-index-live-search-for-woocommerce' ) ), 403 );
		}
		check_ajax_referer( self::AJAX_NONCE, 'nonce' );

		$keys = FILSWC_Indexer::discover_product_meta_keys();
		set_transient( 'filswc_discovered_meta_keys', $keys, HOUR_IN_SECONDS );

		wp_send_json_success(
			array(
				'keys' => $keys,
			)
		);
	}

	/**
	 * AJAX: lightweight term & field search (LIMIT 30) across all public product taxonomies
	 * for Bulky chip selectors (never loads 10,000+ tags at once).
	 */
	public static function ajax_search_terms() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permessi insufficienti.', 'fast-index-live-search-for-woocommerce' ) ), 403 );
		}
		check_ajax_referer( self::AJAX_NONCE, 'nonce' );

		global $wpdb;

		$query            = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
		$query            = trim( $query );
		$product_taxes    = FILSWC_Indexer::get_product_taxonomies( false );
		$tax_slugs        = array_keys( $product_taxes );
		$items            = array();
		$cached_meta      = get_transient( 'filswc_discovered_meta_keys' );
		$meta_keys        = is_array( $cached_meta ) ? $cached_meta : array();
		$settings         = filswc_get_settings();
		$fields_catalog   = FILSWC_Indexer::get_available_fields_catalog( $meta_keys, $settings );
		$static_candidate = array_merge(
			$fields_catalog['taxonomies'],
			$fields_catalog['base_fields'],
			$fields_catalog['attributes'],
			$fields_catalog['meta_fields']
		);

		$q_low = function_exists( 'mb_strtolower' ) ? mb_strtolower( $query, 'UTF-8' ) : strtolower( $query );
		foreach ( $static_candidate as $sc ) {
			if ( in_array( $sc['value'], array( 'field:title', 'attr:__all__', 'meta:__all__' ), true ) ) {
				continue;
			}
			if ( '' !== $q_low ) {
				$hay = ( function_exists( 'mb_strtolower' ) ? mb_strtolower( $sc['label'] . ' ' . $sc['meta'] . ' ' . $sc['group'], 'UTF-8' ) : strtolower( $sc['label'] . ' ' . $sc['meta'] . ' ' . $sc['group'] ) );
				if ( false === strpos( $hay, $q_low ) ) {
					continue;
				}
			}
			$items[] = $sc;
		}
		$items = array_slice( $items, 0, 12 );

		if ( ! empty( $tax_slugs ) ) {
			$tax_placeholders = implode( ',', array_fill( 0, count( $tax_slugs ), '%s' ) );
			if ( '' !== $query ) {
				$like   = '%' . $wpdb->esc_like( $query ) . '%';
				$params = array_merge( $tax_slugs, array( $like, $like ) );
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Safely prepared placeholders.
				$sql = $wpdb->prepare(
					"SELECT t.term_id, t.name, t.slug, tt.taxonomy, tt.count
					FROM {$wpdb->terms} t
					INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
					WHERE tt.taxonomy IN ({$tax_placeholders})
					  AND (t.name LIKE %s OR t.slug LIKE %s)
					ORDER BY tt.count DESC, t.name ASC
					LIMIT 30",
					$params
				);
			} else {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Safely prepared placeholders.
				$sql = $wpdb->prepare(
					"SELECT t.term_id, t.name, t.slug, tt.taxonomy, tt.count
					FROM {$wpdb->terms} t
					INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
					WHERE tt.taxonomy IN ({$tax_placeholders})
					ORDER BY tt.count DESC, t.name ASC
					LIMIT 30",
					$tax_slugs
				);
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Lightweight LIMIT 30 autocomplete search.
			$rows = $wpdb->get_results( $sql );
			if ( is_array( $rows ) ) {
				foreach ( $rows as $row ) {
					$tslug     = (string) $row->taxonomy;
					$tax_label = isset( $product_taxes[ $tslug ]['label'] ) ? $product_taxes[ $tslug ]['label'] : $tslug;
					$items[]   = array(
						'value' => 'term:' . $tslug . ':' . (int) $row->term_id,
						'label' => FILSWC_Indexer::clean_plain_text( (string) $row->name ),
						'meta'  => $row->slug . ' · ID ' . (int) $row->term_id . ' (' . (int) $row->count . ')',
						'group' => $tax_label,
					);
				}
			}
		}

		wp_send_json_success(
			array(
				'items' => array_slice( $items, 0, 35 ),
			)
		);
	}

	/**
	 * Resolves legacy/saved selector chips into {value, label, group, meta} using targeted ID lookups only.
	 *
	 * @param array<int, mixed>                   $saved_items     Structured saved items.
	 * @param string                              $legacy_cats_raw Legacy comma-separated category IDs/slugs.
	 * @param string                              $legacy_tags_raw Legacy comma-separated tag IDs/slugs.
	 * @param array<int, mixed>                   $legacy_cat_ids  Legacy numeric category IDs.
	 * @param array<int, mixed>                   $legacy_tag_ids  Legacy numeric tag IDs.
	 * @param array<string, array<string, string>> $catalog_lookup  Lookup map [value => item].
	 * @return array<int, array{value: string, label: string, group: string, meta: string}>
	 */
	private static function hydrate_selector_items( $saved_items, $legacy_cats_raw, $legacy_tags_raw, $legacy_cat_ids, $legacy_tag_ids, $catalog_lookup ) {
		global $wpdb;

		$items         = array();
		$product_taxes = FILSWC_Indexer::get_product_taxonomies( false );

		if ( ! empty( $saved_items ) && is_array( $saved_items ) ) {
			foreach ( $saved_items as $si ) {
				if ( is_array( $si ) && ! empty( $si['value'] ) ) {
					$val = (string) $si['value'];
					$lbl = isset( $si['label'] ) && '' !== (string) $si['label'] ? (string) $si['label'] : $val;
					$grp = isset( $si['group'] ) ? (string) $si['group'] : '';
					if ( isset( $catalog_lookup[ $val ] ) ) {
						$items[] = $catalog_lookup[ $val ];
					} else {
						$items[] = array(
							'value' => $val,
							'label' => $lbl,
							'group' => $grp,
							'meta'  => '',
						);
					}
				}
			}
			return $items;
		}

		// Legacy migration when upgrading from <= 1.2.0 text inputs.
		$lookup_ids   = array();
		$legacy_pairs = array(
			'product_cat' => array(
				'ids' => is_array( $legacy_cat_ids ) ? $legacy_cat_ids : array(),
				'raw' => (string) $legacy_cats_raw,
			),
			'product_tag' => array(
				'ids' => is_array( $legacy_tag_ids ) ? $legacy_tag_ids : array(),
				'raw' => (string) $legacy_tags_raw,
			),
		);

		$slugs_to_resolve = array();
		foreach ( $legacy_pairs as $tax_slug => $cfg_pair ) {
			foreach ( $cfg_pair['ids'] as $cid ) {
				$cid = absint( $cid );
				if ( $cid > 0 ) {
					$lookup_ids[ $cid ] = $tax_slug;
				}
			}
			if ( '' !== trim( $cfg_pair['raw'] ) ) {
				$parts = array_filter( array_map( 'trim', explode( ',', $cfg_pair['raw'] ) ) );
				foreach ( $parts as $part ) {
					if ( ctype_digit( $part ) ) {
						$id = absint( $part );
						if ( $id > 0 ) {
							$lookup_ids[ $id ] = $tax_slug;
						}
					} else {
						$slugs_to_resolve[] = array(
							'tax'  => $tax_slug,
							'slug' => sanitize_title( $part ),
							'raw'  => $part,
						);
					}
				}
			}
		}

		$resolved_by_id = array();
		if ( ! empty( $lookup_ids ) ) {
			$id_list      = array_keys( $lookup_ids );
			$placeholders = implode( ',', array_fill( 0, count( $id_list ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Targeted lookup of already-saved term IDs.
			$sql = $wpdb->prepare(
				"SELECT t.term_id, t.name, t.slug, tt.taxonomy
				FROM {$wpdb->terms} t
				INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
				WHERE t.term_id IN ({$placeholders})",
				$id_list
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Targeted small lookup.
			$rows = $wpdb->get_results( $sql );
			if ( is_array( $rows ) ) {
				foreach ( $rows as $row ) {
					$resolved_by_id[ (int) $row->term_id ] = $row;
				}
			}
		}

		$seen = array();
		foreach ( $lookup_ids as $id => $tax_slug ) {
			$row_obj   = isset( $resolved_by_id[ $id ] ) ? $resolved_by_id[ $id ] : null;
			$real_tax  = $row_obj ? (string) $row_obj->taxonomy : $tax_slug;
			$tax_label = isset( $product_taxes[ $real_tax ]['label'] ) ? $product_taxes[ $real_tax ]['label'] : $real_tax;
			$val       = 'term:' . $real_tax . ':' . $id;
			if ( ! isset( $seen[ $val ] ) ) {
				$seen[ $val ] = true;
				$items[]      = array(
					'value' => $val,
					'label' => $row_obj ? FILSWC_Indexer::clean_plain_text( (string) $row_obj->name ) : ( '#' . $id ),
					'group' => $tax_label,
					'meta'  => 'ID ' . $id,
				);
			}
		}

		foreach ( $slugs_to_resolve as $sr ) {
			$tax_label = isset( $product_taxes[ $sr['tax'] ]['label'] ) ? $product_taxes[ $sr['tax'] ]['label'] : $sr['tax'];
			$val       = 'term:' . $sr['tax'] . ':' . $sr['slug'];
			if ( '' !== $sr['slug'] && ! isset( $seen[ $val ] ) ) {
				$seen[ $val ] = true;
				$items[]      = array(
					'value' => $val,
					'label' => $sr['raw'],
					'group' => $tax_label,
					'meta'  => $sr['slug'],
				);
			}
		}

		return $items;
	}

	/**
	 * Builds all Bulky selector catalogs and token picker datasets for JS without heavy DB scans.
	 *
	 * @param array<string, mixed>              $settings  Plugin settings.
	 * @param array<int, array<string, string>> $meta_keys Discovered/saved meta keys.
	 * @return array<string, mixed>
	 */
	private static function build_admin_selector_payload( $settings, $meta_keys ) {
		$fields_catalog    = FILSWC_Indexer::get_available_fields_catalog( $meta_keys, $settings );
		$product_taxes     = FILSWC_Indexer::get_product_taxonomies( false );
		$extra_taxes       = FILSWC_Indexer::get_product_taxonomies( true );
		$scope_options     = array_merge(
			$fields_catalog['base_fields'],
			$fields_catalog['taxonomies'],
			$fields_catalog['attributes'],
			$fields_catalog['meta_fields']
		);
		$scope_lookup      = array();
		foreach ( $scope_options as $opt ) {
			$scope_lookup[ $opt['value'] ] = $opt;
		}

		// Selected scope_fields items.
		$scope_selected = array();
		$saved_scope    = isset( $settings['scope_fields'] ) && is_array( $settings['scope_fields'] ) ? $settings['scope_fields'] : array();
		foreach ( $saved_scope as $sv ) {
			$sv = (string) $sv;
			if ( isset( $scope_lookup[ $sv ] ) ) {
				$scope_selected[] = $scope_lookup[ $sv ];
			} elseif ( '' !== $sv ) {
				$scope_selected[] = array(
					'value' => $sv,
					'label' => $sv,
					'meta'  => '',
					'group' => '',
				);
			}
		}

		// Meta keys selector options & selected items.
		$meta_options  = array();
		$meta_lookup   = array();
		foreach ( $meta_keys as $mk ) {
			if ( empty( $mk['key'] ) ) {
				continue;
			}
			$k          = (string) $mk['key'];
			$sample_str = ! empty( $mk['sample'] ) ? ' · ' . __( 'es:', 'fast-index-live-search-for-woocommerce' ) . ' ' . (string) $mk['sample'] : '';
			$item       = array(
				'value' => $k,
				'label' => ! empty( $mk['label'] ) ? (string) $mk['label'] : $k,
				'meta'  => $k . $sample_str,
				'group' => ! empty( $mk['source'] ) ? (string) $mk['source'] : __( 'Post Meta', 'fast-index-live-search-for-woocommerce' ),
			);
			$meta_options[]    = $item;
			$meta_lookup[ $k ] = $item;
		}
		$meta_selected = array();
		foreach ( (array) $settings['acf_meta_keys'] as $saved_mk ) {
			$saved_mk = (string) $saved_mk;
			if ( isset( $meta_lookup[ $saved_mk ] ) ) {
				$meta_selected[] = $meta_lookup[ $saved_mk ];
			} elseif ( '' !== $saved_mk ) {
				$fallback_item    = array(
					'value' => $saved_mk,
					'label' => $saved_mk,
					'meta'  => $saved_mk,
					'group' => __( 'Salvato', 'fast-index-live-search-for-woocommerce' ),
				);
				$meta_options[]   = $fallback_item;
				$meta_selected[]  = $fallback_item;
			}
		}

		// Unified exclusions & visual filters.
		$excl_static_options = array();
		foreach ( $scope_options as $so ) {
			if ( ! in_array( $so['value'], array( 'field:title', 'attr:__all__', 'meta:__all__' ), true ) ) {
				$excl_static_options[] = $so;
			}
		}

		$excl_index_selected = self::hydrate_selector_items(
			isset( $settings['excluded_index_items'] ) && is_array( $settings['excluded_index_items'] ) ? $settings['excluded_index_items'] : array(),
			isset( $settings['excluded_categories_raw'] ) ? (string) $settings['excluded_categories_raw'] : '',
			isset( $settings['excluded_tags_raw'] ) ? (string) $settings['excluded_tags_raw'] : '',
			isset( $settings['excluded_categories'] ) && is_array( $settings['excluded_categories'] ) ? $settings['excluded_categories'] : array(),
			isset( $settings['excluded_tags'] ) && is_array( $settings['excluded_tags'] ) ? $settings['excluded_tags'] : array(),
			$scope_lookup
		);

		$hidden_display_selected = self::hydrate_selector_items(
			isset( $settings['hidden_display_items'] ) && is_array( $settings['hidden_display_items'] ) ? $settings['hidden_display_items'] : array(),
			isset( $settings['hidden_display_categories_raw'] ) ? (string) $settings['hidden_display_categories_raw'] : '',
			isset( $settings['hidden_display_tags_raw'] ) ? (string) $settings['hidden_display_tags_raw'] : '',
			array(),
			array(),
			$scope_lookup
		);

		// Visible elements & groups selector.
		$grp_std = __( 'Elementi Risultato', 'fast-index-live-search-for-woocommerce' );
		$grp_top = __( 'Sezioni in Alto (Gruppi)', 'fast-index-live-search-for-woocommerce' );
		$grp_ext = __( 'Tassonomie e Attributi nei Metadati', 'fast-index-live-search-for-woocommerce' );

		$visible_options = array(
			array( 'value' => 'el:thumb', 'label' => __( 'Immagine miniatura', 'fast-index-live-search-for-woocommerce' ), 'meta' => 'thumb_url', 'group' => $grp_std ),
			array( 'value' => 'el:categories', 'label' => __( 'Categorie per prodotto', 'fast-index-live-search-for-woocommerce' ), 'meta' => 'product_cat', 'group' => $grp_std ),
			array( 'value' => 'el:tags', 'label' => __( 'Tag per prodotto', 'fast-index-live-search-for-woocommerce' ), 'meta' => 'product_tag', 'group' => $grp_std ),
			array( 'value' => 'el:short_desc', 'label' => __( 'Descrizione breve', 'fast-index-live-search-for-woocommerce' ), 'meta' => 'short_desc', 'group' => $grp_std ),
			array( 'value' => 'el:price', 'label' => __( 'Prezzo', 'fast-index-live-search-for-woocommerce' ), 'meta' => 'price_html', 'group' => $grp_std ),
			array( 'value' => 'el:sku', 'label' => __( 'Codice SKU', 'fast-index-live-search-for-woocommerce' ), 'meta' => '_sku', 'group' => $grp_std ),
			array( 'value' => 'el:action_btn', 'label' => __( 'Pulsante azione', 'fast-index-live-search-for-woocommerce' ), 'meta' => 'action_btn', 'group' => $grp_std ),
			array( 'value' => 'group:product_cat', 'label' => __( 'Sezione Categorie in alto', 'fast-index-live-search-for-woocommerce' ), 'meta' => 'product_cat', 'group' => $grp_top ),
			array( 'value' => 'group:product_tag', 'label' => __( 'Sezione Tag in alto', 'fast-index-live-search-for-woocommerce' ), 'meta' => 'product_tag', 'group' => $grp_top ),
		);

		foreach ( $extra_taxes as $et_slug => $et_info ) {
			if ( empty( $et_info['is_attribute'] ) ) {
				$visible_options[] = array(
					'value' => 'group:' . $et_slug,
					'label' => sprintf(
						/* translators: %s: taxonomy label */
						__( 'Sezione %s in alto', 'fast-index-live-search-for-woocommerce' ),
						$et_info['label']
					),
					'meta'  => $et_slug,
					'group' => $grp_top,
				);
				$visible_options[] = array(
					'value' => 'tax_meta:' . $et_slug,
					'label' => $et_info['label'],
					'meta'  => $et_slug,
					'group' => $grp_ext,
				);
			} else {
				$visible_options[] = array(
					'value' => 'attr_meta:' . $et_slug,
					'label' => $et_info['label'],
					'meta'  => $et_slug,
					'group' => $grp_ext,
				);
			}
		}

		$visible_lookup = array();
		foreach ( $visible_options as $vo ) {
			$visible_lookup[ $vo['value'] ] = $vo;
		}
		$visible_selected = array();
		foreach ( (array) ( $settings['visible_elements'] ?? array() ) as $vv ) {
			$vv = (string) $vv;
			if ( isset( $visible_lookup[ $vv ] ) ) {
				$visible_selected[] = $visible_lookup[ $vv ];
			}
		}

		// Details Panel visible elements (Bulky chip selector in Tab 2, preserving details_show_* & show_details_qty).
		$grp_dp          = __( 'Elementi Pannello Dettagli', 'fast-index-live-search-for-woocommerce' );
		$details_options = array(
			array( 'value' => 'details_show_image', 'label' => __( 'Immagine prodotto', 'fast-index-live-search-for-woocommerce' ), 'meta' => 'details_show_image', 'group' => $grp_dp ),
			array( 'value' => 'details_show_price', 'label' => __( 'Prezzo', 'fast-index-live-search-for-woocommerce' ), 'meta' => 'details_show_price', 'group' => $grp_dp ),
			array( 'value' => 'details_show_sku', 'label' => __( 'Codice SKU', 'fast-index-live-search-for-woocommerce' ), 'meta' => 'details_show_sku', 'group' => $grp_dp ),
			array( 'value' => 'details_show_short_desc', 'label' => __( 'Descrizione breve', 'fast-index-live-search-for-woocommerce' ), 'meta' => 'details_show_short_desc', 'group' => $grp_dp ),
			array( 'value' => 'details_show_categories', 'label' => __( 'Categorie', 'fast-index-live-search-for-woocommerce' ), 'meta' => 'details_show_categories', 'group' => $grp_dp ),
			array( 'value' => 'details_show_tags', 'label' => __( 'Tag', 'fast-index-live-search-for-woocommerce' ), 'meta' => 'details_show_tags', 'group' => $grp_dp ),
			array( 'value' => 'details_show_button', 'label' => __( 'Pulsante azione', 'fast-index-live-search-for-woocommerce' ), 'meta' => 'details_show_button', 'group' => $grp_dp ),
			array( 'value' => 'details_show_qty', 'label' => __( 'Selettore quantità (- / +)', 'fast-index-live-search-for-woocommerce' ), 'meta' => 'details_show_qty', 'group' => $grp_dp ),
		);
		$details_selected = array();
		foreach ( $details_options as $dopt ) {
			$check_key = ( 'details_show_qty' === $dopt['value'] ) ? 'show_details_qty' : $dopt['value'];
			if ( ! empty( $settings[ $check_key ] ) || ! empty( $settings[ $dopt['value'] ] ) ) {
				$details_selected[] = $dopt;
			}
		}

		// Token catalog for Tab 2 searchable token dropdown.
		$token_catalog = array(
			array( 'token' => '{title}', 'label' => __( 'Titolo prodotto', 'fast-index-live-search-for-woocommerce' ), 'group' => __( 'Campi Base', 'fast-index-live-search-for-woocommerce' ), 'sample' => '' ),
			array( 'token' => '{sku}', 'label' => __( 'Codice SKU', 'fast-index-live-search-for-woocommerce' ), 'group' => __( 'Campi Base', 'fast-index-live-search-for-woocommerce' ), 'sample' => '' ),
			array( 'token' => '{price}', 'label' => __( 'Prezzo', 'fast-index-live-search-for-woocommerce' ), 'group' => __( 'Campi Base', 'fast-index-live-search-for-woocommerce' ), 'sample' => '' ),
			array( 'token' => '{short_desc}', 'label' => __( 'Descrizione breve', 'fast-index-live-search-for-woocommerce' ), 'group' => __( 'Campi Base', 'fast-index-live-search-for-woocommerce' ), 'sample' => '' ),
			array( 'token' => '{categories}', 'label' => __( 'Categorie prodotto', 'fast-index-live-search-for-woocommerce' ), 'group' => __( 'Tassonomie Prodotto', 'fast-index-live-search-for-woocommerce' ), 'sample' => '' ),
			array( 'token' => '{tags}', 'label' => __( 'Tag prodotto', 'fast-index-live-search-for-woocommerce' ), 'group' => __( 'Tassonomie Prodotto', 'fast-index-live-search-for-woocommerce' ), 'sample' => '' ),
		);
		foreach ( $product_taxes as $pt_slug => $pt_info ) {
			if ( ! empty( $pt_info['is_builtin'] ) ) {
				continue;
			}
			if ( ! empty( $pt_info['is_attribute'] ) ) {
				$token_catalog[] = array(
					'token'  => '{attr:' . $pt_slug . '}',
					'label'  => $pt_info['label'],
					'group'  => __( 'Attributi Prodotto', 'fast-index-live-search-for-woocommerce' ),
					'sample' => '',
				);
			} else {
				$token_catalog[] = array(
					'token'  => '{tax:' . $pt_slug . '}',
					'label'  => $pt_info['label'],
					'group'  => __( 'Tassonomie Prodotto', 'fast-index-live-search-for-woocommerce' ),
					'sample' => '',
				);
			}
		}
		foreach ( $meta_options as $mo ) {
			$token_catalog[] = array(
				'token'  => '{meta:' . $mo['value'] . '}',
				'label'  => $mo['label'],
				'group'  => __( 'Campi Meta / ACF', 'fast-index-live-search-for-woocommerce' ),
				'sample' => $mo['meta'],
			);
		}
		if ( empty( $meta_options ) ) {
			$token_catalog[] = array(
				'token'  => '{meta:nome_campo}',
				'label'  => __( 'Campo Meta / ACF personalizzato', 'fast-index-live-search-for-woocommerce' ),
				'group'  => __( 'Campi Meta / ACF', 'fast-index-live-search-for-woocommerce' ),
				'sample' => 'meta_key',
			);
		}

		return array(
			'scopeOptions'          => $scope_options,
			'scopeSelected'         => $scope_selected,
			'metaOptions'           => $meta_options,
			'metaSelected'          => $meta_selected,
			'exclStaticOptions'     => $excl_static_options,
			'exclIndexSelected'     => $excl_index_selected,
			'hiddenDisplaySelected' => $hidden_display_selected,
			'visibleOptions'        => $visible_options,
			'visibleSelected'       => $visible_selected,
			'detailsOptions'        => $details_options,
			'detailsSelected'       => $details_selected,
			'tokenCatalog'          => $token_catalog,
		);
	}

	/**
	 * Renders the 5-tab settings page under WooCommerce -> Fast Index Search.
	 * Designed for 100,000+ product catalogs with zero massive get_terms() or postmeta scans on page load.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Non hai i permessi per accedere a questa pagina.', 'fast-index-live-search-for-woocommerce' ) );
		}

		$has_saved_settings = ( false !== get_option( FILSWC_OPTION_SETTINGS, false ) );
		$settings           = filswc_get_settings( true );
		$stats              = FILSWC_Schema::get_stats( true );
		$calibration        = FILSWC_Indexer::get_server_calibration( (int) $stats['total_products'] );
		$effective_batch    = $has_saved_settings ? (int) $settings['batch_size'] : (int) $calibration['recommended_batch_size'];
		$report             = FILSWC_Analytics::get_report();
		$languages          = FILSWC_I18n::get_supported_languages();

		$valid_tabs = array( 'scope', 'autocomplete', 'design', 'redirects', 'analytics' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- UI tab selector.
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'scope';
		if ( ! in_array( $active_tab, $valid_tabs, true ) ) {
			$active_tab = 'scope';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Confirmation notice flags.
		$updated         = isset( $_GET['settings_updated'] ) && '1' === $_GET['settings_updated'];
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Confirmation notice flag.
		$analytics_reset = isset( $_GET['analytics_reset'] ) && '1' === $_GET['analytics_reset'];

		$icon_preview_url = '';
		if ( ! empty( $settings['search_btn_icon_id'] ) ) {
			$maybe_url = wp_get_attachment_image_url( (int) $settings['search_btn_icon_id'], 'thumbnail' );
			if ( $maybe_url ) {
				$icon_preview_url = $maybe_url;
			}
		}

		$export_csv_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=filswc_export_analytics' ),
			'filswc_analytics_action'
		);
		$reset_analytics_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=filswc_reset_analytics' ),
			'filswc_analytics_action'
		);
		$is_admin_rtl = FILSWC_I18n::is_admin_rtl();
		$is_front_rtl = FILSWC_I18n::is_frontend_rtl();
		$front_defs   = FILSWC_I18n::get_default_texts_for_locale( $settings['frontend_language'] );
		?>
		<div class="wrap filswc-admin-wrap<?php echo $is_admin_rtl ? ' filswc-admin-rtl' : ''; ?>" dir="<?php echo $is_admin_rtl ? 'rtl' : 'ltr'; ?>">
			<h1><?php esc_html_e( 'Fast Index Live Search for WooCommerce', 'fast-index-live-search-for-woocommerce' ); ?></h1>
			<p class="filswc-subtitle">
				<?php esc_html_e( 'Motore di ricerca MySQL 8 / InnoDB FULLTEXT con tabella indice dedicata per cataloghi WooCommerce ad alto volume.', 'fast-index-live-search-for-woocommerce' ); ?>
			</p>

			<?php if ( $updated ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Impostazioni salvate correttamente.', 'fast-index-live-search-for-woocommerce' ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( $analytics_reset ) : ?>
				<div class="notice notice-info is-dismissible">
					<p><?php esc_html_e( 'Statistiche di ricerca azzerate correttamente.', 'fast-index-live-search-for-woocommerce' ); ?></p>
				</div>
			<?php endif; ?>

			<nav class="nav-tab-wrapper filswc-tabs" role="tablist">
				<button type="button" role="tab" class="nav-tab <?php echo 'scope' === $active_tab ? 'nav-tab-active' : ''; ?>" data-filswc-tab="scope">
					<?php esc_html_e( '1. Ricerca e Indice', 'fast-index-live-search-for-woocommerce' ); ?>
				</button>
				<button type="button" role="tab" class="nav-tab <?php echo 'autocomplete' === $active_tab ? 'nav-tab-active' : ''; ?>" data-filswc-tab="autocomplete">
					<?php esc_html_e( '2. Tendina e Pannello Dettagli', 'fast-index-live-search-for-woocommerce' ); ?>
				</button>
				<button type="button" role="tab" class="nav-tab <?php echo 'design' === $active_tab ? 'nav-tab-active' : ''; ?>" data-filswc-tab="design">
					<?php esc_html_e( '3. Aspetto, Lingua e Layout', 'fast-index-live-search-for-woocommerce' ); ?>
				</button>
				<button type="button" role="tab" class="nav-tab <?php echo 'redirects' === $active_tab ? 'nav-tab-active' : ''; ?>" data-filswc-tab="redirects">
					<?php esc_html_e( '4. Reindirizzamenti e Indicizzazione', 'fast-index-live-search-for-woocommerce' ); ?>
				</button>
				<button type="button" role="tab" class="nav-tab <?php echo 'analytics' === $active_tab ? 'nav-tab-active' : ''; ?>" data-filswc-tab="analytics">
					<?php esc_html_e( '5. Statistiche di Ricerca', 'fast-index-live-search-for-woocommerce' ); ?>
				</button>
			</nav>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="filswc-settings-form">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SETTINGS_ACTION ); ?>" />
				<input type="hidden" name="filswc_active_tab" id="filswc-active-tab-input" value="<?php echo esc_attr( $active_tab ); ?>" />
				<?php wp_nonce_field( self::SETTINGS_NONCE ); ?>

				<!-- TAB 1: RICERCA E INDICE -->
				<div class="filswc-tab-panel" data-filswc-panel="scope" <?php echo 'scope' !== $active_tab ? 'hidden' : ''; ?>>
					<div class="filswc-card">
						<h2><?php esc_html_e( 'Campi inclusi nella ricerca (indice FULLTEXT)', 'fast-index-live-search-for-woocommerce' ); ?></h2>
						<p class="description">
							<?php esc_html_e( 'Scegli campi base, tassonomie prodotto, attributi pa_* e campi personalizzati inclusi nella ricerca FULLTEXT. Clicca nel riquadro e digita per filtrare e aggiungere.', 'fast-index-live-search-for-woocommerce' ); ?>
						</p>
						<input type="hidden" name="filswc[scope_fields_submitted]" value="1" />
						<div class="filswc-bulky-mount" id="filswc-bulky-scope" data-bulky-field="scope_fields"></div>
					</div>

					<div class="filswc-card">
						<h2><?php esc_html_e( 'Tolleranza refusi e Sinonimi', 'fast-index-live-search-for-woocommerce' ); ?></h2>
						<table class="form-table">
							<tr>
								<th scope="row"><label for="filswc-fuzzy"><?php esc_html_e( 'Ricerca approssimata (tolleranza errori)', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
								<td>
									<select id="filswc-fuzzy" name="filswc[fuzzy_matching]">
										<option value="disabled" <?php selected( $settings['fuzzy_matching'], 'disabled' ); ?>><?php esc_html_e( 'Disabilitata (solo corrispondenza esatta)', 'fast-index-live-search-for-woocommerce' ); ?></option>
										<option value="moderate" <?php selected( $settings['fuzzy_matching'], 'moderate' ); ?>><?php esc_html_e( 'Normale (tollera 1-2 errori di battitura)', 'fast-index-live-search-for-woocommerce' ); ?></option>
										<option value="high" <?php selected( $settings['fuzzy_matching'], 'high' ); ?>><?php esc_html_e( 'Forte (tollera più varianti ortografiche)', 'fast-index-live-search-for-woocommerce' ); ?></option>
									</select>
									<p class="description"><?php esc_html_e( 'Entra in azione automaticamente quando la ricerca esatta non trova risultati.', 'fast-index-live-search-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="filswc-synonyms"><?php esc_html_e( 'Sinonimi personalizzati (1 gruppo per riga)', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
								<td>
									<textarea id="filswc-synonyms" name="filswc[synonyms_raw]" rows="4" class="large-text" placeholder="<?php echo esc_attr( "cuffie, auricolari, headset\nscarpe, sneakers, calzature\nvasco, vasco rossi" ); ?>"><?php echo esc_textarea( (string) $settings['synonyms_raw'] ); ?></textarea>
									<p class="description"><?php esc_html_e( 'Inserisci termini equivalenti separati da virgola, un gruppo per riga.', 'fast-index-live-search-for-woocommerce' ); ?></p>
								</td>
							</tr>
						</table>
					</div>

					<div class="filswc-card">
						<h2><?php esc_html_e( 'Pesi Rilevanza Campi (Ricerca pesata)', 'fast-index-live-search-for-woocommerce' ); ?></h2>
						<p class="description">
							<?php esc_html_e( 'Assegna un peso da 0 a 50 per dare priorità ai risultati che corrispondono nei campi più importanti (es. Titolo o SKU prima della descrizione breve).', 'fast-index-live-search-for-woocommerce' ); ?>
						</p>
						<div class="filswc-weights-grid">
							<label class="filswc-weight-box">
								<span><?php esc_html_e( 'Peso Titolo prodotto', 'fast-index-live-search-for-woocommerce' ); ?></span>
								<input type="number" name="filswc[weight_title]" min="0" max="50" value="<?php echo esc_attr( (string) ( $settings['weight_title'] ?? 10 ) ); ?>" class="small-text" />
							</label>
							<label class="filswc-weight-box">
								<span><?php esc_html_e( 'Peso Codice SKU', 'fast-index-live-search-for-woocommerce' ); ?></span>
								<input type="number" name="filswc[weight_sku]" min="0" max="50" value="<?php echo esc_attr( (string) ( $settings['weight_sku'] ?? 8 ) ); ?>" class="small-text" />
							</label>
							<label class="filswc-weight-box">
								<span><?php esc_html_e( 'Peso Tag e Tassonomie', 'fast-index-live-search-for-woocommerce' ); ?></span>
								<input type="number" name="filswc[weight_tags]" min="0" max="50" value="<?php echo esc_attr( (string) ( $settings['weight_tags'] ?? 5 ) ); ?>" class="small-text" />
							</label>
							<label class="filswc-weight-box">
								<span><?php esc_html_e( 'Peso Categorie', 'fast-index-live-search-for-woocommerce' ); ?></span>
								<input type="number" name="filswc[weight_categories]" min="0" max="50" value="<?php echo esc_attr( (string) ( $settings['weight_categories'] ?? 3 ) ); ?>" class="small-text" />
							</label>
							<label class="filswc-weight-box">
								<span><?php esc_html_e( 'Peso Descrizione breve', 'fast-index-live-search-for-woocommerce' ); ?></span>
								<input type="number" name="filswc[weight_short_desc]" min="0" max="50" value="<?php echo esc_attr( (string) ( $settings['weight_short_desc'] ?? 1 ) ); ?>" class="small-text" />
							</label>
							<label class="filswc-weight-box">
								<span><?php esc_html_e( 'Peso Descrizione estesa', 'fast-index-live-search-for-woocommerce' ); ?></span>
								<input type="number" name="filswc[weight_content]" min="0" max="50" value="<?php echo esc_attr( (string) ( $settings['weight_content'] ?? 1 ) ); ?>" class="small-text" />
							</label>
							<label class="filswc-weight-box">
								<span><?php esc_html_e( 'Peso Campi Meta / Attributi', 'fast-index-live-search-for-woocommerce' ); ?></span>
								<input type="number" name="filswc[weight_meta]" min="0" max="50" value="<?php echo esc_attr( (string) ( $settings['weight_meta'] ?? 2 ) ); ?>" class="small-text" />
							</label>
						</div>
					</div>

					<div class="filswc-card">
						<h2><?php esc_html_e( 'Contenuti WordPress aggiuntivi (opzionale)', 'fast-index-live-search-for-woocommerce' ); ?></h2>
						<p class="description">
							<?php esc_html_e( 'Mostra articoli e pagine pubblicate in fondo alla tendina tramite una query separata e leggera (max 4 per sezione), senza appesantire la tabella indice dei prodotti.', 'fast-index-live-search-for-woocommerce' ); ?>
						</p>
						<div class="filswc-checkbox-grid">
							<label class="filswc-check-item">
								<input type="checkbox" name="filswc[show_posts]" value="1" <?php checked( ! empty( $settings['show_posts'] ) ); ?> />
								<span><?php esc_html_e( 'Mostra Articoli del blog nei risultati', 'fast-index-live-search-for-woocommerce' ); ?></span>
							</label>
							<label class="filswc-check-item">
								<input type="checkbox" name="filswc[show_pages]" value="1" <?php checked( ! empty( $settings['show_pages'] ) ); ?> />
								<span><?php esc_html_e( 'Mostra Pagine informative nei risultati', 'fast-index-live-search-for-woocommerce' ); ?></span>
							</label>
						</div>
					</div>

					<div class="filswc-card">
						<div class="filswc-card-head-row">
							<h2><?php esc_html_e( 'Campi personalizzati (ACF / meta) e Prefissi universali', 'fast-index-live-search-for-woocommerce' ); ?></h2>
							<button type="button" class="button button-secondary" id="filswc-btn-discover-meta">
								<?php esc_html_e( 'Rileva campi personalizzati (su richiesta)', 'fast-index-live-search-for-woocommerce' ); ?>
							</button>
						</div>
						<p class="description">
							<?php esc_html_e( 'Per cataloghi con oltre 100.000 prodotti i campi meta non vengono scansionati all’apertura della pagina. Premi il pulsante sopra per campionare gli ultimi 500 prodotti (con valori di esempio) oppure digita una chiave personalizzata.', 'fast-index-live-search-for-woocommerce' ); ?>
						</p>
						<p class="filswc-muted" id="filswc-discover-meta-status" hidden></p>

						<div class="filswc-bulky-mount" id="filswc-bulky-acf-meta" data-bulky-field="acf_meta_keys"></div>

						<table class="form-table">
							<tr>
								<th scope="row">
									<label for="filswc-custom-meta"><?php esc_html_e( 'Chiavi meta manuali ricercabili (separate da virgola)', 'fast-index-live-search-for-woocommerce' ); ?></label>
								</th>
								<td>
									<input type="text" id="filswc-custom-meta" name="filswc[custom_meta_keys_raw]" value="<?php echo esc_attr( $settings['custom_meta_keys_raw'] ); ?>" class="large-text" placeholder="es. codice_ean, marchio_produttore, tonalita" />
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="filswc-tag-prefixes-input"><?php esc_html_e( 'Prefissi universali per ricerca e ordine di priorità (tutte le tassonomie, attributi e meta)', 'fast-index-live-search-for-woocommerce' ); ?></label>
								</th>
								<td>
									<input type="hidden" id="filswc-tag-prefixes" name="filswc[tag_prefixes_to_clean]" value="<?php echo esc_attr( $settings['tag_prefixes_to_clean'] ); ?>" />
									<div id="filswc-prefixes-editor" class="filswc-prefix-editor"></div>
									<p class="description">
										<?php esc_html_e( 'Applicato a categorie, tag, tassonomie personalizzate, attributi pa_* e campi meta/ACF: indicizza sia il valore completo sia la parte ripulita dopo i due punti, e definisce l’ordine di priorità a schermo (in ordine alfabetico dentro ogni gruppo).', 'fast-index-live-search-for-woocommerce' ); ?>
									</p>
								</td>
							</tr>
						</table>
					</div>

					<div class="filswc-card">
						<h2><?php esc_html_e( 'Esclusi dall’indice (non indicizzati né ricercabili)', 'fast-index-live-search-for-woocommerce' ); ?></h2>
						<p>
							<label class="filswc-check-item">
								<input type="checkbox" name="filswc[exclude_out_of_stock]" value="1" <?php checked( ! empty( $settings['exclude_out_of_stock'] ) ); ?> />
								<strong><?php esc_html_e( 'Escludi prodotti esauriti dai risultati', 'fast-index-live-search-for-woocommerce' ); ?></strong>
							</label>
						</p>
						<p class="description">
							<?php esc_html_e( 'Cerca ed escludi categorie, tag, brand, tassonomie, campi o attributi dall’indicizzazione. La ricerca interroga al massimo 30 termini per volta per restare istantanea su cataloghi con oltre 10.460 tag.', 'fast-index-live-search-for-woocommerce' ); ?>
						</p>
						<input type="hidden" name="filswc[excluded_index_submitted]" value="1" />
						<div class="filswc-bulky-mount" id="filswc-bulky-excl-index" data-bulky-field="excluded_index_items"></div>
					</div>
				</div>

				<!-- TAB 2: TENDINA E PANNELLO DETTAGLI -->
				<div class="filswc-tab-panel" data-filswc-panel="autocomplete" <?php echo 'autocomplete' !== $active_tab ? 'hidden' : ''; ?>>
					<div class="filswc-card">
						<h2><?php esc_html_e( 'Comportamento e Testi della Tendina', 'fast-index-live-search-for-woocommerce' ); ?></h2>
						<table class="form-table">
							<tr>
								<th scope="row"><label for="filswc-max-results"><?php esc_html_e( 'Numero massimo di risultati (1–50)', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
								<td>
									<input type="number" id="filswc-max-results" name="filswc[max_results]" min="1" max="50" value="<?php echo esc_attr( (string) $settings['max_results'] ); ?>" class="small-text" />
									<p class="description"><?php esc_html_e( 'Predefinito: 20. Applicato sia al limite della query SQL sia alla tendina visiva.', 'fast-index-live-search-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="filswc-dropdown-max-height"><?php esc_html_e( 'Altezza massima tendina e Pannello Dettagli (px)', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
								<td>
									<input type="number" id="filswc-dropdown-max-height" name="filswc[dropdown_max_height]" min="220" max="900" step="10" value="<?php echo esc_attr( (string) ( $settings['dropdown_max_height'] ?? 450 ) ); ?>" class="small-text" />
									<p class="description"><?php esc_html_e( 'Predefinito: 450 px (intervallo 220–900 px). Regola l’altezza massima prima dello scorrimento interno.', 'fast-index-live-search-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="filswc-min-chars"><?php esc_html_e( 'Caratteri minimi per avviare la ricerca (1–5)', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
								<td>
									<input type="number" id="filswc-min-chars" name="filswc[min_chars]" min="1" max="5" value="<?php echo esc_attr( (string) ( $settings['min_chars'] ?? 2 ) ); ?>" class="small-text" />
									<p class="description"><?php esc_html_e( 'Numero minimo di caratteri digitati prima di inviare la richiesta al server.', 'fast-index-live-search-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="filswc-debounce"><?php esc_html_e( 'Ritardo di digitazione in ms (attesa prima della ricerca)', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
								<td>
									<input type="number" id="filswc-debounce" name="filswc[debounce_ms]" min="0" max="1500" step="10" value="<?php echo esc_attr( (string) $settings['debounce_ms'] ); ?>" class="small-text" />
									<p class="description"><?php esc_html_e( 'Consigliato: 120–150 ms (0 ms = ricerca istantanea). Valori inferiori a 100 ms aumentano le richieste al server sui cataloghi grandi.', 'fast-index-live-search-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="filswc-search-placeholder"><?php esc_html_e( 'Testo suggerito nella barra di ricerca', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
								<td>
									<input type="text" id="filswc-search-placeholder" name="filswc[search_placeholder]" value="<?php echo esc_attr( (string) $settings['search_placeholder'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Cerca nel catalogo prodotti...', 'fast-index-live-search-for-woocommerce' ); ?>" />
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="filswc-no-results"><?php esc_html_e( 'Messaggio "Nessun risultato"', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
								<td>
									<input type="text" id="filswc-no-results" name="filswc[text_no_results]" value="<?php echo esc_attr( $settings['text_no_results'] ); ?>" class="regular-text" />
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="filswc-view-all"><?php esc_html_e( 'Testo "Vedi tutti i risultati"', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
								<td>
									<input type="text" id="filswc-view-all" name="filswc[text_view_all]" value="<?php echo esc_attr( $settings['text_view_all'] ); ?>" class="regular-text" />
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Cronologia ricerche utente', 'fast-index-live-search-for-woocommerce' ); ?></th>
								<td>
									<label class="filswc-check-item">
										<input type="checkbox" name="filswc[enable_search_history]" value="1" <?php checked( ! empty( $settings['enable_search_history'] ) ); ?> />
										<span><?php esc_html_e( 'Mostra le ricerche recenti salvate nel browser quando la barra viene selezionata', 'fast-index-live-search-for-woocommerce' ); ?></span>
									</label>
								</td>
							</tr>
						</table>
					</div>

					<div class="filswc-card">
						<h2><?php esc_html_e( 'Composizione a Segnaposto Universali (Token)', 'fast-index-live-search-for-woocommerce' ); ?></h2>
						<p class="description">
							<?php esc_html_e( 'Personalizza esattamente come vengono composti i testi in ogni riga e nel Pannello Dettagli, per qualsiasi tipo di negozio. Seleziona prima uno dei 4 campi qui sotto, poi scegli un segnaposto dal menu a tendina ricercabile per inserirlo al cursore.', 'fast-index-live-search-for-woocommerce' ); ?>
						</p>
						<div id="filswc-token-picker" class="filswc-token-picker"></div>
						<table class="form-table">
							<tr>
								<th scope="row"><label for="filswc-tpl-row-title"><?php esc_html_e( 'Formato titolo risultato', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
								<td>
									<input type="text" id="filswc-tpl-row-title" name="filswc[template_row_title]" value="<?php echo esc_attr( (string) ( $settings['template_row_title'] ?? '{title}' ) ); ?>" class="large-text" placeholder="{title}" data-filswc-template-input data-filswc-field-label="<?php esc_attr_e( 'Formato titolo risultato', 'fast-index-live-search-for-woocommerce' ); ?>" />
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="filswc-tpl-row-meta"><?php esc_html_e( 'Formato riga metadati risultato', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
								<td>
									<input type="text" id="filswc-tpl-row-meta" name="filswc[template_row_meta]" value="<?php echo esc_attr( (string) ( $settings['template_row_meta'] ?? '{categories} · {tags}' ) ); ?>" class="large-text" placeholder="{categories} · {tags}" data-filswc-template-input data-filswc-field-label="<?php esc_attr_e( 'Formato riga metadati risultato', 'fast-index-live-search-for-woocommerce' ); ?>" />
									<p class="description"><?php esc_html_e( 'Esempi: "{categories} · {tags}", "{sku} · {tax:product_brand} · {meta:marca}".', 'fast-index-live-search-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="filswc-tpl-row-desc"><?php esc_html_e( 'Formato descrizione breve risultato', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
								<td>
									<input type="text" id="filswc-tpl-row-desc" name="filswc[template_row_desc]" value="<?php echo esc_attr( (string) ( $settings['template_row_desc'] ?? '{short_desc}' ) ); ?>" class="large-text" placeholder="{short_desc}" data-filswc-template-input data-filswc-field-label="<?php esc_attr_e( 'Formato descrizione breve risultato', 'fast-index-live-search-for-woocommerce' ); ?>" />
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="filswc-tpl-details-meta"><?php esc_html_e( 'Formato metadati Pannello Dettagli', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
								<td>
									<input type="text" id="filswc-tpl-details-meta" name="filswc[template_details_meta]" value="<?php echo esc_attr( (string) ( $settings['template_details_meta'] ?? '{categories} · {tags}' ) ); ?>" class="large-text" placeholder="{categories} · {tags}" data-filswc-template-input data-filswc-field-label="<?php esc_attr_e( 'Formato metadati Pannello Dettagli', 'fast-index-live-search-for-woocommerce' ); ?>" />
									<p class="description"><?php esc_html_e( 'Se usi nuovi segnaposto {meta:nome_campo}, {tax:...} o {attr:...}, aggiorna l’indice nella Scheda 4 per salvarli in tabella.', 'fast-index-live-search-for-woocommerce' ); ?></p>
								</td>
							</tr>
						</table>
					</div>

					<div class="filswc-card">
						<h2><?php esc_html_e( 'Filtri solo visivi (restano indicizzati e ricercabili)', 'fast-index-live-search-for-woocommerce' ); ?></h2>
						<p class="description">
							<?php esc_html_e( 'A differenza della Scheda 1, queste opzioni nascondono prefissi, tassonomie, categorie, tag o campi soltanto alla vista nella tendina e nel Pannello Dettagli, mantenendoli pienamente attivi nella ricerca.', 'fast-index-live-search-for-woocommerce' ); ?>
						</p>
						<p>
							<label class="filswc-check-item">
								<input type="checkbox" name="filswc[hide_tag_prefixes_display]" value="1" <?php checked( ! empty( $settings['hide_tag_prefixes_display'] ) ); ?> />
								<strong><?php esc_html_e( 'Nascondi i prefissi nella sola visualizzazione su tag, categorie, tassonomie, attributi e meta (es. mostra “Vasco Rossi” anziché “Artista: Vasco Rossi”)', 'fast-index-live-search-for-woocommerce' ); ?></strong>
							</label>
						</p>
						<input type="hidden" name="filswc[hidden_display_submitted]" value="1" />
						<div class="filswc-bulky-mount" id="filswc-bulky-hidden-display" data-bulky-field="hidden_display_items"></div>
					</div>

					<div class="filswc-card">
						<h2><?php esc_html_e( 'Tendina Principale (Lista Risultati)', 'fast-index-live-search-for-woocommerce' ); ?></h2>
						<p class="description">
							<?php esc_html_e( 'Configura in modo indipendente elementi visibili, sezioni in alto e aspetto della miniatura nella lista risultati a sinistra.', 'fast-index-live-search-for-woocommerce' ); ?>
						</p>
						<input type="hidden" name="filswc[visible_elements_submitted]" value="1" />
						<div class="filswc-bulky-mount" id="filswc-bulky-visible-elements" data-bulky-field="visible_elements"></div>
						<table class="form-table">
							<tr>
								<th scope="row"><label for="filswc-list-image-fit"><?php esc_html_e( 'Adattamento miniatura nella lista', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
								<td>
									<select id="filswc-list-image-fit" name="filswc[list_image_fit]">
										<option value="cover" <?php selected( (string) ( $settings['list_image_fit'] ?? 'cover' ), 'cover' ); ?>>
											<?php esc_html_e( 'Ritaglia e riempi il riquadro (cover)', 'fast-index-live-search-for-woocommerce' ); ?>
										</option>
										<option value="contain" <?php selected( (string) ( $settings['list_image_fit'] ?? 'cover' ), 'contain' ); ?>>
											<?php esc_html_e( 'Immagine intera senza tagli (contain)', 'fast-index-live-search-for-woocommerce' ); ?>
										</option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="filswc-list-image-size"><?php esc_html_e( 'Dimensione miniatura lista (px)', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
								<td>
									<input type="number" id="filswc-list-image-size" name="filswc[list_image_size]" min="28" max="96" step="2" value="<?php echo esc_attr( (string) ( $settings['list_image_size'] ?? 48 ) ); ?>" class="small-text" />
									<p class="description"><?php esc_html_e( 'Predefinito: 48 px (intervallo 28–96 px).', 'fast-index-live-search-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="filswc-short-limit"><?php esc_html_e( 'Limite caratteri descrizione breve', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
								<td>
									<input type="number" id="filswc-short-limit" name="filswc[short_desc_limit]" min="20" max="300" value="<?php echo esc_attr( (string) $settings['short_desc_limit'] ); ?>" class="small-text" />
								</td>
							</tr>
						</table>
					</div>

					<div class="filswc-card">
						<h2><?php esc_html_e( 'Pannello Dettagli Laterale (Hover Desktop)', 'fast-index-live-search-for-woocommerce' ); ?></h2>
						<p class="description">
							<?php esc_html_e( 'Il Pannello Dettagli è completamente indipendente dalla tendina principale: si adatta automaticamente in altezza al proprio contenuto e non taglia le immagini verticali/orizzontali quando usi "contain".', 'fast-index-live-search-for-woocommerce' ); ?>
						</p>
						<table class="form-table">
							<tr>
								<th scope="row"><?php esc_html_e( 'Pannello Dettagli al passaggio del mouse', 'fast-index-live-search-for-woocommerce' ); ?></th>
								<td>
									<label class="filswc-check-item">
										<input type="checkbox" name="filswc[enable_details_panel]" value="1" <?php checked( ! empty( $settings['enable_details_panel'] ) ); ?> data-filswc-preview-toggle="enable_details_panel" />
										<span><?php esc_html_e( 'Mostra il Pannello Dettagli laterale quando si passa sopra un risultato', 'fast-index-live-search-for-woocommerce' ); ?></span>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Elementi mostrati nel Pannello Dettagli', 'fast-index-live-search-for-woocommerce' ); ?></th>
								<td>
									<input type="hidden" name="filswc[details_elements_submitted]" value="1" />
									<div class="filswc-bulky-mount" id="filswc-bulky-details-elements" data-bulky-field="details_elements"></div>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="filswc-details-image-fit"><?php esc_html_e( 'Adattamento immagine Pannello Dettagli', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
								<td>
									<select id="filswc-details-image-fit" name="filswc[details_image_fit]">
										<option value="contain" <?php selected( (string) ( $settings['details_image_fit'] ?? 'contain' ), 'contain' ); ?>>
											<?php esc_html_e( 'Immagine intera senza tagli (contain)', 'fast-index-live-search-for-woocommerce' ); ?>
										</option>
										<option value="cover" <?php selected( (string) ( $settings['details_image_fit'] ?? 'contain' ), 'cover' ); ?>>
											<?php esc_html_e( 'Ritaglia e riempi il riquadro (cover)', 'fast-index-live-search-for-woocommerce' ); ?>
										</option>
									</select>
									<p class="description"><?php esc_html_e( 'Con "contain" l’immagine mantiene le proporzioni reali senza tagli laterali o superiori.', 'fast-index-live-search-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="filswc-details-img-max-height"><?php esc_html_e( 'Altezza massima immagine Pannello Dettagli (px)', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
								<td>
									<input type="number" id="filswc-details-img-max-height" name="filswc[details_image_max_height]" min="100" max="400" step="10" value="<?php echo esc_attr( (string) ( $settings['details_image_max_height'] ?? 220 ) ); ?>" class="small-text" />
									<p class="description"><?php esc_html_e( 'Predefinito: 220 px (intervallo 100–400 px).', 'fast-index-live-search-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="filswc-action-text"><?php esc_html_e( 'Testo pulsante azione', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
								<td>
									<input type="text" id="filswc-action-text" name="filswc[action_btn_text]" value="<?php echo esc_attr( $settings['action_btn_text'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $front_defs['action_btn_text'] ); ?>" data-filswc-preview-text="action_btn_text" />
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="filswc-action-behavior"><?php esc_html_e( 'Comportamento pulsante azione', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
								<td>
									<select id="filswc-action-behavior" name="filswc[action_btn_behavior]">
										<option value="ajax_add_to_cart" <?php selected( $settings['action_btn_behavior'], 'ajax_add_to_cart' ); ?>>
											<?php esc_html_e( 'Aggiunta diretta al carrello (?add-to-cart=ID)', 'fast-index-live-search-for-woocommerce' ); ?>
										</option>
										<option value="product_link" <?php selected( $settings['action_btn_behavior'], 'product_link' ); ?>>
											<?php esc_html_e( 'Collegamento diretto alla scheda prodotto', 'fast-index-live-search-for-woocommerce' ); ?>
										</option>
									</select>
								</td>
							</tr>
						</table>
					</div>
				</div>

				<!-- TAB 3: ASPETTO, LINGUA E LAYOUT -->
				<div class="filswc-tab-panel" data-filswc-panel="design" <?php echo 'design' !== $active_tab ? 'hidden' : ''; ?>>
					<div class="filswc-design-layout">
						<div class="filswc-design-controls">
							<div class="filswc-card">
								<h2><?php esc_html_e( 'Lingue Bacheca e Barra Pubblica', 'fast-index-live-search-for-woocommerce' ); ?></h2>
								<table class="form-table">
									<tr>
										<th scope="row"><label for="filswc-admin-lang"><?php esc_html_e( 'Lingua Bacheca del Plugin', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
										<td>
											<select id="filswc-admin-lang" name="filswc[admin_language]">
												<?php foreach ( $languages as $code => $lang_label ) : ?>
													<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $settings['admin_language'], $code ); ?>>
														<?php echo esc_html( $lang_label ); ?>
													</option>
												<?php endforeach; ?>
											</select>
										</td>
									</tr>
									<tr>
										<th scope="row"><label for="filswc-front-lang"><?php esc_html_e( 'Lingua Barra di Ricerca sul Sito', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
										<td>
											<select id="filswc-front-lang" name="filswc[frontend_language]">
												<?php foreach ( $languages as $code => $lang_label ) : ?>
													<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $settings['frontend_language'], $code ); ?>>
														<?php echo esc_html( $lang_label ); ?>
													</option>
												<?php endforeach; ?>
											</select>
											<p class="description"><?php esc_html_e( 'Scegli la lingua per le etichette di sistema della tendina e dei risultati sul sito, indipendentemente dalla bacheca.', 'fast-index-live-search-for-woocommerce' ); ?></p>
											<div style="margin-top:8px;">
												<button type="button" class="button button-secondary" id="filswc-apply-lang-defaults">
													<?php esc_html_e( 'Applica testi predefiniti della lingua', 'fast-index-live-search-for-woocommerce' ); ?>
												</button>
												<span id="filswc-lang-defaults-msg" class="filswc-muted" style="margin-inline-start:8px;" hidden></span>
											</div>
										</td>
									</tr>
								</table>
							</div>

							<div class="filswc-card">
								<h2><?php esc_html_e( 'Aspetto, Dispositivi Mobili e Caricamento', 'fast-index-live-search-for-woocommerce' ); ?></h2>
								<table class="form-table">
									<tr>
										<th scope="row"><?php esc_html_e( 'Mostra pulsante Cerca', 'fast-index-live-search-for-woocommerce' ); ?></th>
										<td>
											<label class="filswc-check-item">
												<input type="checkbox" id="filswc-show-submit" name="filswc[show_submit_btn]" value="1" <?php checked( ! empty( $settings['show_submit_btn'] ) ); ?> />
												<span><?php esc_html_e( 'Visualizza il pulsante di invio all’interno della barra', 'fast-index-live-search-for-woocommerce' ); ?></span>
											</label>
										</td>
									</tr>
									<tr>
										<th scope="row"><?php esc_html_e( 'Ricerca vocale (microfono)', 'fast-index-live-search-for-woocommerce' ); ?></th>
										<td>
											<label class="filswc-check-item">
												<input type="checkbox" id="filswc-enable-voice" name="filswc[enable_voice_search]" value="1" <?php checked( ! empty( $settings['enable_voice_search'] ) ); ?> />
												<span><?php esc_html_e( 'Mostra icona microfono per dettatura vocale (nascosta automaticamente se il browser non la supporta)', 'fast-index-live-search-for-woocommerce' ); ?></span>
											</label>
										</td>
									</tr>
									<tr>
										<th scope="row"><label for="filswc-max-width"><?php esc_html_e( 'Larghezza massima barra (px)', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
										<td>
											<input type="number" id="filswc-max-width" name="filswc[max_form_width]" min="0" max="1600" step="10" value="<?php echo esc_attr( (string) ( $settings['max_form_width'] ?? 0 ) ); ?>" class="small-text" />
											<p class="description"><?php esc_html_e( '0 = larghezza piena al 100% del contenitore.', 'fast-index-live-search-for-woocommerce' ); ?></p>
										</td>
									</tr>
									<tr>
										<th scope="row"><label for="filswc-border-radius"><?php esc_html_e( 'Arrotondamento bordi (px)', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
										<td>
											<input type="number" id="filswc-border-radius" name="filswc[border_radius]" min="0" max="30" value="<?php echo esc_attr( (string) ( $settings['border_radius'] ?? 10 ) ); ?>" class="small-text" />
										</td>
									</tr>
									<tr>
										<th scope="row"><?php esc_html_e( 'Indicatore di caricamento', 'fast-index-live-search-for-woocommerce' ); ?></th>
										<td>
											<label class="filswc-check-item">
												<input type="checkbox" id="filswc-show-preloader" name="filswc[show_preloader]" value="1" <?php checked( ! empty( $settings['show_preloader'] ) ); ?> />
												<span><?php esc_html_e( 'Mostra rotellina animata durante il caricamento dei risultati', 'fast-index-live-search-for-woocommerce' ); ?></span>
											</label>
										</td>
									</tr>
									<tr>
										<th scope="row"><?php esc_html_e( 'Schermo intero mobile e Sfondo oscurato', 'fast-index-live-search-for-woocommerce' ); ?></th>
										<td>
											<label class="filswc-check-item">
												<input type="checkbox" name="filswc[mobile_overlay]" value="1" <?php checked( ! empty( $settings['mobile_overlay'] ) ); ?> />
												<span><?php esc_html_e( 'Apri ricerca a schermo intero sui dispositivi mobili', 'fast-index-live-search-for-woocommerce' ); ?></span>
											</label>
											<label class="filswc-check-item">
												<input type="checkbox" name="filswc[darkened_background]" value="1" <?php checked( ! empty( $settings['darkened_background'] ) ); ?> />
												<span><?php esc_html_e( 'Oscura lo sfondo della pagina quando la tendina è aperta', 'fast-index-live-search-for-woocommerce' ); ?></span>
											</label>
										</td>
									</tr>
									<tr>
										<th scope="row"><label for="filswc-mobile-bp"><?php esc_html_e( 'Soglia schermo mobile (px)', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
										<td>
											<input type="number" id="filswc-mobile-bp" name="filswc[mobile_breakpoint]" min="360" max="1280" value="<?php echo esc_attr( (string) ( $settings['mobile_breakpoint'] ?? 768 ) ); ?>" class="small-text" />
										</td>
									</tr>
									<tr>
										<th scope="row"><label for="filswc-btn-mode"><?php esc_html_e( 'Contenuto pulsante Cerca', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
										<td>
											<select id="filswc-btn-mode" name="filswc[search_btn_mode]">
												<option value="icon" <?php selected( $settings['search_btn_mode'], 'icon' ); ?>><?php esc_html_e( 'Icona lente predefinita', 'fast-index-live-search-for-woocommerce' ); ?></option>
												<option value="custom_image" <?php selected( $settings['search_btn_mode'], 'custom_image' ); ?>><?php esc_html_e( 'Immagine o logo personalizzato (Libreria Media)', 'fast-index-live-search-for-woocommerce' ); ?></option>
												<option value="text" <?php selected( $settings['search_btn_mode'], 'text' ); ?>><?php esc_html_e( 'Solo testo', 'fast-index-live-search-for-woocommerce' ); ?></option>
												<option value="icon_text" <?php selected( $settings['search_btn_mode'], 'icon_text' ); ?>><?php esc_html_e( 'Icona + Testo', 'fast-index-live-search-for-woocommerce' ); ?></option>
											</select>
										</td>
									</tr>
									<tr>
										<th scope="row"><label for="filswc-search-btn-text"><?php esc_html_e( 'Testo pulsante Cerca', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
										<td>
											<input type="text" id="filswc-search-btn-text" name="filswc[search_btn_text]" value="<?php echo esc_attr( $settings['search_btn_text'] ); ?>" class="regular-text" />
										</td>
									</tr>
									<tr>
										<th scope="row"><?php esc_html_e( 'Logo / Icona personalizzata', 'fast-index-live-search-for-woocommerce' ); ?></th>
										<td>
											<input type="hidden" name="filswc[search_btn_icon_id]" id="filswc-icon-id" value="<?php echo esc_attr( (string) $settings['search_btn_icon_id'] ); ?>" />
											<div class="filswc-media-row">
												<img id="filswc-icon-preview" src="<?php echo esc_url( $icon_preview_url ? $icon_preview_url : FILSWC_URL . 'assets/img/placeholder.svg' ); ?>" alt="" class="filswc-media-thumb" <?php echo '' === $icon_preview_url ? 'hidden' : ''; ?> />
												<button type="button" class="button" id="filswc-upload-icon-btn"><?php esc_html_e( 'Carica / Scegli logo pulsante', 'fast-index-live-search-for-woocommerce' ); ?></button>
												<button type="button" class="button button-link-delete" id="filswc-remove-icon-btn" <?php echo '' === $icon_preview_url ? 'hidden' : ''; ?>><?php esc_html_e( 'Rimuovi', 'fast-index-live-search-for-woocommerce' ); ?></button>
											</div>
										</td>
									</tr>
									<tr>
										<th scope="row"><label for="filswc-anim-style"><?php esc_html_e( 'Animazione visiva', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
										<td>
											<select id="filswc-anim-style" name="filswc[animation_style]">
												<option value="none" <?php selected( $settings['animation_style'], 'none' ); ?>><?php esc_html_e( 'Nessuna animazione', 'fast-index-live-search-for-woocommerce' ); ?></option>
												<option value="btn_zoom" <?php selected( $settings['animation_style'], 'btn_zoom' ); ?>><?php esc_html_e( 'Ingrandimento leggero al passaggio del cursore', 'fast-index-live-search-for-woocommerce' ); ?></option>
												<option value="btn_shine" <?php selected( $settings['animation_style'], 'btn_shine' ); ?>><?php esc_html_e( 'Riflesso luminoso al passaggio del cursore', 'fast-index-live-search-for-woocommerce' ); ?></option>
												<option value="bar_expand" <?php selected( $settings['animation_style'], 'bar_expand' ); ?>><?php esc_html_e( 'Espansione morbida della barra alla selezione', 'fast-index-live-search-for-woocommerce' ); ?></option>
											</select>
										</td>
									</tr>
								</table>
							</div>

							<div class="filswc-card">
								<div class="filswc-card-head-row">
									<h2><?php esc_html_e( 'Tavolozza Colori', 'fast-index-live-search-for-woocommerce' ); ?></h2>
									<div class="filswc-presets-row">
										<button type="button" class="button button-secondary" id="filswc-preset-light"><?php esc_html_e( 'Chiaro', 'fast-index-live-search-for-woocommerce' ); ?></button>
										<button type="button" class="button button-secondary" id="filswc-preset-dark"><?php esc_html_e( 'Scuro', 'fast-index-live-search-for-woocommerce' ); ?></button>
									</div>
								</div>
								<div class="filswc-colors-grid">
									<?php
									$color_controls = array(
										'color_bar_bg'           => __( 'Sfondo barra ricerca', 'fast-index-live-search-for-woocommerce' ),
										'color_bar_text'         => __( 'Testo digitato nella barra', 'fast-index-live-search-for-woocommerce' ),
										'color_search_btn_bg'    => __( 'Sfondo pulsante Cerca', 'fast-index-live-search-for-woocommerce' ),
										'color_search_btn_text'  => __( 'Testo pulsante Cerca', 'fast-index-live-search-for-woocommerce' ),
										'color_search_btn_hover' => __( 'Sfondo pulsante Cerca al passaggio', 'fast-index-live-search-for-woocommerce' ),
										'color_dropdown_bg'      => __( 'Sfondo tendina risultati', 'fast-index-live-search-for-woocommerce' ),
										'color_row_hover_bg'     => __( 'Sfondo riga al passaggio', 'fast-index-live-search-for-woocommerce' ),
										'color_dropdown_text'    => __( 'Testo tendina risultati', 'fast-index-live-search-for-woocommerce' ),
										'color_highlight_text'   => __( 'Evidenziazione parola cercata', 'fast-index-live-search-for-woocommerce' ),
										'color_border'           => __( 'Colore bordi e divisori', 'fast-index-live-search-for-woocommerce' ),
										'color_details_bg'       => __( 'Sfondo Pannello Dettagli', 'fast-index-live-search-for-woocommerce' ),
										'color_details_text'     => __( 'Testo Pannello Dettagli', 'fast-index-live-search-for-woocommerce' ),
										'color_action_bg'        => __( 'Sfondo pulsante azione', 'fast-index-live-search-for-woocommerce' ),
										'color_action_text'      => __( 'Testo pulsante azione', 'fast-index-live-search-for-woocommerce' ),
										'color_action_hover'     => __( 'Sfondo pulsante azione al passaggio', 'fast-index-live-search-for-woocommerce' ),
									);
									foreach ( $color_controls as $c_key => $c_label ) :
										$c_input_id = 'filswc-color-' . str_replace( '_', '-', $c_key );
										?>
										<div class="filswc-color-field">
											<label for="<?php echo esc_attr( $c_input_id ); ?>"><?php echo esc_html( $c_label ); ?></label>
											<span class="filswc-color-control">
												<input type="color" id="<?php echo esc_attr( $c_input_id ); ?>" name="filswc[<?php echo esc_attr( $c_key ); ?>]" value="<?php echo esc_attr( $settings[ $c_key ] ); ?>" data-filswc-color="<?php echo esc_attr( $c_key ); ?>" />
												<input type="text" value="<?php echo esc_attr( $settings[ $c_key ] ); ?>" data-filswc-hex="<?php echo esc_attr( $c_key ); ?>" maxlength="7" spellcheck="false" autocomplete="off" placeholder="#rrggbb" aria-label="<?php echo esc_attr( $c_label . ' HEX' ); ?>" class="filswc-hex-input code" />
											</span>
										</div>
									<?php endforeach; ?>
								</div>
							</div>

							<div class="filswc-card">
								<h2><?php esc_html_e( 'CSS Personalizzato', 'fast-index-live-search-for-woocommerce' ); ?></h2>
								<p class="description">
									<?php esc_html_e( 'Inserisci regole CSS personalizzate (es. .filswc-row { padding: 12px; }). Viene caricato solo sulle pagine che mostrano la barra di ricerca.', 'fast-index-live-search-for-woocommerce' ); ?>
								</p>
								<textarea id="filswc-custom-css" name="filswc[custom_css]" rows="5" class="large-text code" placeholder=".filswc-input-group { box-shadow: 0 2px 10px rgba(0,0,0,0.06); }"><?php echo esc_textarea( (string) ( $settings['custom_css'] ?? '' ) ); ?></textarea>
							</div>
						</div>

						<!-- Anteprima Live in Bacheca -->
						<div class="filswc-design-preview-sticky">
							<div class="filswc-card">
								<div class="filswc-card-head-row">
									<h2><?php esc_html_e( 'Anteprima Live in Bacheca', 'fast-index-live-search-for-woocommerce' ); ?></h2>
									<div class="filswc-presets-row" role="group" aria-label="<?php esc_attr_e( 'Modalità anteprima', 'fast-index-live-search-for-woocommerce' ); ?>">
										<button type="button" class="button button-primary button-small" id="filswc-pv-mode-desktop" data-filswc-pv-mode="desktop">
											<?php esc_html_e( 'Desktop', 'fast-index-live-search-for-woocommerce' ); ?>
										</button>
										<button type="button" class="button button-secondary button-small" id="filswc-pv-mode-mobile" data-filswc-pv-mode="mobile">
											<?php esc_html_e( 'Mobile', 'fast-index-live-search-for-woocommerce' ); ?>
										</button>
									</div>
								</div>
								<p class="description"><?php esc_html_e( 'Si aggiorna in tempo reale al variare di colori, bordi, altezza tendina, formato immagini, pulsante Cerca e Pannello Dettagli.', 'fast-index-live-search-for-woocommerce' ); ?></p>

								<div id="filswc-live-preview-root" class="filswc-preview-stage<?php echo $is_front_rtl ? ' filswc-pv-rtl' : ''; ?>" dir="<?php echo $is_front_rtl ? 'rtl' : 'ltr'; ?>">
									<div class="filswc-pv-bar" id="filswc-pv-bar">
										<input type="text" readonly value="<?php esc_attr_e( 'Studio Pro', 'fast-index-live-search-for-woocommerce' ); ?>" placeholder="<?php echo esc_attr( (string) $settings['search_placeholder'] ); ?>" class="filswc-pv-input" id="filswc-pv-input" />
										<button type="button" class="filswc-pv-voice-btn" id="filswc-pv-voice-btn" <?php echo empty( $settings['enable_voice_search'] ) ? 'hidden' : ''; ?> aria-label="<?php esc_attr_e( 'Ricerca vocale', 'fast-index-live-search-for-woocommerce' ); ?>">🎤</button>
										<button type="button" class="filswc-pv-search-btn" id="filswc-pv-search-btn">
											<span id="filswc-pv-btn-content">🔍</span>
										</button>
									</div>

									<div class="filswc-pv-results-wrap">
										<div class="filswc-pv-dropdown">
											<div class="filswc-pv-group-bar" id="filswc-pv-groups">
												<span><?php esc_html_e( 'CATEGORIE:', 'fast-index-live-search-for-woocommerce' ); ?> <?php esc_html_e( 'Elettronica, Audio', 'fast-index-live-search-for-woocommerce' ); ?></span>
											</div>
											<div class="filswc-pv-row is-hovered">
												<img src="<?php echo esc_url( FILSWC_URL . 'assets/img/placeholder.svg' ); ?>" alt="" class="filswc-pv-thumb" />
												<div class="filswc-pv-info">
													<div class="filswc-pv-title"><?php esc_html_e( 'Cuffie Wireless', 'fast-index-live-search-for-woocommerce' ); ?> <mark class="filswc-pv-hl"><?php esc_html_e( 'Studio Pro', 'fast-index-live-search-for-woocommerce' ); ?></mark></div>
													<div class="filswc-pv-meta"><?php esc_html_e( 'Audio · Bluetooth, Hi-Fi', 'fast-index-live-search-for-woocommerce' ); ?></div>
												</div>
												<span class="filswc-pv-action-btn" id="filswc-pv-action-btn"><?php echo esc_html( $settings['action_btn_text'] ); ?></span>
											</div>
											<div class="filswc-pv-row">
												<img src="<?php echo esc_url( FILSWC_URL . 'assets/img/placeholder.svg' ); ?>" alt="" class="filswc-pv-thumb" />
												<div class="filswc-pv-info">
													<div class="filswc-pv-title"><?php esc_html_e( 'Microfono Condenser USB', 'fast-index-live-search-for-woocommerce' ); ?></div>
													<div class="filswc-pv-meta"><?php esc_html_e( 'Elettronica · Podcast', 'fast-index-live-search-for-woocommerce' ); ?></div>
												</div>
												<span class="filswc-pv-action-btn"><?php echo esc_html( $settings['action_btn_text'] ); ?></span>
											</div>
											<div class="filswc-pv-row">
												<img src="<?php echo esc_url( FILSWC_URL . 'assets/img/placeholder.svg' ); ?>" alt="" class="filswc-pv-thumb" />
												<div class="filswc-pv-info">
													<div class="filswc-pv-title"><?php esc_html_e( 'Interfaccia Audio 2x2', 'fast-index-live-search-for-woocommerce' ); ?></div>
													<div class="filswc-pv-meta"><?php esc_html_e( 'Audio · Studio', 'fast-index-live-search-for-woocommerce' ); ?></div>
												</div>
												<span class="filswc-pv-action-btn"><?php echo esc_html( $settings['action_btn_text'] ); ?></span>
											</div>
										</div>

										<div class="filswc-pv-details" id="filswc-pv-details">
											<div class="filswc-pv-details-img-wrap" id="filswc-pv-details-img-wrap">
												<img src="<?php echo esc_url( FILSWC_URL . 'assets/img/placeholder.svg' ); ?>" alt="" class="filswc-pv-details-img" />
											</div>
											<strong class="filswc-pv-details-title"><?php esc_html_e( 'Cuffie Wireless Studio Pro', 'fast-index-live-search-for-woocommerce' ); ?></strong>
											<div class="filswc-pv-details-meta-top" id="filswc-pv-details-meta-top">
												<span class="filswc-pv-details-price" id="filswc-pv-details-price">€ 129,00</span>
												<span class="filswc-pv-details-sku" id="filswc-pv-details-sku">SKU: SP-100</span>
											</div>
											<p class="filswc-pv-details-desc" id="filswc-pv-details-desc"><?php esc_html_e( 'Cuffie da studio con cancellazione attiva del rumore e custodia da viaggio.', 'fast-index-live-search-for-woocommerce' ); ?></p>
											<div class="filswc-pv-details-tags" id="filswc-pv-details-tags"><?php esc_html_e( 'Audio · Bluetooth, Hi-Fi', 'fast-index-live-search-for-woocommerce' ); ?></div>
											<div class="filswc-pv-dp-actions" id="filswc-pv-dp-actions">
												<span class="filswc-pv-qty-badge" id="filswc-pv-qty">- 1 +</span>
												<span class="filswc-pv-action-btn filswc-pv-action-lg" id="filswc-pv-details-btn"><?php echo esc_html( $settings['action_btn_text'] ); ?></span>
											</div>
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>

				<!-- TAB 4: REINDIRIZZAMENTI E INDICIZZAZIONE -->
				<div class="filswc-tab-panel" data-filswc-panel="redirects" <?php echo 'redirects' !== $active_tab ? 'hidden' : ''; ?>>
					<div class="filswc-card">
						<h2><?php esc_html_e( 'Reindirizzamenti Rapidi 302 (esecuzione immediata)', 'fast-index-live-search-for-woocommerce' ); ?></h2>
						<p class="description">
							<?php esc_html_e( 'Associa parole chiave esatte a un indirizzo di destinazione. Quando l’utente invia la ricerca avviene un reindirizzamento 302 immediato; nella tendina appare subito il collegamento rapido.', 'fast-index-live-search-for-woocommerce' ); ?>
						</p>

						<table class="widefat striped filswc-redirect-table" id="filswc-redirects-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Parola chiave esatta', 'fast-index-live-search-for-woocommerce' ); ?></th>
									<th><?php esc_html_e( 'Indirizzo di destinazione', 'fast-index-live-search-for-woocommerce' ); ?></th>
									<th class="filswc-col-actions"><?php esc_html_e( 'Azione', 'fast-index-live-search-for-woocommerce' ); ?></th>
								</tr>
							</thead>
							<tbody id="filswc-redirects-tbody">
								<?php
								$redirects = ! empty( $settings['keyword_redirects'] ) && is_array( $settings['keyword_redirects'] )
									? $settings['keyword_redirects']
									: array();
								foreach ( $redirects as $idx => $row ) :
									?>
									<tr>
										<td>
											<input type="text" name="filswc[keyword_redirects][<?php echo esc_attr( (string) $idx ); ?>][keyword]" value="<?php echo esc_attr( (string) ( $row['keyword'] ?? '' ) ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'es. mp3', 'fast-index-live-search-for-woocommerce' ); ?>" />
										</td>
										<td>
											<input type="text" name="filswc[keyword_redirects][<?php echo esc_attr( (string) $idx ); ?>][url]" value="<?php echo esc_attr( (string) ( $row['url'] ?? '' ) ); ?>" class="large-text" placeholder="<?php esc_attr_e( 'es. /categoria/elettronica/', 'fast-index-live-search-for-woocommerce' ); ?>" />
										</td>
										<td>
											<button type="button" class="button filswc-remove-redirect-row"><?php esc_html_e( 'Rimuovi', 'fast-index-live-search-for-woocommerce' ); ?></button>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
						<p>
							<button type="button" class="button button-secondary" id="filswc-add-redirect-row">
								<?php esc_html_e( '+ Aggiungi regola', 'fast-index-live-search-for-woocommerce' ); ?>
							</button>
						</p>
					</div>

					<div class="filswc-card">
						<h2><?php esc_html_e( 'Shortcode e Sostituzione Barra WooCommerce', 'fast-index-live-search-for-woocommerce' ); ?></h2>
						<table class="form-table">
							<tr>
								<th scope="row"><?php esc_html_e( 'Shortcode', 'fast-index-live-search-for-woocommerce' ); ?></th>
								<td>
									<code>[filswc_search_bar]</code>
									<p class="description"><?php esc_html_e( 'Attributi opzionali: placeholder="..." class="..."', 'fast-index-live-search-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Sostituisci barra WooCommerce', 'fast-index-live-search-for-woocommerce' ); ?></th>
								<td>
									<label class="filswc-check-item">
										<input type="checkbox" name="filswc[replace_wc_search]" value="1" <?php checked( ! empty( $settings['replace_wc_search'] ) ); ?> />
										<span><?php esc_html_e( 'Sostituisci automaticamente la barra di ricerca predefinita di WooCommerce', 'fast-index-live-search-for-woocommerce' ); ?></span>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="filswc-batch-size"><?php esc_html_e( 'Prodotti per blocco di indicizzazione (25–500)', 'fast-index-live-search-for-woocommerce' ); ?></label></th>
								<td>
									<div class="filswc-batch-input-row">
										<input type="number" id="filswc-batch-size" name="filswc[batch_size]" min="25" max="500" value="<?php echo esc_attr( (string) $effective_batch ); ?>" class="small-text" />
										<button type="button" class="button button-secondary" id="filswc-apply-recommended-batch" data-recommended-batch="<?php echo esc_attr( (string) $calibration['recommended_batch_size'] ); ?>">
											<?php
											echo esc_html(
												sprintf(
													/* translators: %d: recommended batch size */
													__( 'Applica valore consigliato (%d)', 'fast-index-live-search-for-woocommerce' ),
													(int) $calibration['recommended_batch_size']
												)
											);
											?>
										</button>
									</div>
									<p class="description">
										<?php esc_html_e( 'Calcolato automaticamente in base a memoria PHP, tempo di esecuzione massimo e numero di prodotti, ma modificabile manualmente.', 'fast-index-live-search-for-woocommerce' ); ?>
									</p>
								</td>
							</tr>
						</table>
					</div>

					<div class="filswc-card">
						<h2><?php esc_html_e( 'Risorse Server e Calibrazione Lotti', 'fast-index-live-search-for-woocommerce' ); ?></h2>
						<div class="filswc-stats-grid">
							<div class="filswc-stat-box">
								<span><?php esc_html_e( 'Limite memoria PHP', 'fast-index-live-search-for-woocommerce' ); ?></span>
								<strong><?php echo esc_html( (string) $calibration['memory_label'] ); ?></strong>
							</div>
							<div class="filswc-stat-box">
								<span><?php esc_html_e( 'Tempo massimo esecuzione', 'fast-index-live-search-for-woocommerce' ); ?></span>
								<strong><?php echo esc_html( (string) $calibration['max_execution_label'] ); ?></strong>
							</div>
							<div class="filswc-stat-box">
								<span><?php esc_html_e( 'Versione PHP', 'fast-index-live-search-for-woocommerce' ); ?></span>
								<strong><?php echo esc_html( (string) $calibration['php_version'] ); ?></strong>
							</div>
							<div class="filswc-stat-box">
								<span><?php esc_html_e( 'Blocco sicuro consigliato', 'fast-index-live-search-for-woocommerce' ); ?></span>
								<strong><?php echo esc_html( (string) $calibration['recommended_batch_size'] . ' ' . __( 'prodotti', 'fast-index-live-search-for-woocommerce' ) ); ?></strong>
							</div>
						</div>
					</div>

					<div class="filswc-card">
						<h2><?php esc_html_e( 'Stato Tabella Indice e Indicizzazione a Lotti', 'fast-index-live-search-for-woocommerce' ); ?></h2>

						<div class="filswc-stats-grid">
							<div class="filswc-stat-box">
								<span><?php esc_html_e( 'Prodotti Pubblicati', 'fast-index-live-search-for-woocommerce' ); ?></span>
								<strong id="filswc-stat-total"><?php echo esc_html( number_format_i18n( $stats['total_products'] ) ); ?></strong>
							</div>
							<div class="filswc-stat-box">
								<span><?php esc_html_e( 'Prodotti Indicizzati', 'fast-index-live-search-for-woocommerce' ); ?></span>
								<strong id="filswc-stat-indexed"><?php echo esc_html( number_format_i18n( $stats['indexed_rows'] ) ); ?></strong>
							</div>
							<div class="filswc-stat-box">
								<span><?php esc_html_e( 'Dimensione Tabella', 'fast-index-live-search-for-woocommerce' ); ?></span>
								<strong id="filswc-stat-size"><?php echo esc_html( number_format_i18n( $stats['size_mb'], 2 ) . ' MB' ); ?></strong>
							</div>
							<div class="filswc-stat-box">
								<span><?php esc_html_e( 'Ultimo aggiornamento', 'fast-index-live-search-for-woocommerce' ); ?></span>
								<strong id="filswc-stat-updated"><?php echo $stats['last_updated'] ? esc_html( $stats['last_updated'] ) : esc_html__( 'Mai', 'fast-index-live-search-for-woocommerce' ); ?></strong>
							</div>
						</div>

						<p>
							<label class="filswc-check-item">
								<input type="checkbox" id="filswc-truncate-before" value="1" />
								<span><?php esc_html_e( 'Svuota completamente l’indice prima di avviare (consigliato dopo modifiche a campi o esclusioni)', 'fast-index-live-search-for-woocommerce' ); ?></span>
							</label>
						</p>

						<div class="filswc-actions-row">
							<button type="button" class="button button-primary button-hero" id="filswc-btn-start-reindex">
								<?php esc_html_e( 'Indicizza / Aggiorna catalogo', 'fast-index-live-search-for-woocommerce' ); ?>
							</button>
							<button type="button" class="button button-secondary" id="filswc-btn-pause-reindex" disabled>
								<?php esc_html_e( 'Pausa', 'fast-index-live-search-for-woocommerce' ); ?>
							</button>
							<button type="button" class="button button-link-delete" id="filswc-btn-cancel-reindex" disabled>
								<?php esc_html_e( 'Annulla', 'fast-index-live-search-for-woocommerce' ); ?>
							</button>
							<button type="button" class="button button-secondary" id="filswc-btn-cleanup-orphans">
								<?php esc_html_e( 'Rimuovi righe orfane', 'fast-index-live-search-for-woocommerce' ); ?>
							</button>
						</div>

						<div class="filswc-progress-box" aria-live="polite">
							<div class="filswc-progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="filswc-progress-track">
								<div class="filswc-progress-fill" id="filswc-progress-fill" style="width: 0%;"></div>
							</div>
							<div class="filswc-progress-meta">
								<span id="filswc-progress-status"><?php esc_html_e( 'Pronto per l’indicizzazione.', 'fast-index-live-search-for-woocommerce' ); ?></span>
								<span id="filswc-progress-counter">0 / <?php echo esc_html( (string) $stats['total_products'] ); ?> (0%)</span>
							</div>
						</div>
					</div>
				</div>

				<!-- TAB 5: STATISTICHE DI RICERCA -->
				<div class="filswc-tab-panel" data-filswc-panel="analytics" <?php echo 'analytics' !== $active_tab ? 'hidden' : ''; ?>>
					<div class="filswc-card">
						<div class="filswc-card-head-row">
							<h2><?php esc_html_e( 'Statistiche di Ricerca e Parole Critiche', 'fast-index-live-search-for-woocommerce' ); ?></h2>
							<div class="filswc-presets-row">
								<a href="<?php echo esc_url( $export_csv_url ); ?>" class="button button-secondary">
									<?php esc_html_e( 'Esporta CSV', 'fast-index-live-search-for-woocommerce' ); ?>
								</a>
								<a href="<?php echo esc_url( $reset_analytics_url ); ?>" class="button button-link-delete" id="filswc-reset-analytics-btn">
									<?php esc_html_e( 'Azzera statistiche', 'fast-index-live-search-for-woocommerce' ); ?>
								</a>
							</div>
						</div>

						<p>
							<label class="filswc-check-item">
								<input type="checkbox" name="filswc[enable_analytics]" value="1" <?php checked( ! empty( $settings['enable_analytics'] ) ); ?> />
								<strong><?php esc_html_e( 'Abilita raccolta delle statistiche di ricerca nella tabella dedicata wp_filswc_analytics', 'fast-index-live-search-for-woocommerce' ); ?></strong>
							</label>
						</p>

						<div class="filswc-stats-grid">
							<div class="filswc-stat-box">
								<span><?php esc_html_e( 'Ricerche nella tendina', 'fast-index-live-search-for-woocommerce' ); ?></span>
								<strong><?php echo esc_html( number_format_i18n( (int) $report['total_autocomplete'] ) ); ?></strong>
							</div>
							<div class="filswc-stat-box">
								<span><?php esc_html_e( 'Ricerche da pagina risultati', 'fast-index-live-search-for-woocommerce' ); ?></span>
								<strong><?php echo esc_html( number_format_i18n( (int) $report['total_submit'] ) ); ?></strong>
							</div>
							<div class="filswc-stat-box">
								<span><?php esc_html_e( '% Ricerche con risultati', 'fast-index-live-search-for-woocommerce' ); ?></span>
								<strong><?php echo esc_html( (int) $report['success_rate'] . '%' ); ?></strong>
							</div>
							<div class="filswc-stat-box <?php echo ! empty( $report['total_zero'] ) ? 'filswc-stat-box--warn' : ''; ?>">
								<span><?php esc_html_e( 'Ricerche a 0 risultati', 'fast-index-live-search-for-woocommerce' ); ?></span>
								<strong><?php echo esc_html( number_format_i18n( (int) ( $report['total_zero'] ?? 0 ) ) ); ?></strong>
							</div>
						</div>
					</div>

					<div class="filswc-card">
						<div class="filswc-card-head-row">
							<h2><?php esc_html_e( 'Ricerche critiche senza risultati', 'fast-index-live-search-for-woocommerce' ); ?></h2>
							<button type="button" class="button button-secondary" id="filswc-jump-synonyms">
								<?php esc_html_e( 'Aggiungi sinonimi (Scheda 1)', 'fast-index-live-search-for-woocommerce' ); ?>
							</button>
						</div>
						<p class="description"><?php esc_html_e( 'Parole cercate dagli utenti che hanno restituito zero prodotti. Utili per aggiungere sinonimi nella Scheda 1.', 'fast-index-live-search-for-woocommerce' ); ?></p>
						<?php if ( empty( $report['critical_queries'] ) ) : ?>
							<p class="filswc-muted"><?php esc_html_e( 'Nessuna ricerca critica registrata finora.', 'fast-index-live-search-for-woocommerce' ); ?></p>
						<?php else : ?>
							<table class="widefat striped">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Parola cercata', 'fast-index-live-search-for-woocommerce' ); ?></th>
										<th><?php esc_html_e( 'Ripetizioni (0 risultati)', 'fast-index-live-search-for-woocommerce' ); ?></th>
										<th><?php esc_html_e( 'Ultima ricerca', 'fast-index-live-search-for-woocommerce' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $report['critical_queries'] as $c_row ) : ?>
										<tr class="filswc-row-zero">
											<td><code><?php echo esc_html( (string) $c_row['query_text'] ); ?></code></td>
											<td><span class="filswc-zero-badge"><?php echo esc_html( number_format_i18n( (int) $c_row['repetitions'] ) ); ?></span></td>
											<td><?php echo esc_html( (string) $c_row['last_seen'] ); ?></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						<?php endif; ?>
					</div>

					<div class="filswc-analytics-filter-bar" role="group" aria-label="<?php esc_attr_e( 'Filtra tabelle ricerche', 'fast-index-live-search-for-woocommerce' ); ?>">
						<span class="filswc-filter-label"><?php esc_html_e( 'Filtra tabelle:', 'fast-index-live-search-for-woocommerce' ); ?></span>
						<button type="button" class="button button-primary button-small" data-filswc-analytics-filter="all">
							<?php esc_html_e( 'Tutte', 'fast-index-live-search-for-woocommerce' ); ?>
						</button>
						<button type="button" class="button button-secondary button-small" data-filswc-analytics-filter="zero">
							<?php esc_html_e( 'Solo 0 risultati', 'fast-index-live-search-for-woocommerce' ); ?>
						</button>
					</div>

					<div class="filswc-two-col">
						<div class="filswc-card">
							<h2><?php esc_html_e( 'Ricerche più frequenti (Tendina)', 'fast-index-live-search-for-woocommerce' ); ?></h2>
							<?php if ( empty( $report['top_autocomplete'] ) ) : ?>
								<p class="filswc-muted"><?php esc_html_e( 'Nessun dato disponibile.', 'fast-index-live-search-for-woocommerce' ); ?></p>
							<?php else : ?>
								<table class="widefat striped filswc-analytics-table">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Parola cercata', 'fast-index-live-search-for-woocommerce' ); ?></th>
											<th><?php esc_html_e( 'Ricerche', 'fast-index-live-search-for-woocommerce' ); ?></th>
											<th><?php esc_html_e( 'Risultati', 'fast-index-live-search-for-woocommerce' ); ?></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $report['top_autocomplete'] as $t_row ) : ?>
											<?php $t_res = (int) $t_row['results_count']; ?>
											<tr data-results-count="<?php echo esc_attr( (string) $t_res ); ?>" class="<?php echo 0 === $t_res ? 'filswc-row-zero' : ''; ?>">
												<td><?php echo esc_html( (string) $t_row['query_text'] ); ?></td>
												<td><strong><?php echo esc_html( number_format_i18n( (int) $t_row['hits'] ) ); ?></strong></td>
												<td>
													<?php if ( 0 === $t_res ) : ?>
														<span class="filswc-zero-badge"><?php esc_html_e( '0 risultati', 'fast-index-live-search-for-woocommerce' ); ?></span>
													<?php else : ?>
														<?php echo esc_html( (string) $t_res ); ?>
													<?php endif; ?>
												</td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
								<p class="filswc-muted filswc-analytics-empty-msg" hidden><?php esc_html_e( 'Nessuna ricerca a 0 risultati in questa tabella.', 'fast-index-live-search-for-woocommerce' ); ?></p>
							<?php endif; ?>
						</div>

						<div class="filswc-card">
							<h2><?php esc_html_e( 'Ricerche più frequenti (Invio Modulo)', 'fast-index-live-search-for-woocommerce' ); ?></h2>
							<?php if ( empty( $report['top_submit'] ) ) : ?>
								<p class="filswc-muted"><?php esc_html_e( 'Nessun dato disponibile.', 'fast-index-live-search-for-woocommerce' ); ?></p>
							<?php else : ?>
								<table class="widefat striped filswc-analytics-table">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Parola cercata', 'fast-index-live-search-for-woocommerce' ); ?></th>
											<th><?php esc_html_e( 'Ricerche', 'fast-index-live-search-for-woocommerce' ); ?></th>
											<th><?php esc_html_e( 'Risultati', 'fast-index-live-search-for-woocommerce' ); ?></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $report['top_submit'] as $s_row ) : ?>
											<?php $s_res = (int) $s_row['results_count']; ?>
											<tr data-results-count="<?php echo esc_attr( (string) $s_res ); ?>" class="<?php echo 0 === $s_res ? 'filswc-row-zero' : ''; ?>">
												<td><?php echo esc_html( (string) $s_row['query_text'] ); ?></td>
												<td><strong><?php echo esc_html( number_format_i18n( (int) $s_row['hits'] ) ); ?></strong></td>
												<td>
													<?php if ( 0 === $s_res ) : ?>
														<span class="filswc-zero-badge"><?php esc_html_e( '0 risultati', 'fast-index-live-search-for-woocommerce' ); ?></span>
													<?php else : ?>
														<?php echo esc_html( (string) $s_res ); ?>
													<?php endif; ?>
												</td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
								<p class="filswc-muted filswc-analytics-empty-msg" hidden><?php esc_html_e( 'Nessuna ricerca a 0 risultati in questa tabella.', 'fast-index-live-search-for-woocommerce' ); ?></p>
							<?php endif; ?>
						</div>
					</div>
				</div>

				<div class="filswc-save-bar">
					<button type="submit" class="button button-primary button-large">
						<?php esc_html_e( 'Salva tutte le impostazioni', 'fast-index-live-search-for-woocommerce' ); ?>
					</button>
					<button type="submit" name="filswc_reset_defaults" value="1" class="button button-secondary">
						<?php esc_html_e( 'Ripristina predefiniti', 'fast-index-live-search-for-woocommerce' ); ?>
					</button>
				</div>
			</form>
		</div>
		<?php
	}
}
