<?php
/**
 * Shortcode [filswc_search_bar] frontend renderer.
 *
 * Applies all CSS color variables, button icon/logo modes, pure CSS animations,
 * and Autocomplete / Details Panel configuration safely.
 *
 * @package Fast_Index_Live_Search_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FILSWC_Shortcode {

	/**
	 * Instance counter for unique ARIA IDs when multiple bars appear on one page.
	 *
	 * @var int
	 */
	private static $instance_counter = 0;

	/**
	 * Prevents outputting custom inline CSS multiple times when multiple bars render.
	 *
	 * @var bool
	 */
	private static $custom_css_enqueued = false;

	/**
	 * Registers shortcode and frontend assets.
	 */
	public static function init() {
		add_shortcode( 'filswc_search_bar', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
	}

	/**
	 * Registers local frontend CSS and Vanilla JS (no external CDN dependencies).
	 */
	public static function register_assets() {
		wp_register_style(
			'filswc-live-search',
			FILSWC_URL . 'assets/css/filswc-live-search.css',
			array(),
			FILSWC_VERSION
		);

		wp_register_script(
			'filswc-live-search',
			FILSWC_URL . 'assets/js/filswc-live-search.js',
			array(),
			FILSWC_VERSION,
			true
		);
	}

	/**
	 * Renders [filswc_search_bar].
	 *
	 * @param array<string, string> $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_shortcode( $atts = array() ) {
		self::$instance_counter++;
		$uid      = 'filswc-bar-' . self::$instance_counter;
		$settings = filswc_get_settings( true );

		$default_placeholder = ! empty( $settings['search_placeholder'] )
			? (string) $settings['search_placeholder']
			: __( 'Search products catalog...', 'fast-index-live-search-for-woocommerce' );

		$atts = shortcode_atts(
			array(
				'placeholder' => $default_placeholder,
				'class'       => '',
			),
			$atts,
			'filswc_search_bar'
		);

		wp_enqueue_style( 'filswc-live-search' );
		wp_enqueue_script( 'filswc-live-search' );

		if ( ! self::$custom_css_enqueued && ! empty( $settings['custom_css'] ) ) {
			self::$custom_css_enqueued = true;
			$safe_css                  = wp_strip_all_tags( (string) $settings['custom_css'] );
			$safe_css                  = str_ireplace( array( '</style', '<script', '</script' ), '', $safe_css );
			$safe_css                  = trim( $safe_css );
			if ( '' !== $safe_css ) {
				wp_add_inline_style( 'filswc-live-search', $safe_css );
			}
		}

		$is_rtl       = FILSWC_I18n::is_frontend_rtl();
		$front_locale = FILSWC_I18n::get_frontend_locale();
		$voice_lang   = str_replace( '_', '-', $front_locale );
		$locale_texts = FILSWC_I18n::get_default_texts_for_locale( (string) ( $settings['frontend_language'] ?? '' ) );

		wp_localize_script(
			'filswc-live-search',
			'filswcConfig',
			array(
				'restUrl'           => esc_url_raw( rest_url( FILSWC_REST::REST_NAMESPACE . FILSWC_REST::REST_ROUTE ) ),
				'analyticsUrl'      => esc_url_raw( rest_url( FILSWC_REST::REST_NAMESPACE . FILSWC_REST::ANALYTICS_ROUTE ) ),
				'placeholderImg'    => esc_url_raw( FILSWC_URL . 'assets/img/placeholder.svg' ),
				'isRtl'             => $is_rtl,
				'debounceMs'        => (int) ( $settings['debounce_ms'] ?? 200 ),
				'maxResults'        => (int) ( $settings['max_results'] ?? 10 ),
				'minChars'          => max( 1, min( 5, (int) ( $settings['min_chars'] ?? 2 ) ) ),
				'actionBtnText'     => (string) ( $settings['action_btn_text'] ?? '' ),
				'actionBtnBehavior' => (string) ( $settings['action_btn_behavior'] ?? 'product' ),
				'showPreloader'     => ! empty( $settings['show_preloader'] ),
				'mobileOverlay'     => ! empty( $settings['mobile_overlay'] ),
				'mobileBreakpoint'  => max( 360, min( 1280, (int) ( $settings['mobile_breakpoint'] ?? 768 ) ) ),
				'darkenedBg'        => ! empty( $settings['darkened_background'] ),
				'enableHistory'     => ! empty( $settings['enable_search_history'] ),
				'enableVoiceSearch' => ! empty( $settings['enable_voice_search'] ),
				'voiceLang'         => $voice_lang,
				'showPosts'         => ! empty( $settings['show_posts'] ),
				'showPages'         => ! empty( $settings['show_pages'] ),
				'visibility'        => array(
					'thumb'             => ! empty( $settings['list_show_image'] ),
					'categories'        => ! empty( $settings['list_show_categories'] ),
					'tags'              => ! empty( $settings['list_show_tags'] ),
					'shortDesc'         => ! empty( $settings['list_show_short_desc'] ),
					'price'             => ! empty( $settings['list_show_price'] ),
					'sku'               => ! empty( $settings['list_show_sku'] ),
					'actionBtn'         => ! empty( $settings['list_show_button'] ),
					'listThumb'         => ! empty( $settings['list_show_image'] ),
					'listCategories'    => ! empty( $settings['list_show_categories'] ),
					'listTags'          => ! empty( $settings['list_show_tags'] ),
					'listShortDesc'     => ! empty( $settings['list_show_short_desc'] ),
					'listPrice'         => ! empty( $settings['list_show_price'] ),
					'listSku'           => ! empty( $settings['list_show_sku'] ),
					'listActionBtn'     => ! empty( $settings['list_show_button'] ),
					'groupCategories'   => ! empty( $settings['show_group_categories'] ),
					'groupTags'         => ! empty( $settings['show_group_tags'] ),
					'detailsPanel'      => ! empty( $settings['enable_details_panel'] ),
					'detailsImage'      => ! empty( $settings['details_show_image'] ),
					'detailsShortDesc'  => ! empty( $settings['details_show_short_desc'] ),
					'detailsTags'       => ! empty( $settings['details_show_tags'] ),
					'detailsCategories' => ! empty( $settings['details_show_categories'] ),
					'detailsPrice'      => ! empty( $settings['details_show_price'] ),
					'detailsSku'        => ! empty( $settings['details_show_sku'] ),
					'detailsActionBtn'  => ! empty( $settings['details_show_button'] ),
					'detailsQty'        => ! empty( $settings['show_details_qty'] ),
				),
				'templates'         => array(
					'titleHasPrice'    => false !== strpos( (string) ( $settings['template_row_title'] ?? '' ), '{price}' ),
					'metaHasPrice'     => false !== strpos( (string) ( $settings['template_row_meta'] ?? '' ), '{price}' ),
					'metaHasSku'       => false !== strpos( (string) ( $settings['template_row_meta'] ?? '' ), '{sku}' ),
					'titleHasSku'      => false !== strpos( (string) ( $settings['template_row_title'] ?? '' ), '{sku}' ),
					'detailsHasPrice'  => false !== strpos( (string) ( $settings['template_details_meta'] ?? '' ), '{price}' ),
					'detailsHasSku'    => false !== strpos( (string) ( $settings['template_details_meta'] ?? '' ), '{sku}' ),
					'hasCustomRowDesc' => '{short_desc}' !== trim( (string) ( $settings['template_row_desc'] ?? '{short_desc}' ) ),
				),
				'i18n'              => array(
					'searching'      => __( 'Searching...', 'fast-index-live-search-for-woocommerce' ),
					'noResults'      => (string) ( $settings['text_no_results'] ?? __( 'No products found.', 'fast-index-live-search-for-woocommerce' ) ),
					'viewAll'        => (string) ( $settings['text_view_all'] ?? __( 'View all results', 'fast-index-live-search-for-woocommerce' ) ),
					'error'          => __( 'Temporary search error. Please try again.', 'fast-index-live-search-for-woocommerce' ),
					'redirectBanner' => __( 'Go to dedicated category', 'fast-index-live-search-for-woocommerce' ),
					'redirectCta'    => __( 'Open link', 'fast-index-live-search-for-woocommerce' ),
					'requesting'     => '...',
					'requested'      => '✓',
					'skuLabel'       => __( 'SKU:', 'fast-index-live-search-for-woocommerce' ),
					'catsLabel'      => __( 'Categories:', 'fast-index-live-search-for-woocommerce' ),
					'tagsLabel'      => __( 'Tags:', 'fast-index-live-search-for-woocommerce' ),
					'groupCats'      => __( 'CATEGORIES', 'fast-index-live-search-for-woocommerce' ),
					'groupTags'      => __( 'TAGS', 'fast-index-live-search-for-woocommerce' ),
					'groupProducts'  => __( 'PRODUCTS', 'fast-index-live-search-for-woocommerce' ),
					'groupPosts'     => __( 'POSTS', 'fast-index-live-search-for-woocommerce' ),
					'groupPages'     => __( 'PAGES', 'fast-index-live-search-for-woocommerce' ),
					'recentSearches' => __( 'Recent searches', 'fast-index-live-search-for-woocommerce' ),
					'clearHistory'   => __( 'Clear', 'fast-index-live-search-for-woocommerce' ),
					'closeOverlay'   => __( 'Close', 'fast-index-live-search-for-woocommerce' ),
					'voiceStart'     => __( 'Voice search', 'fast-index-live-search-for-woocommerce' ),
					'voiceListening' => __( 'Listening...', 'fast-index-live-search-for-woocommerce' ),
					'actionBtnLabel' => isset( $locale_texts['action_btn_text'] ) ? (string) $locale_texts['action_btn_text'] : __( 'View', 'fast-index-live-search-for-woocommerce' ),
				),
			)
		);

		$max_width              = absint( $settings['max_form_width'] ?? 0 );
		$border_radius          = max( 0, min( 30, absint( $settings['border_radius'] ?? 10 ) ) );
		$dropdown_max_height    = max( 220, min( 900, absint( $settings['dropdown_max_height'] ?? 450 ) ) );
		$list_image_fit         = ( isset( $settings['list_image_fit'] ) && 'contain' === $settings['list_image_fit'] ) ? 'contain' : 'cover';
		$list_image_size        = max( 28, min( 96, absint( $settings['list_image_size'] ?? 48 ) ) );
		$details_image_fit      = ( isset( $settings['details_image_fit'] ) && 'cover' === $settings['details_image_fit'] ) ? 'cover' : 'contain';
		$details_img_max_height = max( 100, min( 400, absint( $settings['details_image_max_height'] ?? 220 ) ) );

		$sanitize_color = static function ( $val, $fallback ) {
			$val = trim( (string) $val );
			$hex = sanitize_hex_color( $val );
			if ( $hex ) {
				return $hex;
			}
			if ( preg_match( '/^rgba?\(\s*[\d.\s,%]+\s*\)$/i', $val ) ) {
				return $val;
			}
			return $fallback;
		};

		$css_vars = array(
			'--filswc-bar-bg:' . $sanitize_color( $settings['color_bar_bg'] ?? '', '#ffffff' ),
			'--filswc-bar-text:' . $sanitize_color( $settings['color_bar_text'] ?? '', '#111827' ),
			'--filswc-search-btn-bg:' . $sanitize_color( $settings['color_search_btn_bg'] ?? '', '#111827' ),
			'--filswc-search-btn-text:' . $sanitize_color( $settings['color_search_btn_text'] ?? '', '#ffffff' ),
			'--filswc-search-btn-hover:' . $sanitize_color( $settings['color_search_btn_hover'] ?? '', '#374151' ),
			'--filswc-dropdown-bg:' . $sanitize_color( $settings['color_dropdown_bg'] ?? '', '#ffffff' ),
			'--filswc-row-hover-bg:' . $sanitize_color( $settings['color_row_hover_bg'] ?? '', '#f3f4f6' ),
			'--filswc-dropdown-text:' . $sanitize_color( $settings['color_dropdown_text'] ?? '', '#111827' ),
			'--filswc-highlight-text:' . $sanitize_color( $settings['color_highlight_text'] ?? '', '#2563eb' ),
			'--filswc-border:' . $sanitize_color( $settings['color_border'] ?? '', '#e5e7eb' ),
			'--filswc-details-bg:' . $sanitize_color( $settings['color_details_bg'] ?? '', '#f9fafb' ),
			'--filswc-details-text:' . $sanitize_color( $settings['color_details_text'] ?? '', '#111827' ),
			'--filswc-action-bg:' . $sanitize_color( $settings['color_action_bg'] ?? '', '#111827' ),
			'--filswc-action-text:' . $sanitize_color( $settings['color_action_text'] ?? '', '#ffffff' ),
			'--filswc-action-hover:' . $sanitize_color( $settings['color_action_hover'] ?? '', '#374151' ),
			'--filswc-radius:' . $border_radius . 'px',
			'--filswc-max-width:' . ( $max_width > 0 ? $max_width . 'px' : '100%' ),
			'--filswc-dropdown-max-height:' . $dropdown_max_height . 'px',
			'--filswc-img-fit:' . $list_image_fit,
			'--filswc-list-img-fit:' . $list_image_fit,
			'--filswc-list-img-size:' . $list_image_size . 'px',
			'--filswc-details-img-fit:' . $details_image_fit,
			'--filswc-details-img-max-height:' . $details_img_max_height . 'px',
		);

		$show_submit = ! empty( $settings['show_submit_btn'] );
		$btn_mode    = (string) ( $settings['search_btn_mode'] ?? 'icon' );
		$btn_text    = (string) ( $settings['search_btn_text'] ?? __( 'Search', 'fast-index-live-search-for-woocommerce' ) );
		$custom_img  = '';
		if ( 'custom_image' === $btn_mode && ! empty( $settings['search_btn_icon_id'] ) ) {
			$img_url = wp_get_attachment_image_url( (int) $settings['search_btn_icon_id'], 'thumbnail' );
			if ( $img_url ) {
				$custom_img = $img_url;
			}
		}

		$extra_class = sanitize_html_class( $atts['class'] );
		$input_id    = $uid . '-input';
		$listbox_id  = $uid . '-listbox';
		$anim_style  = sanitize_key( (string) ( $settings['animation_style'] ?? 'fade' ) );

		ob_start();
		?>
		<div
			class="filswc-wrapper <?php echo esc_attr( $extra_class ); ?><?php echo $is_rtl ? ' filswc-rtl' : ''; ?>"
			dir="<?php echo $is_rtl ? 'rtl' : 'ltr'; ?>"
			style="<?php echo esc_attr( implode( ';', $css_vars ) . ';' ); ?>"
			data-filswc-search
			data-anim="<?php echo esc_attr( $anim_style ); ?>"
			data-list-fit="<?php echo esc_attr( $list_image_fit ); ?>"
			data-details-fit="<?php echo esc_attr( $details_image_fit ); ?>"
		>
			<div class="filswc-backdrop" hidden data-filswc-backdrop></div>
			<form class="filswc-form" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
				<input type="hidden" name="post_type" value="product" />
				<label class="filswc-sr-only" for="<?php echo esc_attr( $input_id ); ?>">
					<?php esc_html_e( 'Search products', 'fast-index-live-search-for-woocommerce' ); ?>
				</label>
				<div class="filswc-input-group">
					<button type="button" class="filswc-overlay-close" hidden data-filswc-overlay-close aria-label="<?php esc_attr_e( 'Close', 'fast-index-live-search-for-woocommerce' ); ?>">
						<?php echo $is_rtl ? '&rarr;' : '&larr;'; ?>
					</button>
					<input
						type="search"
						id="<?php echo esc_attr( $input_id ); ?>"
						name="s"
						class="filswc-input"
						placeholder="<?php echo esc_attr( $atts['placeholder'] ); ?>"
						autocomplete="off"
						spellcheck="false"
						role="combobox"
						aria-autocomplete="list"
						aria-expanded="false"
						aria-controls="<?php echo esc_attr( $listbox_id ); ?>"
						data-filswc-input
					/>
					<span class="filswc-spinner" hidden aria-hidden="true" data-filswc-spinner></span>
					<button type="button" class="filswc-clear-btn" aria-label="<?php esc_attr_e( 'Clear search', 'fast-index-live-search-for-woocommerce' ); ?>" hidden data-filswc-clear>
						&times;
					</button>
					<button type="button" class="filswc-voice-btn" aria-label="<?php esc_attr_e( 'Voice search', 'fast-index-live-search-for-woocommerce' ); ?>" hidden data-filswc-voice>
						<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3Z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" x2="12" y1="19" y2="22"/></svg>
					</button>
					<?php if ( $show_submit ) : ?>
						<button type="submit" class="filswc-submit-btn" aria-label="<?php echo esc_attr( $btn_text ); ?>">
							<?php if ( 'custom_image' === $btn_mode && '' !== $custom_img ) : ?>
								<img src="<?php echo esc_url( $custom_img ); ?>" alt="<?php echo esc_attr( $btn_text ); ?>" class="filswc-btn-custom-img" />
							<?php elseif ( 'text' === $btn_mode ) : ?>
								<span><?php echo esc_html( $btn_text ); ?></span>
							<?php elseif ( 'icon_text' === $btn_mode ) : ?>
								<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
								<span><?php echo esc_html( $btn_text ); ?></span>
							<?php else : ?>
								<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
							<?php endif; ?>
						</button>
					<?php endif; ?>
				</div>
			</form>

			<div
				id="<?php echo esc_attr( $listbox_id ); ?>"
				class="filswc-popover<?php echo $is_rtl ? ' filswc-rtl' : ''; ?>"
				dir="<?php echo $is_rtl ? 'rtl' : 'ltr'; ?>"
				data-list-fit="<?php echo esc_attr( $list_image_fit ); ?>"
				data-details-fit="<?php echo esc_attr( $details_image_fit ); ?>"
				hidden
				data-filswc-popover
			>
				<div class="filswc-results-col" role="listbox" aria-label="<?php esc_attr_e( 'Search results', 'fast-index-live-search-for-woocommerce' ); ?>" data-filswc-results></div>
				<div class="filswc-details-panel" hidden data-filswc-details></div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}