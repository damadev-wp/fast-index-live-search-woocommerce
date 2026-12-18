=== Fast Index Live Search for WooCommerce ===
Contributors: Damadev.wp
Tags: woocommerce, live search, ajax search, fulltext, mysql8, analytics
Donate link: https://ko-fi.com/damadev
Requires at least: 6.2
Tested up to: 7.0
Requires PHP: 7.4
WC requires at least: 8.0
WC tested up to: 10.9
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

High-performance live search for WooCommerce catalogs with 100,000+ products using a dedicated MySQL 8 InnoDB FULLTEXT index table, weighted relevance ranking, fuzzy matching, synonyms, analytics, and worldwide i18n.

== Description ==

**Fast Index Live Search for WooCommerce** replaces slow `wp_posts` and `wp_postmeta` queries with a dedicated InnoDB FULLTEXT index table (`wp_filswc_index`), delivering instant live search results even on catalogs exceeding 100,000 products.

= Key Features =

* **Dedicated MySQL 8 / InnoDB FULLTEXT Table**: Queries `wp_filswc_index` directly via `/wp-json/filswc/v1/search?q=...` without instantiating `WC_Product` objects during live typing.
* **Configurable Field Weights, Fuzzy Matching & Synonyms**: Tune search relevance weights (`Title`, `SKU`, `Tags`, `Categories`, `Short Description`), indexed prefix + Levenshtein typo-tolerance fallback, and multi-group synonym expansion optimized for 100,000+ row catalogs.
* **Automatic & Batch Indexing + Optional Posts/Pages**: Syncs products automatically on create, update, term assignment, trash, and delete, plus a cursor-based AJAX batch indexer. Optionally show matching WordPress blog Posts and Pages (max 4) via a separate lightweight query.
* **Search Scope & Fields**: Toggle title, description, short description, SKU, categories, tags, WooCommerce attributes (`pa_*`), custom taxonomies, ACF / custom `postmeta` fields, universal prefix cleaning & priority ordering across all taxonomies, attributes, and meta fields, out-of-stock exclusion, and exclusion lists.
* **Independent Dropdown List & Hover Details Panel**: Configure Dropdown List and Details Panel independently (image visibility, thumbnail size `28-96 px`, separate `contain`/`cover` image modes, dynamic auto-height Details Panel without clipping `contain` images, max 5 local recent searches, quantity stepper `- / +`, and customizable action button).
* **Design, Voice Search, Custom CSS, Worldwide Languages & RTL Layout**: Independent Backend & Frontend language switchers across 12 languages (`it_IT`, `en_US`, `es_ES`, `fr_FR`, `de_DE`, `pt_BR`, `nl_NL`, `pl_PL`, `ru_RU`, `ar` RTL, `ja`, `zh_CN`), optional client-side Web Speech API voice search button (auto-hidden when unsupported), sanitized Custom CSS textarea, Light/Dark presets, full CSS variable color pickers, and pure CSS animations.
* **Quick 302 Keyword Redirects**: Map exact keywords (e.g. `mp3`, `kfn`, `midi`, `mp4`, `cdg`) to target URLs with instant `302` redirects on `init` priority `1`.
* **Built-in Search Analytics**: Tracks completed and submitted searches in `wp_filswc_analytics` with automatic 30-day retention cleanup, highlights zero-result queries with interactive filtering and quick jump to Tab 1 Synonyms, and exports formula-safe CSV reports.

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

== Support / Donations ==

If Fast Index Live Search for WooCommerce helps you, you can support its maintenance and future updates on [Ko-fi](https://ko-fi.com/damadev).

== Changelog ==

= 1.3.0 =
* Separated Dropdown List and Hover Details Panel settings completely (`list_show_*`, `list_image_fit`, `list_image_size`, `details_show_*`, `details_image_fit`, `details_image_max_height`), fixed `contain` image clipping, and made the Details Panel dynamically size to its content (`align-self: flex-start; height: auto;`).
* Added configurable relevance weights (`weight_title`, `weight_sku`, `weight_tags`, `weight_categories`, `weight_short_desc`) across FULLTEXT and fuzzy fallback ranking.
* Added optional lightweight WordPress Posts (`show_posts`) and Pages (`show_pages`) sections at the bottom of the dropdown.
* Added optional client-side Web Speech API voice search (`enable_voice_search`) and sanitized Custom CSS (`custom_css`) output once via `wp_add_inline_style`.
* Capped `localStorage` recent searches to 5 items opening reliably on `focus`/`click`, and added Tab 5 zero-result KPI card, row highlighting, `All` / `Zero results only` filter, and quick link to Tab 1 Synonyms.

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
