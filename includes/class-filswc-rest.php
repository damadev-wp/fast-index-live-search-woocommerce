<?php
/**
 * Lightweight REST API endpoints (/wp-json/filswc/v1/search & /analytics-log) for Fast Index Live Search.
 *
 * Reads directly from {$wpdb->prefix}filswc_index without instantiating WC_Product objects,
 * and avoids full-table scans on 100,000+ catalogs during fuzzy fallback.
 *
 * @package Fast_Index_Live_Search_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FILSWC_REST {

	const REST_NAMESPACE  = 'filswc/v1';
	const REST_ROUTE      = '/search';
	const ANALYTICS_ROUTE = '/analytics-log';

	/**
	 * Registers REST API routes.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Registers GET /wp-json/filswc/v1/search and POST /wp-json/filswc/v1/analytics-log.
	 */
	public static function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'handle_search' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'q'   => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => array( __CLASS__, 'sanitize_query_param' ),
					),
					'log' => array(
						'required'          => false,
						'type'              => 'boolean',
						'default'           => false,
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			self::ANALYTICS_ROUTE,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_analytics_log' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'q'     => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => array( __CLASS__, 'sanitize_query_param' ),
					),
					'count' => array(
						'required'          => false,
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
					'type'  => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => 'autocomplete',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
	}

	/**
	 * Sanitizes query string parameter.
	 *
	 * @param mixed $value Raw input.
	 * @return string
	 */
	public static function sanitize_query_param( $value ) {
		$text = sanitize_text_field( (string) $value );
		$text = preg_replace( '/\s+/u', ' ', $text );
		return trim( (string) $text );
	}

	/**
	 * Logs a completed/settled autocomplete or submitted search (never called on partial debounce keystrokes).
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response
	 */
	public static function handle_analytics_log( WP_REST_Request $request ) {
		$query       = (string) $request->get_param( 'q' );
		$count       = absint( $request->get_param( 'count' ) );
		$search_type = ( 'submit' === $request->get_param( 'type' ) ) ? 'submit' : 'autocomplete';
		$min_len     = ( 'submit' === $search_type ) ? 2 : 3;

		if ( self::mb_len( $query ) >= $min_len ) {
			FILSWC_Analytics::log_query( $query, $count, $search_type );
		}

		return rest_ensure_response( array( 'logged' => true ) );
	}

	/**
	 * Handles live search REST request.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response
	 */
	public static function handle_search( WP_REST_Request $request ) {
		$query       = (string) $request->get_param( 'q' );
		$should_log  = (bool) $request->get_param( 'log' );
		$settings    = filswc_get_settings();
		$max_results = max( 1, min( 50, absint( $settings['max_results'] ) ) );
		$min_chars   = max( 1, min( 5, absint( isset( $settings['min_chars'] ) ? $settings['min_chars'] : 2 ) ) );

		if ( '' === $query || self::mb_len( $query ) < $min_chars ) {
			return rest_ensure_response(
				array(
					'mode'         => 'empty',
					'query'        => $query,
					'redirect_url' => '',
					'max_results'  => $max_results,
					'results'      => array(),
				)
			);
		}

		// 1. Quick keyword redirect check (e.g. mp3, kfn, midi, mp4, cdg).
		$redirect_match = filswc_match_keyword_redirect( $query );
		if ( null !== $redirect_match ) {
			if ( $should_log ) {
				FILSWC_Analytics::log_query( $query, 1, 'autocomplete' );
			}
			return rest_ensure_response(
				array(
					'mode'         => 'redirect',
					'query'        => $query,
					'keyword'      => isset( $redirect_match['keyword'] ) ? (string) $redirect_match['keyword'] : '',
					'redirect_url' => isset( $redirect_match['url'] ) ? esc_url_raw( (string) $redirect_match['url'] ) : '',
					'max_results'  => $max_results,
					'results'      => array(),
				)
			);
		}

		// 2. Query indexed table respecting Search Scope, Synonyms, Fuzzy matching, and Exclusions.
		$rows             = self::execute_index_query( $query, $settings, $max_results );
		$placeholder_img  = FILSWC_URL . 'assets/img/placeholder.svg';
		$short_desc_limit = max( 20, min( 300, absint( $settings['short_desc_limit'] ) ) );
		$prefixes_raw     = isset( $settings['tag_prefixes_to_clean'] ) ? (string) $settings['tag_prefixes_to_clean'] : '';
		$hide_prefixes    = ! empty( $settings['hide_tag_prefixes_display'] );

		$excl_parsed = FILSWC_Indexer::parse_unified_exclusions(
			isset( $settings['excluded_index_items'] ) && is_array( $settings['excluded_index_items'] ) ? $settings['excluded_index_items'] : array(),
			isset( $settings['excluded_categories_raw'] ) ? (string) $settings['excluded_categories_raw'] : '',
			isset( $settings['excluded_tags_raw'] ) ? (string) $settings['excluded_tags_raw'] : '',
			isset( $settings['excluded_categories'] ) && is_array( $settings['excluded_categories'] ) ? $settings['excluded_categories'] : array(),
			isset( $settings['excluded_tags'] ) && is_array( $settings['excluded_tags'] ) ? $settings['excluded_tags'] : array()
		);

		$hidden_cats_raw = isset( $settings['hidden_display_categories_raw'] ) ? (string) $settings['hidden_display_categories_raw'] : '';
		$hidden_tags_raw = isset( $settings['hidden_display_tags_raw'] ) ? (string) $settings['hidden_display_tags_raw'] : '';
		$hidden_parsed   = FILSWC_Indexer::parse_unified_exclusions(
			isset( $settings['hidden_display_items'] ) && is_array( $settings['hidden_display_items'] ) ? $settings['hidden_display_items'] : array(),
			$hidden_cats_raw,
			$hidden_tags_raw
		);

		$hidden_fields       = $hidden_parsed['excluded_fields'];
		$hidden_taxes        = $hidden_parsed['excluded_taxes'];
		$hidden_attrs        = $hidden_parsed['excluded_attrs'];
		$hidden_metas        = $hidden_parsed['excluded_metas'];
		$hidden_terms_by_tax = $hidden_parsed['terms_by_tax'];

		$hidden_cat_flt = isset( $hidden_terms_by_tax['product_cat'] )
			? $hidden_terms_by_tax['product_cat']
			: FILSWC_Indexer::parse_term_filter_raw( $hidden_cats_raw );

		$effective_hidden_tags_raw = $hidden_tags_raw;
		if ( ! empty( $settings['hidden_display_items'] ) && is_array( $settings['hidden_display_items'] ) ) {
			$extra_tag_filters = array();
			foreach ( $settings['hidden_display_items'] as $hdi ) {
				$hval = is_array( $hdi ) && isset( $hdi['value'] ) ? (string) $hdi['value'] : ( is_string( $hdi ) ? $hdi : '' );
				if ( 0 === strpos( $hval, 'term:product_tag:' ) ) {
					$extra_tag_filters[] = substr( $hval, strlen( 'term:product_tag:' ) );
				}
			}
			if ( ! empty( $extra_tag_filters ) ) {
				$effective_hidden_tags_raw = trim( $effective_hidden_tags_raw . ', ' . implode( ', ', $extra_tag_filters ), ', ' );
			}
		}

		// Visible elements & groups lookup (independent Dropdown List vs Details Panel).
		$visible_list   = isset( $settings['visible_elements'] ) && is_array( $settings['visible_elements'] ) ? $settings['visible_elements'] : array();
		$visible_lookup = array_flip( $visible_list );

		$list_show_image     = isset( $settings['list_show_image'] ) ? ! empty( $settings['list_show_image'] ) : ! empty( $settings['show_thumb'] );
		$show_cats_row       = isset( $settings['list_show_categories'] ) ? ! empty( $settings['list_show_categories'] ) : ( isset( $settings['visible_elements'] ) ? isset( $visible_lookup['el:categories'] ) : ! empty( $settings['show_categories'] ) );
		$show_tags_row       = isset( $settings['list_show_tags'] ) ? ! empty( $settings['list_show_tags'] ) : ( isset( $settings['visible_elements'] ) ? isset( $visible_lookup['el:tags'] ) : ! empty( $settings['show_tags'] ) );
		$show_short_desc_row = isset( $settings['list_show_short_desc'] ) ? ! empty( $settings['list_show_short_desc'] ) : ( isset( $settings['visible_elements'] ) ? isset( $visible_lookup['el:short_desc'] ) : ! empty( $settings['show_short_desc'] ) );
		$show_price_row      = isset( $settings['list_show_price'] ) ? ! empty( $settings['list_show_price'] ) : ( isset( $settings['visible_elements'] ) ? isset( $visible_lookup['el:price'] ) : ! empty( $settings['show_price'] ) );
		$show_sku_row        = isset( $settings['list_show_sku'] ) ? ! empty( $settings['list_show_sku'] ) : ( isset( $settings['visible_elements'] ) ? isset( $visible_lookup['el:sku'] ) : ! empty( $settings['show_sku'] ) );
		$show_group_cats     = isset( $settings['visible_elements'] ) ? isset( $visible_lookup['group:product_cat'] ) : ! empty( $settings['show_group_categories'] );
		$show_group_tags     = isset( $settings['visible_elements'] ) ? isset( $visible_lookup['group:product_tag'] ) : ! empty( $settings['show_group_tags'] );

		$details_show_cats       = isset( $settings['details_show_categories'] ) ? ! empty( $settings['details_show_categories'] ) : $show_cats_row;
		$details_show_tags       = isset( $settings['details_show_tags'] ) ? ! empty( $settings['details_show_tags'] ) : $show_tags_row;
		$details_show_short_desc = isset( $settings['details_show_short_desc'] ) ? ! empty( $settings['details_show_short_desc'] ) : $show_short_desc_row;
		$details_show_price      = isset( $settings['details_show_price'] ) ? ! empty( $settings['details_show_price'] ) : true;
		$details_show_sku        = isset( $settings['details_show_sku'] ) ? ! empty( $settings['details_show_sku'] ) : true;

		$extra_tax_meta_slugs  = array();
		$extra_attr_meta_slugs = array();
		$extra_group_slugs     = array();
		foreach ( $visible_list as $ve ) {
			if ( 0 === strpos( $ve, 'tax_meta:' ) ) {
				$extra_tax_meta_slugs[] = substr( $ve, 9 );
			} elseif ( 0 === strpos( $ve, 'attr_meta:' ) ) {
				$extra_attr_meta_slugs[] = substr( $ve, 10 );
			} elseif ( 0 === strpos( $ve, 'group:' ) && 'group:product_cat' !== $ve && 'group:product_tag' !== $ve ) {
				$extra_group_slugs[] = substr( $ve, 6 );
			}
		}

		$tpl_row_title    = isset( $settings['template_row_title'] ) && '' !== trim( (string) $settings['template_row_title'] )
			? (string) $settings['template_row_title']
			: '{title}';
		$tpl_row_meta     = isset( $settings['template_row_meta'] ) ? (string) $settings['template_row_meta'] : '{categories} · {tags}';
		$tpl_row_desc     = isset( $settings['template_row_desc'] ) ? (string) $settings['template_row_desc'] : '{short_desc}';
		$tpl_details_meta = isset( $settings['template_details_meta'] ) ? (string) $settings['template_details_meta'] : '{categories} · {tags}';

		$product_taxonomies = FILSWC_Indexer::get_product_taxonomies( false );
		$results            = array();

		foreach ( $rows as $row ) {
			$thumb       = ! empty( $row['thumb_url'] ) ? (string) $row['thumb_url'] : $placeholder_img;
			$title_clean = wp_strip_all_tags( (string) $row['title'] );
			$short_full  = ! empty( $hidden_fields['short_desc'] ) ? '' : wp_strip_all_tags( (string) $row['short_desc'] );
			$short_trim  = '' !== $short_full ? self::truncate_text( $short_full, $short_desc_limit ) : '';
			$sku_clean   = ! empty( $hidden_fields['sku'] ) ? '' : wp_strip_all_tags( (string) $row['sku'] );
			$price_clean = ! empty( $hidden_fields['price'] ) ? '' : wp_strip_all_tags( (string) $row['price_html'] );

			$cats_display = ( ! empty( $hidden_fields['categories'] ) || ! empty( $hidden_taxes['product_cat'] ) )
				? ''
				: self::format_visible_categories(
					isset( $row['categories_json'] ) ? (string) $row['categories_json'] : '',
					isset( $row['categories'] ) ? (string) $row['categories'] : '',
					$hidden_cat_flt,
					$prefixes_raw,
					$hide_prefixes
				);
			$tags_display = ( ! empty( $hidden_fields['tags'] ) || ! empty( $hidden_taxes['product_tag'] ) )
				? ''
				: self::format_visible_tags(
					isset( $row['tags_json'] ) ? (string) $row['tags_json'] : '',
					isset( $row['tags_display'] ) ? (string) $row['tags_display'] : '',
					$prefixes_raw,
					$hide_prefixes,
					$effective_hidden_tags_raw
				);

			$parsed_prefixes = $hide_prefixes ? FILSWC_Indexer::parse_ordered_prefixes( $prefixes_raw ) : array();
			$meta_map        = array();
			if ( ! empty( $row['meta_values'] ) ) {
				$decoded_meta = json_decode( (string) $row['meta_values'], true );
				if ( is_array( $decoded_meta ) ) {
					foreach ( $decoded_meta as $mk => $mv ) {
						if ( empty( $hidden_metas[ $mk ] ) ) {
							$mv_str = (string) $mv;
							if ( $hide_prefixes && ! empty( $parsed_prefixes ) && '' !== $mv_str ) {
								$mv_str = self::clean_meta_prefixes_display( $mv_str, $parsed_prefixes );
							}
							$meta_map[ $mk ] = $mv_str;
						}
					}
				}
			}

			$tax_display_map = array();
			if ( ! empty( $row['taxonomies_json'] ) ) {
				$decoded_tax = json_decode( (string) $row['taxonomies_json'], true );
				if ( is_array( $decoded_tax ) ) {
					foreach ( $decoded_tax as $tslug => $titems ) {
						if ( ! empty( $hidden_taxes[ $tslug ] ) || ! empty( $hidden_attrs[ $tslug ] ) || ! is_array( $titems ) ) {
							continue;
						}
						$tfilter        = isset( $hidden_terms_by_tax[ $tslug ] )
							? $hidden_terms_by_tax[ $tslug ]
							: array( 'ids' => array(), 'slugs' => array(), 'texts' => array() );
						$filtered_items = array();
						foreach ( $titems as $titem ) {
							if ( ! is_array( $titem ) || empty( $titem['name'] ) ) {
								continue;
							}
							$tid   = isset( $titem['id'] ) ? (int) $titem['id'] : 0;
							$tslg  = isset( $titem['slug'] ) ? (string) $titem['slug'] : '';
							$tname = wp_strip_all_tags( (string) $titem['name'] );
							if ( '' === $tname || FILSWC_Indexer::is_term_filtered( $tid, $tslg, $tname, $tfilter ) ) {
								continue;
							}
							$filtered_items[] = array(
								'id'   => $tid,
								'slug' => $tslg,
								'name' => $tname,
							);
						}
						if ( ! empty( $filtered_items ) ) {
							$formatted_tax_vals = FILSWC_Indexer::sort_and_format_values( $filtered_items, $prefixes_raw, $hide_prefixes, '' );
							if ( ! empty( $formatted_tax_vals ) ) {
								$tax_display_map[ $tslug ] = implode( ', ', $formatted_tax_vals );
							}
						}
					}
				}
			}

			$row_ctx = array(
				'title'      => $title_clean,
				'sku'        => $show_sku_row || false !== strpos( $tpl_row_title . $tpl_row_meta . $tpl_row_desc, '{sku}' ) ? $sku_clean : '',
				'price'      => $show_price_row || false !== strpos( $tpl_row_title . $tpl_row_meta . $tpl_row_desc, '{price}' ) ? $price_clean : '',
				'short_desc' => $show_short_desc_row ? $short_trim : '',
				'categories' => $show_cats_row ? $cats_display : '',
				'tags'       => $show_tags_row ? $tags_display : '',
			);

			$details_ctx = array(
				'title'      => $title_clean,
				'sku'        => $details_show_sku || false !== strpos( $tpl_details_meta, '{sku}' ) ? $sku_clean : '',
				'price'      => $details_show_price || false !== strpos( $tpl_details_meta, '{price}' ) ? $price_clean : '',
				'short_desc' => $details_show_short_desc ? $short_full : '',
				'categories' => $details_show_cats ? $cats_display : '',
				'tags'       => $details_show_tags ? $tags_display : '',
			);

			$row_title_out = self::resolve_token_template( $tpl_row_title, $row_ctx, $meta_map, $tax_display_map );
			if ( '' === $row_title_out ) {
				$row_title_out = $title_clean;
			}
			$row_meta_out     = self::resolve_token_template( $tpl_row_meta, $row_ctx, $meta_map, $tax_display_map );
			$row_desc_out     = self::resolve_token_template( $tpl_row_desc, $row_ctx, $meta_map, $tax_display_map );
			$details_meta_out = self::resolve_token_template( $tpl_details_meta, $details_ctx, $meta_map, $tax_display_map );

			// Append any extra tax_meta:* / attr_meta:* items enabled in Visible Elements when not explicitly present in templates.
			$extra_row_parts     = array();
			$extra_details_parts = array();
			foreach ( $extra_tax_meta_slugs as $et_slug ) {
				if ( ! empty( $tax_display_map[ $et_slug ] ) ) {
					$et_label = isset( $product_taxonomies[ $et_slug ]['label'] ) ? $product_taxonomies[ $et_slug ]['label'] : $et_slug;
					$et_text  = $et_label . ': ' . $tax_display_map[ $et_slug ];
					if ( false === strpos( $tpl_row_meta, '{tax:' . $et_slug . '}' ) ) {
						$extra_row_parts[] = $et_text;
					}
					if ( false === strpos( $tpl_details_meta, '{tax:' . $et_slug . '}' ) ) {
						$extra_details_parts[] = $et_text;
					}
				}
			}
			foreach ( $extra_attr_meta_slugs as $ea_slug ) {
				if ( ! empty( $tax_display_map[ $ea_slug ] ) ) {
					$ea_label = isset( $product_taxonomies[ $ea_slug ]['label'] ) ? $product_taxonomies[ $ea_slug ]['label'] : $ea_slug;
					$ea_text  = $ea_label . ': ' . $tax_display_map[ $ea_slug ];
					if ( false === strpos( $tpl_row_meta, '{attr:' . $ea_slug . '}' ) ) {
						$extra_row_parts[] = $ea_text;
					}
					if ( false === strpos( $tpl_details_meta, '{attr:' . $ea_slug . '}' ) ) {
						$extra_details_parts[] = $ea_text;
					}
				}
			}
			if ( ! empty( $extra_row_parts ) ) {
				$row_meta_out = '' !== $row_meta_out
					? ( $row_meta_out . ' · ' . implode( ' · ', $extra_row_parts ) )
					: implode( ' · ', $extra_row_parts );
			}
			if ( ! empty( $extra_details_parts ) ) {
				$details_meta_out = '' !== $details_meta_out
					? ( $details_meta_out . ' · ' . implode( ' · ', $extra_details_parts ) )
					: implode( ' · ', $extra_details_parts );
			}

			$results[] = array(
				'id'              => (int) $row['product_id'],
				'title'           => $title_clean,
				'row_title'       => $row_title_out,
				'row_meta'        => $row_meta_out,
				'row_desc'        => $row_desc_out,
				'details_meta'    => $details_meta_out,
				'short_desc'      => $short_trim,
				'short_desc_full' => $short_full,
				'sku'             => $sku_clean,
				'categories'      => $cats_display,
				'tags'            => $tags_display,
				'taxonomies'      => $tax_display_map,
				'attributes'      => wp_strip_all_tags( (string) $row['attributes'] ),
				'price_html'      => $price_clean,
				'thumb_url'       => esc_url_raw( $thumb ),
				'permalink'       => esc_url_raw( (string) $row['permalink'] ),
				'add_to_cart_url' => esc_url_raw( (string) $row['add_to_cart_url'] ),
			);
		}

		// 3. Optional matching Categories, Tags, and dynamic Extra Taxonomy group suggestions.
		$cat_group = ( $show_group_cats && empty( $excl_parsed['excluded_taxes']['product_cat'] ) && empty( $hidden_taxes['product_cat'] ) )
			? self::search_taxonomy_group( 'product_cat', $query, $settings, 5, $excl_parsed, $hidden_parsed )
			: array();

		$tag_group = ( $show_group_tags && empty( $excl_parsed['excluded_taxes']['product_tag'] ) && empty( $hidden_taxes['product_tag'] ) )
			? self::search_taxonomy_group( 'product_tag', $query, $settings, 5, $excl_parsed, $hidden_parsed )
			: array();

		$extra_groups = array();
		foreach ( $extra_group_slugs as $eg_slug ) {
			if ( ! empty( $excl_parsed['excluded_taxes'][ $eg_slug ] ) || ! empty( $hidden_taxes[ $eg_slug ] ) ) {
				continue;
			}
			if ( ! isset( $product_taxonomies[ $eg_slug ] ) ) {
				continue;
			}
			$eg_items = self::search_taxonomy_group( $eg_slug, $query, $settings, 5, $excl_parsed, $hidden_parsed );
			if ( ! empty( $eg_items ) ) {
				$extra_groups[] = array(
					'slug'  => $eg_slug,
					'label' => $product_taxonomies[ $eg_slug ]['label'],
					'items' => $eg_items,
				);
			}
		}

		// 3b. Optional lightweight WordPress Posts & Pages lookup (never stored inside wp_filswc_index).
		$posts_results = ! empty( $settings['show_posts'] )
			? self::search_wp_content( $query, 'post', 4, $list_show_image )
			: array();
		$pages_results = ! empty( $settings['show_pages'] )
			? self::search_wp_content( $query, 'page', 4, $list_show_image )
			: array();

		// 4. Only log directly on GET /search when explicitly flagged as completed (log=1).
		$total_hits = count( $results ) + count( $posts_results ) + count( $pages_results );
		if ( $should_log ) {
			FILSWC_Analytics::log_query( $query, $total_hits, 'autocomplete' );
		}

		$view_all_url = add_query_arg(
			array(
				's'         => $query,
				'post_type' => 'product',
			),
			home_url( '/' )
		);

		$response = rest_ensure_response(
			array(
				'mode'             => 'results',
				'query'            => $query,
				'redirect_url'     => '',
				'view_all_url'     => esc_url_raw( $view_all_url ),
				'max_results'      => $max_results,
				'count'            => $total_hits,
				'categories_group' => $cat_group,
				'tags_group'       => $tag_group,
				'extra_groups'     => $extra_groups,
				'results'          => $results,
				'posts_results'    => $posts_results,
				'pages_results'    => $pages_results,
			)
		);

		$response->header( 'X-Robots-Tag', 'noindex, nofollow' );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		return $response;
	}

	/**
	 * Queries {$wpdb->prefix}filswc_index using MySQL 8 InnoDB FULLTEXT Boolean Mode,
	 * synonym expansion, scope-column enforcement, short-token lookup, and indexed fuzzy fallback.
	 *
	 * @param string               $query       Sanitized query.
	 * @param array<string, mixed> $settings    Plugin settings.
	 * @param int                  $max_results Max results limit (1-50).
	 * @return array<int, array<string, mixed>>
	 */
	private static function execute_index_query( $query, $settings, $max_results ) {
		global $wpdb;

		$table_name  = FILSWC_Schema::get_table_name();
		$scope_cols  = self::get_enabled_scope_columns( $settings );
		$all_ft_cols = array( 'title', 'description', 'short_desc', 'sku', 'categories', 'tags', 'attributes', 'custom_fields', 'taxonomies_text', 'price_html' );
		$tokens      = self::tokenize_query( $query );

		if ( empty( $tokens ) || empty( $scope_cols ) || ! is_string( $table_name ) || '' === $table_name ) {
			return array();
		}

		$scope_cols = array_values( array_intersect( $scope_cols, $all_ft_cols ) );
		if ( empty( $scope_cols ) ) {
			return array();
		}

		$is_full_scope = ( count( $scope_cols ) === count( $all_ft_cols ) );
		$scope_concat  = 'CONCAT_WS(\' \', ' . implode( ', ', $scope_cols ) . ')';
		$stock_sql     = ! empty( $settings['exclude_out_of_stock'] ) ? " AND stock_status != 'outofstock'" : '';

		// Expand each token with configured synonyms if present.
		$synonym_groups = self::parse_synonyms( isset( $settings['synonyms_raw'] ) ? (string) $settings['synonyms_raw'] : '' );
		$token_variants = array();
		foreach ( array_slice( $tokens, 0, 6 ) as $tok ) {
			$variants = array( $tok );
			$tok_low  = strtolower( $tok );
			foreach ( $synonym_groups as $group ) {
				if ( in_array( $tok_low, $group, true ) ) {
					foreach ( $group as $syn ) {
						if ( ! in_array( $syn, $variants, true ) ) {
							$variants[] = $syn;
						}
					}
				}
			}
			$token_variants[] = array_slice( $variants, 0, 6 );
		}

		$ft_parts     = array();
		$short_tokens = array();

		foreach ( $token_variants as $variants ) {
			$long_vars = array();
			foreach ( $variants as $v ) {
				if ( self::mb_len( $v ) >= 3 ) {
					$long_vars[] = $v . '*';
				}
			}
			if ( ! empty( $long_vars ) ) {
				if ( count( $long_vars ) > 1 ) {
					$ft_parts[] = '+(' . implode( ' ', $long_vars ) . ')';
				} else {
					$ft_parts[] = '+' . $long_vars[0];
				}
			} else {
				$short_tokens[] = $variants[0];
			}
		}

		$rows            = array();
		$candidate_limit = max( $max_results, min( 180, max( 60, $max_results * 4 ) ) );
		$w_content_cfg   = max( 0, min( 50, absint( isset( $settings['weight_content'] ) ? $settings['weight_content'] : 1 ) ) );
		$w_meta_cfg      = max( 0, min( 50, absint( isset( $settings['weight_meta'] ) ? $settings['weight_meta'] : 2 ) ) );
		$extra_select    = ( $w_content_cfg > 0 ? ', LEFT(description, 4000) AS description' : '' ) . ( $w_meta_cfg > 0 ? ', custom_fields' : '' );

		// A) Primary InnoDB FULLTEXT Boolean Mode search (uses ft_filswc_all inverted index).
		if ( ! empty( $ft_parts ) ) {
			$boolean_query = implode( ' ', $ft_parts );
			$where_parts   = array(
				'MATCH(title, description, short_desc, sku, categories, tags, attributes, custom_fields, taxonomies_text, price_html) AGAINST(%s IN BOOLEAN MODE)',
			);
			$where_args    = array( $boolean_query );

			if ( ! $is_full_scope ) {
				foreach ( $token_variants as $variants ) {
					$or_sql = array();
					foreach ( $variants as $v ) {
						$or_sql[]     = "{$scope_concat} LIKE %s";
						$where_args[] = '%' . $wpdb->esc_like( $v ) . '%';
					}
					$where_parts[] = '(' . implode( ' OR ', $or_sql ) . ')';
				}
			} elseif ( ! empty( $short_tokens ) ) {
				foreach ( $short_tokens as $st ) {
					$where_parts[] = "{$scope_concat} LIKE %s";
					$where_args[]  = '%' . $wpdb->esc_like( $st ) . '%';
				}
			}

			$where_clause = implode( ' AND ', $where_parts ) . $stock_sql;

			// Exact placeholder order: SELECT relevance (%s), FROM (%i), WHERE ($where_args), ORDER BY (%s), LIMIT (%d).
			$prepare_args   = array( $boolean_query, $table_name );
			$prepare_args   = array_merge( $prepare_args, $where_args );
			$prepare_args[] = $wpdb->esc_like( $query ) . '%';
			$prepare_args[] = $candidate_limit;

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Whitelisted columns/table and prepared bindings.
			$query_sql = $wpdb->prepare(
				"SELECT
					product_id, title, short_desc, sku, categories, tags, tags_display, attributes, taxonomies_text, taxonomies_json, categories_json, tags_json, meta_values, price_html, thumb_url, permalink, add_to_cart_url{$extra_select},
					MATCH(title, description, short_desc, sku, categories, tags, attributes, custom_fields, taxonomies_text, price_html) AGAINST(%s IN BOOLEAN MODE) AS relevance
				FROM %i
				WHERE {$where_clause}
				ORDER BY (title LIKE %s) DESC, relevance DESC, title ASC
				LIMIT %d",
				$prepare_args
			);
			$rows = $wpdb->get_results( $query_sql, ARRAY_A );
			// phpcs:enable
		}

		// B) Short-token fallback (only when query has no 3+ char FULLTEXT tokens, e.g. 'tf', 'vg', 're').
		if ( empty( $rows ) && empty( $ft_parts ) ) {
			$like_parts = array();
			$like_args  = array( $table_name );

			foreach ( $token_variants as $variants ) {
				$or_sql = array();
				foreach ( $variants as $v ) {
					$or_sql[]    = "{$scope_concat} LIKE %s";
					$like_args[] = '%' . $wpdb->esc_like( $v ) . '%';
				}
				$like_parts[] = '(' . implode( ' OR ', $or_sql ) . ')';
			}

			if ( count( $like_args ) > 1 ) {
				$like_args[]  = $wpdb->esc_like( $query ) . '%';
				$like_args[]  = $candidate_limit;
				$where_clause = implode( ' AND ', $like_parts ) . $stock_sql;

				// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Whitelisted columns/table and prepared bindings.
				$fallback_sql = $wpdb->prepare(
					"SELECT
						product_id, title, short_desc, sku, categories, tags, tags_display, attributes, taxonomies_text, taxonomies_json, categories_json, tags_json, meta_values, price_html, thumb_url, permalink, add_to_cart_url{$extra_select},
						1 AS relevance
					FROM %i
					WHERE {$where_clause}
					ORDER BY (title LIKE %s) DESC, title ASC
					LIMIT %d",
					$like_args
				);
				$rows = $wpdb->get_results( $fallback_sql, ARRAY_A );
				// phpcs:enable
			}
		}

		// C) Indexed Fuzzy Matching fallback (uses ft_filswc_all prefix + idx_title_prefix, zero full-table scans).
		$fuzzy_mode = isset( $settings['fuzzy_matching'] ) ? (string) $settings['fuzzy_matching'] : 'moderate';
		if ( empty( $rows ) && 'disabled' !== $fuzzy_mode && self::mb_len( $query ) >= 3 ) {
			$rows = self::execute_fuzzy_fallback( $tokens, $stock_sql, $fuzzy_mode, $max_results, $settings );
			return is_array( $rows ) ? $rows : array();
		}

		if ( ! is_array( $rows ) || empty( $rows ) ) {
			return array();
		}

		return self::rank_weighted_results( $rows, $tokens, $query, $settings, $max_results );
	}

	/**
	 * Re-ranks bounded candidate rows from FULLTEXT/short-token lookup using configurable field relevance weights.
	 *
	 * @param array<int, array<string, mixed>> $rows        Candidate rows (max ~180).
	 * @param array<int, string>               $tokens      Query tokens.
	 * @param string                           $query       Full normalized query.
	 * @param array<string, mixed>             $settings    Plugin settings.
	 * @param int                              $max_results Max results to return.
	 * @return array<int, array<string, mixed>>
	 */
	private static function rank_weighted_results( $rows, $tokens, $query, $settings, $max_results ) {
		if ( count( $rows ) <= 1 ) {
			return array_slice( $rows, 0, $max_results );
		}

		$w_title      = max( 0, min( 50, absint( isset( $settings['weight_title'] ) ? $settings['weight_title'] : 10 ) ) );
		$w_sku        = max( 0, min( 50, absint( isset( $settings['weight_sku'] ) ? $settings['weight_sku'] : 8 ) ) );
		$w_tags       = max( 0, min( 50, absint( isset( $settings['weight_tags'] ) ? $settings['weight_tags'] : 5 ) ) );
		$w_categories = max( 0, min( 50, absint( isset( $settings['weight_categories'] ) ? $settings['weight_categories'] : 3 ) ) );
		$w_short_desc = max( 0, min( 50, absint( isset( $settings['weight_short_desc'] ) ? $settings['weight_short_desc'] : 1 ) ) );
		$w_content    = max( 0, min( 50, absint( isset( $settings['weight_content'] ) ? $settings['weight_content'] : 1 ) ) );
		$w_meta       = max( 0, min( 50, absint( isset( $settings['weight_meta'] ) ? $settings['weight_meta'] : 2 ) ) );

		$q_low = function_exists( 'mb_strtolower' ) ? mb_strtolower( $query, 'UTF-8' ) : strtolower( $query );
		$toks  = array();
		foreach ( array_slice( $tokens, 0, 6 ) as $tok ) {
			$toks[] = function_exists( 'mb_strtolower' ) ? mb_strtolower( $tok, 'UTF-8' ) : strtolower( $tok );
		}

		foreach ( $rows as &$row ) {
			$title_low = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) ( $row['title'] ?? '' ), 'UTF-8' ) : strtolower( (string) ( $row['title'] ?? '' ) );
			$sku_low   = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) ( $row['sku'] ?? '' ), 'UTF-8' ) : strtolower( (string) ( $row['sku'] ?? '' ) );
			$tags_raw  = (string) ( $row['tags'] ?? '' ) . ' ' . (string) ( $row['tags_display'] ?? '' ) . ' ' . (string) ( $row['taxonomies_text'] ?? '' ) . ' ' . (string) ( $row['attributes'] ?? '' );
			$tags_low  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $tags_raw, 'UTF-8' ) : strtolower( $tags_raw );
			$cats_low  = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) ( $row['categories'] ?? '' ), 'UTF-8' ) : strtolower( (string) ( $row['categories'] ?? '' ) );
			$desc_low  = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) ( $row['short_desc'] ?? '' ), 'UTF-8' ) : strtolower( (string) ( $row['short_desc'] ?? '' ) );

			$score = isset( $row['relevance'] ) ? (float) $row['relevance'] : 0.0;

			if ( $w_title > 0 && '' !== $title_low ) {
				if ( $title_low === $q_low ) {
					$score += $w_title * 4.0;
				} elseif ( 0 === strpos( $title_low, $q_low ) ) {
					$score += $w_title * 2.5;
				} elseif ( false !== strpos( $title_low, $q_low ) ) {
					$score += $w_title * 1.6;
				}
				foreach ( $toks as $tk ) {
					if ( false !== strpos( $title_low, $tk ) ) {
						$score += $w_title;
					}
				}
			}

			if ( $w_sku > 0 && '' !== $sku_low ) {
				if ( $sku_low === $q_low ) {
					$score += $w_sku * 4.0;
				} elseif ( 0 === strpos( $sku_low, $q_low ) ) {
					$score += $w_sku * 2.5;
				} elseif ( false !== strpos( $sku_low, $q_low ) ) {
					$score += $w_sku * 1.5;
				} else {
					foreach ( $toks as $tk ) {
						if ( false !== strpos( $sku_low, $tk ) ) {
							$score += $w_sku;
						}
					}
				}
			}

			if ( $w_tags > 0 && '' !== $tags_low ) {
				if ( false !== strpos( $tags_low, $q_low ) ) {
					$score += $w_tags * 1.5;
				}
				foreach ( $toks as $tk ) {
					if ( false !== strpos( $tags_low, $tk ) ) {
						$score += $w_tags;
					}
				}
			}

			if ( $w_categories > 0 && '' !== $cats_low ) {
				if ( false !== strpos( $cats_low, $q_low ) ) {
					$score += $w_categories * 1.5;
				}
				foreach ( $toks as $tk ) {
					if ( false !== strpos( $cats_low, $tk ) ) {
						$score += $w_categories;
					}
				}
			}

			if ( $w_short_desc > 0 && '' !== $desc_low ) {
				foreach ( $toks as $tk ) {
					if ( false !== strpos( $desc_low, $tk ) ) {
						$score += $w_short_desc;
					}
				}
			}

			if ( $w_content > 0 && ! empty( $row['description'] ) ) {
				$content_low = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $row['description'], 'UTF-8' ) : strtolower( (string) $row['description'] );
				if ( false !== strpos( $content_low, $q_low ) ) {
					$score += $w_content * 1.2;
				}
				foreach ( $toks as $tk ) {
					if ( false !== strpos( $content_low, $tk ) ) {
						$score += $w_content;
					}
				}
			}

			if ( $w_meta > 0 ) {
				$meta_raw = trim( (string) ( $row['attributes'] ?? '' ) . ' ' . (string) ( $row['custom_fields'] ?? '' ) . ' ' . (string) ( $row['meta_values'] ?? '' ) );
				if ( '' !== $meta_raw ) {
					$meta_low = function_exists( 'mb_strtolower' ) ? mb_strtolower( $meta_raw, 'UTF-8' ) : strtolower( $meta_raw );
					if ( false !== strpos( $meta_low, $q_low ) ) {
						$score += $w_meta * 1.5;
					}
					foreach ( $toks as $tk ) {
						if ( false !== strpos( $meta_low, $tk ) ) {
							$score += $w_meta;
						}
					}
				}
			}

			$row['_filswc_wscore'] = $score;
		}
		unset( $row );

		usort(
			$rows,
			static function ( $a, $b ) {
				if ( $a['_filswc_wscore'] === $b['_filswc_wscore'] ) {
					return strnatcasecmp( (string) ( $a['title'] ?? '' ), (string) ( $b['title'] ?? '' ) );
				}
				return ( $a['_filswc_wscore'] > $b['_filswc_wscore'] ) ? -1 : 1;
			}
		);

		$rows = array_slice( $rows, 0, $max_results );
		foreach ( $rows as &$item ) {
			unset( $item['_filswc_wscore'], $item['description'], $item['custom_fields'] );
		}
		unset( $item );

		return $rows;
	}

	/**
	 * Lightweight separate WP_Query search for WordPress posts or pages (never touches wp_filswc_index).
	 *
	 * @param string $query         Search query.
	 * @param string $post_type     'post' or 'page'.
	 * @param int    $limit         Max items (3-5).
	 * @param bool   $include_thumb Whether to resolve featured image URL.
	 * @return array<int, array{id: int, post_type: string, title: string, permalink: string, thumb_url: string}>
	 */
	private static function search_wp_content( $query, $post_type, $limit = 4, $include_thumb = true ) {
		$post_type = ( 'page' === $post_type ) ? 'page' : 'post';
		$limit     = max( 1, min( 5, (int) $limit ) );

		$wp_q = new WP_Query(
			array(
				'post_type'              => $post_type,
				'post_status'            => 'publish',
				's'                      => $query,
				'posts_per_page'         => $limit,
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
			)
		);

		$items = array();
		if ( ! empty( $wp_q->posts ) && is_array( $wp_q->posts ) ) {
			foreach ( $wp_q->posts as $p ) {
				$pid   = (int) $p->ID;
				$thumb = '';
				if ( $include_thumb ) {
					$turl = get_the_post_thumbnail_url( $pid, 'thumbnail' );
					if ( $turl ) {
						$thumb = (string) $turl;
					}
				}
				$items[] = array(
					'id'        => $pid,
					'post_type' => $post_type,
					'title'     => wp_strip_all_tags( (string) get_the_title( $p ) ),
					'permalink' => esc_url_raw( (string) get_permalink( $p ) ),
					'thumb_url' => $thumb ? esc_url_raw( $thumb ) : '',
				);
			}
		}

		return $items;
	}

	/**
	 * Executes typo-tolerant fuzzy search over up to 120 sargable index candidates
	 * using InnoDB FULLTEXT prefix tokens + trailing-wildcard idx_title_prefix (no full-table scans on 100k+ rows).
	 *
	 * @param array<int, string>   $tokens       Query tokens.
	 * @param string               $stock_clause Stock filter SQL.
	 * @param string               $fuzzy_mode   'moderate' or 'high'.
	 * @param int                  $max_results  Max results.
	 * @param array<string, mixed> $settings     Plugin settings.
	 * @return array<int, array<string, mixed>>
	 */
	private static function execute_fuzzy_fallback( $tokens, $stock_clause, $fuzzy_mode, $max_results, $settings = array() ) {
		global $wpdb;

		$table_name = FILSWC_Schema::get_table_name();
		if ( ! is_string( $table_name ) || '' === $table_name || empty( $tokens ) ) {
			return array();
		}

		$main_tok     = (string) $tokens[0];
		$tok_len      = self::mb_len( $main_tok );
		$max_distance = ( 'high' === $fuzzy_mode ) ? 3 : 2;

		if ( $tok_len < 3 ) {
			return array();
		}

		$p2         = function_exists( 'mb_substr' ) ? mb_substr( $main_tok, 0, 2, 'UTF-8' ) : substr( $main_tok, 0, 2 );
		$p3         = function_exists( 'mb_substr' ) ? mb_substr( $main_tok, 0, 3, 'UTF-8' ) : substr( $main_tok, 0, 3 );
		$ft_queries = array( $p3 . '*' );

		// If the user mistyped one of the first 2 characters, also check trailing 3-char slice in FULLTEXT.
		if ( 'high' === $fuzzy_mode && $tok_len >= 5 ) {
			$mid3         = function_exists( 'mb_substr' ) ? mb_substr( $main_tok, 2, 3, 'UTF-8' ) : substr( $main_tok, 2, 3 );
			$ft_queries[] = $mid3 . '*';
		}

		$boolean_prefix = implode( ' ', array_unique( $ft_queries ) );

		$w_content_cfg = max( 0, min( 50, absint( isset( $settings['weight_content'] ) ? $settings['weight_content'] : 1 ) ) );
		$w_meta_cfg    = max( 0, min( 50, absint( isset( $settings['weight_meta'] ) ? $settings['weight_meta'] : 2 ) ) );
		$extra_select  = ( $w_content_cfg > 0 ? ', LEFT(description, 4000) AS description' : '' ) . ( $w_meta_cfg > 0 ? ', custom_fields' : '' );

		// Restrict stock filter to a strict allowlist so no arbitrary SQL is interpolated.
		$safe_stock_clause = ( " AND stock_status != 'outofstock'" === $stock_clause ) ? $stock_clause : '';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Whitelisted index columns and allowlisted stock filter.
		$fuzzy_sql = $wpdb->prepare(
			"SELECT product_id, title, short_desc, sku, categories, tags, tags_display, attributes, taxonomies_text, taxonomies_json, categories_json, tags_json, meta_values, price_html, thumb_url, permalink, add_to_cart_url{$extra_select}
			FROM %i
			WHERE (
				MATCH(title, description, short_desc, sku, categories, tags, attributes, custom_fields, taxonomies_text, price_html) AGAINST(%s IN BOOLEAN MODE)
				OR title LIKE %s
			) {$safe_stock_clause}
			LIMIT %d",
			$table_name,
			$boolean_prefix,
			$wpdb->esc_like( $p2 ) . '%',
			120
		);
		$candidates = $wpdb->get_results( $fuzzy_sql, ARRAY_A );
		// phpcs:enable

		if ( ! is_array( $candidates ) || empty( $candidates ) ) {
			return array();
		}

		$w_title = max( 0, min( 50, absint( isset( $settings['weight_title'] ) ? $settings['weight_title'] : 10 ) ) );
		$w_sku   = max( 0, min( 50, absint( isset( $settings['weight_sku'] ) ? $settings['weight_sku'] : 8 ) ) );
		$w_tags  = max( 0, min( 50, absint( isset( $settings['weight_tags'] ) ? $settings['weight_tags'] : 5 ) ) );

		$to_lower = static function ( $str ) {
			return function_exists( 'mb_strtolower' ) ? mb_strtolower( $str, 'UTF-8' ) : strtolower( $str );
		};
		$sub_str  = static function ( $str, $start, $len ) {
			return function_exists( 'mb_substr' ) ? mb_substr( $str, $start, $len, 'UTF-8' ) : substr( $str, $start, $len );
		};

		$scored = array();
		foreach ( $candidates as $row ) {
			$haystack = $to_lower( (string) ( $row['title'] ?? '' ) . ' ' . (string) ( $row['tags_display'] ?? '' ) . ' ' . (string) ( $row['categories'] ?? '' ) . ' ' . (string) ( $row['sku'] ?? '' ) );
			$words    = preg_split( '/[\s,;:|\/\-()]+/u', $haystack );
			if ( ! is_array( $words ) ) {
				continue;
			}

			$total_dist = 0;
			$matched    = true;
			foreach ( array_slice( $tokens, 0, 4 ) as $tok ) {
				$tok_low   = $to_lower( (string) $tok );
				$best_dist = 99;
				foreach ( $words as $w ) {
					if ( strlen( $w ) < 2 ) {
						continue;
					}
					if ( false !== strpos( $w, $tok_low ) ) {
						$best_dist = 0;
						break;
					}
					if ( abs( strlen( $w ) - strlen( $tok_low ) ) > $max_distance ) {
						continue;
					}
					$d = levenshtein( substr( $tok_low, 0, 40 ), substr( $w, 0, 40 ) );
					if ( $d < $best_dist ) {
						$best_dist = $d;
					}
				}
				if ( $best_dist > $max_distance ) {
					$matched = false;
					break;
				}
				$total_dist += $best_dist;
			}

			if ( $matched ) {
				$tie_bonus = 0;
				$first_tok = $to_lower( (string) $tokens[0] );
				$prefix3   = $sub_str( $first_tok, 0, 3 );
				if ( $w_title > 0 && false !== strpos( $to_lower( (string) ( $row['title'] ?? '' ) ), $prefix3 ) ) {
					$tie_bonus += $w_title;
				}
				if ( $w_sku > 0 && false !== strpos( $to_lower( (string) ( $row['sku'] ?? '' ) ), $prefix3 ) ) {
					$tie_bonus += $w_sku;
				}
				if ( $w_tags > 0 && false !== strpos( $to_lower( (string) ( $row['tags_display'] ?? '' ) ), $prefix3 ) ) {
					$tie_bonus += $w_tags;
				}
				if ( $w_content_cfg > 0 && ! empty( $row['description'] ) && false !== strpos( $to_lower( (string) $row['description'] ), $prefix3 ) ) {
					$tie_bonus += $w_content_cfg;
				}
				if ( $w_meta_cfg > 0 ) {
					$meta_hay = $to_lower( (string) ( $row['attributes'] ?? '' ) . ' ' . (string) ( $row['custom_fields'] ?? '' ) . ' ' . (string) ( $row['meta_values'] ?? '' ) );
					if ( '' !== trim( $meta_hay ) && false !== strpos( $meta_hay, $prefix3 ) ) {
						$tie_bonus += $w_meta_cfg;
					}
				}
				$row['_fuzzy_score'] = $total_dist;
				$row['_fuzzy_tie']   = $tie_bonus;
				$scored[]            = $row;
			}
		}

		usort(
			$scored,
			static function ( $a, $b ) {
				if ( $a['_fuzzy_score'] !== $b['_fuzzy_score'] ) {
					return ( $a['_fuzzy_score'] < $b['_fuzzy_score'] ) ? -1 : 1;
				}
				if ( $a['_fuzzy_tie'] !== $b['_fuzzy_tie'] ) {
					return ( $a['_fuzzy_tie'] > $b['_fuzzy_tie'] ) ? -1 : 1;
				}
				return 0;
			}
		);

		$scored = array_slice( $scored, 0, $max_results );
		foreach ( $scored as &$item ) {
			unset( $item['_fuzzy_score'], $item['_fuzzy_tie'], $item['description'], $item['custom_fields'] );
		}
		unset( $item );

		return $scored;
	}

	/**
	 * Parses synonym lines into lowercased term groups.
	 *
	 * @param string $raw Raw multiline synonyms input.
	 * @return array<int, array<int, string>>
	 */
	private static function parse_synonyms( $raw ) {
		$groups = array();
		$lines  = preg_split( '/\r\n|\r|\n/', (string) $raw );
		if ( ! is_array( $lines ) ) {
			return $groups;
		}
		foreach ( $lines as $line ) {
			$lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $line, 'UTF-8' ) : strtolower( $line );
			$parts = array_values( array_unique( array_filter( array_map( 'trim', explode( ',', $lower ) ) ) ) );
			if ( count( $parts ) >= 2 ) {
				$groups[] = $parts;
			}
		}
		return $groups;
	}

	/**
	 * Searches matching WooCommerce taxonomy terms (categories, tags, brands, custom taxonomies)
	 * for dropdown group pills, respecting index and visual-only exclusions.
	 *
	 * @param string                    $taxonomy      Taxonomy slug.
	 * @param string                    $query         Search query.
	 * @param array<string, mixed>      $settings      Plugin settings.
	 * @param int                       $limit         Max terms.
	 * @param array<string, mixed>|null $excl_parsed   Pre-parsed index exclusions.
	 * @param array<string, mixed>|null $hidden_parsed Pre-parsed visual filters.
	 * @return array<int, array{name: string, url: string, count: int}>
	 */
	private static function search_taxonomy_group( $taxonomy, $query, $settings, $limit = 5, $excl_parsed = null, $hidden_parsed = null ) {
		$empty_filter = array( 'ids' => array(), 'slugs' => array(), 'texts' => array() );
		$filter_idx   = ( is_array( $excl_parsed ) && isset( $excl_parsed['terms_by_tax'][ $taxonomy ] ) )
			? $excl_parsed['terms_by_tax'][ $taxonomy ]
			: $empty_filter;
		$filter_vis   = ( is_array( $hidden_parsed ) && isset( $hidden_parsed['terms_by_tax'][ $taxonomy ] ) )
			? $hidden_parsed['terms_by_tax'][ $taxonomy ]
			: $empty_filter;

		$exclude_ids = array_values(
			array_unique(
				array_filter(
					array_merge(
						$filter_idx['ids'],
						$filter_vis['ids']
					)
				)
			)
		);

		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'name__like' => $query,
				'hide_empty' => true,
				'number'     => $limit + 15 + min( 50, count( $exclude_ids ) ),
			)
		);

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}

		$prefixes_raw    = isset( $settings['tag_prefixes_to_clean'] ) ? (string) $settings['tag_prefixes_to_clean'] : '';
		$parsed_prefixes = FILSWC_Indexer::parse_ordered_prefixes( $prefixes_raw );
		$hide_prefixes   = ! empty( $settings['hide_tag_prefixes_display'] );

		$out = array();
		foreach ( $terms as $term ) {
			$tid   = (int) $term->term_id;
			$tslug = (string) $term->slug;
			$tname = FILSWC_Indexer::clean_plain_text( (string) $term->name );

			if ( FILSWC_Indexer::is_term_filtered( $tid, $tslug, $tname, $filter_idx ) || FILSWC_Indexer::is_term_filtered( $tid, $tslug, $tname, $filter_vis ) ) {
				continue;
			}

			$match        = FILSWC_Indexer::match_tag_prefix( $tname, $parsed_prefixes );
			$priority     = (int) $match['priority'];
			$sort_key     = '' !== $match['clean'] ? $match['clean'] : $tname;
			$display_name = $tname;

			if ( FILSWC_Indexer::is_term_filtered( 0, '', $sort_key, $filter_idx ) || FILSWC_Indexer::is_term_filtered( 0, '', $sort_key, $filter_vis ) ) {
				continue;
			}
			if ( $hide_prefixes && $match['matched'] && '' !== $match['clean'] ) {
				$display_name = $match['clean'];
			}

			$link = get_term_link( $term );
			if ( is_wp_error( $link ) ) {
				continue;
			}
			$dedup_key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $display_name, 'UTF-8' ) : strtolower( $display_name );
			if ( isset( $out[ $dedup_key ] ) ) {
				if ( $priority < $out[ $dedup_key ]['priority'] ) {
					$out[ $dedup_key ]['priority'] = $priority;
				}
				continue;
			}
			$out[ $dedup_key ] = array(
				'name'     => $display_name,
				'url'      => esc_url_raw( (string) $link ),
				'count'    => (int) $term->count,
				'priority' => $priority,
				'sort_key' => $sort_key,
			);
		}

		$out = array_values( $out );

		if ( count( $out ) > 1 ) {
			usort(
				$out,
				static function ( $a, $b ) {
					if ( $a['priority'] !== $b['priority'] ) {
						return ( $a['priority'] < $b['priority'] ) ? -1 : 1;
					}
					return strnatcasecmp( $a['sort_key'], $b['sort_key'] );
				}
			);
		}

		$out = array_slice( $out, 0, $limit );
		foreach ( $out as &$item ) {
			unset( $item['priority'], $item['sort_key'] );
		}
		unset( $item );

		return $out;
	}

	/**
	 * Strips matching configured prefixes from a meta/ACF value for display only.
	 *
	 * @param string            $value           Raw meta text.
	 * @param array<int, array> $parsed_prefixes Parsed prefixes from FILSWC_Indexer::parse_ordered_prefixes().
	 * @return string
	 */
	private static function clean_meta_prefixes_display( $value, $parsed_prefixes ) {
		$raw = trim( (string) $value );
		if ( '' === $raw || empty( $parsed_prefixes ) ) {
			return $raw;
		}
		if ( false !== strpos( $raw, ',' ) ) {
			$parts = array_filter( array_map( 'trim', explode( ',', $raw ) ) );
			$out   = array();
			foreach ( $parts as $p ) {
				$m     = FILSWC_Indexer::match_tag_prefix( $p, $parsed_prefixes );
				$out[] = ( $m['matched'] && '' !== $m['clean'] ) ? $m['clean'] : $p;
			}
			return implode( ', ', $out );
		}
		$m = FILSWC_Indexer::match_tag_prefix( $raw, $parsed_prefixes );
		return ( $m['matched'] && '' !== $m['clean'] ) ? $m['clean'] : $raw;
	}

	/**
	 * Formats visible product categories excluding visually hidden IDs/slugs and
	 * optionally ordering/stripping configured prefixes for display.
	 *
	 * @param string $cats_json      Stored categories JSON.
	 * @param string $legacy_cats    Fallback categories string.
	 * @param array  $hidden_filter  Parsed hidden category filter.
	 * @param string $prefixes_raw   Configured prefixes string.
	 * @param bool   $hide_prefixes  Whether to strip prefixes on display only.
	 * @return string
	 */
	private static function format_visible_categories( $cats_json, $legacy_cats, $hidden_filter, $prefixes_raw = '', $hide_prefixes = false ) {
		$items = array();
		if ( '' !== trim( $cats_json ) ) {
			$decoded = json_decode( $cats_json, true );
			if ( is_array( $decoded ) ) {
				$items = $decoded;
			}
		}

		if ( empty( $items ) && '' !== trim( $legacy_cats ) ) {
			$legacy_parts = preg_split( '/[|,]/', $legacy_cats );
			if ( is_array( $legacy_parts ) ) {
				foreach ( array_filter( array_map( 'trim', $legacy_parts ) ) as $cname ) {
					$items[] = array(
						'id'   => 0,
						'slug' => strtolower( sanitize_title( $cname ) ),
						'name' => $cname,
					);
				}
			}
		}

		$filtered_items = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || empty( $item['name'] ) ) {
				continue;
			}
			$tid   = isset( $item['id'] ) ? (int) $item['id'] : 0;
			$tslug = isset( $item['slug'] ) ? (string) $item['slug'] : '';
			$tname = wp_strip_all_tags( (string) $item['name'] );
			if ( '' === $tname ) {
				continue;
			}
			if ( FILSWC_Indexer::is_term_filtered( $tid, $tslug, $tname, $hidden_filter ) ) {
				continue;
			}
			$filtered_items[] = array(
				'id'   => $tid,
				'slug' => $tslug,
				'name' => $tname,
			);
		}

		if ( empty( $filtered_items ) ) {
			return '';
		}

		$formatted = FILSWC_Indexer::sort_and_format_values( $filtered_items, $prefixes_raw, $hide_prefixes, '' );
		return implode( ', ', $formatted );
	}

	/**
	 * Formats visible product tags ordered by configured prefix priority, optionally stripping prefixes,
	 * and excluding visually hidden tag IDs/slugs.
	 *
	 * @param string $tags_json       Stored tags JSON.
	 * @param string $legacy_tags     Fallback comma-separated tags_display string.
	 * @param string $prefixes_raw    Configured tag prefixes string.
	 * @param bool   $hide_prefixes   Whether to strip prefixes on display only.
	 * @param string $hidden_tags_raw Comma-separated hidden display tags.
	 * @return string
	 */
	private static function format_visible_tags( $tags_json, $legacy_tags, $prefixes_raw, $hide_prefixes, $hidden_tags_raw ) {
		$items = array();
		if ( '' !== trim( $tags_json ) ) {
			$decoded = json_decode( $tags_json, true );
			if ( is_array( $decoded ) ) {
				$items = $decoded;
			}
		}

		if ( empty( $items ) && '' !== trim( $legacy_tags ) ) {
			foreach ( array_filter( array_map( 'trim', explode( ',', $legacy_tags ) ) ) as $tname ) {
				$items[] = array(
					'id'   => 0,
					'slug' => strtolower( sanitize_title( $tname ) ),
					'name' => $tname,
				);
			}
		}

		if ( empty( $items ) ) {
			return '';
		}

		$formatted = FILSWC_Indexer::sort_and_format_tags( $items, $prefixes_raw, $hide_prefixes, $hidden_tags_raw );
		return implode( ', ', $formatted );
	}

	/**
	 * Resolves universal placeholder tokens ({title}, {sku}, {price}, {short_desc}, {categories}, {tags}, {tax:slug}, {attr:slug}, {meta:key})
	 * and collapses orphaned separators when optional tokens evaluate to empty strings.
	 *
	 * @param string                $template        Raw template string.
	 * @param array<string, string> $context         Standard field values.
	 * @param array<string, string> $meta_map        Indexed custom meta values.
	 * @param array<string, string> $tax_display_map Indexed taxonomy & attribute values.
	 * @return string
	 */
	private static function resolve_token_template( $template, $context, $meta_map, $tax_display_map = array() ) {
		$tpl = trim( (string) $template );
		if ( '' === $tpl ) {
			return '';
		}

		$replacements = array(
			'{title}'      => isset( $context['title'] ) ? (string) $context['title'] : '',
			'{sku}'        => isset( $context['sku'] ) ? (string) $context['sku'] : '',
			'{price}'      => isset( $context['price'] ) ? (string) $context['price'] : '',
			'{short_desc}' => isset( $context['short_desc'] ) ? (string) $context['short_desc'] : '',
			'{categories}' => isset( $context['categories'] ) ? (string) $context['categories'] : '',
			'{tags}'       => isset( $context['tags'] ) ? (string) $context['tags'] : '',
		);

		$resolved = strtr( $tpl, $replacements );
		$resolved = preg_replace_callback(
			'/\{tax:([a-zA-Z0-9_\-]+)\}/',
			static function ( $m ) use ( $tax_display_map, $context ) {
				$key = (string) $m[1];
				if ( 'product_cat' === $key ) {
					return isset( $context['categories'] ) ? (string) $context['categories'] : '';
				}
				if ( 'product_tag' === $key ) {
					return isset( $context['tags'] ) ? (string) $context['tags'] : '';
				}
				return isset( $tax_display_map[ $key ] ) ? wp_strip_all_tags( (string) $tax_display_map[ $key ] ) : '';
			},
			(string) $resolved
		);
		$resolved = preg_replace_callback(
			'/\{attr:([a-zA-Z0-9_\-]+)\}/',
			static function ( $m ) use ( $tax_display_map ) {
				$key = (string) $m[1];
				return isset( $tax_display_map[ $key ] ) ? wp_strip_all_tags( (string) $tax_display_map[ $key ] ) : '';
			},
			(string) $resolved
		);
		$resolved = preg_replace_callback(
			'/\{meta:([a-zA-Z0-9_\-]+)\}/',
			static function ( $m ) use ( $meta_map ) {
				$key = (string) $m[1];
				return isset( $meta_map[ $key ] ) ? wp_strip_all_tags( (string) $meta_map[ $key ] ) : '';
			},
			(string) $resolved
		);

		return self::cleanup_template_separators( (string) $resolved );
	}

	/**
	 * Removes orphaned separators left by empty template tokens.
	 *
	 * @param string $text Resolved template string.
	 * @return string
	 */
	private static function cleanup_template_separators( $text ) {
		$out = preg_replace( '/\s+/u', ' ', trim( (string) $text ) );
		// Collapse repeated separators such as " ·  · " or " |  · " or ",  | ".
		$out = preg_replace( '/(?:\s*[·|,;\-\/•]\s*){2,}/u', ' · ', (string) $out );
		// Trim leading or trailing orphaned separators.
		$out = preg_replace( '/^(?:[·|,;\-\/•]|\s)+|(?:[·|,;\-\/•]|\s)+$/u', '', (string) $out );
		// Clean empty brackets left around an empty token (e.g. "()" or "[]").
		$out = preg_replace( '/\(\s*\)|\[\s*\]/', '', (string) $out );
		$out = preg_replace( '/^(?:[·|,;\-\/•]|\s)+|(?:[·|,;\-\/•]|\s)+$/u', '', (string) $out );
		return trim( (string) $out );
	}

	/**
	 * Returns strictly whitelisted column names based on unified scope_fields or legacy Search Scope booleans.
	 *
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return array<int, string>
	 */
	private static function get_enabled_scope_columns( $settings ) {
		$cols = array();

		if ( ! empty( $settings['scope_fields'] ) && is_array( $settings['scope_fields'] ) ) {
			foreach ( $settings['scope_fields'] as $sf ) {
				$sf = (string) $sf;
				if ( 'field:title' === $sf ) {
					$cols[] = 'title';
				} elseif ( 'field:description' === $sf ) {
					$cols[] = 'description';
				} elseif ( 'field:short_desc' === $sf ) {
					$cols[] = 'short_desc';
				} elseif ( 'field:sku' === $sf ) {
					$cols[] = 'sku';
				} elseif ( 'field:price' === $sf ) {
					$cols[] = 'price_html';
				} elseif ( 'tax:product_cat' === $sf ) {
					$cols[] = 'categories';
				} elseif ( 'tax:product_tag' === $sf ) {
					$cols[] = 'tags';
				} elseif ( 0 === strpos( $sf, 'tax:' ) ) {
					$cols[] = 'taxonomies_text';
				} elseif ( 0 === strpos( $sf, 'attr:' ) ) {
					$cols[] = 'attributes';
				} elseif ( 0 === strpos( $sf, 'meta:' ) ) {
					$cols[] = 'custom_fields';
				}
			}
			$cols = array_values( array_unique( $cols ) );
		} else {
			$map = array(
				'scope_title'         => 'title',
				'scope_description'   => 'description',
				'scope_short_desc'    => 'short_desc',
				'scope_sku'           => 'sku',
				'scope_price'         => 'price_html',
				'scope_categories'    => 'categories',
				'scope_tags'          => 'tags',
				'scope_attributes'    => 'attributes',
				'scope_custom_fields' => 'custom_fields',
			);
			foreach ( $map as $setting_key => $col_name ) {
				if ( ! empty( $settings[ $setting_key ] ) ) {
					$cols[] = $col_name;
				}
			}
		}

		if ( empty( $cols ) ) {
			$cols[] = 'title';
		}

		return $cols;
	}

	/**
	 * Splits query into safe tokens, stripping Boolean Mode reserved operators.
	 *
	 * @param string $query Query text.
	 * @return array<int, string>
	 */
	private static function tokenize_query( $query ) {
		$cleaned = preg_replace( '/[+\-@<>()~*"\'\\\\]+/u', ' ', $query );
		$cleaned = trim( (string) preg_replace( '/\s+/u', ' ', (string) $cleaned ) );

		if ( '' === $cleaned ) {
			return array();
		}

		return array_values( array_unique( array_filter( explode( ' ', $cleaned ) ) ) );
	}

	/**
	 * Truncates plain text cleanly to character limit.
	 *
	 * @param string $text  Source text.
	 * @param int    $limit Max chars.
	 * @return string
	 */
	private static function truncate_text( $text, $limit ) {
		$len = self::mb_len( $text );
		if ( $len <= $limit ) {
			return $text;
		}
		if ( function_exists( 'mb_substr' ) ) {
			return rtrim( mb_substr( $text, 0, $limit, 'UTF-8' ) ) . '...';
		}
		return rtrim( substr( $text, 0, $limit ) ) . '...';
	}

	/**
	 * Multibyte string length helper.
	 *
	 * @param string $str Input string.
	 * @return int
	 */
	private static function mb_len( $str ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $str, 'UTF-8' ) : strlen( $str );
	}
}