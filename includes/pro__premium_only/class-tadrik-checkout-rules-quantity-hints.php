<?php
defined( 'ABSPATH' ) || exit;

/**
 * Quantity hints for the shopper: min / max / step on the classic product page and in the block cart's quantity
 * selector. These are hints only; the checks that stop an order are the quantity_limit action's messages, which
 * the free validation adapter already shows (classic cart and checkout, Store API). Every hook body fails open.
 */
final class Tadrik_Checkout_Rules_Quantity_Hints {

	/** @var array|null matching quantity_limit actions for this request, in rule order */
	private static $actions = null;
	/** @var array product id => limits|null */
	private static $memo = array();

	public static function init(): void {
		add_filter( 'woocommerce_quantity_input_args', array( __CLASS__, 'input_args' ), 20, 2 );
		add_filter( 'woocommerce_available_variation', array( __CLASS__, 'variation_data' ), 20, 3 );
		add_filter( 'woocommerce_store_api_product_quantity_minimum', array( __CLASS__, 'api_min' ), 20, 3 );
		add_filter( 'woocommerce_store_api_product_quantity_maximum', array( __CLASS__, 'api_max' ), 20, 3 );
		add_filter( 'woocommerce_store_api_product_quantity_multiple_of', array( __CLASS__, 'api_step' ), 20, 3 );
	}

