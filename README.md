# Fast Index Live Search for WooCommerce

High-performance live search for WooCommerce catalogs with 100,000+ products using a dedicated MySQL 8 InnoDB FULLTEXT index table, weighted relevance ranking, fuzzy matching, synonyms, analytics, and worldwide i18n.

- **Author:** DaMa Dev (`damadev`)
- **Version:** 1.3.0
- **Requires:** WordPress 6.2+, WooCommerce 8.0+, PHP 7.4+
- **Tested up to:** WordPress 7.2, WooCommerce 10.9
- **License:** GPLv2 or later

## Key Features

- **Dedicated MySQL 8 / InnoDB FULLTEXT Table:** Queries `wp_filswc_index` directly via `/wp-json/filswc/v1/search?q=...` without instantiating `WC_Product` objects during live typing.
- **Configurable Field Weights, Fuzzy Matching & Synonyms:** Tune relevance weights (`Title`, `SKU`, `Tags`, `Categories`, `Short Description`, `Full Description`, `Meta / Attributes`), indexed prefix + Levenshtein typo-tolerance fallback, and multi-group synonym expansion.
- **Automatic & Batch Indexing + Optional Posts/Pages:** Syncs products automatically on create, update, term assignment, trash, and delete, plus a cursor-based AJAX batch indexer and optional lightweight Posts/Pages results (max 4).
- **Search Scope & Fields:** Toggle title, description, short description, SKU, categories, tags, WooCommerce attributes (`pa_*`), custom taxonomies, ACF / custom `postmeta` fields, prefix cleaning, priority ordering, and out-of-stock exclusion.
- **Independent Dropdown List & Hover Details Panel:** Separate settings for image visibility, thumbnail size (`28–96 px`), `contain`/`cover` modes, dynamic auto-height Details Panel, up to 5 local recent searches, quantity stepper (`- / +`), and customizable action button.
- **Design, Voice Search, Custom CSS & 12 Languages (incl. RTL):** Independent Backend & Frontend language switchers (`it_IT`, `en_US`, `es_ES`, `fr_FR`, `de_DE`, `pt_BR`, `nl_NL`, `pl_PL`, `ru_RU`, `ar` RTL, `ja`, `zh_CN`), optional Web Speech API voice search, sanitized Custom CSS, and Light/Dark presets.
- **Quick 302 Keyword Redirects:** Map exact keywords (e.g. `mp3`, `kfn`, `midi`, `mp4`, `cdg`) to target URLs with instant `302` redirects.
- **Built-in Search Analytics:** Tracks searches in `wp_filswc_analytics` with 30-day automatic cleanup, zero-result KPI highlighting, filtering, quick jump to Synonyms, and formula-safe CSV export.

## Architecture & Usage

- **Shortcode:** `[filswc_search_bar]`
- **REST Endpoint:** `GET /wp-json/filswc/v1/search?q=...`
- **Database Tables:** `wp_filswc_index` (InnoDB FULLTEXT index) and `wp_filswc_analytics` (search telemetry)
- **Translations:** Bundled `.pot`, `.po`, `.mo`, and `.l10n.php` files across 12 locales.

## Installation

1. Upload the `fast-index-live-search-for-woocommerce` folder to `/wp-content/plugins/` or upload the ZIP via **Plugins -> Add New -> Upload Plugin**.
2. Activate the plugin through the **Plugins** menu in WordPress (requires WooCommerce).
3. Go to **WooCommerce -> Fast Index Search**.
4. Configure your search scope, design/languages, and redirects, then open **Quick Redirects & Indexing** and click **Index / Update Catalog**.
5. Add the `[filswc_search_bar]` shortcode anywhere or enable **Replace WooCommerce search bar**.

## Quality & Release Notes

- Validated locally with WordPress Plugin Check (`0` errors across General, Plugin Repo, Security, Performance, and Accessibility checks).
- See [`readme.txt`](./readme.txt) for the full WordPress.org changelog (`1.3.0`, `1.2.0`, `1.1.0`, `1.0.0`).

## Support / Donations

If Fast Index Live Search for WooCommerce helps you, you can support its maintenance and future updates on [Ko-fi](https://ko-fi.com/damadev).

The plugin remains free and open source — any contribution is appreciated!
