<?php
/**
 * Napoficu_Product_Meta_Box — 产品编辑页固定价 UI。
 *
 * 在 WooCommerce 产品编辑页添加 "Fixed Prices (Napoficu)" metabox，
 * 让编辑者用每个货币一个数字输入框的方式设置固定价，
 * 保存时以 JSON 字符串写入 _napoficu_fixed_prices meta。
 * 仅加载于后台，不增加前台开销；不提供独立设置页面。
 *
 * @package NapoleonAI_Fixed_Currency_Prices
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Napoficu_Product_Meta_Box' ) ) {

	/**
	 * 产品编辑页固定价 metabox。
	 */
	class Napoficu_Product_Meta_Box {

		/**
		 * 固定价 meta key（与 Napoficu_Price_Filter 保持一致）。
		 */
		const META_KEY = '_napoficu_fixed_prices';

		/**
		 * nonce action。
		 */
		const NONCE_ACTION = 'napoficu_save_fixed_prices';

		/**
		 * nonce 字段名。
		 */
		const NONCE_NAME = 'napoficu_fixed_prices_nonce';

		/**
		 * 输入框 name 前缀：表单以数组形式提交，如 napoficu_fixed_prices[EUR]。
		 */
		const FIELD_NAME = 'napoficu_fixed_prices';

	/**
	 * 变体输入框 name 前缀：napoficu_variation_fixed_prices[{$loop}][EUR]。
	 */
	const VARIATION_FIELD_NAME = 'napoficu_variation_fixed_prices';

	/**
	 * 初始化：注册 metabox、变体字段与保存回调。
	 */
	public function init() {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post_product', array( $this, 'save_meta_box' ), 10, 2 );
		// 变体价格区域输出 Napoficu 固定价输入框。
		add_action( 'woocommerce_variation_options_pricing', array( $this, 'render_variation_fields' ), 10, 3 );
		// 保存变体固定价。
		add_action( 'woocommerce_save_product_variation', array( $this, 'save_variation_fields' ), 10, 2 );
	}

		/**
		 * 注册 metabox：产品编辑页侧栏、高优先级。
		 */
		public function add_meta_box() {
			add_meta_box(
				'napoficu_fixed_prices',
				esc_html__( 'Fixed Prices (Napoficu)', 'napoleonai-fixed-currency-prices' ),
				array( $this, 'render' ),
				'product',
				'side',
				'high'
			);
		}

		/**
		 * 获取需要展示固定价输入框的货币代码列表。
		 *
		 * 以「EUR/GBP/JPY/CNY」作为默认集合，并合并 meta 中已存在的货币 key，
		 * 避免编辑时丢失不在默认集合里的已有值。始终排除当前基础货币：
		 * 基础货币下不套固定价，UI 不展示该输入框，但 meta 中已有的基础货币
		 * key 不会被删除。仅保留 get_woocommerce_currencies() 中存在的有效货币。
		 *
		 * @param int $product_id 产品 ID。
		 * @return array 货币代码（大写）索引数组。
		 */
		private function get_currency_codes( $product_id ) {
			$all_currencies = function_exists( 'get_woocommerce_currencies' ) ? get_woocommerce_currencies() : array();

			$base_currency = function_exists( 'get_option' ) ? get_option( 'woocommerce_currency' ) : '';
			$base_upper    = is_string( $base_currency ) ? strtoupper( $base_currency ) : '';
			$defaults      = array( 'EUR', 'GBP', 'JPY', 'CNY' );

			$stored = $this->get_stored_prices( $product_id );
			$codes  = array_merge( $defaults, array_keys( $stored ) );

			$result = array();
			foreach ( $codes as $code ) {
				$code = is_string( $code ) ? strtoupper( $code ) : '';
				if ( '' === $code || $code === $base_upper || isset( $result[ $code ] ) ) {
					continue;
				}
				if ( ! array_key_exists( $code, $all_currencies ) ) {
					continue;
				}
				$result[ $code ] = $code;
			}
			return array_values( $result );
		}

		/**
		 * 读取并解析已有固定价 meta。
		 *
		 * 先按 JSON 解析，失败回退 PHP 反序列化，均失败返回空数组；
		 * 货币 key 统一转大写，与价格过滤器行为一致。
		 *
		 * @param int $product_id 产品 ID。
		 * @return array 货币代码（大写） => 值 的关联数组。
		 */
		private function get_stored_prices( $product_id ) {
			$raw = get_post_meta( $product_id, self::META_KEY, true );
			if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
				return array();
			}

			$decoded = json_decode( $raw, true );
			if ( is_array( $decoded ) ) {
				return $this->normalize_keys( $decoded );
			}

			$unserialized = maybe_unserialize( $raw );
			if ( is_array( $unserialized ) ) {
				return $this->normalize_keys( $unserialized );
			}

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
		 * 清洗并校验提交的货币代码。
		 *
		 * 严格只接受三位纯字母的货币代码（如 eur、EUR），统一转为大写；
		 * 含非法字符、长度不符或非字符串的输入一律拒绝并返回空字符串。
		 *
		 * @param mixed $code 提交的货币 key。
		 * @return string 合法的大写三位货币代码，非法时返回空字符串。
		 */
		private function sanitize_currency_code( $code ) {
			if ( ! is_string( $code ) ) {
				return '';
			}
			$code = trim( $code );
			if ( ! preg_match( '/^[A-Za-z]{3}$/', $code ) ) {
				return '';
			}
			return strtoupper( $code );
		}

		/**
		 * 渲染 metabox 内容。
		 *
		 * @param WP_Post $post 当前产品对象。
		 */
		public function render( $post ) {
			wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

			$stored = $this->get_stored_prices( $post->ID );
			$codes  = $this->get_currency_codes( $post->ID );
			$all    = function_exists( 'get_woocommerce_currencies' ) ? get_woocommerce_currencies() : array();

			echo '<p class="description">' . esc_html__( 'Enter fixed prices for target currencies. Leave blank to fall back to exchange-rate conversion.', 'napoleonai-fixed-currency-prices' ) . '</p>';

			foreach ( $codes as $code ) {
				$label    = isset( $all[ $code ] ) ? $all[ $code ] : $code;
				$value    = isset( $stored[ $code ] ) ? $stored[ $code ] : '';
				$field_id = 'napoficu_fixed_price_' . $code;
				?>
				<p>
					<label for="<?php echo esc_attr( $field_id ); ?>">
						<strong><?php echo esc_html( $code ); ?></strong>
						<span class="description"><?php echo esc_html( $label ); ?></span>
					</label><br />
					<input type="number" step="0.01" id="<?php echo esc_attr( $field_id ); ?>"
						name="<?php echo esc_attr( self::FIELD_NAME . '[' . $code . ']' ); ?>"
						value="<?php echo esc_attr( is_scalar( $value ) ? (string) $value : '' ); ?>"
						style="width:100%" />
				</p>
				<?php
			}
		}

		/**
		 * 保存 metabox 数据。
		 *
		 * 通过 nonce + 权限校验后，只保存非空的数值输入；
		 * 以 JSON 字符串写回 _napoficu_fixed_prices meta。
		 * 仅接受提交的非基础货币字段；已有 meta 中的基础货币 key 原样保留。
		 *
		 * @param int     $post_id 产品 ID。
		 * @param WP_Post $post    产品对象。
		 */
		public function save_meta_box( $post_id, $post ) {
			// 自动保存不处理。
			if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
				return;
			}

			// 校验 post type。
			if ( ! $post || 'product' !== $post->post_type ) {
				return;
			}

			// nonce 缺失 / 校验失败直接返回。
			if ( ! isset( $_POST[ self::NONCE_NAME ] ) ) {
				return;
			}
			if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) {
				return;
			}

			// nonce 必须配合权限校验。
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				return;
			}

			// 读取显式 key，不处理整个 $_POST。
			$submitted = array();
			if ( isset( $_POST[ self::FIELD_NAME ] ) && is_array( $_POST[ self::FIELD_NAME ] ) ) {
				$submitted = wp_unslash( $_POST[ self::FIELD_NAME ] );
			}

			$base_currency = function_exists( 'get_option' ) ? get_option( 'woocommerce_currency' ) : '';
			$base_upper    = is_string( $base_currency ) ? strtoupper( $base_currency ) : '';

			$prices   = array();
			$existing = $this->get_stored_prices( $post_id );

			// 仅隐藏 UI：保留已有 meta 中的基础货币 key，但不从表单提交中接受该货币。
			if ( '' !== $base_upper && array_key_exists( $base_upper, $existing ) ) {
				$prices[ $base_upper ] = $existing[ $base_upper ];
			}

			$all_currencies = function_exists( 'get_woocommerce_currencies' ) ? get_woocommerce_currencies() : array();

			foreach ( $submitted as $code => $raw_value ) {
				$code = $this->sanitize_currency_code( $code );
				if ( '' === $code || $code === $base_upper || ! array_key_exists( $code, $all_currencies ) ) {
					continue;
				}

				$raw_value = is_scalar( $raw_value ) ? trim( (string) $raw_value ) : '';
				// 空值不保存。
				if ( '' === $raw_value ) {
					continue;
				}
				// 仅接受数值输入。
				if ( ! is_numeric( $raw_value ) ) {
					continue;
				}
				$value = (float) $raw_value;
				// 固定价必须大于 0 才保存。
				if ( $value <= 0 ) {
					continue;
				}

				$prices[ $code ] = $value;
			}

			// 固定价 meta 统一存为 JSON 字符串；无有效值时为空数组，过滤逻辑会回退原始价。
			update_post_meta( $post_id, self::META_KEY, wp_json_encode( $prices ) );
		}

		/**
		 * 获取变体固定价输入框应展示的货币代码列表。
		 *
		 * 默认 EUR/GBP/JPY/CNY，合并变体自身与父产品已有 meta key，
		 * 排除基础货币（基础货币下不套固定价），仅保留有效货币。
		 *
		 * @param int $variation_id 变体 ID。
		 * @param int $parent_id    父产品 ID。
		 * @return array 货币代码（大写）数组。
		 */
		private function get_variation_currency_codes( $variation_id, $parent_id ) {
			$all_currencies = function_exists( 'get_woocommerce_currencies' ) ? get_woocommerce_currencies() : array();
			$base_currency  = function_exists( 'get_option' ) ? get_option( 'woocommerce_currency' ) : '';
			$base_upper     = is_string( $base_currency ) ? strtoupper( $base_currency ) : '';

			$codes = array( 'EUR', 'GBP', 'JPY', 'CNY' );

			$own_stored = $this->get_stored_prices( $variation_id );
			if ( ! empty( $own_stored ) ) {
				$codes = array_merge( $codes, array_keys( $own_stored ) );
			}
			if ( $parent_id > 0 ) {
				$parent_stored = $this->get_stored_prices( $parent_id );
				if ( ! empty( $parent_stored ) ) {
					$codes = array_merge( $codes, array_keys( $parent_stored ) );
				}
			}

			$result = array();
			foreach ( $codes as $code ) {
				$code = is_string( $code ) ? strtoupper( $code ) : '';
				if ( '' === $code || $code === $base_upper || isset( $result[ $code ] ) ) {
					continue;
				}
				if ( ! array_key_exists( $code, $all_currencies ) ) {
					continue;
				}
				$result[ $code ] = $code;
			}
			return array_values( $result );
		}

		/**
		 * 在变体价格区域渲染 Napoficu 固定价输入框。
		 *
		 * @param int   $loop           变体循环索引。
		 * @param array $variation_data 变体数据。
		 * @param int   $variation      WP_Post 变体对象。
		 */
		public function render_variation_fields( $loop, $variation_data, $variation ) {
			$variation_id = is_object( $variation ) && isset( $variation->ID ) ? (int) $variation->ID : 0;
			$parent_id    = is_object( $variation ) && isset( $variation->post_parent ) ? (int) $variation->post_parent : 0;
			if ( $variation_id <= 0 ) {
				return;
			}

			$loop   = (int) $loop;
			$stored = $this->get_stored_prices( $variation_id );
			$codes  = $this->get_variation_currency_codes( $variation_id, $parent_id );
			$all    = function_exists( 'get_woocommerce_currencies' ) ? get_woocommerce_currencies() : array();

			// 每个变体一个 nonce，字段名带 loop 索引。
			wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME . '_v' . $loop, false );

			echo '<div class="napoficu-variation-fixed-prices" style="margin-top:8px;padding-top:8px;border-top:1px solid #eee;">';
			echo '<p><strong>' . esc_html__( 'Fixed Prices (Napoficu)', 'napoleonai-fixed-currency-prices' ) . '</strong> '
				. '<span class="description">' . esc_html__( 'Leave blank to fall back to the parent product fixed price or exchange-rate conversion.', 'napoleonai-fixed-currency-prices' ) . '</span></p>';

			foreach ( $codes as $code ) {
				$label    = isset( $all[ $code ] ) ? $all[ $code ] : $code;
				$value    = isset( $stored[ $code ] ) && is_scalar( $stored[ $code ] ) ? (string) $stored[ $code ] : '';
				$field_id = 'napoficu_variation_fixed_price_' . $loop . '_' . $code;
				echo '<p class="form-row form-row-first">';
				echo '<label for="' . esc_attr( $field_id ) . '"><strong>' . esc_html( $code ) . '</strong> '
					. '<span class="description">' . esc_html( $label ) . '</span></label>';
				echo '<input type="number" step="0.01" class="short" id="' . esc_attr( $field_id ) . '"'
					. ' name="' . esc_attr( self::VARIATION_FIELD_NAME . '[' . $loop . '][' . $code . ']' ) . '"'
					. ' value="' . esc_attr( $value ) . '" />';
				echo '</p>';
			}

			echo '</div>';
		}

		/**
		 * 保存变体固定价。
		 *
		 * 校验变体对应的 nonce 与权限；只读取显式提交的非基础货币 key，
		 * 空值与非数值丢弃，写入变体 meta `_napoficu_fixed_prices`。
		 * 已有 meta 中的基础货币 key 原样保留；若无本次提交字段则不改动已有 meta。
		 *
		 * @param int $variation_id 变体 ID。
		 * @param int $loop         变体循环索引。
		 */
		public function save_variation_fields( $variation_id, $loop ) {
			if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
				return;
			}

			$variation_id = (int) $variation_id;
			$loop         = (int) $loop;
			if ( $variation_id <= 0 ) {
				return;
			}

			$nonce_name = self::NONCE_NAME . '_v' . $loop;
			if ( ! isset( $_POST[ $nonce_name ] ) ) {
				return;
			}
			if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $nonce_name ] ) ), self::NONCE_ACTION ) ) {
				return;
			}
			if ( ! current_user_can( 'edit_post', $variation_id ) ) {
				return;
			}

			if ( ! isset( $_POST[ self::VARIATION_FIELD_NAME ] ) || ! is_array( $_POST[ self::VARIATION_FIELD_NAME ] ) ) {
				return;
			}
			$all_submitted = wp_unslash( $_POST[ self::VARIATION_FIELD_NAME ] );
			if ( ! isset( $all_submitted[ $loop ] ) || ! is_array( $all_submitted[ $loop ] ) ) {
				return;
			}

			$base_currency = function_exists( 'get_option' ) ? get_option( 'woocommerce_currency' ) : '';
			$base_upper    = is_string( $base_currency ) ? strtoupper( $base_currency ) : '';

			$prices   = array();
			$existing = $this->get_stored_prices( $variation_id );

			// 仅隐藏 UI：保留变体自身 meta 中的基础货币 key，但不从表单提交中接受该货币。
			if ( '' !== $base_upper && array_key_exists( $base_upper, $existing ) ) {
				$prices[ $base_upper ] = $existing[ $base_upper ];
			}

			$all_currencies = function_exists( 'get_woocommerce_currencies' ) ? get_woocommerce_currencies() : array();

			foreach ( $all_submitted[ $loop ] as $code => $raw_value ) {
				$code = $this->sanitize_currency_code( $code );
				if ( '' === $code || $code === $base_upper || ! array_key_exists( $code, $all_currencies ) ) {
					continue;
				}

				$raw_value = is_scalar( $raw_value ) ? trim( (string) $raw_value ) : '';
				// 空值丢弃。
				if ( '' === $raw_value ) {
					continue;
				}
				// 仅接受数值。
				if ( ! is_numeric( $raw_value ) ) {
					continue;
				}
				$value = (float) $raw_value;
				// 固定价必须大于 0 才保存。
				if ( $value <= 0 ) {
					continue;
				}

				$prices[ $code ] = $value;
			}

			update_post_meta( $variation_id, self::META_KEY, wp_json_encode( $prices ) );
		}
	}
}
