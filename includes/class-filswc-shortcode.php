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
			: __( 'Cerca nel catalogo prodotti...', 'fast-index-live-search-for-woocommerce' );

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

		$is_rtl = FILSWC_I18n::is_frontend_rtl();

		wp_localize_script(
			'filswc-live-search',
			'filswcConfig',
			array(
				'restUrl'           => esc_url_raw( rest_url( FILSWC_REST::REST_NAMESPACE . FILSWC_REST::REST_ROUTE ) ),
				'analyticsUrl'      => esc_url_raw( rest_url( FILSWC_REST::REST_NAMESPACE . FILSWC_REST::ANALYTICS_ROUTE ) ),
				'placeholderImg'    => esc_url_raw( FILSWC_URL . 'assets/img/placeholder.svg' ),
				'isRtl'             => $is_rtl,
				'debounceMs'        => (int) $settings['debounce_ms'],
				'maxResults'        => (int) $settings['max_results'],
				'minChars'          => max( 1, min( 5, (int) ( $settings['min_chars'] ?? 2 ) ) ),
				'actionBtnText'     => (string) $settings['action_btn_text'],
				'actionBtnBehavior' => (string) $settings['action_btn_behavior'],
				'showPreloader'     => ! empty( $settings['show_preloader'] ),
				'mobileOverlay'     => ! empty( $settings['mobile_overlay'] ),
				'mobileBreakpoint'  => max( 360, min( 1280, (int) ( $settings['mobile_breakpoint'] ?? 768 ) ) ),
				'darkenedBg'        => ! empty( $settings['darkened_background'] ),
				'enableHistory'     => ! empty( $settings['enable_search_history'] ),
				'visibility'        => array(
					'thumb'           => ! empty( $settings['show_thumb'] ),
					'categories'      => ! empty( $settings['show_categories'] ),
					'tags'            => ! empty( $settings['show_tags'] ),
					'groupCategories' => ! empty( $settings['show_group_categories'] ),
					'groupTags'       => ! empty( $settings['show_group_tags'] ),
					'shortDesc'       => ! empty( $settings['show_short_desc'] ),
					'price'           => ! empty( $settings['show_price'] ),
					'sku'             => ! empty( $settings['show_sku'] ),
					'actionBtn'       => ! empty( $settings['show_action_btn'] ),
					'detailsPanel'    => ! empty( $settings['enable_details_panel'] ),
					'detailsQty'      => ! empty( $settings['show_details_qty'] ),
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
					'searching'       => __( 'Ricerca in corso...', 'fast-index-live-search-for-woocommerce' ),
					'noResults'       => (string) $settings['text_no_results'],
					'viewAll'         => (string) $settings['text_view_all'],
					'error'           => __( 'Errore temporaneo nella ricerca. Riprova.', 'fast-index-live-search-for-woocommerce' ),
					'redirectBanner'  => __( 'Vai alla categoria dedicata', 'fast-index-live-search-for-woocommerce' ),
					'redirectCta'     => __( 'Apri collegamento', 'fast-index-live-search-for-woocommerce' ),
					'requesting'      => '...',
					'requested'       => '✓',
					'skuLabel'        => __( 'SKU:', 'fast-index-live-search-for-woocommerce' ),
					'catsLabel'       => __( 'Categorie:', 'fast-index-live-search-for-woocommerce' ),
					'tagsLabel'       => __( 'Tag:', 'fast-index-live-search-for-woocommerce' ),
					'groupCats'       => __( 'CATEGORIE', 'fast-index-live-search-for-woocommerce' ),
					'groupTags'       => __( 'TAG', 'fast-index-live-search-for-woocommerce' ),
					'groupProducts'   => __( 'PRODOTTI', 'fast-index-live-search-for-woocommerce' ),
					'recentSearches'  => __( 'Ricerche recenti', 'fast-index-live-search-for-woocommerce' ),
					'clearHistory'    => __( 'Cancella', 'fast-index-live-search-for-woocommerce' ),
					'closeOverlay'    => __( 'Chiudi', 'fast-index-live-search-for-woocommerce' ),
					'actionBtnLabel'  => FILSWC_I18n::get_default_texts_for_locale( $settings['frontend_language'] )['action_btn_text'],
				),
			)
		);

		$max_width           = absint( $settings['max_form_width'] ?? 0 );
		$border_radius       = max( 0, min( 30, absint( $settings['border_radius'] ?? 10 ) ) );
		$dropdown_max_height = max( 220, min( 900, absint( $settings['dropdown_max_height'] ?? 450 ) ) );
		$image_fit_mode      = ( isset( $settings['image_fit_mode'] ) && 'contain' === $settings['image_fit_mode'] ) ? 'contain' : 'cover';

		$css_vars = array(
			'--filswc-bar-bg:' . $settings['color_bar_bg'],
			'--filswc-bar-text:' . $settings['color_bar_text'],
			'--filswc-search-btn-bg:' . $settings['color_search_btn_bg'],
			'--filswc-search-btn-text:' . $settings['color_search_btn_text'],
			'--filswc-search-btn-hover:' . $settings['color_search_btn_hover'],
			'--filswc-dropdown-bg:' . $settings['color_dropdown_bg'],
			'--filswc-row-hover-bg:' . $settings['color_row_hover_bg'],
			'--filswc-dropdown-text:' . $settings['color_dropdown_text'],
			'--filswc-highlight-text:' . $settings['color_highlight_text'],
			'--filswc-border:' . $settings['color_border'],
			'--filswc-details-bg:' . $settings['color_details_bg'],
			'--filswc-details-text:' . $settings['color_details_text'],
			'--filswc-action-bg:' . $settings['color_action_bg'],
			'--filswc-action-text:' . $settings['color_action_text'],
			'--filswc-action-hover:' . $settings['color_action_hover'],
			'--filswc-radius:' . $border_radius . 'px',
			'--filswc-max-width:' . ( $max_width > 0 ? $max_width . 'px' : '100%' ),
			'--filswc-dropdown-max-height:' . $dropdown_max_height . 'px',
			'--filswc-img-fit:' . $image_fit_mode,
		);

		$show_submit = ! empty( $settings['show_submit_btn'] );
		$btn_mode    = (string) $settings['search_btn_mode'];
		$btn_text    = (string) $settings['search_btn_text'];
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
		$anim_style  = sanitize_key( (string) $settings['animation_style'] );

		ob_start();
		?>
		<div
			class="filswc-wrapper <?php echo esc_attr( $extra_class ); ?><?php echo $is_rtl ? ' filswc-rtl' : ''; ?>"
			dir="<?php echo $is_rtl ? 'rtl' : 'ltr'; ?>"
			style="<?php echo esc_attr( implode( ';', $css_vars ) . ';' ); ?>"
			data-filswc-search
			data-anim="<?php echo esc_attr( $anim_style ); ?>"
		>
			<div class="filswc-backdrop" hidden data-filswc-backdrop></div>
			<form class="filswc-form" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
				<input type="hidden" name="post_type" value="product" />
				<label class="filswc-sr-only" for="<?php echo esc_attr( $input_id ); ?>">
					<?php esc_html_e( 'Cerca prodotti', 'fast-index-live-search-for-woocommerce' ); ?>
				</label>
				<div class="filswc-input-group">
					<button type="button" class="filswc-overlay-close" hidden data-filswc-overlay-close aria-label="<?php esc_attr_e( 'Chiudi', 'fast-index-live-search-for-woocommerce' ); ?>">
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
					<button type="button" class="filswc-clear-btn" aria-label="<?php esc_attr_e( 'Pulisci ricerca', 'fast-index-live-search-for-woocommerce' ); ?>" hidden data-filswc-clear>
						&times;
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
				hidden
				data-filswc-popover
			>
				<div class="filswc-results-col" role="listbox" aria-label="<?php esc_attr_e( 'Risultati ricerca', 'fast-index-live-search-for-woocommerce' ); ?>" data-filswc-results></div>
				<div class="filswc-details-panel" hidden data-filswc-details></div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
