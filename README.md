# Trusted Shops Easy Integration for WooCommerce

The Trusted Shops Easy Integration Plugin offers a smooth integration of the Trusted Shops products in WooCommerce.

### Plugin architecture

The plugin main files are located in the `src` directory. Assets, e.g. the base layer TypeScript implementation is stored in the `assets` directory.
Webpack is used to compile the base layer TypeScript file. To install and use, first install the npm dependencies:

```
npm install
npm run-script dev
```

PHP unit tests, which run via docker, are located in the `tests/unit-tests` directory. To run them locally via docker:

```
npm run-script phpunit
```

#### Hooks

All frontend-related hooks, e.g. to output Trustbadge, Trustcard and Widgets are managed in `src/Hooks.php`. External assets (e.g. the TS widgets script) are lazy-enqueued
via the [WordPress script API](https://developer.wordpress.org/reference/functions/wp_enqueue_script/) as soon as a widget is rendered.

For each widget position (e.g. `product_title`) a custom hooks is placed, e.g. `ts_easy_integration_single_product_title_widgets`. This way users may easily customize where/when
to output widgets by attaching custom scripts to it or removing the default logic to output the widget.

To render a widget, 2 templates exist:

1. `templates/widgets/product-widget.php` is used for product-related widgets.
2. `templates/widgets/service-widget.php` is used for service widgets.

### Overriding templates

Templates may be overridden in a (child-) theme. Overriding the `templates/widgets/product-widget.php` template in your theme 
by placing the original file in the following directory: `my-child-theme/woocommerce/widgets/product-widget.php`.

### Checkout widgets

Widgets assigned to the `Checkout confirmation` location (e.g. the Trusted Checkout widget) are placed right below the order submit button:

* Classic (shortcode) checkout: via the `woocommerce_checkout_order_review` hook (priority 50). The hook name may be adjusted by using the `ts_easy_integration_hook_name` filter (location `checkout`).
* Checkout block: attached after the `woocommerce/checkout-actions-block` inner block. Use the `ts_easy_integration_checkout_block_anchor` filter to choose another inner block and/or position, e.g. to place the widgets below the order summary:

```php
add_filter( 'ts_easy_integration_checkout_block_anchor', function( $anchor ) {
    return array(
        'block'    => 'woocommerce/checkout-order-summary-block',
        'position' => 'after', // or before
    );
} );
```

In case Germanized replaces the checkout block submit button with its own button (placed within the order summary), the widgets are moved right after the Germanized button. This only applies to the default anchor.

The widgets are rendered via the `ts_easy_integration_checkout_widgets` hook.

### Trustcard

The Trustcard is placed by using the `woocommerce_thankyou` hook. The template `templates/checkout/trustcard.php` contains the content.

### Product attributes

#### Brand

WooCommerce does by default not provide a global brand attribute/setting for products. The `Package::get_product_brand()` method determines 
the brand for a certain product. By default, the logic searches for an attribute stored within the product data matching the keyword `Brand` (or a translated version of it). 
One might easily adjust the brand attribute name by using the filter `ts_easy_integration_product_brand_attribute_name`. E.g.:

```php
add_filter( 'ts_easy_integration_product_brand_attribute_name', function( $attribute_name, $product ) {
    // Maybe adjust the $attribute_name based on the WC_Product $product
    return $attribute_name;
}, 10, 2 );
```

Additionally the filter `ts_easy_integration_product_brand` is provided which allows filtering the actual brand per product.

```php
add_filter( 'ts_easy_integration_product_brand', function( $brand, $product ) {
    // Maybe adjust the $brand based on the WC_Product $product
    return $brand;
}, 10, 2 );
```

#### GTIN, MPN, SKU

The plugin uses product identifiers, which might not be provided by the Woo core (e.g. GTIN, MPN) for widgets, order exports and the Trustcard.
GTIN and MPN fields are provided through the WooCommerce edit product panel and stored as meta data, using the `meta_key` `_ts_gtin` and `_ts_mpn`.

Similar to the brand attribute, `Package::get_product_gtin()`, `Package::get_product_mpn()` and `Package::get_product_sku()` are used to retrieve the data.
Filters exist to adjust the attributes:

* `ts_easy_integration_product_gtin`
* `ts_easy_integration_product_mpn`
* `ts_easy_integration_product_sku`

Example filter-usage to adjust the GTIN:

```php
add_filter( 'ts_easy_integration_product_gtin', function( $gtin, $product ) {
    // Maybe adjust the $gtin based on the WC_Product $product
    return $gtin;
}, 10, 2 );
```

### Shortcodes

This plugins registers the `ts_widget` [shortcode](https://codex.wordpress.org/Shortcode_API) which may be used to
output a certain widget (with an ID) at a custom location, e.g. in a page, post etc. E.g.:

`[ts_widget id="{widget_id}" product_identifier="{product_identifier}"]`

* `{widget_id}` The ID of the widget, see the widgets panel for details.
* `{product_identifier}` Product identifier type (e.g. sku, mpn, gtin) in case this is a product-related widget.

Please be aware that product-related widgets will only work if the global `$product` variable is set and valid, e.g. on single product pages.

The `ts_trstd_login` shortcode outputs the #trstd login element at a custom location, e.g. `[ts_trstd_login]`. The element is only rendered in case
#trstd login is enabled for the current channel. Alternatively, place the `ts-easy-integration/trstd-login` block within your (block theme) header or
call `do_action( 'ts_easy_integration_trstd_login' );` within your (classic) theme. Automatic placement within block theme headers may be disabled via the
`ts_easy_integration_trstd_login_auto_insert` filter.

### Translations

The POT file is generated via WP-CLI (Poedit is not able to parse `block.json` and the built block script). Run `npm run build` first so that the strings
of `dist/blocks/trstd-login/index.js` are included:

```
wp i18n make-pot . i18n/languages/trusted-shops-easy-integration-for-woocommerce.pot --exclude=vendor,node_modules,build,tests,release
wp i18n make-json i18n/languages --no-purge
```

`make-json` creates the JSON translation files for the block editor script. Re-run it whenever the block script strings change.

### Secrets Storage

The secrets (Client ID, Client secret) are stored as encrypted values in the `wp_options` table. The `src/SecretsHelper.php` file contains the 
encryption/decryption logic, using PHP's built-in `sodium_crypto_secretbox`. The encryption key is automagically placed in the [wp-config.php](https://wordpress.org/support/article/editing-wp-config-php/) file
upon installation. In case the encryption key is missing or could not be placed, a warning is being displayed, containing a random key to be inserted manually by the shop owner.

### Order Export

The order export feature, located in `src/OrderExporter.php` is using the [`WC_CSV_Batch_Exporter`](https://github.com/woocommerce/woocommerce/blob/trunk/plugins/woocommerce/includes/export/abstract-wc-csv-batch-exporter.php) as a base class to create a custom CSV export.

### Translation

WordPress Plugins use gettext to [translate strings](https://developer.wordpress.org/plugins/internationalization/how-to-internationalize-your-plugin/). Some strings located in PHP files are translated
via language files provided in `i18n/languages`. Additionally translations may/should be provided via the [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/trusted-shops-easy-integration-for-woocommerce/) GUI. The
readme file, responsible for formatting the [repository main page](https://wordpress.org/plugins/trusted-shops-easy-integration-for-woocommerce/), may be translated via this GUI.

### WPML

The plugin is compatible with WPML. In case WPML is activate, one sales channels per language is automatically registered. The compatibility script
is located at `src/Compatibility/WPML.php`. The script uses the available filter `ts_sales_channels` to register sales channels. Furthermore the compatibility
script filters the orders to be exported by the order export feature based on the order language.

### Enable QA-mode

To enable QA-mode (loads assets from QA instead of live servers), define the constant `TS_EASY_INTEGRATION_IS_DEBUG_MODE` and set it to `true` in your wp-config.php:

```php
define( 'TS_EASY_INTEGRATION_IS_DEBUG_MODE', true );
```

### Deployment

Releases are created and deployed via GitHub Actions (Actions tab of the repository). Deploying a new version works in two steps:
the GitHub release is created first, the wordpress.org deployment is triggered separately afterwards.

#### 1. Prepare the version

Bump the version in the following files (`bin/bump-version.sh -v {version}` updates the plugin header, `package.json` and `src/Package.php` for you, the version is used exactly as passed, e.g. `2.2.0-beta` or `2.2.0` to finalize a pre-release):

1. `trusted-shops-easy-integration-for-woocommerce.php`
2. `src/Package.php`
3. Update the stable tag in `readme.txt` and provide a changelog

Commit and push the changes to the branch you want to release from (usually `main`).

#### 2. Create the GitHub release

Run the **Release (GitHub)** workflow (`.github/workflows/release.yml`) with:

* `version` - the version to release, e.g. `2.1.1`. Must match the version in the plugin header. Optional: falls back to the current version (plugin header) in case it has not been released yet (or `force` is set). Versions containing a `-` (e.g. `2.2.0-beta`) are published as pre-release.
* `branch` - the branch to release from (defaults to `main`).
* `force` - rebuild a version that has already been released. The existing GitHub release and tag are deleted after the build succeeded and created again.

The workflow installs the composer (no-dev) and npm dependencies, runs the JS build, lints all shipped PHP files against PHP 7.4,
creates a build commit (including `vendor/` and `dist/`) tagged as `v{version}` and creates the GitHub release with the
distributable `trusted-shops-easy-integration-for-woocommerce.zip` attached. Files excluded from the zip are listed in `.distignore`.
wordpress.org is not touched by this workflow.

#### 3. Deploy to wordpress.org

Run the **Deploy to wordpress.org** workflow (`.github/workflows/deploy-wporg.yml`) with the release tag, e.g. `v2.1.1`, and one of the following modes.
The tag is optional: if left empty, the latest published GitHub release (no drafts or pre-releases) is used. For `release` and `tag-only` the run fails early
in case that version has already been deployed (`tags/{version}` exists in SVN).


* `release` - syncs the release zip to `trunk`, copies `trunk` to `tags/{version}` and syncs `.wordpress-org/` to `assets`.
* `tag-only` - only creates `tags/{version}` from the release zip (e.g. for backports). Optionally updates the `Stable tag` in `trunk/readme.txt`.
* `assets-only` - syncs `.wordpress-org/` (of the given tag or branch) to `assets`. Optionally syncs `readme.txt` to `trunk` and the current stable tag.

Use the `dry_run` option to prepare everything and review the pending SVN changes in the run summary without committing.

The SVN username is read from the `SVN_USERNAME` secret of the `wordpress-org` environment (Settings -> Environments -> wordpress-org). The SVN password is not stored in GitHub -
generate a fresh SVN password (wordpress.org profile -> Account & Security), pass it as `svn_password` input and revoke it after the deployment.
