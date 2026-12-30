=== NapoleonAI Fixed Currency Prices for WooCommerce ===
Contributors: napoleonai
Tags: woocommerce, pricing, currency
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.6.6
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Set fixed prices per currency for WooCommerce products and variations, with exchange-rate fallback for other prices.

== Description ==

NapoleonAI Fixed Currency Prices for WooCommerce solves one specific problem: in a WooCommerce multi-currency store, let selected products use fixed prices while other products continue to use exchange-rate conversion.

Editors enter fixed prices for each non-base currency in the Fixed Prices (Napoficu) panel on the product edit screen; each variation of a variable product can also have its own fixed prices. The panel does not show an input for the current base currency (with the base currency the plugin passes through the original WooCommerce price untouched), and it does not delete base-currency keys that may already exist in stored data. When a visitor uses a non-base currency, if a valid fixed price is set for that product or variation in that currency, the fixed price is shown as the final price and no sale strikethrough is displayed; if the fixed price is empty, invalid, or missing, the plugin falls back to the original WooCommerce price and lets other plugins handle exchange-rate conversion and real sale prices.

Feedback / Support contact: dylanlian9@gmail.com

Compatible with Multi Currency for WooCommerce by VillaTheme (commonly known as CURCY). This plugin is not affiliated with VillaTheme or WPML's WooCommerce Multilingual & Multicurrency.

When used alongside CURCY (Multi Currency for WooCommerce by VillaTheme), this plugin runs its price filter at priority 100, later than the priority 99 commonly used by currency plugins, so the fixed price overrides a second exchange-rate conversion; products without a fixed price keep the currency plugin's conversion and sale results entirely.

The price range and variation switching display of variable products rely on WooCommerce's `woocommerce_variation_prices` filter. This plugin overrides the matching variation prices with fixed prices at priority 100 of that filter and syncs the sale price to match the fixed price. The parent price of a variable product is taken from the lowest valid fixed price among visible variations, so the Store API top-level `price` and `price_range` stay consistent, and when there is no real sale the `sale_price` is not higher than the regular price.

The plugin does not modify the base currency setting, does not fetch exchange rates, and does not provide a separate settings page.

== Installation ==

1. Upload the plugin directory to `/wp-content/plugins/napoleonai-fixed-currency-prices/`, or upload the package from the Plugins screen in WordPress admin.
2. Activate NapoleonAI Fixed Currency Prices for WooCommerce in the plugin list (WooCommerce must be active).
3. Edit a product, fill in fixed prices for each currency in the Fixed Prices (Napoficu) panel on the right, and save.

== Frequently Asked Questions ==

= Do I need a multi-currency plugin? =

This plugin only returns fixed prices for the specified currency; it does not switch currencies or fetch exchange rates. Whether to install a multi-currency plugin depends on your store's exchange-rate needs; this plugin neither depends on nor bundles any multi-currency plugin.

= Which multi-currency plugins is this plugin compatible with? =

It is designed to coexist with currency plugins that convert prices through WooCommerce price filters. It has been verified alongside Multi Currency for WooCommerce by VillaTheme (commonly known as CURCY), where it runs at priority 100 so fixed prices override the converted price. It is not affiliated with VillaTheme or WPML's WooCommerce Multilingual & Multicurrency, and it does not bundle or require either plugin.

= What happens when a fixed price is left empty? =

A currency left empty is not saved. When the front end uses that currency, the plugin falls back to the original WooCommerce price, never returns 0 or an empty value, and leaves exchange-rate conversion to other mechanisms.

= Are variable products supported? =

Yes. Variations can use their own fixed prices; when none is set, the parent product's fixed price is used automatically, and if the parent has none either, the original price is used. The Fixed Prices (Napoficu) fields in the variation editing area do not show the base currency.

= Does it affect sale prices? =

