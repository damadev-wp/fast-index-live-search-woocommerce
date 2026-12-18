<?php
/**
 * Plugin Name:       Fast Index Live Search for WooCommerce
 * Plugin URI:        https://wordpress.org/plugins/fast-index-live-search-for-woocommerce/
 * Description:       High-performance live search engine for large WooCommerce catalogs using a dedicated MySQL 8 InnoDB FULLTEXT index table, configurable scope, ACF support, Details Panel, and instant 302 keyword redirects.
 * Version:           1.2.1
 * Requires at least: 6.2
 * Tested up to:      7.0
 * Requires PHP:      7.4
 * WC requires at least: 8.0
 * WC tested up to:   10.9
 * Author:            L4M Dev Team
 * Author URI:        https://live4music.it/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fast-index-live-search-for-woocommerce
 * Domain Path:       /languages
 *
 * @package Fast_Index_Live_Search_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FILSWC_VERSION', '1.2.1' );
define( 'FILSWC_DB_VERSION', '1.3.0' );
define( 'FILSWC_FILE', __FILE__ );
define( 'FILSWC_DIR', plugin_dir_path( __FILE__ ) );
define( 'FILSWC_URL', plugin_dir_url( __FILE__ ) );
define( 'FILSWC_OPTION_SETTINGS', 'filswc_settings' );
define( 'FILSWC_TEXT_DOMAIN', 'fast-index-live-search-for-woocommerce' );

require_once FILSWC_DIR . 'includes/class-filswc-i18n.php';
require_once FILSWC_DIR . 'includes/class-filswc-schema.php';
require_once FILSWC_DIR . 'includes/class-filswc-indexer.php';
require_once FILSWC_DIR . 'includes/class-filswc-analytics.php';
require_once FILSWC_DIR . 'includes/class-filswc-rest.php';
require_once FILSWC_DIR . 'includes/class-filswc-admin.php';
require_once FILSWC_DIR . 'includes/class-filswc-shortcode.php';

/**
 * Returns raw default plugin settings across all 5 configuration tabs.
 * Must NEVER call __(), get_option(), or wp_parse_args() here to prevent early textdomain notices and gettext recursion.
 *
 * @return array<string, mixed>
 */
function filswc_get_default_settings() {
	return array(
		// Tab 1: Search Scope, Synonyms & Fuzzy.
		'scope_title'             => 1,
		'scope_description'       => 0,
		'scope_short_desc'        => 1,
		'scope_sku'               => 1,
		'scope_price'             => 0,
		'scope_categories'        => 1,
		'scope_tags'              => 1,
		'scope_attributes'        => 1,
		'scope_custom_fields'     => 1,
		'scope_fields'            => array(
			'field:title',
			'field:short_desc',
			'field:sku',
			'tax:product_cat',
			'tax:product_tag',
			'attr:__all__',
			'meta:__all__',
		),
		'acf_meta_keys'           => array(),
		'custom_meta_keys_raw'    => '',
		'tag_prefixes_to_clean'   => 'Artista:, Sincronizzatore: by, Sincronizzatore:, Tipologia base:, Tipologia Basi:',
		'fuzzy_matching'          => 'moderate',
		'synonyms_raw'            => '',
		'exclude_out_of_stock'    => 0,
		'excluded_categories'     => array(),
		'excluded_categories_raw' => '',
		'excluded_tags'           => array(),
		'excluded_tags_raw'       => '',
		'excluded_index_items'    => array(),
		'show_posts'              => 0,
		'show_pages'              => 0,
		'weight_title'            => 10,
		'weight_sku'              => 8,
		'weight_tags'             => 5,
		'weight_categories'       => 3,
		'weight_short_desc'       => 1,
		'weight_content'          => 1,
		'weight_meta'             => 2,

		// Tab 2: Tendina e Pannello Dettagli (pannelli indipendenti).
		'max_results'                   => 20,
		'dropdown_max_height'           => 450,
		'min_chars'                     => 2,
		'debounce_ms'                   => 150,
		'search_placeholder'            => 'Cerca nel catalogo prodotti...',
		'text_no_results'               => 'Nessun prodotto trovato.',
		'text_view_all'                 => 'Vedi tutti i risultati',
		'template_row_title'            => '{title}',
		'template_row_meta'             => '{categories} · {tags}',
		'template_row_desc'             => '{short_desc}',
		'template_details_meta'         => '{categories} · {tags}',
		'hide_tag_prefixes_display'     => 0,
		'hidden_display_categories_raw' => '',
		'hidden_display_tags_raw'       => '',
		'hidden_display_items'          => array(),
		'list_show_image'               => 1,
		'list_image_fit'                => 'cover',
		'list_image_size'               => 48,
		'list_show_short_desc'          => 1,
		'list_show_tags'                => 1,
		'list_show_categories'          => 1,
		'list_show_price'               => 0,
		'list_show_sku'                 => 0,
		'list_show_button'              => 1,
		'details_show_image'            => 1,
		'details_image_fit'             => 'contain',
		'details_image_max_height'      => 220,
		'details_show_short_desc'       => 1,
		'details_show_tags'             => 1,
		'details_show_categories'       => 1,
		'details_show_price'            => 1,
		'details_show_sku'              => 1,
		'details_show_button'           => 1,
		'show_thumb'                    => 1,
		'image_fit_mode'                => 'cover',
		'show_categories'               => 1,
		'show_tags'                     => 1,
		'show_group_categories'         => 1,
		'show_group_tags'               => 1,
		'show_short_desc'               => 1,
		'short_desc_limit'              => 90,
		'show_price'                    => 0,
		'show_sku'                      => 0,
		'show_action_btn'               => 1,
		'visible_elements'              => array(
			'el:thumb',
			'el:categories',
			'el:tags',
			'group:product_cat',
			'group:product_tag',
			'el:short_desc',
			'el:action_btn',
		),
		'enable_details_panel'          => 1,
		'show_details_qty'              => 1,
		'enable_search_history'         => 1,
		'action_btn_text'               => 'Richiedi',
		'action_btn_behavior'           => 'ajax_add_to_cart',

		// Tab 3: Design, Layout, Languages & Animations.
		'admin_language'          => 'auto',
		'frontend_language'       => 'auto',
		'show_submit_btn'         => 1,
		'enable_voice_search'     => 0,
		'search_btn_mode'         => 'icon',
		'search_btn_text'         => 'Cerca',
		'search_btn_icon_id'      => 0,
		'max_form_width'          => 0,
		'border_radius'           => 10,
		'show_preloader'          => 1,
		'mobile_overlay'          => 1,
		'mobile_breakpoint'       => 768,
		'darkened_background'     => 1,
		'animation_style'         => 'btn_zoom',
		'custom_css'              => '',
		'color_bar_bg'            => '#ffffff',
		'color_bar_text'          => '#0f172a',
		'color_search_btn_bg'     => '#0f172a',
		'color_search_btn_text'   => '#ffffff',
		'color_search_btn_hover'  => '#1e293b',
		'color_dropdown_bg'       => '#ffffff',
		'color_row_hover_bg'      => '#f8fafc',
		'color_dropdown_text'     => '#0f172a',
		'color_highlight_text'    => '#0284c7',
		'color_border'            => '#e2e8f0',
		'color_details_bg'        => '#f8fafc',
		'color_details_text'      => '#0f172a',
		'color_action_bg'         => '#0284c7',
		'color_action_text'       => '#ffffff',
		'color_action_hover'      => '#0369a1',

		// Tab 4: Quick Redirects, Batch Indexing & Integration.
		'keyword_redirects'       => array(
			array(
				'keyword' => 'mp3',
				'url'     => '/categoria-basi/basi/mp3/',
			),
			array(
				'keyword' => 'kfn',
				'url'     => '/categoria-basi/basi/kfn/',
			),
			array(
				'keyword' => 'midi',
				'url'     => '/categoria-basi/basi/midi/',
			),
			array(
				'keyword' => 'mp4',
				'url'     => '/categoria-basi/basi/mp4/',
			),
			array(
				'keyword' => 'cdg',
				'url'     => '/categoria-basi/basi/cdg/',
			),
		),
		'batch_size'              => 200,
		'replace_wc_search'       => 0,

		// Tab 5: Search Analytics.
		'enable_analytics'        => 1,
	);
}