	private static function log( \Throwable $e ): void {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->error( 'Quantity hints: ' . $e->getMessage(), array( 'source' => 'tadrik-checkout-rules' ) );
		}
	}

	/** quantity_limit actions of enabled rules whose conditions match the current shopper, in rule order. */
	private static function actions(): array {
		if ( null !== self::$actions ) {
			return self::$actions;
		}
		self::$actions = array();
		if ( ! class_exists( 'Tadrik_Checkout_Rules_Store' ) || ! class_exists( 'Tadrik_Checkout_Rules_Runtime' ) || ! class_exists( 'Tadrik_Checkout_Rules_Context_Factory' ) ) {
			return self::$actions;
		}
		$runtime = Tadrik_Checkout_Rules_Runtime::instance();
		$norm    = new Tadrik_Checkout_Rules_Normalizer( $runtime->registry() );
		$ctx     = Tadrik_Checkout_Rules_Context_Factory::from_cart();
		$engine  = $runtime->engine();
		foreach ( Tadrik_Checkout_Rules_Store::all() as $rule ) {
			$p = $norm->prepare( $rule );
			if ( 'on' !== $p['status'] || ! isset( $p['rule']['action']['type'] ) || 'quantity_limit' !== $p['rule']['action']['type'] ) {
				continue;
			}
			if ( $engine->matches( $p['rule'], $ctx ) ) {
				self::$actions[] = $p['rule']['action'];
			}
		}
		return self::$actions;
	}

	/** @return array|null array( min, max, step ) for a product (first matching rule wins), or null. */
	private static function limits( $product ) {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return null;
		}
		$id = (int) $product->get_id();
		if ( array_key_exists( $id, self::$memo ) ) {
			return self::$memo[ $id ];
		}
		self::$memo[ $id ] = null;
		$actions           = self::actions();
		if ( ! $actions ) {
			return null;
		}
		$variation_id = 0;
		$parent_id    = $id;
		if ( method_exists( $product, 'is_type' ) && $product->is_type( 'variation' ) && method_exists( $product, 'get_parent_id' ) ) {
			$variation_id = $id;
			$parent_id    = (int) $product->get_parent_id();
		}
		$cats = array();
		if ( function_exists( 'wp_get_post_terms' ) && function_exists( 'get_ancestors' ) ) {
			$ids = wp_get_post_terms( $parent_id, 'product_cat', array( 'fields' => 'ids' ) );
			if ( is_array( $ids ) ) {
				foreach ( $ids as $t ) {
					$t          = (int) $t;
					$cats[ $t ] = $t;
					foreach ( get_ancestors( $t, 'product_cat', 'taxonomy' ) as $anc ) {
						$cats[ (int) $anc ] = (int) $anc;
					}
				}
			}
		}
		foreach ( $actions as $a ) {
			if ( Tadrik_Checkout_Rules_Action_Quantity_Limit::in_scope( $a, $parent_id, $variation_id, array_values( $cats ) ) ) {
				self::$memo[ $id ] = array(
					'min'  => $a['min'],
					'max'  => $a['max'],
					'step' => $a['step'],
				);
				break;
			}
		}
		return self::$memo[ $id ];
	}

	public static function input_args( $args, $product = null ) {
		try {
			$l = self::limits( $product );
			if ( ! $l || ! is_array( $args ) ) {
				return $args;
			}
			$min  = null !== $l['min'] ? $l['min'] : ( null !== $l['step'] ? $l['step'] : null );
			$step = $l['step'];
			if ( null !== $min ) {
				$args['min_value'] = max( $min, isset( $args['min_value'] ) ? (int) $args['min_value'] : 0 );
			}
			if ( null !== $l['max'] ) {
				$cur               = isset( $args['max_value'] ) ? (int) $args['max_value'] : -1;
				$args['max_value'] = $cur > 0 ? min( $cur, $l['max'] ) : $l['max'];
			}
			if ( null !== $step ) {
				$args['step'] = $step;
			}
			if ( isset( $args['input_value'] ) ) {
				$args['input_value'] = Tadrik_Checkout_Rules_Action_Quantity_Limit::suggest(
					(int) $args['input_value'],
					array(
						'min'  => isset( $args['min_value'] ) ? (int) $args['min_value'] : null,
						'max'  => $l['max'],
						'step' => $step,
					)
				);
			}
		} catch ( \Throwable $e ) {
			self::log( $e );
		}
		return $args;
	}

	/** Variation data: WooCommerce's variation form reads min_qty and max_qty (no step in core). */
	public static function variation_data( $data, $product = null, $variation = null ) {
		try {
			$l = self::limits( $variation );
			if ( ! $l || ! is_array( $data ) ) {
				return $data;
			}
			$min = null !== $l['min'] ? $l['min'] : ( null !== $l['step'] ? $l['step'] : null );
			if ( null !== $min ) {
				$data['min_qty'] = max( $min, isset( $data['min_qty'] ) ? (int) $data['min_qty'] : 0 );
			}
			if ( null !== $l['max'] ) {
				$cur             = isset( $data['max_qty'] ) && '' !== $data['max_qty'] ? (int) $data['max_qty'] : 0;
				$data['max_qty'] = $cur > 0 ? min( $cur, $l['max'] ) : $l['max'];
			}
		} catch ( \Throwable $e ) {
			self::log( $e );
		}
		return $data;
	}

	public static function api_min( $value, $product = null, $cart_item = null ) {
		try {
			$l = self::limits( $product );
			if ( $l ) {
				$min = null !== $l['min'] ? $l['min'] : $l['step'];
				if ( null !== $min ) {
					return max( (int) $value, $min );
				}
			}
		} catch ( \Throwable $e ) {
			self::log( $e );
		}
		return $value;
	}

	public static function api_max( $value, $product = null, $cart_item = null ) {
		try {
			$l = self::limits( $product );
			if ( $l && null !== $l['max'] ) {
				return (int) $value > 0 ? min( (int) $value, $l['max'] ) : $l['max'];
			}
		} catch ( \Throwable $e ) {
			self::log( $e );
		}
		return $value;
	}

	public static function api_step( $value, $product = null, $cart_item = null ) {
		try {
			$l = self::limits( $product );
			if ( $l && null !== $l['step'] ) {
				return $l['step'];
			}
		} catch ( \Throwable $e ) {
			self::log( $e );
		}
		return $value;
	}
}
