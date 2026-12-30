<?php
/**
 * Napoficu_Price_Filter — 价格过滤逻辑。
 *
 * 只在非基础货币下、且产品设置了该货币的有效固定价时返回固定价；
 * 其余情况原样返回 WooCommerce 传入的价格，不重置货币、不返回 0。
 *
 * @package NapoleonAI_Fixed_Currency_Prices
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Napoficu_Price_Filter' ) ) {

	/**
	 * 处理产品固定价的价格过滤器。
	 */
	class Napoficu_Price_Filter {

		/**
		 * 固定价 meta key。
		 */
		const META_KEY = '_napoficu_fixed_prices';

		/**
		 * 初始化：挂载价格过滤器。
		 *
		 * - woocommerce_product_get_price（优先级 100）：simple 产品固定价。
		 * - woocommerce_product_get_sale_price（优先级 100）：非基础货币且有有效固定价时
		 *   清空促销价，避免真实促销价导致固定价被判定为促销而出现同价划线。
		 * - woocommerce_product_variation_get_price（优先级 100）：变体固定价，
		 *   先读变体自身 meta，无效时回退父产品 meta。
		 * - woocommerce_product_variation_get_sale_price（优先级 100）：变体自身或父产品
		 *   有有效固定价时清空促销价；否则保留原始（含汇率插件的换算）。
	 * - woocommerce_variation_prices（优先级 100）：可变产品价格区间与变体
	 *   展示数据来自价格数组（由 edit 价格与汇率/价格过滤器生成），需在
	 *   CURCY 的 99 之后按当前货币覆盖为固定价，并把 sale_price 设为与固定价
	 *   一致（WooCommerce 非促销时的约定），避免同价划线及 Store API 空促销价回退。
		 *
		 * 优先级 100 用于覆盖 CURCY 等汇率插件在 99 上对固定价的二次换算，
		 * 保证固定价优先。
		 */
		public function init() {
			add_filter( 'woocommerce_product_get_price', array( $this, 'filter_price' ), 100, 2 );
			add_filter( 'woocommerce_product_get_sale_price', array( $this, 'filter_sale_price' ), 100, 2 );
			add_filter( 'woocommerce_product_variation_get_price', array( $this, 'filter_variation_price' ), 100, 2 );
			add_filter( 'woocommerce_product_variation_get_sale_price', array( $this, 'filter_variation_sale_price' ), 100, 2 );
			add_filter( 'woocommerce_variation_prices', array( $this, 'filter_variation_prices' ), 100, 3 );
		}

		/**
		 * 过滤可变产品的变体价格数组。
		 *
		 * 对每个变体按当前货币解析固定价（自身 meta 优先，其次父产品 meta），
		 * 有有效固定价时把 price、regular_price 与 sale_price 统一设为固定价：
		 * sale_price 等于常规价符合 WooCommerce 非促销时的数据约定，既不会
		 * 产生促销划线，也避免 Store API 因空促销价回退到父产品价格；
		 * 未设置固定价的变体保留原数组值（由汇率/促销逻辑处理）。
		 *
		 * @param array      $prices      价格数组：price/regular_price/sale_price => [variation_id => 价格]。
		 * @param WC_Product $product     父产品对象。
		 * @param bool       $for_display 是否为展示价格（含税处理）。
		 * @return array 处理后的价格数组。
		 */
		public function filter_variation_prices( $prices, $product, $for_display = false ) {
			if ( ! is_array( $prices ) ) {
				return $prices;
			}

			$current_currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
			$base_currency    = get_option( 'woocommerce_currency' );

			// 基础货币直通。
			if ( $current_currency === $base_currency ) {
				return $prices;
			}

			$parent_id = ( is_object( $product ) && method_exists( $product, 'get_id' ) ) ? (int) $product->get_id() : 0;

			$variation_ids = array();
			foreach ( array( 'price', 'regular_price', 'sale_price' ) as $price_type ) {
				if ( isset( $prices[ $price_type ] ) && is_array( $prices[ $price_type ] ) ) {
					foreach ( array_keys( $prices[ $price_type ] ) as $variation_id ) {
						$variation_ids[ $variation_id ] = true;
					}
				}
			}

			foreach ( array_keys( $variation_ids ) as $variation_id ) {
				$variation_obj = null;
				$fixed_price   = $this->resolve_fixed_price( (int) $variation_id, $current_currency );

				// 变体自身无有效固定价：回退父产品固定价。
				if ( null === $fixed_price ) {
					$variation_obj = function_exists( 'wc_get_product' ) ? wc_get_product( $variation_id ) : null;
					$fallback_id   = ( is_object( $variation_obj ) && method_exists( $variation_obj, 'get_parent_id' ) )
						? (int) $variation_obj->get_parent_id()
						: $parent_id;
					if ( $fallback_id > 0 ) {
						$fixed_price = $this->resolve_fixed_price( $fallback_id, $current_currency );
					}
				}

				if ( null === $fixed_price ) {
					continue;
				}

				// 展示价格按店铺含税/未税设置处理。
				$value = $fixed_price;
				if ( $for_display && is_object( $variation_obj ) && function_exists( 'wc_get_price_to_display' ) ) {
					$value = wc_get_price_to_display( $variation_obj, array( 'price' => $fixed_price ) );
				}

				if ( isset( $prices['price'] ) && is_array( $prices['price'] ) && array_key_exists( $variation_id, $prices['price'] ) ) {
					$prices['price'][ $variation_id ] = $value;
				}
				if ( isset( $prices['regular_price'] ) && is_array( $prices['regular_price'] ) && array_key_exists( $variation_id, $prices['regular_price'] ) ) {
					$prices['regular_price'][ $variation_id ] = $value;
				}
				if ( isset( $prices['sale_price'] ) && is_array( $prices['sale_price'] ) && array_key_exists( $variation_id, $prices['sale_price'] ) ) {
					// 非促销时 sale_price 与常规价一致（与 WooCommerce 数据约定保持同步）。
					$prices['sale_price'][ $variation_id ] = $value;
				}
			}

			return $prices;
		}

		/**
		 * simple 产品促销价过滤器。
		 *
		 * 非基础货币且当前货币有有效固定价时返回空字符串，使该产品不被判定为促销；
		 * 其余情况（基础货币、无固定价）返回原始促销价。
		 *
		 * @param float|string $price   原始促销价。
		 * @param WC_Product   $product 产品对象。
		 * @return float|string 促销价或空字符串。
		 */
		public function filter_sale_price( $price, $product ) {
			$current_currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
			$base_currency    = get_option( 'woocommerce_currency' );

			// 基础货币直通。
			if ( $current_currency === $base_currency ) {
				return $price;
			}

			// 产品对象无效：原样返回，避免类型报错。
			if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
				return $price;
			}

			// 有有效固定价：固定价即最终售价，清空促销价。
			if ( null !== $this->resolve_fixed_price( $product->get_id(), $current_currency ) ) {
				return '';
			}

			return $price;
		}

		/**
		 * 变体促销价过滤器。
		 *
		 * 非基础货币且变体自身或父产品在当前货币有有效固定价时返回空字符串；
		 * 其余情况返回原始促销价（保留汇率插件的换算）。
		 *
		 * @param float|string $price     原始促销价。
		 * @param WC_Product   $variation 变体对象。
		 * @return float|string 促销价或空字符串。
		 */
		public function filter_variation_sale_price( $price, $variation ) {
			$current_currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
			$base_currency    = get_option( 'woocommerce_currency' );

			// 基础货币直通。
			if ( $current_currency === $base_currency ) {
				return $price;
			}

			// 对象无效：原样返回，避免类型报错。
			if ( ! is_object( $variation ) || ! method_exists( $variation, 'get_id' ) ) {
				return $price;
			}

			// 1) 变体自身固定价。
			if ( null !== $this->resolve_fixed_price( $variation->get_id(), $current_currency ) ) {
				return '';
			}

			// 2) 回退父产品固定价。
			$parent_id = method_exists( $variation, 'get_parent_id' ) ? (int) $variation->get_parent_id() : 0;
			if ( $parent_id > 0 && null !== $this->resolve_fixed_price( $parent_id, $current_currency ) ) {
				return '';
			}

			// 3) 无固定价：保留原始促销价。
			return $price;
		}

		/**
		 * 变体价格过滤器。
		 *
		 * 先按当前货币从变体自身 meta 解析固定价；没有有效固定价时，
		 * 回退读取父产品固定价；仍无有效值则返回原始价格。
		 *
		 * @param float|string $price     产品原始价格。
		 * @param WC_Product   $variation 变体对象。
		 * @return float|string 处理后的价格。
		 */
		public function filter_variation_price( $price, $variation ) {
			$current_currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
			$base_currency    = get_option( 'woocommerce_currency' );

			// 基础货币直通。
			if ( $current_currency === $base_currency ) {
				return $price;
			}

			// 对象无效：原样返回，避免类型报错。
			if ( ! is_object( $variation ) || ! method_exists( $variation, 'get_id' ) ) {
				return $price;
			}

			// 1) 变体自身固定价。
			$fixed_price = $this->resolve_fixed_price( $variation->get_id(), $current_currency );
			if ( null !== $fixed_price ) {
				return $fixed_price;
			}

			// 2) 回退父产品固定价。
			$parent_id = method_exists( $variation, 'get_parent_id' ) ? (int) $variation->get_parent_id() : 0;
			if ( $parent_id > 0 ) {
				$fixed_price = $this->resolve_fixed_price( $parent_id, $current_currency );
				if ( null !== $fixed_price ) {
					return $fixed_price;
				}
			}

			// 3) 父产品也没有有效固定价：返回原始价格。
			return $price;
		}

		/**
		 * 解析指定产品/变体在指定货币下的有效固定价。
		 *
		 * @param int    $product_id       产品或变体 ID。
		 * @param string $current_currency 当前货币代码。
		 * @return float|null 有效固定价（>0），无有效值时返回 null。
		 */
		private function resolve_fixed_price( $product_id, $current_currency ) {
			$fixed_prices = $this->get_fixed_prices( $product_id );
			if ( empty( $fixed_prices ) ) {
				return null;
			}

			// 货币代码统一转大写后匹配。
			$currency_key = is_string( $current_currency ) ? strtoupper( $current_currency ) : $current_currency;
			if ( ! array_key_exists( $currency_key, $fixed_prices ) ) {
				return null;
			}

			$fixed_price = $fixed_prices[ $currency_key ];

			// 固定价必须是数值且大于 0，否则视为无效。
			if ( ! is_numeric( $fixed_price ) ) {
				return null;
			}

			$fixed_price = (float) $fixed_price;
			if ( $fixed_price <= 0 ) {
				return null;
			}

			return $fixed_price;
		}

		/**
		 * 从产品 meta 中解析固定价数组。
		 *
		 * 货币代码统一转大写后作为 key；解析结果必须是数组，否则返回空数组。
		 * 先按 JSON 解析，失败再回退 PHP 反序列化，两者都失败返回空数组。
		 *
		 * @param int $product_id 产品 ID。
		 * @return array 货币代码（大写） => 固定价原始值 的关联数组。
		 */
		public function get_fixed_prices( $product_id ) {
			$raw = get_post_meta( $product_id, self::META_KEY, true );

			if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
				return array();
			}

			// 优先按 JSON 解析。
			$decoded = json_decode( $raw, true );
			if ( is_array( $decoded ) ) {
				return $this->normalize_keys( $decoded );
			}

			// JSON 失败时回退 PHP 反序列化。
			$unserialized = maybe_unserialize( $raw );
			if ( is_array( $unserialized ) ) {
				return $this->normalize_keys( $unserialized );
			}

			// 解析失败。
			return array();
		}

		/**
		 * 将固定价数组的货币 key 统一为大写。
		 *
		 * @param array $prices 解析后的固定价数组。
		 * @return array key 为大写的数组。
		 */
		private function normalize_keys( $prices ) {
			$normalized = array();
			foreach ( $prices as $currency => $value ) {
				if ( is_string( $currency ) ) {
					$currency = strtoupper( $currency );
				}
				$normalized[ $currency ] = $value;
			}
			return $normalized;
		}

		/**
		 * simple 产品价格过滤器主逻辑。
		 *
		 * @param float|string $price   产品原始价格。
		 * @param WC_Product   $product 产品对象。
		 * @return float|string 处理后的价格。
		 */
		public function filter_price( $price, $product ) {
			$current_currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
			$base_currency    = get_option( 'woocommerce_currency' );

			// 基础货币直通：当前货币与基础货币一致，原样返回。
			if ( $current_currency === $base_currency ) {
				return $price;
			}

		// 产品对象无效：原样返回，避免类型报错。
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return $price;
		}

		// 可变产品的父级价格按 WooCommerce 约定等于可见变体价格的最小值。
		// 有有效变体固定价时返回最低固定价，使 Store API 顶层 price 与价格区间一致。
		if ( method_exists( $product, 'is_type' ) && $product->is_type( 'variable' ) ) {
			$min_variation_price = $this->get_variable_min_fixed_price( $product, $current_currency );
			if ( null !== $min_variation_price ) {
				return $min_variation_price;
			}
			return $price;
		}

		$fixed_price = $this->resolve_fixed_price( $product->get_id(), $current_currency );
		if ( null !== $fixed_price ) {
			return $fixed_price;
		}

		return $price;
	}

	/**
	 * 计算可变产品各可见变体在当前货币下的最低有效固定价。
	 *
	 * 每个变体先取自身固定价，无效时回退父产品固定价；只要有一个变体存在
	 * 有效固定价即返回其中的最低值，全部无效时返回 null。
	 *
	 * @param WC_Product $product          可变产品对象。
	 * @param string     $current_currency 当前货币代码。
	 * @return float|null 最低有效固定价，无有效值时返回 null。
	 */
	private function get_variable_min_fixed_price( $product, $current_currency ) {
		$parent_id = (int) $product->get_id();

		if ( method_exists( $product, 'get_visible_children' ) ) {
			$children = $product->get_visible_children();
		} elseif ( method_exists( $product, 'get_children' ) ) {
			$children = $product->get_children();
		} else {
			return null;
		}

		if ( empty( $children ) || ! is_array( $children ) ) {
			return null;
		}

		$parent_fixed = $this->resolve_fixed_price( $parent_id, $current_currency );
		$min_price    = null;

		foreach ( $children as $child_id ) {
			$fixed_price = $this->resolve_fixed_price( (int) $child_id, $current_currency );
			if ( null === $fixed_price ) {
				$fixed_price = $parent_fixed;
			}
			if ( null !== $fixed_price && ( null === $min_price || $fixed_price < $min_price ) ) {
				$min_price = $fixed_price;
			}
		}

		return $min_price;
	}
}
}