/**
 * Returns default UI strings translated for the configured frontend language strictly after init.
 *
 * @param string $locale Optional explicit target locale.
 * @return array<string, string>
 */
function filswc_get_localized_default_texts( $locale = '' ) {
	if ( ! did_action( 'init' ) ) {
		return array();
	}
	$target_locale = '' !== $locale ? $locale : FILSWC_I18n::get_frontend_locale();
	return FILSWC_I18n::get_default_texts_for_locale( $target_locale );
}

/**
 * Returns sanitized plugin settings merged with defaults.
 *
 * @param bool $localize_defaults Whether to translate untouched default UI labels (only safe after init).
 * @return array<string, mixed>
 */
function filswc_get_settings( $localize_defaults = false ) {
	$defaults = filswc_get_default_settings();
	$saved    = get_option( FILSWC_OPTION_SETTINGS, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	$merged = wp_parse_args( $saved, $defaults );

	// Hydrate unified scope_fields for sites upgrading from <= 1.2.0.
	if ( ! isset( $saved['scope_fields'] ) || ! is_array( $saved['scope_fields'] ) ) {
		$derived_scope = array();
		if ( ! empty( $merged['scope_title'] ) ) {
			$derived_scope[] = 'field:title';
		}
		if ( ! empty( $merged['scope_description'] ) ) {
			$derived_scope[] = 'field:description';
		}
		if ( ! empty( $merged['scope_short_desc'] ) ) {
			$derived_scope[] = 'field:short_desc';
		}
		if ( ! empty( $merged['scope_sku'] ) ) {
			$derived_scope[] = 'field:sku';
		}
		if ( ! empty( $merged['scope_price'] ) ) {
			$derived_scope[] = 'field:price';
		}
		if ( ! empty( $merged['scope_categories'] ) ) {
			$derived_scope[] = 'tax:product_cat';
		}
		if ( ! empty( $merged['scope_tags'] ) ) {
			$derived_scope[] = 'tax:product_tag';
		}
		if ( ! empty( $merged['scope_attributes'] ) ) {
			$derived_scope[] = 'attr:__all__';
		}
		if ( ! empty( $merged['scope_custom_fields'] ) ) {
			$derived_scope[] = 'meta:__all__';
		}
		$merged['scope_fields'] = ! empty( $derived_scope ) ? $derived_scope : array( 'field:title' );
	}

	// Hydrate unified visible_elements for sites upgrading from <= 1.2.0.
	if ( ! isset( $saved['visible_elements'] ) || ! is_array( $saved['visible_elements'] ) ) {
		$derived_vis = array();
		if ( ! empty( $merged['show_thumb'] ) ) {
			$derived_vis[] = 'el:thumb';
		}
		if ( ! empty( $merged['show_categories'] ) ) {
			$derived_vis[] = 'el:categories';
		}
		if ( ! empty( $merged['show_tags'] ) ) {
			$derived_vis[] = 'el:tags';
		}
		if ( ! empty( $merged['show_group_categories'] ) ) {
			$derived_vis[] = 'group:product_cat';
		}
		if ( ! empty( $merged['show_group_tags'] ) ) {
			$derived_vis[] = 'group:product_tag';
		}
		if ( ! empty( $merged['show_short_desc'] ) ) {
			$derived_vis[] = 'el:short_desc';
		}
		if ( ! empty( $merged['show_price'] ) ) {
			$derived_vis[] = 'el:price';
		}
		if ( ! empty( $merged['show_sku'] ) ) {
			$derived_vis[] = 'el:sku';
		}
		if ( ! empty( $merged['show_action_btn'] ) ) {
			$derived_vis[] = 'el:action_btn';
		}
		$merged['visible_elements'] = $derived_vis;
	}

	// Backward-compatible hydration of split Dropdown List & Details Panel options.
	if ( ! array_key_exists( 'list_show_image', $saved ) ) {
		$merged['list_show_image']      = ! empty( $merged['show_thumb'] ) ? 1 : 0;
		$merged['list_image_fit']       = ( isset( $merged['image_fit_mode'] ) && 'contain' === $merged['image_fit_mode'] ) ? 'contain' : 'cover';
		$merged['list_show_categories'] = ! empty( $merged['show_categories'] ) ? 1 : 0;
		$merged['list_show_tags']       = ! empty( $merged['show_tags'] ) ? 1 : 0;
		$merged['list_show_short_desc'] = ! empty( $merged['show_short_desc'] ) ? 1 : 0;
		$merged['list_show_price']      = ! empty( $merged['show_price'] ) ? 1 : 0;
		$merged['list_show_sku']        = ! empty( $merged['show_sku'] ) ? 1 : 0;
		$merged['list_show_button']     = ! empty( $merged['show_action_btn'] ) ? 1 : 0;
	}
	if ( ! array_key_exists( 'details_show_image', $saved ) ) {
		$merged['details_show_image']      = ! empty( $merged['show_thumb'] ) ? 1 : 0;
		$merged['details_image_fit']       = array_key_exists( 'image_fit_mode', $saved )
			? ( ( 'contain' === $merged['image_fit_mode'] ) ? 'contain' : 'cover' )
			: 'contain';
		$merged['details_show_categories'] = ! empty( $merged['show_categories'] ) ? 1 : 0;
		$merged['details_show_tags']       = ! empty( $merged['show_tags'] ) ? 1 : 0;
		$merged['details_show_short_desc'] = ! empty( $merged['show_short_desc'] ) ? 1 : 0;
		$merged['details_show_price']      = array_key_exists( 'show_price', $saved ) ? ( ! empty( $merged['show_price'] ) ? 1 : 0 ) : 1;
		$merged['details_show_sku']        = array_key_exists( 'show_sku', $saved ) ? ( ! empty( $merged['show_sku'] ) ? 1 : 0 ) : 1;
		$merged['details_show_button']     = ! empty( $merged['show_action_btn'] ) ? 1 : 0;
	}

	if ( $localize_defaults && did_action( 'init' ) ) {
		$front_locale = FILSWC_I18n::resolve_locale( isset( $merged['frontend_language'] ) ? (string) $merged['frontend_language'] : 'auto' );
		$localized    = filswc_get_localized_default_texts( $front_locale );
		foreach ( $localized as $key => $translated ) {
			if ( isset( $merged[ $key ] ) && FILSWC_I18n::is_known_default_text( $key, (string) $merged[ $key ] ) ) {
				$merged[ $key ] = $translated;
			}
		}
	}

	return $merged;
}

/**
 * Sanitizes and validates all plugin settings before saving.
 *
 * @param array<string, mixed> $input Raw settings input.
 * @return array<string, mixed>
 */
function filswc_sanitize_settings( $input ) {
	$defaults = filswc_get_default_settings();
	$clean    = array();

	$checkboxes = array(
		'scope_title',
		'scope_description',
		'scope_short_desc',
		'scope_sku',
		'scope_price',
		'scope_categories',
		'scope_tags',
		'scope_attributes',
		'scope_custom_fields',
		'exclude_out_of_stock',
		'show_posts',
		'show_pages',
		'hide_tag_prefixes_display',
		'list_show_image',
		'list_show_short_desc',
		'list_show_tags',
		'list_show_categories',
		'list_show_price',
		'list_show_sku',
		'list_show_button',
		'details_show_image',
		'details_show_short_desc',
		'details_show_tags',
		'details_show_categories',
		'details_show_price',
		'details_show_sku',
		'details_show_button',
		'show_thumb',
		'show_categories',
		'show_tags',
		'show_group_categories',
		'show_group_tags',
		'show_short_desc',
		'show_price',
		'show_sku',
		'show_action_btn',
		'enable_details_panel',
		'show_details_qty',
		'enable_search_history',
		'show_submit_btn',
		'enable_voice_search',
		'show_preloader',
		'mobile_overlay',
		'darkened_background',
		'replace_wc_search',
		'enable_analytics',
	);

	foreach ( $checkboxes as $cb ) {
		$clean[ $cb ] = ! empty( $input[ $cb ] ) ? 1 : 0;
	}

	// Unified searchable scope fields (Bulky chip selector).
	$clean['scope_fields'] = array();
	if ( isset( $input['scope_fields'] ) && is_array( $input['scope_fields'] ) ) {
		foreach ( $input['scope_fields'] as $sf ) {
			$sf_clean = preg_replace( '/[^a-zA-Z0-9_:\-]/', '', trim( (string) $sf ) );
			if ( '' !== $sf_clean ) {
				$clean['scope_fields'][] = $sf_clean;
			}
		}
		$clean['scope_fields'] = array_values( array_unique( $clean['scope_fields'] ) );
	}
	if ( isset( $input['scope_fields_submitted'] ) ) {
		if ( empty( $clean['scope_fields'] ) ) {
			$clean['scope_fields'] = array( 'field:title' );
		}
		$has_any_attr = false;
		$has_any_meta = false;
		foreach ( $clean['scope_fields'] as $sf ) {
			if ( 0 === strpos( $sf, 'attr:' ) ) {
				$has_any_attr = true;
			} elseif ( 0 === strpos( $sf, 'meta:' ) ) {
				$has_any_meta = true;
			}
		}
		$clean['scope_title']         = in_array( 'field:title', $clean['scope_fields'], true ) ? 1 : 0;
		$clean['scope_description']   = in_array( 'field:description', $clean['scope_fields'], true ) ? 1 : 0;
		$clean['scope_short_desc']    = in_array( 'field:short_desc', $clean['scope_fields'], true ) ? 1 : 0;
		$clean['scope_sku']           = in_array( 'field:sku', $clean['scope_fields'], true ) ? 1 : 0;
		$clean['scope_price']         = in_array( 'field:price', $clean['scope_fields'], true ) ? 1 : 0;
		$clean['scope_categories']    = in_array( 'tax:product_cat', $clean['scope_fields'], true ) ? 1 : 0;
		$clean['scope_tags']          = in_array( 'tax:product_tag', $clean['scope_fields'], true ) ? 1 : 0;
		$clean['scope_attributes']    = $has_any_attr ? 1 : 0;
		$clean['scope_custom_fields'] = $has_any_meta ? 1 : 0;
	}

	// ACF / postmeta keys.
	$clean['acf_meta_keys'] = array();
	if ( isset( $input['acf_meta_keys'] ) && is_array( $input['acf_meta_keys'] ) ) {
		foreach ( $input['acf_meta_keys'] as $meta_key ) {
			$san_key = preg_replace( '/[^a-zA-Z0-9_\-]/', '', trim( (string) $meta_key ) );
			if ( '' !== $san_key ) {
				$clean['acf_meta_keys'][] = $san_key;
			}
		}
		$clean['acf_meta_keys'] = array_values( array_unique( $clean['acf_meta_keys'] ) );
	}
	// Also ensure any specific meta:key added in scope_fields is included in acf_meta_keys for indexing.
	foreach ( $clean['scope_fields'] as $sf ) {
		if ( 0 === strpos( $sf, 'meta:' ) && 'meta:__all__' !== $sf ) {
			$mk = substr( $sf, 5 );
			if ( '' !== $mk && ! in_array( $mk, $clean['acf_meta_keys'], true ) ) {
				$clean['acf_meta_keys'][] = $mk;
			}
		}
	}

	// Comma-separated manual meta keys.
	$raw_meta_str = isset( $input['custom_meta_keys_raw'] ) ? sanitize_text_field( (string) $input['custom_meta_keys_raw'] ) : '';
	$meta_parts   = array_filter( array_map( 'trim', explode( ',', $raw_meta_str ) ) );
	$meta_clean   = array();
	foreach ( $meta_parts as $part ) {
		$k = preg_replace( '/[^a-zA-Z0-9_\-]/', '', $part );
		if ( '' !== $k ) {
			$meta_clean[] = $k;
		}
	}
	$clean['custom_meta_keys_raw'] = implode( ', ', array_values( array_unique( $meta_clean ) ) );

	// Tag prefixes to clean.
	$clean['tag_prefixes_to_clean'] = isset( $input['tag_prefixes_to_clean'] )
		? sanitize_text_field( (string) $input['tag_prefixes_to_clean'] )
		: $defaults['tag_prefixes_to_clean'];

	// Fuzzy matching & synonyms.
	$allowed_fuzzy           = array( 'disabled', 'moderate', 'high' );
	$fuzzy                   = isset( $input['fuzzy_matching'] ) ? sanitize_key( (string) $input['fuzzy_matching'] ) : 'moderate';
	$clean['fuzzy_matching'] = in_array( $fuzzy, $allowed_fuzzy, true ) ? $fuzzy : 'moderate';

	$clean['synonyms_raw'] = isset( $input['synonyms_raw'] )
		? sanitize_textarea_field( (string) $input['synonyms_raw'] )
		: '';

	// Unified excluded index items (terms across any taxonomy + specific fields/meta/taxonomies).
	$clean['excluded_index_items'] = filswc_sanitize_selector_items(
		isset( $input['excluded_index_items'] ) && is_array( $input['excluded_index_items'] ) ? $input['excluded_index_items'] : array()
	);

	// Excluded categories and tags (kept synced for backward compatibility).
	$clean['excluded_categories'] = isset( $input['excluded_categories'] ) && is_array( $input['excluded_categories'] )
		? array_values( array_unique( array_filter( array_map( 'absint', $input['excluded_categories'] ) ) ) )
		: array();

	$clean['excluded_categories_raw'] = isset( $input['excluded_categories_raw'] )
		? filswc_sanitize_term_list_raw( (string) $input['excluded_categories_raw'] )
		: '';

	$clean['excluded_tags'] = isset( $input['excluded_tags'] ) && is_array( $input['excluded_tags'] )
		? array_values( array_unique( array_filter( array_map( 'absint', $input['excluded_tags'] ) ) ) )
		: array();

	$clean['excluded_tags_raw'] = isset( $input['excluded_tags_raw'] )
		? filswc_sanitize_term_list_raw( (string) $input['excluded_tags_raw'] )
		: '';

	if ( isset( $input['excluded_index_submitted'] ) ) {
		$excl_cat_tokens = array();
		$excl_tag_tokens = array();
		foreach ( $clean['excluded_index_items'] as $ex_item ) {
			if ( 0 === strpos( $ex_item['value'], 'term:product_cat:' ) ) {
				$excl_cat_tokens[] = substr( $ex_item['value'], strlen( 'term:product_cat:' ) );
			} elseif ( 0 === strpos( $ex_item['value'], 'term:product_tag:' ) ) {
				$excl_tag_tokens[] = substr( $ex_item['value'], strlen( 'term:product_tag:' ) );
			}
		}
		$clean['excluded_categories']     = array();
		$clean['excluded_tags']           = array();
		$clean['excluded_categories_raw'] = filswc_sanitize_term_list_raw( implode( ', ', $excl_cat_tokens ) );
		$clean['excluded_tags_raw']       = filswc_sanitize_term_list_raw( implode( ', ', $excl_tag_tokens ) );
	}

	// Visual-only exclusions & display templates (Tab 2).
	$clean['hidden_display_items'] = filswc_sanitize_selector_items(
		isset( $input['hidden_display_items'] ) && is_array( $input['hidden_display_items'] ) ? $input['hidden_display_items'] : array()
	);

	$clean['hidden_display_categories_raw'] = isset( $input['hidden_display_categories_raw'] )
		? filswc_sanitize_term_list_raw( (string) $input['hidden_display_categories_raw'] )
		: '';

	$clean['hidden_display_tags_raw'] = isset( $input['hidden_display_tags_raw'] )
		? filswc_sanitize_term_list_raw( (string) $input['hidden_display_tags_raw'] )
		: '';

	if ( isset( $input['hidden_display_submitted'] ) ) {
		$hid_cat_tokens = array();
		$hid_tag_tokens = array();
		foreach ( $clean['hidden_display_items'] as $hd_item ) {
			if ( 0 === strpos( $hd_item['value'], 'term:product_cat:' ) ) {
				$hid_cat_tokens[] = substr( $hd_item['value'], strlen( 'term:product_cat:' ) );
			} elseif ( 0 === strpos( $hd_item['value'], 'term:product_tag:' ) ) {
				$hid_tag_tokens[] = substr( $hd_item['value'], strlen( 'term:product_tag:' ) );
			}
		}
		$clean['hidden_display_categories_raw'] = filswc_sanitize_term_list_raw( implode( ', ', $hid_cat_tokens ) );
		$clean['hidden_display_tags_raw']       = filswc_sanitize_term_list_raw( implode( ', ', $hid_tag_tokens ) );
	}

	// Unified visible elements & groups (Bulky chip selector in Tab 2).
	$clean['visible_elements'] = array();
	if ( isset( $input['visible_elements'] ) && is_array( $input['visible_elements'] ) ) {
		foreach ( $input['visible_elements'] as $ve ) {
			$ve_clean = preg_replace( '/[^a-zA-Z0-9_:\-]/', '', trim( (string) $ve ) );
			if ( '' !== $ve_clean ) {
				$clean['visible_elements'][] = $ve_clean;
			}
		}
		$clean['visible_elements'] = array_values( array_unique( $clean['visible_elements'] ) );
	}
	if ( isset( $input['visible_elements_submitted'] ) ) {
		$clean['show_thumb']            = in_array( 'el:thumb', $clean['visible_elements'], true ) ? 1 : 0;
		$clean['show_categories']       = in_array( 'el:categories', $clean['visible_elements'], true ) ? 1 : 0;
		$clean['show_tags']             = in_array( 'el:tags', $clean['visible_elements'], true ) ? 1 : 0;
		$clean['show_group_categories'] = in_array( 'group:product_cat', $clean['visible_elements'], true ) ? 1 : 0;
		$clean['show_group_tags']       = in_array( 'group:product_tag', $clean['visible_elements'], true ) ? 1 : 0;
		$clean['show_short_desc']       = in_array( 'el:short_desc', $clean['visible_elements'], true ) ? 1 : 0;
		$clean['show_price']            = in_array( 'el:price', $clean['visible_elements'], true ) ? 1 : 0;
		$clean['show_sku']              = in_array( 'el:sku', $clean['visible_elements'], true ) ? 1 : 0;
		$clean['show_action_btn']       = in_array( 'el:action_btn', $clean['visible_elements'], true ) ? 1 : 0;

		$clean['list_show_image']      = $clean['show_thumb'];
		$clean['list_show_categories'] = $clean['show_categories'];
		$clean['list_show_tags']       = $clean['show_tags'];
		$clean['list_show_short_desc'] = $clean['show_short_desc'];
		$clean['list_show_price']      = $clean['show_price'];
		$clean['list_show_sku']        = $clean['show_sku'];
		$clean['list_show_button']     = $clean['show_action_btn'];
	} else {
		$clean['show_thumb']      = $clean['list_show_image'];
		$clean['show_categories'] = $clean['list_show_categories'];
		$clean['show_tags']       = $clean['list_show_tags'];
		$clean['show_short_desc'] = $clean['list_show_short_desc'];
		$clean['show_price']      = $clean['list_show_price'];
		$clean['show_sku']        = $clean['list_show_sku'];
		$clean['show_action_btn'] = $clean['list_show_button'];
	}

	// Details Panel elements (Bulky chip selector in Tab 2, preserving details_show_* and show_details_qty option keys).
	if ( isset( $input['details_elements_submitted'] ) ) {
		$raw_dp = isset( $input['details_elements'] ) && is_array( $input['details_elements'] ) ? $input['details_elements'] : array();
		$dp_set = array();
		foreach ( $raw_dp as $dp_item ) {
			$dp_clean = preg_replace( '/[^a-zA-Z0-9_\-]/', '', trim( (string) $dp_item ) );
			if ( '' !== $dp_clean ) {
				$dp_set[ $dp_clean ] = true;
			}
		}
		$clean['details_show_image']      = isset( $dp_set['details_show_image'] ) ? 1 : 0;
		$clean['details_show_price']      = isset( $dp_set['details_show_price'] ) ? 1 : 0;
		$clean['details_show_sku']        = isset( $dp_set['details_show_sku'] ) ? 1 : 0;
		$clean['details_show_short_desc'] = isset( $dp_set['details_show_short_desc'] ) ? 1 : 0;
		$clean['details_show_categories'] = isset( $dp_set['details_show_categories'] ) ? 1 : 0;
		$clean['details_show_tags']       = isset( $dp_set['details_show_tags'] ) ? 1 : 0;
		$clean['details_show_button']     = isset( $dp_set['details_show_button'] ) ? 1 : 0;
		$has_dp_qty                       = isset( $dp_set['details_show_qty'] ) || isset( $dp_set['show_details_qty'] );
		$clean['show_details_qty']        = $has_dp_qty ? 1 : 0;
		$clean['details_show_qty']        = $clean['show_details_qty'];
	} else {
		$clean['details_show_qty'] = $clean['show_details_qty'];
	}

	$clean['template_row_title'] = isset( $input['template_row_title'] )
		? sanitize_text_field( (string) $input['template_row_title'] )
		: $defaults['template_row_title'];

	$clean['template_row_meta'] = isset( $input['template_row_meta'] )
		? sanitize_text_field( (string) $input['template_row_meta'] )
		: $defaults['template_row_meta'];

	$clean['template_row_desc'] = isset( $input['template_row_desc'] )
		? sanitize_text_field( (string) $input['template_row_desc'] )
		: $defaults['template_row_desc'];

	$clean['template_details_meta'] = isset( $input['template_details_meta'] )
		? sanitize_text_field( (string) $input['template_details_meta'] )
		: $defaults['template_details_meta'];

	// Numeric bounds.
	$clean['weight_title']             = max( 0, min( 50, isset( $input['weight_title'] ) ? absint( $input['weight_title'] ) : (int) $defaults['weight_title'] ) );
	$clean['weight_sku']               = max( 0, min( 50, isset( $input['weight_sku'] ) ? absint( $input['weight_sku'] ) : (int) $defaults['weight_sku'] ) );
	$clean['weight_tags']              = max( 0, min( 50, isset( $input['weight_tags'] ) ? absint( $input['weight_tags'] ) : (int) $defaults['weight_tags'] ) );
	$clean['weight_categories']        = max( 0, min( 50, isset( $input['weight_categories'] ) ? absint( $input['weight_categories'] ) : (int) $defaults['weight_categories'] ) );
	$clean['weight_short_desc']        = max( 0, min( 50, isset( $input['weight_short_desc'] ) ? absint( $input['weight_short_desc'] ) : (int) $defaults['weight_short_desc'] ) );
	$clean['weight_content']           = max( 0, min( 50, isset( $input['weight_content'] ) ? absint( $input['weight_content'] ) : (int) $defaults['weight_content'] ) );
	$clean['weight_meta']              = max( 0, min( 50, isset( $input['weight_meta'] ) ? absint( $input['weight_meta'] ) : (int) $defaults['weight_meta'] ) );
	$clean['max_results']              = max( 1, min( 50, isset( $input['max_results'] ) ? absint( $input['max_results'] ) : (int) $defaults['max_results'] ) );
	$clean['dropdown_max_height']      = max( 220, min( 900, isset( $input['dropdown_max_height'] ) ? absint( $input['dropdown_max_height'] ) : (int) $defaults['dropdown_max_height'] ) );
	$clean['list_image_size']          = max( 28, min( 96, isset( $input['list_image_size'] ) ? absint( $input['list_image_size'] ) : (int) $defaults['list_image_size'] ) );
	$clean['details_image_max_height'] = max( 100, min( 400, isset( $input['details_image_max_height'] ) ? absint( $input['details_image_max_height'] ) : (int) $defaults['details_image_max_height'] ) );
	$clean['min_chars']                = max( 1, min( 5, isset( $input['min_chars'] ) ? absint( $input['min_chars'] ) : (int) $defaults['min_chars'] ) );
	$clean['debounce_ms']              = max( 0, min( 1500, isset( $input['debounce_ms'] ) ? absint( $input['debounce_ms'] ) : (int) $defaults['debounce_ms'] ) );
	$clean['short_desc_limit']         = max( 20, min( 300, isset( $input['short_desc_limit'] ) ? absint( $input['short_desc_limit'] ) : (int) $defaults['short_desc_limit'] ) );
	$clean['batch_size']               = max( 25, min( 500, isset( $input['batch_size'] ) ? absint( $input['batch_size'] ) : (int) $defaults['batch_size'] ) );
	$clean['max_form_width']           = max( 0, min( 1600, isset( $input['max_form_width'] ) ? absint( $input['max_form_width'] ) : (int) $defaults['max_form_width'] ) );
	$clean['border_radius']            = max( 0, min( 30, isset( $input['border_radius'] ) ? absint( $input['border_radius'] ) : (int) $defaults['border_radius'] ) );
	$clean['mobile_breakpoint']        = max( 360, min( 1280, isset( $input['mobile_breakpoint'] ) ? absint( $input['mobile_breakpoint'] ) : (int) $defaults['mobile_breakpoint'] ) );

	// Languages (Backend & Frontend).
	$supported_langs            = array_keys( FILSWC_I18n::get_supported_languages( false ) );
	$raw_admin_lang             = isset( $input['admin_language'] ) ? preg_replace( '/[^a-zA-Z0-9_]/', '', (string) $input['admin_language'] ) : 'auto';
	$raw_front_lang             = isset( $input['frontend_language'] ) ? preg_replace( '/[^a-zA-Z0-9_]/', '', (string) $input['frontend_language'] ) : 'auto';
	$clean['admin_language']    = in_array( $raw_admin_lang, $supported_langs, true ) ? $raw_admin_lang : 'auto';
	$clean['frontend_language'] = in_array( $raw_front_lang, $supported_langs, true ) ? $raw_front_lang : 'auto';

	$front_target_defaults = FILSWC_I18n::get_default_texts_for_locale( $clean['frontend_language'] );
	$apply_lang_defaults   = ! empty( $input['filswc_apply_lang_defaults'] );

	// Texts & enums (auto-refresh untouched default texts cleanly when frontend language changes or apply is requested).
	foreach ( array( 'search_placeholder', 'text_no_results', 'text_view_all', 'action_btn_text', 'search_btn_text' ) as $ui_key ) {
		$raw_ui_val = isset( $input[ $ui_key ] ) ? sanitize_text_field( (string) $input[ $ui_key ] ) : '';
		if ( $apply_lang_defaults || '' === trim( $raw_ui_val ) || FILSWC_I18n::is_known_default_text( $ui_key, $raw_ui_val ) ) {
			$clean[ $ui_key ] = $front_target_defaults[ $ui_key ];
		} else {
			$clean[ $ui_key ] = $raw_ui_val;
		}
	}

	$allowed_behaviors            = array( 'ajax_add_to_cart', 'product_link' );
	$behavior                     = isset( $input['action_btn_behavior'] ) ? sanitize_key( (string) $input['action_btn_behavior'] ) : 'ajax_add_to_cart';
	$clean['action_btn_behavior'] = in_array( $behavior, $allowed_behaviors, true ) ? $behavior : 'ajax_add_to_cart';

	$allowed_img_fits           = array( 'cover', 'contain' );
	$list_img_fit               = isset( $input['list_image_fit'] ) ? sanitize_key( (string) $input['list_image_fit'] ) : ( isset( $input['image_fit_mode'] ) ? sanitize_key( (string) $input['image_fit_mode'] ) : 'cover' );
	$details_img_fit            = isset( $input['details_image_fit'] ) ? sanitize_key( (string) $input['details_image_fit'] ) : 'contain';
	$clean['list_image_fit']    = in_array( $list_img_fit, $allowed_img_fits, true ) ? $list_img_fit : 'cover';
	$clean['details_image_fit'] = in_array( $details_img_fit, $allowed_img_fits, true ) ? $details_img_fit : 'contain';
	$clean['image_fit_mode']    = $clean['list_image_fit'];

	$allowed_btn_modes        = array( 'icon', 'custom_image', 'text', 'icon_text' );
	$btn_mode                 = isset( $input['search_btn_mode'] ) ? sanitize_key( (string) $input['search_btn_mode'] ) : 'icon';
	$clean['search_btn_mode'] = in_array( $btn_mode, $allowed_btn_modes, true ) ? $btn_mode : 'icon';

	$clean['search_btn_icon_id'] = isset( $input['search_btn_icon_id'] ) ? absint( $input['search_btn_icon_id'] ) : 0;

	$allowed_anims            = array( 'none', 'btn_zoom', 'btn_shine', 'bar_expand' );
	$anim                     = isset( $input['animation_style'] ) ? sanitize_key( (string) $input['animation_style'] ) : 'btn_zoom';
	$clean['animation_style'] = in_array( $anim, $allowed_anims, true ) ? $anim : 'btn_zoom';

	$raw_css             = isset( $input['custom_css'] ) ? wp_strip_all_tags( (string) $input['custom_css'] ) : '';
	$clean['custom_css'] = trim( str_ireplace( array( '</style', '<script' ), '', $raw_css ) );

	// Color pickers.
	$color_fields = array(
		'color_bar_bg',
		'color_bar_text',
		'color_search_btn_bg',
		'color_search_btn_text',
		'color_search_btn_hover',
		'color_dropdown_bg',
		'color_row_hover_bg',
		'color_dropdown_text',
		'color_highlight_text',
		'color_border',
		'color_details_bg',
		'color_details_text',
		'color_action_bg',
		'color_action_text',
		'color_action_hover',
	);

	foreach ( $color_fields as $cf ) {
		$raw_hex      = isset( $input[ $cf ] ) ? (string) $input[ $cf ] : (string) $defaults[ $cf ];
		$hex          = sanitize_hex_color( $raw_hex );
		$clean[ $cf ] = $hex ? $hex : $defaults[ $cf ];
	}

	// Dynamic keyword redirects.
	$clean['keyword_redirects'] = array();
	if ( isset( $input['keyword_redirects'] ) && is_array( $input['keyword_redirects'] ) ) {
		foreach ( $input['keyword_redirects'] as $pair ) {
			if ( ! is_array( $pair ) ) {
				continue;
			}
			$kw  = isset( $pair['keyword'] ) ? strtolower( trim( sanitize_text_field( (string) $pair['keyword'] ) ) ) : '';
			$url = isset( $pair['url'] ) ? trim( (string) $pair['url'] ) : '';
			if ( '' === $kw || '' === $url ) {
				continue;
			}
			// Allow relative paths starting with "/" or valid http/https URLs.
			if ( 0 === strpos( $url, '/' ) ) {
				$safe_url = '/' . ltrim( wp_sanitize_redirect( $url ), '/' );
			} else {
				$safe_url = esc_url_raw( $url );
			}
			if ( '' !== $safe_url ) {
				$clean['keyword_redirects'][] = array(
					'keyword' => $kw,
					'url'     => $safe_url,
				);
			}
		}
	}

	return $clean;
}

/**
 * Sanitizes comma-separated list of term IDs or slugs for exclusion settings.
 *
 * @param string $raw Raw comma-separated input.
 * @return string
 */
function filswc_sanitize_term_list_raw( $raw ) {
	$parts = array_filter( array_map( 'trim', explode( ',', sanitize_text_field( $raw ) ) ) );
	$items = array();
	foreach ( $parts as $part ) {
		if ( ctype_digit( $part ) ) {
			$id = absint( $part );
			if ( $id > 0 ) {
				$items[] = (string) $id;
			}
		} else {
			$slug = sanitize_title( $part );
			if ( '' !== $slug ) {
				$items[] = $slug;
			}
		}
	}
	return implode( ', ', array_values( array_unique( $items ) ) );
}

/**
 * Sanitizes structured Bulky chip selector items [{value, label, group}].
 *
 * @param array<int|string, mixed> $raw_items Submitted selector items.
 * @return array<int, array{value: string, label: string, group: string}>
 */
function filswc_sanitize_selector_items( $raw_items ) {
	$out  = array();
	$seen = array();

	foreach ( $raw_items as $item ) {
		if ( is_string( $item ) ) {
			$val   = preg_replace( '/[^a-zA-Z0-9_:\-]/', '', trim( $item ) );
			$label = $val;
			$group = '';
		} elseif ( is_array( $item ) && ! empty( $item['value'] ) ) {
			$val   = preg_replace( '/[^a-zA-Z0-9_:\-]/', '', trim( (string) $item['value'] ) );
			$label = isset( $item['label'] ) ? sanitize_text_field( (string) $item['label'] ) : $val;
			$group = isset( $item['group'] ) ? sanitize_text_field( (string) $item['group'] ) : '';
		} else {
			continue;
		}

		if ( '' === $val || isset( $seen[ $val ] ) ) {
			continue;
		}
		$seen[ $val ] = true;
		$out[]        = array(
			'value' => $val,
			'label' => '' !== $label ? $label : $val,
			'group' => $group,
		);
	}

	return $out;
}

/**
 * Matches a search query against configured quick keyword redirects.
 *
 * @param string $query Raw search string.
 * @return array{keyword: string, url: string}|null
 */
function filswc_match_keyword_redirect( $query ) {
	$normalized = strtolower( trim( (string) preg_replace( '/\s+/u', ' ', (string) $query ) ) );
	if ( '' === $normalized ) {
		return null;
	}

	$settings = filswc_get_settings();
	if ( empty( $settings['keyword_redirects'] ) || ! is_array( $settings['keyword_redirects'] ) ) {
		return null;
	}

	foreach ( $settings['keyword_redirects'] as $rule ) {
		if ( empty( $rule['keyword'] ) || empty( $rule['url'] ) ) {
			continue;
		}
		if ( strtolower( trim( (string) $rule['keyword'] ) ) === $normalized ) {
			$raw_url    = (string) $rule['url'];
			$target_url = ( 0 === strpos( $raw_url, '/' ) ) ? home_url( $raw_url ) : $raw_url;
			return array(
				'keyword' => (string) $rule['keyword'],
				'url'     => esc_url_raw( $target_url ),
			);
		}
	}

	return null;
}

/**
 * Main plugin bootstrap class.
 */
final class FILSWC_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var FILSWC_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Returns singleton instance.
	 *
	 * @return FILSWC_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor — registers lightweight hooks only (zero DB queries, zero option loads, zero __() calls).
	 */
	private function __construct() {
		add_action( 'init', array( 'FILSWC_I18n', 'init' ), 1 );
		add_action( 'init', array( $this, 'load_textdomain' ), 2 );
		add_action( 'init', array( $this, 'early_keyword_redirect' ), 5 );
		add_action( 'init', array( $this, 'init_frontend_filters' ), 10 );
		add_action( 'plugins_loaded', array( $this, 'init_modules' ), 20 );
		add_action( 'template_redirect', array( $this, 'track_full_search_submit' ), 20 );
		add_action( 'before_woocommerce_init', array( $this, 'declare_hpos_compatibility' ) );
	}

	/**
	 * Loads translation files inside init after FILSWC_I18n::init().
	 */
	public function load_textdomain() {
		load_plugin_textdomain(
			FILSWC_TEXT_DOMAIN,
			false,
			dirname( plugin_basename( FILSWC_FILE ) ) . '/languages'
		);
	}

	/**
	 * Records full search submit analytics when user visits /?s=...&post_type=product.
	 */
	public function track_full_search_submit() {
		if ( is_admin() || ! is_search() ) {
			return;
		}
		global $wp_query;
		$q = get_search_query( false );
		if ( '' !== trim( (string) $q ) ) {
			$found = isset( $wp_query->found_posts ) ? (int) $wp_query->found_posts : 0;
			FILSWC_Analytics::log_query( (string) $q, $found, 'submit' );
		}
	}

	/**
	 * Executes instant 302 redirect on init (priority 1) before main WordPress queries run.
	 */
	public function early_keyword_redirect() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public search query parameter.
		$raw_s = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public search query parameter.
		$raw_filswc = isset( $_GET['filswc_s'] ) ? sanitize_text_field( wp_unslash( $_GET['filswc_s'] ) ) : '';

		$query = '' !== $raw_filswc ? $raw_filswc : $raw_s;
		if ( '' === $query ) {
			return;
		}

		$match = filswc_match_keyword_redirect( $query );
		if ( null !== $match && '' !== $match['url'] ) {
			wp_safe_redirect( $match['url'], 302 );
			exit;
		}
	}

	/**
	 * Initializes plugin modules after WooCommerce is loaded without reading options or running heavy queries.
	 */
	public function init_modules() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
			return;
		}

		add_action( 'admin_init', array( 'FILSWC_Schema', 'maybe_upgrade' ), 5 );
		FILSWC_Indexer::init();
		FILSWC_Analytics::init();
		FILSWC_REST::init();
		FILSWC_Admin::init();
		FILSWC_Shortcode::init();
	}

	/**
	 * Registers optional WooCommerce search form replacement inside init.
	 */
	public function init_frontend_filters() {
		if ( ! class_exists( 'WooCommerce' ) || is_admin() ) {
			return;
		}
		$settings = filswc_get_settings();
		if ( ! empty( $settings['replace_wc_search'] ) ) {
			add_filter( 'get_product_search_form', array( $this, 'replace_woocommerce_search_form' ), 99 );
		}
	}

	/**
	 * Replaces WooCommerce default product search form with [filswc_search_bar].
	 *
	 * @param string $form Original HTML form.
	 * @return string
	 */
	public function replace_woocommerce_search_form( $form ) {
		unset( $form );
		return FILSWC_Shortcode::render_shortcode( array() );
	}

	/**
	 * Displays admin notice when WooCommerce is inactive.
	 */
	public function woocommerce_missing_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'Fast Index Live Search for WooCommerce richiede che WooCommerce sia installato e attivo.', 'fast-index-live-search-for-woocommerce' );
		echo '</p></div>';
	}

	/**
	 * Declares compatibility with WooCommerce High-Performance Order Storage (HPOS).
	 */
	public function declare_hpos_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', FILSWC_FILE, true );
		}
	}
}

/**
 * Plugin activation callback.
 */
function filswc_activate_plugin() {
	FILSWC_Schema::create_table();
	if ( false === get_option( FILSWC_OPTION_SETTINGS, false ) ) {
		add_option( FILSWC_OPTION_SETTINGS, filswc_get_default_settings(), '', false );
	}
	FILSWC_Analytics::schedule_cleanup();
}
register_activation_hook( __FILE__, 'filswc_activate_plugin' );

/**
 * Plugin deactivation callback.
 */
function filswc_deactivate_plugin() {
	FILSWC_Analytics::unschedule_cleanup();
}
register_deactivation_hook( __FILE__, 'filswc_deactivate_plugin' );

FILSWC_Plugin::instance();


add_filter( 'plugin_row_meta', function ( $links, $file ) {
	if ( plugin_basename( __FILE__ ) !== $file ) {
		return $links;
	}

	$links[] = '<a href="https://ko-fi.com/damadev" target="_blank" rel="noopener noreferrer">'
		. esc_html__( 'Support on Ko-fi', 'fast-index-live-search-for-woocommerce' )
		. '</a>';

	return $links;
}, 10, 2 );
