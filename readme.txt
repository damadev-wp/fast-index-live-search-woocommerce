=== Fast Index Live Search for WooCommerce ===
Contributors: l4mdev
Tags: woocommerce, live search, ajax search, fulltext, mysql8, analytics
Requires at least: 6.2
Tested up to: 7.0
Requires PHP: 7.4
WC requires at least: 8.0
WC tested up to: 10.9
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

High-performance live search for WooCommerce catalogs with 100,000+ products using a dedicated MySQL 8 InnoDB FULLTEXT index table, fuzzy matching, synonyms, analytics, and worldwide i18n.

== Description ==

**Fast Index Live Search for WooCommerce** replaces slow `wp_posts` and `wp_postmeta` queries with a dedicated InnoDB FULLTEXT index table (`wp_filswc_index`), delivering instant live search results even on catalogs exceeding 100,000 products.

= Key Features =

* **Dedicated MySQL 8 / InnoDB FULLTEXT Table**: Queries `wp_filswc_index` directly via `/wp-json/filswc/v1/search?q=...` without instantiating `WC_Product` objects during live typing.
* **Fuzzy Matching & Synonyms**: Indexed prefix + Levenshtein typo-tolerance fallback and multi-group synonym expansion optimized for 100,000+ row catalogs.
* **Automatic & Batch Indexing**: Syncs products automatically on create, update, term assignment, trash, and delete, plus a cursor-based AJAX batch indexer (200 products per chunk by default) with progress bar.
* **Search Scope & Fields**: Toggle title, description, short description, SKU, categories, tags, WooCommerce attributes (`pa_*`), custom taxonomies, ACF / custom `postmeta` fields, universal prefix cleaning & priority ordering across all taxonomies, attributes, and meta fields (e.g. `Artista:`, `Sincronizzatore:`), out-of-stock exclusion, and exclusion lists.
* **Autocomplete, Groups & Details Panel**: Configure minimum characters (`1-5`), result limits (`1-50`), matching Categories/Tags/custom taxonomy group chips, browser search history, visible metadata fields, quantity stepper (`- / +`), customizable action button, and a hover Details Panel with enlarged preview.
* **Design, Worldwide Languages & RTL Layout**: Independent Backend & Frontend language switchers across 12 languages (`it_IT`, `en_US`, `es_ES`, `fr_FR`, `de_DE`, `pt_BR`, `nl_NL`, `pl_PL`, `ru_RU`, `ar` RTL, `ja`, `zh_CN`), full RTL CSS layout support, automatic localized UI defaults, Light/Dark presets, full CSS variable color pickers, border radius, max width, loading spinner, mobile fullscreen overlay, darkened backdrop, `wp.media` logo uploader, and pure CSS animations.
* **Quick 302 Keyword Redirects**: Map exact keywords (e.g. `mp3`, `kfn`, `midi`, `mp4`, `cdg`) to target URLs with instant `302` redirects on `init` priority `1`.
* **Built-in Search Analytics**: Tracks completed and submitted searches in `wp_filswc_analytics` with automatic 30-day retention cleanup, inspects critical zero-result queries and top searches, and exports formula-safe CSV reports.

== Installation ==

1. Upload the `fast-index-live-search-for-woocommerce` folder to `/wp-content/plugins/` or upload the ZIP via **Plugins -> Add New -> Upload Plugin**.
2. Activate the plugin through the **Plugins** menu in WordPress (requires WooCommerce).
3. Go to **WooCommerce -> Fast Index Search**.
4. Configure your search scope, design/languages, and redirects, then open the **Quick Redirects & Indexing** tab and click **Index / Update Catalog**.
5. Add the `[filswc_search_bar]` shortcode anywhere or enable **Replace WooCommerce search bar**.

== Frequently Asked Questions ==

= Does this plugin load any external scripts or CDN assets? =
No. All JavaScript, CSS, SVG placeholders, and translation files are bundled locally inside the plugin directory.

= Does live search instantiate WC_Product objects? =
No. All display fields (title, thumbnail URL, price text, short description, categories, tags, permalink, add-to-cart URL) are pre-indexed in `wp_filswc_index`.

== Changelog ==

= 1.2.0 =
* Reorganized Tab 1 (Search & Index) and Tab 2 (Dropdown & Details Panel) with clear logical separation between indexing/search rules and screen display rules.
* Added universal placeholder token templates (`{title}`, `{sku}`, `{price}`, `{short_desc}`, `{categories}`, `{tags}`, `{meta:field}`) with automatic separator cleanup and indexed `meta_values` JSON storage.
* Applied universal prefix indexing, priority ordering, and display-only prefix stripping across all taxonomies (`product_cat`, `product_tag`, custom taxonomies), attributes (`pa_*`), and meta/ACF fields.
* Expanded bundled worldwide translations to 12 languages (adding Russian `ru_RU` and RTL Arabic `ar`) with full RTL styling and one-click/automatic default UI text switching when changing language.
* Added viewport-safe `document.body` popover portaling and 100,000+ catalog / 10,460+ tag indexing optimizations with automatic server resource calibration.

= 1.1.0 =
* Added independent Backend and Frontend language switcher supporting 10 world languages with bundled `.po` and `.l10n.php` translation files (including fallback loader for WordPress 6.2–6.4).
* Added Search Analytics tab (`wp_filswc_analytics`) tracking completed/submitted searches with automatic 30-day cleanup, critical zero-result queries, top searches, CSV export, and reset.
* Added indexed fuzzy typo-tolerance fallback, synonym groups, minimum character threshold, matching Categories/Tags header groups, user search history, Details Panel quantity stepper, Light/Dark presets, border radius, max width, loading preloader, mobile overlay, and darkened backdrop.

= 1.0.0 =
* Initial release with MySQL 8 InnoDB FULLTEXT index table, WooCommerce admin settings, ACF/custom fields indexing, hover Details Panel, live admin preview, quick 302 redirects, and Italian (`it_IT`) translation.
