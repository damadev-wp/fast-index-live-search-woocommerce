<?php
/**
 * Real-time & batch product indexer for Fast Index Live Search for WooCommerce.
 *
 * Indexes product title, description, short description, SKU, categories, tags (with prefix cleaning),
 * WooCommerce attributes (pa_*), and ACF / custom postmeta fields into {$wpdb->prefix}filswc_index.
 *
 * @package Fast_Index_Live_Search_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FILSWC_Indexer {

	/**
	 * Queued product IDs for end-of-request upsert.
	 *
	 * @var array<int, bool>
	 */
	private static $queued_upserts = array();

	/**
	 * Queued product IDs for end-of-request deletion.
	 *
	 * @var array<int, bool>
	 */
	private static $queued_deletes = array();

	/**
	 * Whether shutdown processor is registered.
	 *
	 * @var bool
	 */
	private static $shutdown_registered = false;

	/**
	 * Registers automatic sync hooks.
	 */
	public static function init() {
		add_action( 'save_post_product', array( __CLASS__, 'on_save_product' ), 20, 3 );
		add_action( 'woocommerce_new_product', array( __CLASS__, 'on_wc_product_change' ), 20, 1 );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'on_wc_product_change' ), 20, 1 );
		add_action( 'set_object_terms', array( __CLASS__, 'on_set_object_terms' ), 20, 6 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete_post' ), 10, 1 );
		add_action( 'wp_trash_post', array( __CLASS__, 'on_delete_post' ), 10, 1 );
		add_action( 'untrashed_post', array( __CLASS__, 'on_untrash_post' ), 20, 1 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition_post_status' ), 20, 3 );
	}

	/**
	 * Registers shutdown queue processor once per request.
	 */
	private static function ensure_shutdown_hook() {
		if ( ! self::$shutdown_registered ) {
			add_action( 'shutdown', array( __CLASS__, 'process_queued_items' ), 5 );
			self::$shutdown_registered = true;
		}
	}

	/**
	 * Queues product for indexing at shutdown.
	 *
	 * @param int $product_id Product ID.
	 */
	public static function queue_upsert( $product_id ) {
		$product_id = absint($product_id );
		if ( $product_id <= 0 ) {
			return;
		}
		unset( self::$queued_deletes[$product_id ] );
		self::$queued_upserts[$product_id ] = true;
		self::ensure_shutdown_hook();
	}

	/**
	 * Queues product for removal at shutdown.
	 *
	 * @param int $product_id Product ID.
	 */
	public static function queue_delete( $product_id ) {
		$product_id = absint($product_id );
		if ( $product_id <= 0 ) {
			return;
		}
		unset( self::$queued_upserts[$product_id ] );
		self::$queued_deletes[$product_id ] = true;
		self::ensure_shutdown_hook();
	}

	/**
	 * Flushes queued upserts and deletes.
	 */
	public static function process_queued_items() {
		if ( ! empty( self::$queued_deletes ) ) {
			foreach ( array_keys( self::$queued_deletes ) as$pid ) {
				self::delete_product( $pid );
			}
			self::$queued_deletes = array();
		}

		if ( ! empty( self::$queued_upserts ) ) {$settings = filswc_get_settings();
			foreach ( array_keys( self::$queued_upserts ) as$pid ) {
				self::sync_product( $pid,$settings );
			}
			self::$queued_upserts = array();
		}
	}

	/**
	 * Handles save_post_product hook.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @param bool    $update  Whether updating.
	 */
	public static function on_save_product( $post_id, $post, $update ) {
		unset( $update );
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! $post instanceof WP_Post || 'product' !== $post->post_type ) {
			return;
		}

		if ( 'publish' === $post->post_status ) {
			self::queue_upsert( $post_id );
		} else {
			self::queue_delete( $post_id );
		}
	}

	/**
	 * Handles WooCommerce product save hooks.
	 *
	 * @param int $product_id Product ID.
	 */
	public static function on_wc_product_change( $product_id ) {
		$post = get_post( $product_id );
		if ( ! $post || 'product' !== $post->post_type ) {
			return;
		}

		if ( 'publish' === $post->post_status ) {
			self::queue_upsert( $product_id );
		} else {
			self::queue_delete( $product_id );
		}
	}

	/**
	 * Handles taxonomy assignment changes on products.
	 *
	 * @param int    $object_id  Object ID.
	 * @param array  $terms      Assigned terms.
	 * @param array  $tt_ids     Term taxonomy IDs.
	 * @param string $taxonomy   Taxonomy slug.
	 * @param bool   $append     Append mode.
	 * @param array  $old_tt_ids Previous term taxonomy IDs.
	 */
	public static function on_set_object_terms( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ) {
		unset( $terms, $tt_ids, $append, $old_tt_ids );
		$tax_slug   = (string) $taxonomy;
		$product_tx = self::get_product_taxonomies( false );
		if ( ! isset( $product_tx[ $tax_slug ] ) && 0 !== strpos( $tax_slug, 'pa_' ) ) {
			return;
		}

		$post = get_post( $object_id );
		if ( ! $post || 'product' !== $post->post_type ) {
			return;
		}

		if ( 'publish' === $post->post_status ) {
			self::queue_upsert( $object_id );
		} else {
			self::queue_delete( $object_id );
		}
	}

	/**
	 * Deletes index row when product is trashed or permanently deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function on_delete_post( $post_id ) {
		if ( 'product' === get_post_type( $post_id ) ) {
			self::delete_product( $post_id );
			unset( self::$queued_upserts[ absint($post_id ) ] );
		}
	}

	/**
	 * Re-indexes product when restored from trash.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function on_untrash_post( $post_id ) {
		$post = get_post($post_id );
		if ( $post && 'product' === $post->post_type && 'publish' ===$post->post_status ) {
			self::queue_upsert( $post_id );
		}
	}

	/**
	 * Syncs index on post status transitions.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post object.
	 */
	public static function on_transition_post_status( $new_status, $old_status, $post ) {
		if ( ! $post instanceof WP_Post || 'product' !== $post->post_type || $new_status === $old_status ) {
			return;
		}

		if ( 'publish' === $new_status ) {
			self::queue_upsert( $post->ID );
		} else {
			self::queue_delete( $post->ID );
		}
	}

	/**
	 * Removes a product row from the index table.
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	public static function delete_product( $product_id ) {
		global $wpdb;

		$product_id = absint( $product_id );
		if ( $product_id <= 0 ) {
			return false;
		}

		$table_name = FILSWC_Schema::get_table_name();
		if ( ! is_string( $table_name ) || '' === $table_name ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Removing deleted/unpublished product row.
		$deleted = $wpdb->delete(
			$table_name,
			array( 'product_id' => $product_id ),
			array( '%d' )
		);

		return false !== $deleted;
	}

	/**
	 * Syncs a single product to the index table.
	 *
	 * @param int                                                  $product_id      Product ID.
	 * @param array<string, mixed>|null                            $settings        Optional cached settings array.
	 * @param array<string, array<int, object>>|null               $preloaded_terms Optional pre-fetched terms map for this product.
	 * @return bool
	 */
	public static function sync_product( $product_id, $settings = null, $preloaded_terms = null ) {
		$product_id = absint( $product_id );
		if ( $product_id <= 0 ) {
			return false;
		}

		$post = get_post( $product_id );
		if ( ! $post || 'product' !== $post->post_type || 'publish' !== $post->post_status ) {
			return self::delete_product( $product_id );
		}

		if ( null === $settings ) {
			$settings = filswc_get_settings();
		}

		$row = self::build_index_row( $post, $settings, $preloaded_terms );
		if ( empty( $row ) ) {
			return false;
		}

		return self::upsert_row( $row );
	}

	/**
	 * Returns all public / UI WooCommerce product taxonomies (including categories, tags, brands, custom taxonomies, and pa_* attributes).
	 * Uses registered WP taxonomy objects in memory (zero DB queries).
	 *
	 * @param bool $exclude_builtins Whether to exclude product_cat and product_tag.
	 * @return array<string, array{slug: string, label: string, is_attribute: bool, is_builtin: bool}>
	 */
	public static function get_product_taxonomies( $exclude_builtins = false ) {
		if ( ! function_exists( 'get_object_taxonomies' ) ) {
			return array();
		}

		$objects = get_object_taxonomies( 'product', 'objects' );
		if ( ! is_array( $objects ) || empty( $objects ) ) {
			return array();
		}

		$skip = array( 'product_type', 'product_visibility', 'product_shipping_class', 'wp_theme' );
		$out  = array();

		foreach ( $objects as $tax_slug => $tax_obj ) {
			$slug = (string) $tax_slug;
			if ( '' === $slug || in_array( $slug, $skip, true ) ) {
				continue;
			}
			if ( ! is_object( $tax_obj ) ) {
				continue;
			}
			$is_attr    = ( 0 === strpos( $slug, 'pa_' ) );
			$is_builtin = ( 'product_cat' === $slug || 'product_tag' === $slug );
			if ( $exclude_builtins && $is_builtin ) {
				continue;
			}
			$is_public = ! empty( $tax_obj->public ) || ! empty( $tax_obj->show_ui ) || $is_attr || $is_builtin;
			if ( ! $is_public ) {
				continue;
			}

			$label = '';
			if ( isset( $tax_obj->labels ) && is_object( $tax_obj->labels ) && ! empty( $tax_obj->labels->name ) ) {
				$label = (string) $tax_obj->labels->name;
			} elseif ( ! empty( $tax_obj->label ) ) {
				$label = (string) $tax_obj->label;
			} else {
				$label = $slug;
			}

			$out[ $slug ] = array(
				'slug'         => $slug,
				'label'        => self::clean_plain_text( $label ),
				'is_attribute' => $is_attr,
				'is_builtin'   => $is_builtin,
			);
		}

		return $out;
	}

	/**
	 * Builds the grouped dynamic catalog of indexable fields, product taxonomies, attributes, and discovered meta keys
	 * with zero heavy DB queries.
	 *
	 * @param array<int, array<string, string>> $discovered_meta Optional pre-discovered meta keys [{key, label, source, sample}].
	 * @param array<string, mixed>              $settings        Optional settings array.
	 * @return array<string, array<int, array<string, string>>>
	 */
	public static function get_available_fields_catalog( $discovered_meta = array(), $settings = array() ) {
		if ( empty( $settings ) ) {
			$settings = filswc_get_settings();
		}

		$base_fields = array(
			array(
				'value' => 'field:title',
				'label' => __( 'Product title', 'fast-index-live-search-for-woocommerce' ),
				'meta'  => 'post_title',
				'group' => __( 'Base Fields', 'fast-index-live-search-for-woocommerce' ),
			),
			array(
				'value' => 'field:description',
				'label' => __( 'Full description', 'fast-index-live-search-for-woocommerce' ),
				'meta'  => 'post_content',
				'group' => __( 'Base Fields', 'fast-index-live-search-for-woocommerce' ),
			),
			array(
				'value' => 'field:short_desc',
				'label' => __( 'Short description', 'fast-index-live-search-for-woocommerce' ),
				'meta'  => 'post_excerpt',
				'group' => __( 'Base Fields', 'fast-index-live-search-for-woocommerce' ),
			),
			array(
				'value' => 'field:sku',
				'label' => __( 'SKU', 'fast-index-live-search-for-woocommerce' ),
				'meta'  => '_sku',
				'group' => __( 'Base Fields', 'fast-index-live-search-for-woocommerce' ),
			),
			array(
				'value' => 'field:price',
				'label' => __( 'Price', 'fast-index-live-search-for-woocommerce' ),
				'meta'  => '_price',
				'group' => __( 'Base Fields', 'fast-index-live-search-for-woocommerce' ),
			),
		);

		$taxonomies = array();
		$attributes = array(
			array(
				'value' => 'attr:__all__',
				'label' => __( 'All attributes (pa_*)', 'fast-index-live-search-for-woocommerce' ),
				'meta'  => 'pa_*',
				'group' => __( 'Product Attributes', 'fast-index-live-search-for-woocommerce' ),
			),
		);

		foreach ( self::get_product_taxonomies( false ) as $tax ) {
			if ( $tax['is_attribute'] ) {
				$attributes[] = array(
					'value' => 'attr:' . $tax['slug'],
					'label' => $tax['label'],
					'meta'  => $tax['slug'],
					'group' => __( 'Product Attributes', 'fast-index-live-search-for-woocommerce' ),
				);
			} else {
				$taxonomies[] = array(
					'value' => 'tax:' . $tax['slug'],
					'label' => $tax['label'],
					'meta'  => $tax['slug'],
					'group' => __( 'Product Taxonomies', 'fast-index-live-search-for-woocommerce' ),
				);
			}
		}

		$meta_fields = array(
			array(
				'value' => 'meta:__all__',
				'label' => __( 'All selected custom fields', 'fast-index-live-search-for-woocommerce' ),
				'meta'  => 'ACF / Meta',
				'group' => __( 'Meta / ACF Fields', 'fast-index-live-search-for-woocommerce' ),
			),
		);

		$seen_meta = array();
		if ( is_array( $discovered_meta ) ) {
			foreach ( $discovered_meta as $dm ) {
				if ( empty( $dm['key'] ) ) {
					continue;
				}
				$k               = (string) $dm['key'];
				$seen_meta[ $k ] = true;
				$sample_str      = ! empty( $dm['sample'] ) ? ' · ' . __( 'e.g.:', 'fast-index-live-search-for-woocommerce' ) . ' ' . (string) $dm['sample'] : '';
				$meta_fields[]   = array(
					'value' => 'meta:' . $k,
					'label' => ! empty( $dm['label'] ) ? (string) $dm['label'] : $k,
					'meta'  => $k . $sample_str,
					'group' => __( 'Meta / ACF Fields', 'fast-index-live-search-for-woocommerce' ),
				);
			}
		}

		$saved_meta_keys = array();
		if ( ! empty( $settings['acf_meta_keys'] ) && is_array( $settings['acf_meta_keys'] ) ) {
			$saved_meta_keys = $settings['acf_meta_keys'];
		}
		if ( ! empty( $settings['custom_meta_keys_raw'] ) ) {
			$saved_meta_keys = array_merge( $saved_meta_keys, array_filter( array_map( 'trim', explode( ',', (string) $settings['custom_meta_keys_raw'] ) ) ) );
		}
		foreach ( $saved_meta_keys as $smk ) {
			$smk = trim( (string) $smk );
			if ( '' !== $smk && ! isset( $seen_meta[ $smk ] ) ) {
				$seen_meta[ $smk ] = true;
				$meta_fields[]     = array(
					'value' => 'meta:' . $smk,
					'label' => $smk,
					'meta'  => $smk,
					'group' => __( 'Meta / ACF Fields', 'fast-index-live-search-for-woocommerce' ),
				);
			}
		}

		return array(
			'base_fields' => $base_fields,
			'taxonomies'  => $taxonomies,
			'attributes'  => $attributes,
			'meta_fields' => $meta_fields,
		);
	}

	/**
	 * Parses unified exclusion/filter chip lists (Tab 1 excluded_index_items / Tab 2 hidden_display_items)
	 * alongside legacy category/tag lists for full backward compatibility.
	 *
	 * @param array<int, mixed> $items           Structured items [{value, label, group}] or raw strings.
	 * @param string            $legacy_cats_raw Legacy comma-separated category IDs/slugs.
	 * @param string            $legacy_tags_raw Legacy comma-separated tag IDs/slugs.
	 * @param array<int, mixed> $legacy_cat_ids  Legacy numeric category IDs.
	 * @param array<int, mixed> $legacy_tag_ids  Legacy numeric tag IDs.
	 * @return array{terms_by_tax: array<string, array{ids: array<int, int>, slugs: array<int, string>, texts: array<int, string>}>, excluded_taxes: array<string, bool>, excluded_fields: array<string, bool>, excluded_attrs: array<string, bool>, excluded_metas: array<string, bool>}
	 */
	public static function parse_unified_exclusions( $items = array(), $legacy_cats_raw = '', $legacy_tags_raw = '', $legacy_cat_ids = array(), $legacy_tag_ids = array() ) {
		$terms_raw_by_tax = array();
		$excluded_taxes   = array();
		$excluded_fields  = array();
		$excluded_attrs   = array();
		$excluded_metas   = array();

		if ( is_array( $items ) ) {
			foreach ( $items as $item ) {
				$val = is_array( $item ) && isset( $item['value'] ) ? (string) $item['value'] : ( is_string( $item ) ? $item : '' );
				$val = trim( $val );
				if ( '' === $val ) {
					continue;
				}
				if ( 0 === strpos( $val, 'term:' ) ) {
					$rest  = substr( $val, 5 );
					$parts = explode( ':', $rest, 2 );
					if ( 2 === count( $parts ) && '' !== $parts[0] && '' !== $parts[1] ) {
						$tax_slug = sanitize_key( $parts[0] );
						if ( ! isset( $terms_raw_by_tax[ $tax_slug ] ) ) {
							$terms_raw_by_tax[ $tax_slug ] = array();
						}
						$terms_raw_by_tax[ $tax_slug ][] = $parts[1];
					}
				} elseif ( 0 === strpos( $val, 'tax:' ) ) {
					$tax_slug = sanitize_key( substr( $val, 4 ) );
					if ( '' !== $tax_slug ) {
						$excluded_taxes[ $tax_slug ] = true;
					}
				} elseif ( 0 === strpos( $val, 'field:' ) ) {
					$fk = sanitize_key( substr( $val, 6 ) );
					if ( '' !== $fk ) {
						$excluded_fields[ $fk ] = true;
					}
				} elseif ( 0 === strpos( $val, 'attr:' ) ) {
					$ak = sanitize_key( substr( $val, 5 ) );
					if ( '' !== $ak ) {
						$excluded_attrs[ $ak ] = true;
					}
				} elseif ( 0 === strpos( $val, 'meta:' ) ) {
					$mk = preg_replace( '/[^a-zA-Z0-9_\-]/', '', substr( $val, 5 ) );
					if ( '' !== $mk ) {
						$excluded_metas[ $mk ] = true;
					}
				}
			}
		}

		// Merge legacy raw lists & IDs if unified array did not already override them.
		if ( '' !== trim( (string) $legacy_cats_raw ) || ! empty( $legacy_cat_ids ) ) {
			if ( ! isset( $terms_raw_by_tax['product_cat'] ) ) {
				$terms_raw_by_tax['product_cat'] = array();
			}
			if ( is_array( $legacy_cat_ids ) ) {
				foreach ( $legacy_cat_ids as $cid ) {
					$cid = absint( $cid );
					if ( $cid > 0 ) {
						$terms_raw_by_tax['product_cat'][] = (string) $cid;
					}
				}
			}
			if ( '' !== trim( (string) $legacy_cats_raw ) ) {
				$terms_raw_by_tax['product_cat'][] = (string) $legacy_cats_raw;
			}
		}

		if ( '' !== trim( (string) $legacy_tags_raw ) || ! empty( $legacy_tag_ids ) ) {
			if ( ! isset( $terms_raw_by_tax['product_tag'] ) ) {
				$terms_raw_by_tax['product_tag'] = array();
			}
			if ( is_array( $legacy_tag_ids ) ) {
				foreach ( $legacy_tag_ids as $tid ) {
					$tid = absint( $tid );
					if ( $tid > 0 ) {
						$terms_raw_by_tax['product_tag'][] = (string) $tid;
					}
				}
			}
			if ( '' !== trim( (string) $legacy_tags_raw ) ) {
				$terms_raw_by_tax['product_tag'][] = (string) $legacy_tags_raw;
			}
		}

		$terms_by_tax = array();
		foreach ( $terms_raw_by_tax as $tax_slug => $raw_parts ) {
			$terms_by_tax[ $tax_slug ] = self::parse_term_filter_raw( implode( ',', $raw_parts ) );
		}

		return array(
			'terms_by_tax'    => $terms_by_tax,
			'excluded_taxes'  => $excluded_taxes,
			'excluded_fields' => $excluded_fields,
			'excluded_attrs'  => $excluded_attrs,
			'excluded_metas'  => $excluded_metas,
		);
	}

	/**
	 * Builds normalized index payload for a product.
	 *
	 * @param WP_Post                                $post            Product post object.
	 * @param array<string, mixed>                   $settings        Plugin settings.
	 * @param array<string, array<int, object>>|null $preloaded_terms Optional pre-fetched terms map [taxonomy => term objects].
	 * @return array<string, mixed>
	 */
	public static function build_index_row( $post, $settings, $preloaded_terms = null ) {
		$product_id  = (int) $post->ID;
		$excl_parsed = self::parse_unified_exclusions(
			isset( $settings['excluded_index_items'] ) && is_array( $settings['excluded_index_items'] ) ? $settings['excluded_index_items'] : array(),
			isset( $settings['excluded_categories_raw'] ) ? (string) $settings['excluded_categories_raw'] : '',
			isset( $settings['excluded_tags_raw'] ) ? (string) $settings['excluded_tags_raw'] : '',
			isset( $settings['excluded_categories'] ) && is_array( $settings['excluded_categories'] ) ? $settings['excluded_categories'] : array(),
			isset( $settings['excluded_tags'] ) && is_array( $settings['excluded_tags'] ) ? $settings['excluded_tags'] : array()
		);
		$excl_fields = $excl_parsed['excluded_fields'];

		$title       = self::clean_plain_text( $post->post_title );
		$description = ! empty( $excl_fields['description'] ) ? '' : self::clean_plain_text( strip_shortcodes( (string) $post->post_content ) );
		$short_desc  = ! empty( $excl_fields['short_desc'] ) ? '' : self::clean_plain_text( strip_shortcodes( (string) $post->post_excerpt ) );

		$sku = ! empty( $excl_fields['sku'] ) ? '' : self::clean_plain_text( (string) get_post_meta( $product_id, '_sku', true ) );
		if ( '' !== $sku ) {
			if ( function_exists( 'mb_substr' ) ) {
				$sku = mb_substr( $sku, 0, 255, 'UTF-8' );
			} else {
				$sku = substr( $sku, 0, 255 );
			}
		}

		$stock_status = sanitize_key( (string) get_post_meta( $product_id, '_stock_status', true ) );
		if ( '' === $stock_status ) {
			$stock_status = 'instock';
		}

		$cat_data   = self::extract_categories( $product_id, $settings, $preloaded_terms, $excl_parsed );
		$tag_data   = self::extract_tags( $product_id, $settings, $preloaded_terms, $excl_parsed );
		$attributes = self::extract_attributes( $product_id, $preloaded_terms, $settings, $excl_parsed );
		$meta_data  = self::extract_custom_fields( $product_id, $settings, $excl_parsed );
		$extra_tax  = self::extract_extra_taxonomies( $product_id, $settings, $preloaded_terms, $excl_parsed );

		// Merge structured attribute terms into taxonomies_json so {attr:pa_*} tokens resolve cleanly.
		$tax_json_payload = $extra_tax['json_map'];
		if ( ! empty( $attributes['json_map'] ) && is_array( $attributes['json_map'] ) ) {
			foreach ( $attributes['json_map'] as $attr_slug => $attr_items ) {
				$tax_json_payload[ $attr_slug ] = $attr_items;
			}
		}

		// Thumbnail URL (empty if missing; frontend uses local SVG fallback).
		$thumb_url = '';
		$thumb_id  = (int) get_post_thumbnail_id( $product_id );
		if ( $thumb_id > 0 ) {
			$img_url = wp_get_attachment_image_url( $thumb_id, 'woocommerce_thumbnail' );
			if ( ! $img_url ) {
				$img_url = wp_get_attachment_image_url( $thumb_id, 'thumbnail' );
			}
			if ( is_string( $img_url ) && '' !== $img_url ) {
				$thumb_url = esc_url_raw( $img_url );
			}
		}

		$permalink       = esc_url_raw( (string) get_permalink( $product_id ) );
		$add_to_cart_url = $permalink;
		$price_html      = '';

		if ( function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $product_id );
			if ( $product ) {
				if ( empty( $excl_fields['price'] ) && method_exists( $product, 'get_price_html' ) ) {
					$raw_price  = self::clean_plain_text( (string) $product->get_price_html() );
					$price_html = function_exists( 'mb_substr' ) ? mb_substr( $raw_price, 0, 255, 'UTF-8' ) : substr( $raw_price, 0, 255 );
				}
				if ( method_exists( $product, 'add_to_cart_url' ) ) {
					$raw_cart = (string) $product->add_to_cart_url();
					if ( '' !== $raw_cart ) {
						if ( 0 === strpos( $raw_cart, '?' ) ) {
							$raw_cart = home_url( '/' ) . $raw_cart;
						}
						$add_to_cart_url = esc_url_raw( html_entity_decode( $raw_cart, ENT_QUOTES, 'UTF-8' ) );
					}
				}
			}
			unset( $product );
		}

		$categories_json = wp_json_encode( $cat_data['items'] );
		$tags_json       = wp_json_encode( $tag_data['items'] );
		$meta_values     = wp_json_encode( $meta_data['values_map'] );
		$taxonomies_json = wp_json_encode( $tax_json_payload );

		return array(
			'product_id'      => $product_id,
			'title'           => $title,
			'description'     => $description,
			'short_desc'      => $short_desc,
			'sku'             => $sku,
			'categories'      => $cat_data['indexed'],
			'tags'            => $tag_data['indexed'],
			'tags_display'    => $tag_data['display'],
			'attributes'      => $attributes['indexed'],
			'custom_fields'   => $meta_data['indexed'],
			'taxonomies_text' => $extra_tax['indexed'],
			'taxonomies_json' => is_string( $taxonomies_json ) ? $taxonomies_json : '{}',
			'categories_json' => is_string( $categories_json ) ? $categories_json : '[]',
			'tags_json'       => is_string( $tags_json ) ? $tags_json : '[]',
			'meta_values'     => is_string( $meta_values ) ? $meta_values : '{}',
			'stock_status'    => $stock_status,
			'thumb_url'       => $thumb_url,
			'price_html'      => $price_html,
			'permalink'       => $permalink,
			'add_to_cart_url' => $add_to_cart_url,
			'updated_at'      => current_time( 'mysql' ),
		);
	}

	/**
	 * Parses a comma-separated list of term IDs, slugs, or names for filtering.
	 *
	 * @param string $raw_list Comma-separated IDs or slugs.
	 * @return array{ids: array<int, int>, slugs: array<int, string>, texts: array<int, string>}
	 */
	public static function parse_term_filter_raw( $raw_list ) {
		$ids   = array();
		$slugs = array();
		$texts = array();

		if ( '' !== trim( (string) $raw_list ) ) {
			$parts = array_filter( array_map( 'trim', explode( ',', (string) $raw_list ) ) );
			foreach ( $parts as $part ) {
				if ( ctype_digit( $part ) ) {
					$id = absint( $part );
					if ( $id > 0 ) {
						$ids[] = $id;
					}
				} else {
					$low_text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $part, 'UTF-8' ) : strtolower( $part );
					$slug     = sanitize_title( $part );
					if ( '' !== $low_text ) {
						$texts[] = $low_text;
					}
					if ( '' !== $slug ) {
						$slugs[] = strtolower( $slug );
					}
				}
			}
		}

		return array(
			'ids'   => array_values( array_unique( $ids ) ),
			'slugs' => array_values( array_unique( $slugs ) ),
			'texts' => array_values( array_unique( $texts ) ),
		);
	}

	/**
	 * Checks whether a term item matches parsed ID/slug/text filter rules.
	 *
	 * @param int    $term_id   Term ID.
	 * @param string $term_slug Term slug.
	 * @param string $term_name Term display/cleaned name.
	 * @param array  $filter    Parsed filter from parse_term_filter_raw().
	 * @return bool
	 */
	public static function is_term_filtered( $term_id, $term_slug, $term_name, $filter ) {
		if ( empty( $filter['ids'] ) && empty( $filter['slugs'] ) && empty( $filter['texts'] ) ) {
			return false;
		}
		if ( $term_id > 0 && in_array( (int) $term_id, $filter['ids'], true ) ) {
			return true;
		}
		$slug_low = strtolower( (string) $term_slug );
		if ( '' !== $slug_low && in_array( $slug_low, $filter['slugs'], true ) ) {
			return true;
		}
		$name_low = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( (string) $term_name ), 'UTF-8' ) : strtolower( trim( (string) $term_name ) );
		if ( '' !== $name_low && in_array( $name_low, $filter['texts'], true ) ) {
			return true;
		}
		$name_slug = strtolower( sanitize_title( (string) $term_name ) );
		if ( '' !== $name_slug && in_array( $name_slug, $filter['slugs'], true ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Parses comma-separated tag prefixes preserving exact user-defined priority order.
	 *
	 * @param string $prefixes_raw Raw comma-separated prefixes (e.g. "Artista:, Sincronizzatore: by, Tipologia base:").
	 * @return array<int, array{priority: int, label: string, suffix: string, full: string}>
	 */
	public static function parse_ordered_prefixes( $prefixes_raw ) {
		$raw_parts = array_values( array_filter( array_map( 'trim', explode( ',', (string) $prefixes_raw ) ) ) );
		$parsed    = array();
		$idx       = 0;

		foreach ( $raw_parts as $raw ) {
			$clean_raw = self::clean_plain_text( $raw );
			if ( '' === $clean_raw ) {
				continue;
			}

			$colon_pos = strpos( $clean_raw, ':' );
			if ( false !== $colon_pos ) {
				$label  = trim( substr( $clean_raw, 0, $colon_pos ) );
				$suffix = trim( substr( $clean_raw, $colon_pos + 1 ), " \t\n\r\0\x0B:-" );
			} else {
				$label  = rtrim( $clean_raw, " \t\n\r\0\x0B:-" );
				$suffix = '';
			}

			$full_clean = '' !== $suffix ? ( $label . ': ' . $suffix ) : $label;

			if ( '' !== $label ) {
				$parsed[] = array(
					'priority' => $idx,
					'label'    => $label,
					'suffix'   => $suffix,
					'full'     => $full_clean,
				);
				$idx++;
			}
		}

		return $parsed;
	}

	/**
	 * Matches a tag name against ordered prefixes and extracts its cleaned display text.
	 *
	 * @param string $full_name       Full tag name.
	 * @param array  $parsed_prefixes Parsed prefixes from parse_ordered_prefixes().
	 * @return array{matched: bool, priority: int, clean: string}
	 */
	public static function match_tag_prefix( $full_name, $parsed_prefixes ) {
		$normalized_name = self::clean_plain_text( (string) $full_name );
		if ( '' === $normalized_name || empty( $parsed_prefixes ) ) {
			return array(
				'matched'  => false,
				'priority' => PHP_INT_MAX,
				'clean'    => $normalized_name,
			);
		}

		foreach ( $parsed_prefixes as $pref ) {
			$label_esc = preg_quote( $pref['label'], '/' );
			if ( '' !== $pref['suffix'] ) {
				$suffix_esc = preg_quote( $pref['suffix'], '/' );
				if ( preg_match( '/^' . $label_esc . '\s*[:\-]?\s*' . $suffix_esc . '(?:\s*[:\-]\s*|\s+)(.+)$/iu', $normalized_name, $m ) ) {
					return array(
						'matched'  => true,
						'priority' => (int) $pref['priority'],
						'clean'    => self::clean_plain_text( $m[1] ),
					);
				}
			}
			if ( preg_match( '/^' . $label_esc . '\s*:\s*(.+)$/iu', $normalized_name, $m ) ) {
				return array(
					'matched'  => true,
					'priority' => (int) $pref['priority'],
					'clean'    => self::clean_plain_text( $m[1] ),
				);
			}
			if ( '' === $pref['suffix'] && preg_match( '/^' . $label_esc . '\s+\-\s+(.+)$/iu', $normalized_name, $m ) ) {
				return array(
					'matched'  => true,
					'priority' => (int) $pref['priority'],
					'clean'    => self::clean_plain_text( $m[1] ),
				);
			}
		}

		return array(
			'matched'  => false,
			'priority' => PHP_INT_MAX,
			'clean'    => $normalized_name,
		);
	}

	/**
	 * Filters visually hidden tags, orders by configured prefix priority (alphabetically inside each group,
	 * followed by non-prefixed tags alphabetically), and optionally strips prefixes for display only.
	 *
	 * @param array<int, array<string, mixed>> $tag_items          Structured tag items [{id, slug, name}].
	 * @param string                           $prefixes_raw       Configured prefixes string.
	 * @param bool                             $hide_prefixes      Whether to strip prefixes in display output.
	 * @param string                           $hidden_display_raw Visually hidden tag IDs/slugs.
	 * @return array<int, string>
	 */
	public static function sort_and_format_tags( $tag_items, $prefixes_raw, $hide_prefixes = false, $hidden_display_raw = '' ) {
		if ( ! is_array( $tag_items ) || empty( $tag_items ) ) {
			return array();
		}

		$parsed_prefixes = self::parse_ordered_prefixes( $prefixes_raw );
		$hidden_filter   = self::parse_term_filter_raw( $hidden_display_raw );
		$entries         = array();

		foreach ( $tag_items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$tid       = isset( $item['id'] ) ? (int) $item['id'] : 0;
			$tslug     = isset( $item['slug'] ) ? (string) $item['slug'] : '';
			$full_name = isset( $item['name'] ) ? self::clean_plain_text( (string) $item['name'] ) : '';

			if ( '' === $full_name ) {
				continue;
			}

			$match      = self::match_tag_prefix( $full_name, $parsed_prefixes );
			$clean_name = '' !== $match['clean'] ? $match['clean'] : $full_name;

			if ( self::is_term_filtered( $tid, $tslug, $full_name, $hidden_filter ) || self::is_term_filtered( 0, '', $clean_name, $hidden_filter ) ) {
				continue;
			}

			$display_text = ( $hide_prefixes && $match['matched'] ) ? $clean_name : $full_name;
			$dedup_key    = function_exists( 'mb_strtolower' ) ? mb_strtolower( $display_text, 'UTF-8' ) : strtolower( $display_text );

			if ( isset( $entries[ $dedup_key ] ) ) {
				if ( $match['priority'] < $entries[ $dedup_key ]['priority'] ) {
					$entries[ $dedup_key ]['priority'] = $match['priority'];
				}
				continue;
			}

			$entries[ $dedup_key ] = array(
				'display'  => $display_text,
				'sort_key' => $clean_name,
				'priority' => $match['priority'],
			);
		}

		if ( empty( $entries ) ) {
			return array();
		}

		$list = array_values( $entries );
		usort(
			$list,
			static function ( $a, $b ) {
				if ( $a['priority'] !== $b['priority'] ) {
					return ( $a['priority'] < $b['priority'] ) ? -1 : 1;
				}
				return strnatcasecmp( $a['sort_key'], $b['sort_key'] );
			}
		);

		$formatted = array();
		foreach ( $list as $row ) {
			$formatted[] = $row['display'];
		}

		return $formatted;
	}

	/**
	 * Universal alias of sort_and_format_tags() for categories, custom taxonomies, attributes, and values.
	 *
	 * @param array<int, array<string, mixed>> $items              Structured term items [{id, slug, name}].
	 * @param string                           $prefixes_raw       Configured prefixes string.
	 * @param bool                             $hide_prefixes      Whether to strip prefixes in display output.
	 * @param string                           $hidden_display_raw Visually hidden IDs/slugs.
	 * @return array<int, string>
	 */
	public static function sort_and_format_values( $items, $prefixes_raw, $hide_prefixes = false, $hidden_display_raw = '' ) {
		return self::sort_and_format_tags( $items, $prefixes_raw, $hide_prefixes, $hidden_display_raw );
	}

	/**
	 * Expands any taxonomy/attribute/meta value into full + prefix-cleaned + 'by '-stripped + '+'-split search tokens.
	 *
	 * @param string            $text            Raw term or meta text.
	 * @param array<int, array> $parsed_prefixes Parsed prefixes from parse_ordered_prefixes().
	 * @return array<int, string>
	 */
	public static function expand_prefix_tokens( $text, $parsed_prefixes ) {
		$clean = self::clean_plain_text( (string) $text );
		if ( '' === $clean ) {
			return array();
		}

		$tokens = array( $clean );

		$match = self::match_tag_prefix( $clean, $parsed_prefixes );
		if ( $match['matched'] && '' !== $match['clean'] ) {
			$after_colon = $match['clean'];
			$tokens[]    = $after_colon;
			$without_by  = self::clean_plain_text( (string) preg_replace( '/^by\s+/iu', '', $after_colon ) );
			if ( '' !== $without_by && $without_by !== $after_colon ) {
				$tokens[] = $without_by;
			}
			if ( false !== strpos( $after_colon, '+' ) ) {
				$sub_parts = preg_split( '/\s*\+\s*/u', $after_colon );
				if ( is_array( $sub_parts ) ) {
					foreach ( $sub_parts as $sp ) {
						$sp_clean = self::clean_plain_text( $sp );
						if ( '' !== $sp_clean ) {
							$tokens[] = $sp_clean;
						}
					}
				}
			}
		}

		if ( false !== strpos( $clean, '+' ) ) {
			$plus_parts = preg_split( '/\s*\+\s*/u', $clean );
			if ( is_array( $plus_parts ) ) {
				foreach ( $plus_parts as $part ) {
					$part_clean = self::clean_plain_text( $part );
					if ( '' !== $part_clean ) {
						$tokens[] = $part_clean;
					}
				}
			}
		}

		return array_values( array_unique( array_filter( $tokens ) ) );
	}

	/**
	 * Parses configured excluded term IDs and slugs (case-insensitive).
	 *
	 * @param array<int|string> $term_ids Selected term IDs.
	 * @param string            $raw_list Comma-separated manual IDs or slugs.
	 * @return array{ids: array<int, int>, slugs: array<int, string>}
	 */
	private static function parse_excluded_terms( $term_ids, $raw_list ) {
		$ids    = is_array( $term_ids ) ? array_map( 'absint', $term_ids ) : array();
		$parsed = self::parse_term_filter_raw( $raw_list );
		$ids    = array_merge( $ids, $parsed['ids'] );

		return array(
			'ids'   => array_values( array_unique( array_filter( $ids ) ) ),
			'slugs' => $parsed['slugs'],
		);
	}

	/**
	 * Extracts product categories excluding technical/blocked category IDs or slugs.
	 *
	 * @param int                                    $product_id      Product ID.
	 * @param array<string, mixed>                   $settings        Settings array.
	 * @param array<string, array<int, object>>|null $preloaded_terms Optional preloaded terms map.
	 * @param array<string, mixed>|null              $excl_parsed     Optional pre-parsed unified exclusions.
	 * @return array{display: string, items: array<int, array{id: int, slug: string, name: string}>}
	 */
	public static function extract_categories( $product_id, $settings, $preloaded_terms = null, $excl_parsed = null ) {
		if ( null === $excl_parsed ) {
			$excl_parsed = self::parse_unified_exclusions(
				isset( $settings['excluded_index_items'] ) && is_array( $settings['excluded_index_items'] ) ? $settings['excluded_index_items'] : array(),
				isset( $settings['excluded_categories_raw'] ) ? (string) $settings['excluded_categories_raw'] : '',
				isset( $settings['excluded_tags_raw'] ) ? (string) $settings['excluded_tags_raw'] : '',
				isset( $settings['excluded_categories'] ) && is_array( $settings['excluded_categories'] ) ? $settings['excluded_categories'] : array(),
				isset( $settings['excluded_tags'] ) && is_array( $settings['excluded_tags'] ) ? $settings['excluded_tags'] : array()
			);
		}

		if ( ! empty( $excl_parsed['excluded_taxes']['product_cat'] ) || ! empty( $excl_parsed['excluded_fields']['categories'] ) ) {
			return array(
				'indexed' => '',
				'display' => '',
				'items'   => array(),
			);
		}

		if ( is_array( $preloaded_terms ) ) {
			$terms = isset( $preloaded_terms['product_cat'] ) ? $preloaded_terms['product_cat'] : array();
		} else {
			$terms = wp_get_object_terms(
				$product_id,
				'product_cat',
				array(
					'orderby' => 'term_id',
					'order'   => 'ASC',
				)
			);
		}

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array(
				'indexed' => '',
				'display' => '',
				'items'   => array(),
			);
		}

		$cat_filter = isset( $excl_parsed['terms_by_tax']['product_cat'] )
			? $excl_parsed['terms_by_tax']['product_cat']
			: array( 'ids' => array(), 'slugs' => array(), 'texts' => array() );

		$raw_prefixes    = isset( $settings['tag_prefixes_to_clean'] ) ? (string) $settings['tag_prefixes_to_clean'] : '';
		$parsed_prefixes = self::parse_ordered_prefixes( $raw_prefixes );

		$indexed_tokens = array();
		$items          = array();
		$seen           = array();

		foreach ( $terms as $term ) {
			$term_id   = (int) $term->term_id;
			$term_slug = strtolower( (string) $term->slug );
			$name      = self::clean_plain_text( (string) $term->name );
			if ( self::is_term_filtered( $term_id, $term_slug, $name, $cat_filter ) ) {
				continue;
			}
			if ( '' !== $name ) {
				foreach ( self::expand_prefix_tokens( $name, $parsed_prefixes ) as $tok ) {
					$indexed_tokens[] = $tok;
				}
				if ( ! isset( $seen[ $name ] ) ) {
					$seen[ $name ] = true;
					$items[]       = array(
						'id'   => $term_id,
						'slug' => $term_slug,
						'name' => $name,
					);
				}
			}
		}

		$sorted_display = self::sort_and_format_tags( $items, $raw_prefixes, false, '' );

		return array(
			'indexed' => implode( ' | ', array_values( array_unique( array_filter( $indexed_tokens ) ) ) ),
			'display' => implode( ', ', $sorted_display ),
			'items'   => $items,
		);
	}

	/**
	 * Extracts product tags, cleaning configured prefixes (e.g. Artista:, Sincronizzatore:, Tipologia base:)
	 * while excluding blocked tag IDs or slugs and preserving full tag name, cleaned value, term description,
	 * and structured JSON items sorted by configured prefix priority.
	 *
	 * @param int                                    $product_id      Product ID.
	 * @param array<string, mixed>                   $settings        Settings array.
	 * @param array<string, array<int, object>>|null $preloaded_terms Optional preloaded terms map.
	 * @param array<string, mixed>|null              $excl_parsed     Optional pre-parsed unified exclusions.
	 * @return array{indexed: string, display: string, items: array<int, array{id: int, slug: string, name: string}>}
	 */
	public static function extract_tags( $product_id, $settings, $preloaded_terms = null, $excl_parsed = null ) {
		if ( null === $excl_parsed ) {
			$excl_parsed = self::parse_unified_exclusions(
				isset( $settings['excluded_index_items'] ) && is_array( $settings['excluded_index_items'] ) ? $settings['excluded_index_items'] : array(),
				isset( $settings['excluded_categories_raw'] ) ? (string) $settings['excluded_categories_raw'] : '',
				isset( $settings['excluded_tags_raw'] ) ? (string) $settings['excluded_tags_raw'] : '',
				isset( $settings['excluded_categories'] ) && is_array( $settings['excluded_categories'] ) ? $settings['excluded_categories'] : array(),
				isset( $settings['excluded_tags'] ) && is_array( $settings['excluded_tags'] ) ? $settings['excluded_tags'] : array()
			);
		}

		if ( ! empty( $excl_parsed['excluded_taxes']['product_tag'] ) || ! empty( $excl_parsed['excluded_fields']['tags'] ) ) {
			return array(
				'indexed' => '',
				'display' => '',
				'items'   => array(),
			);
		}

		if ( is_array( $preloaded_terms ) ) {
			$terms = isset( $preloaded_terms['product_tag'] ) ? $preloaded_terms['product_tag'] : array();
		} else {
			$terms = wp_get_object_terms(
				$product_id,
				'product_tag',
				array(
					'orderby' => 'term_id',
					'order'   => 'ASC',
				)
			);
		}

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array(
				'indexed' => '',
				'display' => '',
				'items'   => array(),
			);
		}

		$tag_filter = isset( $excl_parsed['terms_by_tax']['product_tag'] )
			? $excl_parsed['terms_by_tax']['product_tag']
			: array( 'ids' => array(), 'slugs' => array(), 'texts' => array() );

		$raw_prefixes    = isset( $settings['tag_prefixes_to_clean'] ) ? (string) $settings['tag_prefixes_to_clean'] : '';
		$parsed_prefixes = self::parse_ordered_prefixes( $raw_prefixes );

		$indexed_tokens = array();
		$items          = array();
		$seen_items     = array();

		foreach ( $terms as $term ) {
			$term_id   = (int) $term->term_id;
			$term_slug = strtolower( (string) $term->slug );
			$full_name = self::clean_plain_text( (string) $term->name );
			$term_desc = self::clean_plain_text( (string) $term->description );

			if ( self::is_term_filtered( $term_id, $term_slug, $full_name, $tag_filter ) ) {
				continue;
			}

			if ( '' !== $full_name ) {
				foreach ( self::expand_prefix_tokens( $full_name, $parsed_prefixes ) as $tok ) {
					$indexed_tokens[] = $tok;
				}
				if ( ! isset( $seen_items[ $full_name ] ) ) {
					$seen_items[ $full_name ] = true;
					$items[]                  = array(
						'id'   => $term_id,
						'slug' => $term_slug,
						'name' => $full_name,
					);
				}
			}
			if ( '' !== $term_desc ) {
				$indexed_tokens[] = $term_desc;
			}
		}

		$sorted_display = self::sort_and_format_tags( $items, $raw_prefixes, false, '' );

		return array(
			'indexed' => implode( ' | ', array_values( array_unique( array_filter( $indexed_tokens ) ) ) ),
			'display' => implode( ', ', $sorted_display ),
			'items'   => $items,
		);
	}

	/**
	 * Extracts all non-builtin public product taxonomies (e.g. product_brand, music_genres, royalty_type, software)
	 * respecting excluded_index_items and scope_fields.
	 *
	 * @param int                                    $product_id      Product ID.
	 * @param array<string, mixed>                   $settings        Settings array.
	 * @param array<string, array<int, object>>|null $preloaded_terms Preloaded terms map.
	 * @param array<string, mixed>|null              $excl_parsed     Parsed exclusions.
	 * @return array{indexed: string, json_map: array<string, array<int, array{id: int, slug: string, name: string}>>}
	 */
	public static function extract_extra_taxonomies( $product_id, $settings, $preloaded_terms = null, $excl_parsed = null ) {
		if ( null === $excl_parsed ) {
			$excl_parsed = self::parse_unified_exclusions(
				isset( $settings['excluded_index_items'] ) && is_array( $settings['excluded_index_items'] ) ? $settings['excluded_index_items'] : array()
			);
		}

		$extra_taxonomies = self::get_product_taxonomies( true );
		if ( empty( $extra_taxonomies ) ) {
			return array(
				'indexed'  => '',
				'json_map' => array(),
			);
		}

		$scope_fields    = isset( $settings['scope_fields'] ) && is_array( $settings['scope_fields'] ) ? $settings['scope_fields'] : array();
		$scope_lookup    = array_flip( $scope_fields );
		$raw_prefixes    = isset( $settings['tag_prefixes_to_clean'] ) ? (string) $settings['tag_prefixes_to_clean'] : '';
		$parsed_prefixes = self::parse_ordered_prefixes( $raw_prefixes );
		$indexed_tokens  = array();
		$json_map        = array();

		foreach ( $extra_taxonomies as $tax_slug => $tax_info ) {
			if ( ! empty( $tax_info['is_attribute'] ) ) {
				continue;
			}
			if ( ! empty( $excl_parsed['excluded_taxes'][ $tax_slug ] ) ) {
				continue;
			}

			if ( is_array( $preloaded_terms ) ) {
				$terms = isset( $preloaded_terms[ $tax_slug ] ) ? $preloaded_terms[ $tax_slug ] : array();
			} else {
				$terms = wp_get_object_terms(
					$product_id,
					$tax_slug,
					array(
						'orderby' => 'term_id',
						'order'   => 'ASC',
					)
				);
			}

			if ( is_wp_error( $terms ) || empty( $terms ) ) {
				continue;
			}

			$term_filter = isset( $excl_parsed['terms_by_tax'][ $tax_slug ] )
				? $excl_parsed['terms_by_tax'][ $tax_slug ]
				: array( 'ids' => array(), 'slugs' => array(), 'texts' => array() );

			$is_in_scope = isset( $scope_lookup[ 'tax:' . $tax_slug ] );
			$items       = array();
			$seen        = array();

			foreach ( $terms as $term ) {
				$tid   = (int) $term->term_id;
				$tslug = strtolower( (string) $term->slug );
				$tname = self::clean_plain_text( (string) $term->name );
				if ( '' === $tname || self::is_term_filtered( $tid, $tslug, $tname, $term_filter ) ) {
					continue;
				}
				if ( ! isset( $seen[ $tname ] ) ) {
					$seen[ $tname ] = true;
					$items[]        = array(
						'id'   => $tid,
						'slug' => $tslug,
						'name' => $tname,
					);
				}
				if ( $is_in_scope ) {
					foreach ( self::expand_prefix_tokens( $tname, $parsed_prefixes ) as $tok ) {
						$indexed_tokens[] = $tok;
					}
					$tdesc = isset( $term->description ) ? self::clean_plain_text( (string) $term->description ) : '';
					if ( '' !== $tdesc ) {
						$indexed_tokens[] = $tdesc;
					}
				}
			}

			if ( ! empty( $items ) ) {
				$json_map[ $tax_slug ] = $items;
			}
		}

		return array(
			'indexed'  => implode( ' | ', array_values( array_unique( array_filter( $indexed_tokens ) ) ) ),
			'json_map' => $json_map,
		);
	}

	/**
	 * Extracts WooCommerce global attributes (pa_*) and custom product attributes,
	 * returning both FULLTEXT tokens (respecting scope_fields) and per-taxonomy structured items.
	 *
	 * @param int                                    $product_id      Product ID.
	 * @param array<string, array<int, object>>|null $preloaded_terms Optional preloaded terms map.
	 * @param array<string, mixed>                   $settings        Settings array.
	 * @param array<string, mixed>|null              $excl_parsed     Parsed exclusions.
	 * @return array{indexed: string, json_map: array<string, array<int, array{id: int, slug: string, name: string}>>}
	 */
	public static function extract_attributes( $product_id, $preloaded_terms = null, $settings = array(), $excl_parsed = null ) {
		if ( null === $excl_parsed ) {
			$excl_parsed = self::parse_unified_exclusions(
				isset( $settings['excluded_index_items'] ) && is_array( $settings['excluded_index_items'] ) ? $settings['excluded_index_items'] : array()
			);
		}

		$product_attrs = get_post_meta( $product_id, '_product_attributes', true );
		if ( ! is_array( $product_attrs ) || empty( $product_attrs ) ) {
			return array(
				'indexed'  => '',
				'json_map' => array(),
			);
		}

		$scope_fields    = isset( $settings['scope_fields'] ) && is_array( $settings['scope_fields'] ) ? $settings['scope_fields'] : array( 'attr:__all__' );
		$scope_lookup    = array_flip( $scope_fields );
		$all_attr_on     = isset( $scope_lookup['attr:__all__'] );
		$excl_attrs      = isset( $excl_parsed['excluded_attrs'] ) ? $excl_parsed['excluded_attrs'] : array();
		$excl_taxes      = isset( $excl_parsed['excluded_taxes'] ) ? $excl_parsed['excluded_taxes'] : array();
		$terms_by_tax    = isset( $excl_parsed['terms_by_tax'] ) ? $excl_parsed['terms_by_tax'] : array();
		$raw_prefixes    = isset( $settings['tag_prefixes_to_clean'] ) ? (string) $settings['tag_prefixes_to_clean'] : '';
		$parsed_prefixes = self::parse_ordered_prefixes( $raw_prefixes );

		$values   = array();
		$json_map = array();

		foreach ( $product_attrs as $attr_key => $attr_data ) {
			if ( ! is_array( $attr_data ) ) {
				continue;
			}
			$attr_slug = (string) $attr_key;
			if ( ! empty( $excl_attrs[ $attr_slug ] ) || ! empty( $excl_taxes[ $attr_slug ] ) ) {
				continue;
			}
			$should_index = $all_attr_on || isset( $scope_lookup[ 'attr:' . $attr_slug ] );

			if ( ! empty( $attr_data['is_taxonomy'] ) ) {
				$attr_tax = $attr_slug;
				$filter   = isset( $terms_by_tax[ $attr_tax ] )
					? $terms_by_tax[ $attr_tax ]
					: array( 'ids' => array(), 'slugs' => array(), 'texts' => array() );

				if ( is_array( $preloaded_terms ) && ( 0 === strpos( $attr_tax, 'pa_' ) || isset( $preloaded_terms[ $attr_tax ] ) ) ) {
					$terms = isset( $preloaded_terms[ $attr_tax ] ) ? $preloaded_terms[ $attr_tax ] : array();
				} else {
					$raw_terms = wp_get_object_terms(
						$product_id,
						$attr_tax,
						array(
							'orderby' => 'term_id',
							'order'   => 'ASC',
						)
					);
					$terms     = ! is_wp_error( $raw_terms ) && is_array( $raw_terms ) ? $raw_terms : array();
				}

				$items = array();
				foreach ( $terms as $term_obj ) {
					if ( ! is_object( $term_obj ) ) {
						continue;
					}
					$tid   = isset( $term_obj->term_id ) ? (int) $term_obj->term_id : 0;
					$tslug = isset( $term_obj->slug ) ? strtolower( (string) $term_obj->slug ) : '';
					$clean = self::clean_plain_text( (string) $term_obj->name );
					if ( '' === $clean || self::is_term_filtered( $tid, $tslug, $clean, $filter ) ) {
						continue;
					}
					$items[] = array(
						'id'   => $tid,
						'slug' => $tslug,
						'name' => $clean,
					);
					if ( $should_index ) {
						foreach ( self::expand_prefix_tokens( $clean, $parsed_prefixes ) as $tok ) {
							$values[] = $tok;
						}
					}
				}
				if ( ! empty( $items ) ) {
					$json_map[ $attr_tax ] = $items;
				}
			} elseif ( ! empty( $attr_data['value'] ) ) {
				$parts = explode( '|', (string) $attr_data['value'] );
				$items = array();
				foreach ( $parts as $p ) {
					$clean = self::clean_plain_text( $p );
					if ( '' !== $clean ) {
						$items[] = array(
							'id'   => 0,
							'slug' => strtolower( sanitize_title( $clean ) ),
							'name' => $clean,
						);
						if ( $should_index ) {
							foreach ( self::expand_prefix_tokens( $clean, $parsed_prefixes ) as $tok ) {
								$values[] = $tok;
							}
						}
					}
				}
				if ( ! empty( $items ) ) {
					$json_map[ $attr_slug ] = $items;
				}
			}
		}

		return array(
			'indexed'  => implode( ' | ', array_values( array_unique( $values ) ) ),
			'json_map' => $json_map,
		);
	}

	/**
	 * Extracts values from selected searchable ACF / postmeta keys (FULLTEXT) and also captures any
	 * {meta:key} tokens configured in Tab 2 display templates into meta_values JSON.
	 *
	 * @param int                       $product_id  Product ID.
	 * @param array<string, mixed>      $settings    Settings array.
	 * @param array<string, mixed>|null $excl_parsed Parsed exclusions.
	 * @return array{indexed: string, values_map: array<string, string>}
	 */
	public static function extract_custom_fields( $product_id, $settings, $excl_parsed = null ) {
		if ( null === $excl_parsed ) {
			$excl_parsed = self::parse_unified_exclusions(
				isset( $settings['excluded_index_items'] ) && is_array( $settings['excluded_index_items'] ) ? $settings['excluded_index_items'] : array()
			);
		}
		$excl_metas = isset( $excl_parsed['excluded_metas'] ) ? $excl_parsed['excluded_metas'] : array();

		$scope_fields = isset( $settings['scope_fields'] ) && is_array( $settings['scope_fields'] ) ? $settings['scope_fields'] : array( 'meta:__all__' );
		$scope_lookup = array_flip( $scope_fields );
		$all_meta_on  = isset( $scope_lookup['meta:__all__'] );

		$search_keys = array();

		foreach ( $scope_fields as $sf ) {
			if ( 0 === strpos( $sf, 'meta:' ) && 'meta:__all__' !== $sf ) {
				$mk = trim( substr( $sf, 5 ) );
				if ( '' !== $mk && empty( $excl_metas[ $mk ] ) ) {
					$search_keys[] = $mk;
				}
			}
		}

		if ( $all_meta_on ) {
			if ( ! empty( $settings['acf_meta_keys'] ) && is_array( $settings['acf_meta_keys'] ) ) {
				foreach ( $settings['acf_meta_keys'] as $mk ) {
					$mk = trim( (string) $mk );
					if ( '' !== $mk && empty( $excl_metas[ $mk ] ) ) {
						$search_keys[] = $mk;
					}
				}
			}

			if ( ! empty( $settings['custom_meta_keys_raw'] ) ) {
				$manual = array_map( 'trim', explode( ',', (string) $settings['custom_meta_keys_raw'] ) );
				foreach ( $manual as $mk ) {
					if ( '' !== $mk && empty( $excl_metas[ $mk ] ) ) {
						$search_keys[] = $mk;
					}
				}
			}
		}

		$search_keys   = array_values( array_unique( $search_keys ) );
		$template_keys = array();
		$tpl_fields    = array( 'template_row_title', 'template_row_meta', 'template_row_desc', 'template_details_meta' );
		foreach ( $tpl_fields as $tf ) {
			if ( ! empty( $settings[ $tf ] ) && preg_match_all( '/\{meta:([a-zA-Z0-9_\-]+)\}/', (string) $settings[ $tf ], $m ) ) {
				foreach ( $m[1] as $t_key ) {
					$tk = trim( (string) $t_key );
					if ( '' !== $tk && empty( $excl_metas[ $tk ] ) ) {
						$template_keys[] = $tk;
					}
				}
			}
		}

		$all_keys = array_values( array_unique( array_merge( $search_keys, $template_keys ) ) );
		if ( empty( $all_keys ) ) {
			return array(
				'indexed'    => '',
				'values_map' => array(),
			);
		}

		$search_lookup   = array_flip( $search_keys );
		$raw_prefixes    = isset( $settings['tag_prefixes_to_clean'] ) ? (string) $settings['tag_prefixes_to_clean'] : '';
		$parsed_prefixes = self::parse_ordered_prefixes( $raw_prefixes );
		$collected       = array();
		$values_map      = array();

		foreach ( $all_keys as $key ) {
			$raw_val = get_post_meta( $product_id, $key, true );
			$flat    = self::flatten_meta_value( $raw_val );
			if ( '' !== $flat ) {
				$values_map[ $key ] = $flat;
				if ( isset( $search_lookup[ $key ] ) ) {
					foreach ( self::expand_prefix_tokens( $flat, $parsed_prefixes ) as $tok ) {
						$collected[] = $tok;
					}
					if ( false !== strpos( $flat, ',' ) ) {
						foreach ( array_filter( array_map( 'trim', explode( ',', $flat ) ) ) as $seg ) {
							foreach ( self::expand_prefix_tokens( $seg, $parsed_prefixes ) as $tok ) {
								$collected[] = $tok;
							}
						}
					}
				}
			}
		}

		return array(
			'indexed'    => implode( ' | ', array_values( array_unique( $collected ) ) ),
			'values_map' => $values_map,
		);
	}

	/**
	 * Flattens scalar, array, or WP_Term/WP_Post meta values into clean text.
	 *
	 * @param mixed $value Raw meta value.
	 * @return string
	 */
	private static function flatten_meta_value( $value ) {
		if ( is_scalar( $value ) ) {
			return self::clean_plain_text( (string) $value );
		}
		if ( $value instanceof WP_Term ) {
			return self::clean_plain_text( (string) $value->name );
		}
		if ( $value instanceof WP_Post ) {
			return self::clean_plain_text( (string) $value->post_title );
		}
		if ( is_array( $value ) ) {
			$parts = array();
			foreach ( $value as $item ) {
				$sub = self::flatten_meta_value( $item );
				if ( '' !== $sub ) {
					$parts[] = $sub;
				}
			}
			return implode( ' ', $parts );
		}
		return '';
	}

	/**
	 * Discovers available ACF fields and public product postmeta keys from a lightweight sample
	 * of the latest 500 published products (never scanning 100k+ postmeta rows on page load),
	 * including a short sample value for each key.
	 *
	 * @return array<int, array{key: string, label: string, source: string, sample: string}>
	 */
	public static function discover_product_meta_keys() {
		global $wpdb;

		$found = array();

		// 1. ACF fields via native API when Advanced Custom Fields is active.
		if ( function_exists( 'acf_get_field_groups' ) && function_exists( 'acf_get_fields' ) ) {
			$groups = acf_get_field_groups( array( 'post_type' => 'product' ) );
			if ( is_array( $groups ) ) {
				foreach ( $groups as $group ) {
					$fields = acf_get_fields( $group );
					if ( ! is_array( $fields ) ) {
						continue;
					}
					foreach ( $fields as $field ) {
						if ( ! empty( $field['name'] ) ) {
							$k           = (string) $field['name'];
							$found[ $k ] = array(
								'key'    => $k,
								'label'  => ! empty( $field['label'] ) ? (string) $field['label'] : $k,
								'source' => 'ACF',
								'sample' => '',
							);
						}
					}
				}
			}
		}

		// 2. Sample up to 500 recent product IDs so postmeta lookup uses the primary post_id index.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- On-demand admin sample of latest 500 products.
		$sample_ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT ID
				FROM %i
				WHERE post_type = %s
				  AND post_status = %s
				ORDER BY ID DESC
				LIMIT %d',
				$wpdb->posts,
				'product',
				'publish',
				500
			)
		);

		if ( is_array( $sample_ids ) && ! empty( $sample_ids ) ) {
			$sample_ids   = array_values( array_unique( array_filter( array_map( 'absint', $sample_ids ) ) ) );
			$placeholders = implode( ',', array_fill( 0, count( $sample_ids ), '%d' ) );
			$like_private = $wpdb->esc_like( '_' ) . '%';
			$params       = array_merge( array( $wpdb->postmeta ), $sample_ids, array( $like_private, 150 ) );

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Dynamic IN placeholders safely generated via array_fill().
			$sql = $wpdb->prepare(
				"SELECT meta_key, MAX(CASE WHEN meta_value != '' THEN LEFT(meta_value, 140) ELSE '' END) AS sample_val
				FROM %i
				WHERE post_id IN ({$placeholders})
				  AND meta_key NOT LIKE %s
				  AND meta_key != ''
				GROUP BY meta_key
				ORDER BY meta_key ASC
				LIMIT %d",
				$params
			);
			// phpcs:enable

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- On-demand batch meta sampling query prepared above with %i and %d/%s placeholders.
			$meta_rows = $wpdb->get_results( $sql );

			if ( is_array( $meta_rows ) ) {
				foreach ( $meta_rows as $mr ) {
					$mk         = isset( $mr->meta_key ) ? (string) $mr->meta_key : '';
					$raw_sample = isset( $mr->sample_val ) ? (string) $mr->sample_val : '';
					if ( '' === $mk ) {
						continue;
					}

					$sample_clean = '';
					if ( '' !== $raw_sample ) {
						if ( function_exists( 'is_serialized' ) && is_serialized( $raw_sample ) ) {
							if ( false === strpos( $raw_sample, 'O:' ) && false === strpos( $raw_sample, 'C:' ) ) {
								// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Primitive-only unserialize with allowed_classes=false.
								$unser        = @unserialize( $raw_sample, array( 'allowed_classes' => false ) );
								$sample_clean = self::flatten_meta_value( $unser );
							}
						} else {
							$sample_clean = self::clean_plain_text( $raw_sample );
						}
					}
					if ( '' !== $sample_clean ) {
						if ( function_exists( 'mb_strlen' ) && mb_strlen( $sample_clean, 'UTF-8' ) > 42 ) {
							$sample_clean = rtrim( mb_substr( $sample_clean, 0, 42, 'UTF-8' ) ) . '...';
						} elseif ( strlen( $sample_clean ) > 42 ) {
							$sample_clean = rtrim( substr( $sample_clean, 0, 42 ) ) . '...';
						}
					}

					if ( isset( $found[ $mk ] ) ) {
						if ( '' === $found[ $mk ]['sample'] && '' !== $sample_clean ) {
							$found[ $mk ]['sample'] = $sample_clean;
						}
					} else {
						$found[ $mk ] = array(
							'key'    => $mk,
							'label'  => $mk,
							'source' => __( 'Post Meta', 'fast-index-live-search-for-woocommerce' ),
							'sample' => $sample_clean,
						);
					}
				}
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		return array_values( $found );
	}

	/**
	 * Executes parameterized INSERT ... ON DUPLICATE KEY UPDATE.
	 *
	 * @param array<string, mixed> $row Row payload.
	 * @return bool
	 */
	public static function upsert_row( $row ) {
		global $wpdb;

		$table_name = FILSWC_Schema::get_table_name();
		if ( ! is_string( $table_name ) || '' === $table_name ) {
			return false;
		}

		$sql = $wpdb->prepare(
			'INSERT INTO %i
				(product_id, title, description, short_desc, sku, categories, tags, tags_display, attributes, custom_fields, taxonomies_text, taxonomies_json, categories_json, tags_json, meta_values, stock_status, thumb_url, price_html, permalink, add_to_cart_url, updated_at)
			VALUES
				(%d, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)
			ON DUPLICATE KEY UPDATE
				title = VALUES(title),
				description = VALUES(description),
				short_desc = VALUES(short_desc),
				sku = VALUES(sku),
				categories = VALUES(categories),
				tags = VALUES(tags),
				tags_display = VALUES(tags_display),
				attributes = VALUES(attributes),
				custom_fields = VALUES(custom_fields),
				taxonomies_text = VALUES(taxonomies_text),
				taxonomies_json = VALUES(taxonomies_json),
				categories_json = VALUES(categories_json),
				tags_json = VALUES(tags_json),
				meta_values = VALUES(meta_values),
				stock_status = VALUES(stock_status),
				thumb_url = VALUES(thumb_url),
				price_html = VALUES(price_html),
				permalink = VALUES(permalink),
				add_to_cart_url = VALUES(add_to_cart_url),
				updated_at = VALUES(updated_at)',
			$table_name,
			$row['product_id'],
			$row['title'],
			$row['description'],
			$row['short_desc'],
			$row['sku'],
			$row['categories'],
			$row['tags'],
			$row['tags_display'],
			$row['attributes'],
			$row['custom_fields'],
			isset( $row['taxonomies_text'] ) ? $row['taxonomies_text'] : '',
			isset( $row['taxonomies_json'] ) ? $row['taxonomies_json'] : '{}',
			$row['categories_json'],
			$row['tags_json'],
			$row['meta_values'],
			$row['stock_status'],
			$row['thumb_url'],
			$row['price_html'],
			$row['permalink'],
			$row['add_to_cart_url'],
			$row['updated_at']
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Prepared upsert into custom index table.
		return false !== $wpdb->query( $sql );
	}

	/**
	 * Parses PHP ini size shorthand (e.g. 256M, 1G, 512K, -1) into bytes.
	 *
	 * @param string $value Raw ini value.
	 * @return int Bytes (-1 for unlimited).
	 */
	public static function parse_ini_size_bytes( $value ) {
		$trimmed = trim( (string) $value );
		if ( '-1' === $trimmed || '' === $trimmed ) {
			return -1;
		}
		if ( function_exists( 'wp_convert_hr_to_bytes' ) ) {
			return (int) wp_convert_hr_to_bytes( $trimmed );
		}
		$unit = strtolower( substr( $trimmed, -1 ) );
		$num  = (int) $trimmed;
		switch ( $unit ) {
			case 'g':
				return $num * 1024 * 1024 * 1024;
			case 'm':
				return $num * 1024 * 1024;
			case 'k':
				return $num * 1024;
			default:
				return $num;
		}
	}

	/**
	 * Inspects server limits (memory_limit, max_execution_time) and catalog size
	 * to calculate a safe default batch size (25-500) while leaving it user-editable.
	 *
	 * @param int $total_products Published product count.
	 * @return array<string, mixed>
	 */
	public static function get_server_calibration( $total_products = 0 ) {
		$total_products = max( 0, (int) $total_products );
		$raw_memory     = (string) ini_get( 'memory_limit' );
		$memory_bytes   = self::parse_ini_size_bytes( $raw_memory );
		$memory_mb      = ( $memory_bytes > 0 ) ? (int) round( $memory_bytes / 1048576 ) : -1;
		$max_exec_time  = (int) ini_get( 'max_execution_time' );

		if ( $memory_mb > 0 && $memory_mb < 128 ) {
			$by_memory = 50;
		} elseif ( $memory_mb > 0 && $memory_mb < 256 ) {
			$by_memory = 100;
		} elseif ( $memory_mb > 0 && $memory_mb < 512 ) {
			$by_memory = 200;
		} else {
			$by_memory = 300;
		}

		if ( $max_exec_time > 0 && $max_exec_time <= 30 ) {
			$by_time = 50;
		} elseif ( $max_exec_time > 0 && $max_exec_time <= 60 ) {
			$by_time = 100;
		} elseif ( $max_exec_time > 0 && $max_exec_time <= 120 ) {
			$by_time = 200;
		} else {
			$by_time = 300;
		}

		$recommended = min( $by_memory, $by_time );

		if ( $total_products >= 50000 && $recommended >= 200 && ( $memory_mb < 0 || $memory_mb >= 512 ) && ( 0 === $max_exec_time || $max_exec_time >= 120 ) ) {
			$recommended = 250;
		} elseif ( $total_products > 0 && $total_products < 100 ) {
			$recommended = max( 25, min( $recommended, 100 ) );
		}

		$recommended = max( 25, min( 500, (int) $recommended ) );

		$memory_label = ( $memory_mb < 0 )
			? __( 'Unlimited (-1)', 'fast-index-live-search-for-woocommerce' )
			: $memory_mb . ' MB (' . $raw_memory . ')';
		$time_label   = ( $max_exec_time <= 0 )
			? __( 'Unlimited (0 s)', 'fast-index-live-search-for-woocommerce' )
			: $max_exec_time . ' s';

		return array(
			'memory_limit_raw'       => $raw_memory,
			'memory_limit_mb'        => $memory_mb,
			'memory_label'           => $memory_label,
			'max_execution_time'     => $max_exec_time,
			'max_execution_label'    => $time_label,
			'total_products'         => $total_products,
			'recommended_batch_size' => $recommended,
			'php_version'            => PHP_VERSION,
		);
	}

	/**
	 * Fetches all registered public product taxonomies (categories, tags, brands, custom taxonomies, and pa_*)
	 * for the entire batch in one SQL query instead of calling wp_get_object_terms() per product.
	 *
	 * @param array<int, int|string> $product_ids Batch product IDs.
	 * @return array<int, array<string, array<int, object>>>
	 */
	public static function prefetch_batch_terms( $product_ids ) {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $product_ids ) ) ) );
		if ( empty( $ids ) ) {
			return array();
		}

		$tax_slugs = array_keys( self::get_product_taxonomies( false ) );
		if ( empty( $tax_slugs ) ) {
			$tax_slugs = array( 'product_cat', 'product_tag' );
		}

		$id_placeholders  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$tax_placeholders = implode( ',', array_fill( 0, count( $tax_slugs ), '%s' ) );
		$pa_like          = $wpdb->esc_like( 'pa_' ) . '%';
		$params           = array_merge(
			array( $wpdb->term_relationships, $wpdb->term_taxonomy, $wpdb->terms ),
			$ids,
			$tax_slugs,
			array( $pa_like )
		);

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Dynamic IN placeholders safely generated via array_fill().
		$sql = $wpdb->prepare(
			"SELECT tr.object_id, tt.taxonomy, t.term_id, t.name, t.slug, tt.description
			FROM %i tr
			INNER JOIN %i tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
			INNER JOIN %i t ON tt.term_id = t.term_id
			WHERE tr.object_id IN ({$id_placeholders})
			  AND (
				tt.taxonomy IN ({$tax_placeholders})
				OR tt.taxonomy LIKE %s
			  )
			ORDER BY tr.object_id ASC, t.term_id ASC",
			$params
		);
		// phpcs:enable

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Bulk batch term fetch replacing per-product wp_get_object_terms().
		$rows = $wpdb->get_results( $sql );
		$map  = array();

		foreach ( $ids as $id ) {
			$map[ $id ] = array();
		}

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$oid = (int) $row->object_id;
				$tax = (string) $row->taxonomy;
				if ( ! isset( $map[ $oid ] ) ) {
					$map[ $oid ] = array();
				}
				if ( ! isset( $map[ $oid ][ $tax ] ) ) {
					$map[ $oid ][ $tax ] = array();
				}
				$map[ $oid ][ $tax ][] = (object) array(
					'term_id'     => (int) $row->term_id,
					'name'        => (string) $row->name,
					'slug'        => (string) $row->slug,
					'description' => (string) $row->description,
				);
			}
		}

		return $map;
	}

	/**
	 * Indexes a batch of published products using keyset cursor pagination (ID > $last_id),
	 * bulk-priming post/meta caches and fetching all terms for the batch in a single query.
	 *
	 * @param int $last_id    Cursor product ID.
	 * @param int $batch_size Batch size (default 200).
	 * @return array<string, mixed>
	 */
	public static function index_batch( $last_id = 0, $batch_size = 200 ) {
		global $wpdb;

		$last_id    = absint( $last_id );
		$batch_size = max( 25, min( 500, absint( $batch_size ) ) );
		$settings   = filswc_get_settings();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Keyset batch cursor.
		$product_ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT ID FROM %i
				WHERE post_type = %s
				  AND post_status = %s
				  AND ID > %d
				ORDER BY ID ASC
				LIMIT %d',
				$wpdb->posts,
				'product',
				'publish',
				$last_id,
				$batch_size
			)
		);

		if ( empty( $product_ids ) ) {
			return array(
				'processed' => 0,
				'indexed'   => 0,
				'last_id'   => $last_id,
				'has_more'  => false,
			);
		}

		$product_ids = array_map( 'intval', $product_ids );

		// Prime posts and postmeta in bulk (2 queries total for the entire batch) without priming all term caches.
		_prime_post_caches( $product_ids, false, true );

		// Bulk-prime thumbnail attachment posts/meta to avoid per-product attachment queries.
		$thumb_ids = array();
		foreach ( $product_ids as $pid ) {
			$tid = (int) get_post_meta( $pid, '_thumbnail_id', true );
			if ( $tid > 0 ) {
				$thumb_ids[] = $tid;
			}
		}
		$thumb_ids = array_values( array_unique( $thumb_ids ) );
		if ( ! empty( $thumb_ids ) ) {
			_prime_post_caches( $thumb_ids, false, true );
		}

		// Single bulk SQL query for all product_cat, product_tag, and pa_* terms in this batch.
		$batch_terms_map = self::prefetch_batch_terms( $product_ids );

		$was_suspended = wp_suspend_cache_addition( true );
		$indexed_count = 0;
		$new_last_id   = $last_id;

		foreach ( $product_ids as $pid ) {
			$new_last_id     = $pid;
			$preloaded_terms = isset( $batch_terms_map[ $pid ] ) ? $batch_terms_map[ $pid ] : array();

			if ( self::sync_product( $pid, $settings, $preloaded_terms ) ) {
				$indexed_count++;
			}

			clean_post_cache( $pid );
		}

		foreach ( $thumb_ids as $tid ) {
			clean_post_cache( $tid );
		}

		wp_suspend_cache_addition( $was_suspended );
		unset( $batch_terms_map, $thumb_ids );

		if ( function_exists( 'wp_cache_flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
		if ( isset( $wpdb->queries ) && is_array( $wpdb->queries ) ) {
			$wpdb->queries = array();
		}
		if ( function_exists( 'gc_collect_cycles' ) ) {
			gc_collect_cycles();
		}

		update_option( 'filswc_last_indexed_at', current_time( 'mysql' ), false );

		return array(
			'processed' => count( $product_ids ),
			'indexed'   => $indexed_count,
			'last_id'   => $new_last_id,
			'has_more'  => count( $product_ids ) === $batch_size,
		);
	}

	/**
	 * Deletes orphan index rows for removed or unpublished products.
	 *
	 * @return int
	 */
	public static function cleanup_orphans() {
		global $wpdb;

		$table_name = FILSWC_Schema::get_table_name();
		if ( ! is_string( $table_name ) || '' === $table_name ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Prepared orphan cleanup query.
		$deleted = $wpdb->query(
			$wpdb->prepare(
				'DELETE idx FROM %i idx
				LEFT JOIN %i p ON idx.product_id = p.ID
				WHERE p.ID IS NULL OR p.post_type != %s OR p.post_status != %s',
				$table_name,
				$wpdb->posts,
				'product',
				'publish'
			)
		);

		return is_numeric( $deleted ) ? (int) $deleted : 0;
	}

	/**
	 * Strips HTML tags, decodes entities, and normalizes whitespace.
	 *
	 * @param string $text Input text.
	 * @return string
	 */
	public static function clean_plain_text( $text ) {
		$decoded   = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$stripped  = wp_strip_all_tags( $decoded, true );
		$collapsed = preg_replace( '/\s+/u', ' ', $stripped );
		return trim( (string) $collapsed );
	}
}