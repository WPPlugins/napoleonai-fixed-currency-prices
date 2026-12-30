<?php
/**
 * Plugin Name: NapoleonAI Fixed Currency Prices for WooCommerce
 * Description: Set fixed prices per currency for WooCommerce products and variations.
 * Version: 0.6.6
 * Author: napoleonai
 * Author URI: https://profiles.wordpress.org/napoleonai/
 * Plugin URI: https://wordpress.org/plugins/napoleonai-fixed-currency-prices/
 * Text Domain: napoleonai-fixed-currency-prices
 * Requires Plugins: woocommerce
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package NapoleonAI_Fixed_Currency_Prices
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/class-napoficu-price-filter.php';

$napoficu_price_filter = new Napoficu_Price_Filter();
$napoficu_price_filter->init();

// 产品编辑页固定价 UI 仅在后台加载，避免增加前台开销。
if ( is_admin() ) {
	require_once __DIR__ . '/includes/class-napoficu-product-meta-box.php';

	$napoficu_product_meta_box = new Napoficu_Product_Meta_Box();
	$napoficu_product_meta_box->init();
}
