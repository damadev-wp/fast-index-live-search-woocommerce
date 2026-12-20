<?php
/**
 * Multi-language manager for Fast Index Live Search for WooCommerce.
 *
 * Supports independent Backend (wp-admin) and Frontend (search bar) language
 * overrides across supported world languages using WordPress plugin text-domain
 * scoping and bundled .l10n.php translation arrays (compatible with PHP 7.4
 * and older WordPress versions where native .l10n.php loading is unavailable).
 *
 * @package Fast_Index_Live_Search_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FILSWC_I18n {

	/**
	 * Cached compiled translation tables by locale.
	 *
	 * @var array<string, array<string, string>>
	 */
	private static $loaded_tables = array();

	/**
	 * Cached language preferences loaded strictly inside init.
	 *
	 * @var array{admin: string, frontend: string}|null
	 */
	private static $lang_prefs = null;

	/**
	 * Re-entrancy guard preventing recursive gettext filter invocation.
	 *
	 * @var bool
	 */
	private static $is_filtering = false;

	/**
	 * Returns supported locales and human-readable labels.
	 *
	 * @param bool $translate Whether to translate the 'auto' label (safe only after init).
	 * @return array<string, string>
	 */
	public static function get_supported_languages( $translate = true ) {
		$auto_label = ( $translate && did_action( 'init' ) )
			? __( 'Automatic (WordPress site language)', 'fast-index-live-search-for-woocommerce' )
			: 'Automatic (WordPress site language)';

		return array(
			'auto'  => $auto_label,
			'it_IT' => 'Italiano (it_IT)',
			'en_US' => 'English (en_US)',
			'es_ES' => 'Español (es_ES)',
			'fr_FR' => 'Français (fr_FR)',
			'de_DE' => 'Deutsch (de_DE)',
			'pt_BR' => 'Português (pt_BR)',
			'nl_NL' => 'Nederlands (nl_NL)',
			'pl_PL' => 'Polski (pl_PL)',
			'ru_RU' => 'Русский (ru_RU)',
			'ar'    => 'العربية (ar)',
			'ja'    => '日本語 (ja)',
			'zh_CN' => '简体中文 (zh_CN)',
		);
	}

	/**
	 * Resolves a language selector value ('auto' or explicit locale) into a canonical plugin locale code.
	 *
	 * @param string $choice Selector value ('auto' or locale).
	 * @return string
	 */
	public static function resolve_locale( $choice ) {
		$raw = ( '' === $choice || 'auto' === $choice )
			? ( function_exists( 'determine_locale' ) ? determine_locale() : get_locale() )
			: (string) $choice;

		$raw = (string) preg_replace( '/[^a-zA-Z0-9_]/', '', $raw );
		if ( '' === $raw ) {
			return 'en_US';
		}

		$supported = array_keys( self::get_supported_languages( false ) );
		if ( in_array( $raw, $supported, true ) && 'auto' !== $raw ) {
			return $raw;
		}

		$low = strtolower( $raw );
		if ( 0 === strpos( $low, 'it' ) ) {
			return 'it_IT';
		}
		if ( 0 === strpos( $low, 'en' ) ) {
			return 'en_US';
		}
		if ( 0 === strpos( $low, 'es' ) ) {
			return 'es_ES';
		}
		if ( 0 === strpos( $low, 'fr' ) ) {
			return 'fr_FR';
		}
		if ( 0 === strpos( $low, 'de' ) ) {
			return 'de_DE';
		}
		if ( 0 === strpos( $low, 'pt' ) ) {
			return 'pt_BR';
		}
		if ( 0 === strpos( $low, 'nl' ) ) {
			return 'nl_NL';
		}
		if ( 0 === strpos( $low, 'pl' ) ) {
			return 'pl_PL';
		}
		if ( 0 === strpos( $low, 'ru' ) ) {
			return 'ru_RU';
		}
		if ( 'ar' === $low || 0 === strpos( $low, 'ar_' ) ) {
			return 'ar';
		}
		if ( 0 === strpos( $low, 'ja' ) ) {
			return 'ja';
		}
		if ( 0 === strpos( $low, 'zh' ) ) {
			return 'zh_CN';
		}

		return $raw;
	}

	/**
	 * Loads raw language preferences without calling filswc_get_settings(), filswc_get_default_settings(),
	 * wp_parse_args(), or __().
	 *
	 * @return array{admin: string, frontend: string}
	 */
	private static function get_lang_prefs() {
		if ( null !== self::$lang_prefs ) {
			return self::$lang_prefs;
		}

		$raw = function_exists( 'get_option' ) ? get_option( FILSWC_OPTION_SETTINGS, array() ) : array();
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}

		self::$lang_prefs = array(
			'admin'    => isset( $raw['admin_language'] ) ? (string) $raw['admin_language'] : 'auto',
			'frontend' => isset( $raw['frontend_language'] ) ? (string) $raw['frontend_language'] : 'auto',
		);

		return self::$lang_prefs;
	}

	/**
	 * Clears cached language preferences when plugin settings are updated.
	 */
	public static function reset_lang_prefs_cache() {
		self::$lang_prefs = null;
	}

	/**
	 * Registers text-domain translation override hooks inside init.
	 */
	public static function init() {
		self::get_lang_prefs();
		add_action( 'update_option_' . FILSWC_OPTION_SETTINGS, array( __CLASS__, 'reset_lang_prefs_cache' ) );
		add_filter( 'plugin_locale', array( __CLASS__, 'filter_plugin_locale' ), 10, 2 );
		add_filter( 'gettext_' . FILSWC_TEXT_DOMAIN, array( __CLASS__, 'filter_gettext' ), 10, 3 );
		add_filter( 'gettext_with_context_' . FILSWC_TEXT_DOMAIN, array( __CLASS__, 'filter_gettext_context' ), 10, 4 );
	}

	/**
	 * Returns the resolved Admin (Backend) locale.
	 *
	 * @return string
	 */
	public static function get_admin_locale() {
		$prefs = self::get_lang_prefs();
		return self::resolve_locale( $prefs['admin'] );
	}

	/**
	 * Returns the resolved Frontend (Search Bar) locale.
	 *
	 * @return string
	 */
	public static function get_frontend_locale() {
		$prefs = self::get_lang_prefs();
		return self::resolve_locale( $prefs['frontend'] );
	}

	/**
	 * Checks whether a locale uses Right-to-Left (RTL) script direction.
	 *
	 * @param string $locale Locale code.
	 * @return bool
	 */
	public static function is_rtl_locale( $locale ) {
		$resolved = self::resolve_locale( $locale );
		$low      = strtolower( $resolved );
		foreach ( array( 'ar', 'he', 'fa', 'ur', 'ps', 'sd', 'ug' ) as $rtl_prefix ) {
			if ( $low === $rtl_prefix || 0 === strpos( $low, $rtl_prefix . '_' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the active plugin admin locale is RTL.
	 *
	 * @return bool
	 */
	public static function is_admin_rtl() {
		return self::is_rtl_locale( self::get_admin_locale() );
	}

	/**
	 * Whether the active plugin frontend search locale is RTL.
	 *
	 * @return bool
	 */
	public static function is_frontend_rtl() {
		return self::is_rtl_locale( self::get_frontend_locale() );
	}

	/**
	 * Returns canonical default UI strings for all supported locales.
	 * Used to switch untouched UI texts cleanly when frontend language changes.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function get_default_texts_map() {
		return array(
			'it_IT' => array(
				'search_placeholder' => 'Cerca nel catalogo prodotti...',
				'text_no_results'    => 'Nessun prodotto trovato.',
				'text_view_all'      => 'Vedi tutti i risultati',
				'action_btn_text'    => 'Richiedi',
				'search_btn_text'    => 'Cerca',
			),
			'en_US' => array(
				'search_placeholder' => 'Search product catalog...',
				'text_no_results'    => 'No products found.',
				'text_view_all'      => 'View all results',
				'action_btn_text'    => 'Request',
				'search_btn_text'    => 'Search',
			),
			'es_ES' => array(
				'search_placeholder' => 'Buscar en el catálogo de productos...',
				'text_no_results'    => 'No se encontraron productos.',
				'text_view_all'      => 'Ver todos los resultados',
				'action_btn_text'    => 'Solicitar',
				'search_btn_text'    => 'Buscar',
			),
			'fr_FR' => array(
				'search_placeholder' => 'Rechercher dans le catalogue...',
				'text_no_results'    => 'Aucun produit trouvé.',
				'text_view_all'      => 'Voir tous les résultats',
				'action_btn_text'    => 'Demander',
				'search_btn_text'    => 'Rechercher',
			),
			'de_DE' => array(
				'search_placeholder' => 'Produktkatalog durchsuchen...',
				'text_no_results'    => 'Keine Produkte gefunden.',
				'text_view_all'      => 'Alle Ergebnisse anzeigen',
				'action_btn_text'    => 'Anfragen',
				'search_btn_text'    => 'Suchen',
			),
			'pt_BR' => array(
				'search_placeholder' => 'Pesquisar no catálogo de produtos...',
				'text_no_results'    => 'Nenhum produto encontrado.',
				'text_view_all'      => 'Ver todos os resultados',
				'action_btn_text'    => 'Solicitar',
				'search_btn_text'    => 'Pesquisar',
			),
			'nl_NL' => array(
				'search_placeholder' => 'Zoek in de productcatalogus...',
				'text_no_results'    => 'Geen producten gevonden.',
				'text_view_all'      => 'Alle resultaten bekijken',
				'action_btn_text'    => 'Aanvragen',
				'search_btn_text'    => 'Zoeken',
			),
			'pl_PL' => array(
				'search_placeholder' => 'Szukaj w katalogu produktów...',
				'text_no_results'    => 'Nie znaleziono produktów.',
				'text_view_all'      => 'Zobacz wszystkie wyniki',
				'action_btn_text'    => 'Zamów',
				'search_btn_text'    => 'Szukaj',
			),
			'ru_RU' => array(
				'search_placeholder' => 'Поиск в каталоге товаров...',
				'text_no_results'    => 'Товары не найдены.',
				'text_view_all'      => 'Показать все результаты',
				'action_btn_text'    => 'Запросить',
				'search_btn_text'    => 'Найти',
			),
			'ar'    => array(
				'search_placeholder' => 'ابحث في كتالوج المنتجات...',
				'text_no_results'    => 'لم يتم العثور على منتجات.',
				'text_view_all'      => 'عرض جميع النتائج',
				'action_btn_text'    => 'طلب',
				'search_btn_text'    => 'بحث',
			),
			'ja'    => array(
				'search_placeholder' => '商品カタログを検索...',
				'text_no_results'    => '商品が見つかりませんでした。',
				'text_view_all'      => 'すべての結果を表示',
				'action_btn_text'    => 'リクエスト',
				'search_btn_text'    => '検索',
			),
			'zh_CN' => array(
				'search_placeholder' => '搜索产品目录...',
				'text_no_results'    => '未找到相关产品。',
				'text_view_all'      => '查看全部结果',
				'action_btn_text'    => '申请',
				'search_btn_text'    => '搜索',
			),
		);
	}

	/**
	 * Returns canonical default UI strings for a specific locale (falls back to en_US if unknown).
	 *
	 * @param string $locale Target locale or 'auto'.
	 * @return array<string, string>
	 */
	public static function get_default_texts_for_locale( $locale ) {
		$resolved = self::resolve_locale( $locale );
		$map      = self::get_default_texts_map();
		if ( isset( $map[ $resolved ] ) ) {
			return $map[ $resolved ];
		}
		return $map['en_US'];
	}

	/**
	 * Checks whether a saved setting value equals an untouched default text in ANY supported locale.
	 *
	 * @param string $key   Setting key (search_placeholder, text_no_results, text_view_all, action_btn_text, search_btn_text).
	 * @param string $value Stored or submitted setting value.
	 * @return bool
	 */
	public static function is_known_default_text( $key, $value ) {
		$trimmed = trim( (string) $value );
		if ( '' === $trimmed ) {
			return true;
		}
		foreach ( self::get_default_texts_map() as $locale_texts ) {
			if ( isset( $locale_texts[ $key ] ) && trim( $locale_texts[ $key ] ) === $trimmed ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Resolves active locale for plugin context (admin vs frontend).
	 *
	 * @return string
	 */
	public static function get_active_locale() {
		$is_admin_ctx = function_exists( 'is_admin' ) && is_admin() && ( ! function_exists( 'wp_doing_ajax' ) || ! wp_doing_ajax() );
		return $is_admin_ctx ? self::get_admin_locale() : self::get_frontend_locale();
	}

	/**
	 * Filters plugin_locale when this plugin's text-domain is loaded.
	 *
	 * @param string $locale Original locale.
	 * @param string $domain Text domain.
	 * @return string
	 */
	public static function filter_plugin_locale( $locale, $domain ) {
		if ( FILSWC_TEXT_DOMAIN !== $domain || ! did_action( 'init' ) ) {
			return $locale;
		}
		return self::get_active_locale();
	}

	/**
	 * Filters translated strings strictly for this plugin's text domain.
	 * Also acts as a safe fallback for WordPress 6.2-6.4 when .mo files are absent.
	 *
	 * @param string $translation Translated string.
	 * @param string $text        Original string.
	 * @param string $domain      Text domain.
	 * @return string
	 */
	public static function filter_gettext( $translation, $text, $domain ) {
		if ( self::$is_filtering || FILSWC_TEXT_DOMAIN !== $domain || ! did_action( 'init' ) ) {
			return $translation;
		}

		self::$is_filtering = true;

		$prefs        = self::get_lang_prefs();
		$is_admin_ctx = function_exists( 'is_admin' ) && is_admin() && ( ! function_exists( 'wp_doing_ajax' ) || ! wp_doing_ajax() );
		$choice       = $is_admin_ctx ? $prefs['admin'] : $prefs['frontend'];

		if ( 'auto' === $choice || '' === $choice ) {
			// If WordPress already loaded a translation matching the resolved locale, keep it.
			if ( $translation !== $text ) {
				self::$is_filtering = false;
				return $translation;
			}
			$resolved_locale    = self::resolve_locale( 'auto' );
			$table              = self::get_locale_table( $resolved_locale );
			self::$is_filtering = false;
			if ( isset( $table[ $text ] ) && '' !== $table[ $text ] ) {
				return $table[ $text ];
			}
			return $translation;
		}

		$resolved_choice    = self::resolve_locale( $choice );
		$table              = self::get_locale_table( $resolved_choice );
		self::$is_filtering = false;

		if ( isset( $table[ $text ] ) && '' !== $table[ $text ] ) {
			return $table[ $text ];
		}

		// When English (source locale) is explicitly selected, return the source string.
		if ( 'en_US' === $resolved_choice ) {
			return $text;
		}

		return $translation;
	}

	/**
	 * Filters contextual strings strictly for this plugin's text domain.
	 *
	 * @param string $translation Translated string.
	 * @param string $text        Original string.
	 * @param string $context     Context.
	 * @param string $domain      Text domain.
	 * @return string
	 */
	public static function filter_gettext_context( $translation, $text, $context, $domain ) {
		unset( $context );
		return self::filter_gettext( $translation, $text, $domain );
	}

	/**
	 * Loads bundled .l10n.php message table for a given locale with safe file checks.
	 * Supports short-locale fallback (e.g. 'es' -> 'es_ES', 'ru' -> 'ru_RU', 'ar_SA' -> 'ar').
	 *
	 * @param string $locale Locale code.
	 * @return array<string, string>
	 */
	public static function get_locale_table( $locale ) {
		$locale = (string) preg_replace( '/[^a-zA-Z0-9_]/', '', (string) $locale );
		if ( '' === $locale ) {
			return array();
		}

		if ( isset( self::$loaded_tables[ $locale ] ) ) {
			return self::$loaded_tables[ $locale ];
		}

		$canonical  = self::resolve_locale( $locale );
		$candidates = array_values( array_unique( array( $locale, $canonical ) ) );
		$allowed    = array_keys( self::get_supported_languages( false ) );

		foreach ( $candidates as $cand ) {
			if ( 'auto' === $cand || ! in_array( $cand, $allowed, true ) ) {
				continue;
			}
			$file = FILSWC_DIR . 'languages/' . FILSWC_TEXT_DOMAIN . '-' . $cand . '.l10n.php';
			if ( file_exists( $file ) && is_readable( $file ) ) {
				$data = include $file;
				if ( is_array( $data ) && isset( $data['messages'] ) && is_array( $data['messages'] ) ) {
					self::$loaded_tables[ $locale ] = $data['messages'];
					return self::$loaded_tables[ $locale ];
				}
			}
		}

		self::$loaded_tables[ $locale ] = array();
		return array();
	}
}