It is handled in layers: for a non-base currency with a valid fixed price, the fixed price is the final price, the plugin clears `sale_price`, and no same-price strikethrough or old converted sale value is output; with the base currency, or with a non-base currency but no valid fixed price, the plugin does not modify the sale price, and real sales continue to be converted and displayed with the original strikethrough price by WooCommerce and the currency plugin.

= Why is there no base currency input in the panel? =

Fixed prices are not applied under the base currency, so no input is shown for it. If stored data contains a base-currency key, the plugin does not delete it but ignores it for pricing, and saving does not accept base-currency fields submitted from the form.

= How do I report an issue or get support? =

Feedback / Support contact: dylanlian9@gmail.com

== Screenshots ==

1. Fixed Prices (Napoficu) metabox on the product edit page.

== Changelog ==

= 0.6.6 =
* Renamed all code prefixes from fpf to napoficu for unique naming compliance.
* Migrated fixed price meta key to _napoficu_fixed_prices.

= 0.6.5 =
* Renamed plugin to NapoleonAI Fixed Currency Prices for WooCommerce and updated text domain.
* Clarified CURCY compatibility description.
* Hardened currency key sanitization and validation on save.

= 0.6.4 =
* Convert admin UI strings to English and use i18n functions.

= 0.6.3 =
* Product-level and variation-level Fixed Prices (Napoficu) inputs no longer show the current base currency (for example USD); only the UI is hidden, base-currency keys already stored in meta are not deleted, and saving only accepts submitted non-base currency fields.
* Release wrap-up: readme Contributors, Screenshots, and feedback contact completed; added `docs/PRE_RELEASE_CHECKLIST.md` and `docs/TRIAL_INSTALL.md`; the trial zip includes `screenshot-1.png`.

= 0.6.2 =
* Fixed Store API top-level price semantics for variable products: the parent price is returned from the lowest valid fixed price among visible variations, so top-level `price` matches `price_range`; in `woocommerce_variation_prices` the `sale_price` of a fixed-price variation matches its regular price, no longer returning a `sale_price` higher than the regular price or falling back to the parent product price.
* Kept the 0.6.1 sale price boundary fix: with a non-base currency and a valid fixed price, the fixed price is the final price and no same-price `<del>` is shown; without a fixed price, real sales and exchange-rate conversion are preserved.

= 0.6.1 =
* Fixed the real sale price boundary: with a non-base currency and a valid fixed price, the `sale_price` filter for simple products and variations returns an empty string, the `sale_price` of the matching variation in `woocommerce_variation_prices` is cleared as well, and the fixed price is the final price with no same-price `<del>`.
* Without a valid fixed price (and under the base currency), `sale_price` keeps its original value so real sale conversion by currency plugins such as CURCY is not affected.
* Documentation updated on the priority 100 coexistence mechanism with CURCY, the `woocommerce_variation_prices` dependency for variable products, and the layered sale price behavior.

= 0.6.0 =
* Added fixed price support for variable products: a variation first reads its own `_napoficu_fixed_prices`, falls back to the parent product's fixed price when no valid value exists, and then falls back to the original price.
* The variation sale price filter passes through without applying fixed prices, avoiding misdetection as a sale.
* Variation price ranges are overridden after exchange-rate conversion via `woocommerce_variation_prices` (priority 100), and regular/sale prices are synced to avoid strikethrough prices.
* Added Fixed Prices (Napoficu) inputs to the variation editing area (excluding the base currency); saving verifies the nonce and capabilities and writes the variation meta.

= 0.5.0 =
* Price filter priority changed to 100, later than the priority 99 used by currency plugins such as CURCY, so fixed prices take precedence and are not overwritten by a second exchange-rate conversion.

= 0.4.0 =
* Added the Fixed Prices (Napoficu) panel on the product edit screen to set fixed prices for each currency.
* Base currency passes through; non-base currencies return valid fixed prices; empty, non-numeric, and invalid values safely fall back to the original price.
* Fixed price parsing supports both JSON and PHP serialized formats, and currency codes are case-insensitive.
