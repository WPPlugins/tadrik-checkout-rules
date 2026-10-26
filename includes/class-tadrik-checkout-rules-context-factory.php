<?php
/**
 * Turns the live cart (or the Test a cart form) into an engine Context.
 *
 * @package Tadrik_Checkout_Rules
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads WooCommerce; contains no rule logic.
 */
final class Tadrik_Checkout_Rules_Context_Factory {

	/**
	 * Category ids of a product, with ancestors. Memo per request, so no query is repeated.
	 *
	 * @var array
	 */
	private static $category_memo = array();

	/**
	 * Ancestor ids of a category term. Memo per request.
	 *
	 * @var array
	 */
	private static $ancestor_memo = array();

	/**
	 * Context of the shopper's live cart.
	 *
	 * @param array|null $package A WooCommerce shipping package, when called from the shipping filter.
	 * @return Tadrik_Checkout_Rules_Context
	 */
	public static function from_cart( $package = null ) {
		$cart     = WC()->cart;
		$customer = WC()->customer;
		$lines    = array();
		$weight   = 0.0;

		foreach ( $cart->get_cart() as $key => $item ) {
			$product = isset( $item['data'] ) ? $item['data'] : null;
			if ( ! ( $product instanceof WC_Product ) ) {
				continue;
			}
			$qty      = isset( $item['quantity'] ) ? (int) $item['quantity'] : 1;
			$pid      = isset( $item['product_id'] ) ? (int) $item['product_id'] : (int) $product->get_id();
			$lines[]  = self::line( (string) $key, $product, $pid, isset( $item['variation_id'] ) ? (int) $item['variation_id'] : 0, $qty );
			$weight  += self::line_weight( $product, $qty );
		}

		$coupons = (array) $cart->get_applied_coupons();
		$user    = wp_get_current_user();
		$roles   = $user && $user->exists() ? array_values( (array) $user->roles ) : array();

		$billing_email = $customer ? (string) $customer->get_billing_email() : '';
		$email         = '' !== $billing_email ? $billing_email : ( $user && $user->exists() ? (string) $user->user_email : '' );

		if ( is_array( $package ) && isset( $package['destination'] ) && is_array( $package['destination'] ) ) {
			$d        = $package['destination'];
			$shipping = array(
				'country'  => isset( $d['country'] ) ? $d['country'] : '',
				'state'    => isset( $d['state'] ) ? $d['state'] : '',
				'postcode' => isset( $d['postcode'] ) ? $d['postcode'] : '',
			);
		} else {
			$shipping = $customer ? array(
				'country'  => $customer->get_shipping_country(),
				'state'    => $customer->get_shipping_state(),
				'postcode' => $customer->get_shipping_postcode(),
			) : array();
		}
		$billing = $customer ? array(
			'country'  => $customer->get_billing_country(),
			'state'    => $customer->get_billing_state(),
			'postcode' => $customer->get_billing_postcode(),
		) : array();

		$chosen = WC()->session ? WC()->session->get( 'chosen_shipping_methods' ) : array();

		$uid  = (int) $user->ID;
		$data = array(
			'cart_total'      => self::cart_total( $cart ),
			'cart_quantity'   => (int) $cart->get_cart_contents_count(),
			'cart_weight'     => $weight,
			'decimals'        => (int) wc_get_price_decimals(),
			'lines'           => $lines,
			'coupons'         => $coupons,
			'roles'           => $roles,
			'user_id'         => $uid,
			'email'           => $email,
			'shipping'        => $shipping,
			'billing'         => $billing,
			'chosen_shipping' => is_array( $chosen ) ? $chosen : array(),
			'now'             => current_datetime(),
			'customer_orders' => static function () use ( $uid, $email ) {
				return Tadrik_Checkout_Rules_Context_Factory::paid_order_count( $uid, $email );
			},
		);

		/**
		 * Last chance to change the data before it becomes a Context.
		 *
		 * @param array      $data    Context data (see Tadrik_Checkout_Rules_Context::from_array).
		 * @param array|null $package Shipping package, or null.
		 */
		$data = apply_filters( 'tadrik_checkout_rules_context', $data, $package );

		return Tadrik_Checkout_Rules_Context::from_array( is_array( $data ) ? $data : array() );
	}

	/**
	 * Context for Test a cart (WP-D). Nothing is ordered and no cart is touched.
	 *
	 * $input keys (all optional):
	 *   roles          string[]   role slugs; empty means a guest. 'role' (string) is accepted too.
	 *   email          string     customer email.
	 *   orders         int        paid past orders (Pro condition).
	 *   shipping       array      country, state, postcode.
	 *   billing        array      country, state, postcode; empty means the same as shipping.
	 *   items          array      list of array( product_id, variation_id, quantity ).
	 *   coupons        string[]   coupon codes (listed for conditions; their discount is not subtracted).
	 *   shipping_method string    the rate id the customer picked, for example 'flat_rate:3'.
	 *   now            string|int 'Y-m-d H:i' in the site time zone, or a timestamp (Pro day/time rules).
	 *   rates          array      rate_id => info, to give the context rates directly.
	 *
	 * @param array $input Form input.
	 * @return Tadrik_Checkout_Rules_Context
	 */
	public static function from_preview( array $input ) {
		$lines     = array();
		$total     = 0.0;
		$weight    = 0.0;
		$items     = isset( $input['items'] ) && is_array( $input['items'] ) ? $input['items'] : array();
		$n         = 0;

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$vid     = isset( $item['variation_id'] ) ? absint( $item['variation_id'] ) : 0;
			$pid     = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
			$qty     = isset( $item['quantity'] ) ? max( 1, absint( $item['quantity'] ) ) : 1;
			$product = wc_get_product( $vid ? $vid : $pid );
			if ( ! $product ) {
				continue;
			}
			if ( $product->is_type( 'variation' ) ) {
				$vid = (int) $product->get_id();
				$pid = (int) $product->get_parent_id();
			} else {
				$pid = (int) $product->get_id();
				$vid = 0;
			}
			++$n;
			$lines[] = self::line( 'preview' . $n, $product, $pid, $vid, $qty );
			$weight += self::line_weight( $product, $qty );
			$total  += (float) wc_get_price_to_display( $product, array( 'qty' => $qty ) );
		}

		$roles = array();
		if ( isset( $input['roles'] ) && is_array( $input['roles'] ) ) {
			$roles = $input['roles'];
		} elseif ( ! empty( $input['role'] ) ) {
			$roles = array( (string) $input['role'] );
		}
		$roles = array_values( array_filter( $roles, static function ( $r ) {
			return 'guest' !== $r && '' !== $r;
		} ) );

		$shipping = isset( $input['shipping'] ) && is_array( $input['shipping'] ) ? $input['shipping'] : array();
		$billing  = isset( $input['billing'] ) && is_array( $input['billing'] ) && array_filter( $input['billing'] ) ? $input['billing'] : $shipping;
		$orders   = isset( $input['orders'] ) ? max( 0, (int) $input['orders'] ) : 0;
		$picked   = isset( $input['shipping_method'] ) && '' !== $input['shipping_method'] ? array( (string) $input['shipping_method'] ) : array();

		$data = array(
			'cart_total'      => round( $total, (int) wc_get_price_decimals() ),
			'cart_weight'     => $weight,
			'decimals'        => (int) wc_get_price_decimals(),
			'lines'           => $lines,
			'coupons'         => isset( $input['coupons'] ) && is_array( $input['coupons'] ) ? $input['coupons'] : array(),
			'roles'           => $roles,
			'email'           => isset( $input['email'] ) ? sanitize_email( (string) $input['email'] ) : '',
			'shipping'        => $shipping,
			'billing'         => $billing,
			'chosen_shipping' => $picked,
			'rates'           => isset( $input['rates'] ) && is_array( $input['rates'] ) ? $input['rates'] : array(),
			'customer_orders' => $orders,
			'timezone'        => wp_timezone_string(),
			'now'             => current_datetime(),
		);
		if ( isset( $input['now'] ) && '' !== $input['now'] ) {
			$data['now'] = is_numeric( $input['now'] ) ? (int) $input['now'] : (string) $input['now'];
		}

		/** This filter is documented in from_cart(). */
		$data = apply_filters( 'tadrik_checkout_rules_context', $data, null );

		return Tadrik_Checkout_Rules_Context::from_array( is_array( $data ) ? $data : array() );
	}

	/**
	 * Enabled payment gateway ids, in WooCommerce's order (Test a cart).
	 *
	 * @return string[]
	 */
	public static function preview_payment_ids() {
		$ids = array();
		foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
			if ( 'yes' === $gateway->enabled ) {
				$ids[] = (string) $id;
			}
		}
		return $ids;
	}

	/**
	 * Enabled methods of the zone that matches the address, as pseudo-rates keyed by rate id (Test a cart).
	 * Prices are not worked out here.
	 *
	 * @param array $address Array with country, state, postcode.
	 * @return array rate_id => array( method_id, instance_id, label )
	 */
	public static function preview_rates( array $address ) {
		$package = array(
			'destination' => array(
				'country'   => isset( $address['country'] ) ? (string) $address['country'] : '',
				'state'     => isset( $address['state'] ) ? (string) $address['state'] : '',
				'postcode'  => isset( $address['postcode'] ) ? (string) $address['postcode'] : '',
				'city'      => '',
				'address'   => '',
				'address_1' => '',
				'address_2' => '',
			),
		);
		$zone    = WC_Shipping_Zones::get_zone_matching_package( $package );
		$rates   = array();
		foreach ( $zone->get_shipping_methods( true ) as $method ) {
			$rate_id           = $method->get_rate_id();
			$rates[ $rate_id ] = array(
				'method_id'   => (string) $method->id,
				'instance_id' => (int) $method->get_instance_id(),
				'label'       => (string) $method->get_title(),
			);
		}
		return $rates;
	}

	/**
	 * Cart total as the spec defines it: products after coupons, before shipping and fees, with or without tax
	 * following the store's display setting. Same arithmetic as WooCommerce's own free-shipping minimum.
	 *
	 * @param WC_Cart $cart The cart.
	 * @return float
	 */
	private static function cart_total( $cart ) {
		$total = (float) $cart->get_displayed_subtotal() - (float) $cart->get_discount_total();
		if ( $cart->display_prices_including_tax() ) {
			$total -= (float) $cart->get_discount_tax();
		}
		return round( $total, (int) wc_get_price_decimals() );
	}

	/**
	 * One engine line.
	 *
	 * @param string     $key     Line key.
	 * @param WC_Product $product Product or variation.
	 * @param int        $pid     Parent product id.
	 * @param int        $vid     Variation id (0 for none).
	 * @param int        $qty     Quantity.
	 * @return array
	 */
	private static function line( $key, $product, $pid, $vid, $qty ) {
		return array(
			'key'               => $key,
			'product_id'        => $pid,
			'variation_id'      => $vid,
			'quantity'          => $qty,
			'category_ids'      => self::category_ids( $pid ),
			'shipping_class_id' => (int) $product->get_shipping_class_id(),
			'name'              => (string) $product->get_name(),
		);
	}

	/**
	 * Weight of a line in the store's unit. Virtual products weigh nothing.
	 *
	 * @param WC_Product $product Product or variation.
	 * @param int        $qty     Quantity.
	 * @return float
	 */
	private static function line_weight( $product, $qty ) {
		if ( $product->is_virtual() ) {
			return 0.0;
		}
		$w = $product->get_weight();
		return is_numeric( $w ) ? (float) $w * $qty : 0.0;
	}

	/**
	 * Category ids of a product plus all their ancestors.
	 *
	 * @param int $product_id Parent product id.
	 * @return int[]
	 */
	private static function category_ids( $product_id ) {
		if ( ! isset( self::$category_memo[ $product_id ] ) ) {
			$ids = array();
			$own = wc_get_product_term_ids( $product_id, 'product_cat' );
			foreach ( (array) $own as $term_id ) {
				$term_id         = (int) $term_id;
				$ids[ $term_id ] = $term_id;
				foreach ( self::ancestors( $term_id ) as $a ) {
					$ids[ $a ] = $a;
				}
			}
			self::$category_memo[ $product_id ] = array_values( $ids );
		}
		return self::$category_memo[ $product_id ];
	}

	/**
	 * Ancestors of one category term.
	 *
	 * @param int $term_id Term id.
	 * @return int[]
	 */
	private static function ancestors( $term_id ) {
		if ( ! isset( self::$ancestor_memo[ $term_id ] ) ) {
			$list                           = get_ancestors( $term_id, 'product_cat', 'taxonomy' );
			self::$ancestor_memo[ $term_id ] = array_map( 'intval', (array) $list );
		}
		return self::$ancestor_memo[ $term_id ];
	}

	/**
	 * Paid orders of a customer (Pro "past orders" condition). Asked at most once per context.
	 *
	 * @param int    $user_id User id, 0 for a guest.
	 * @param string $email   Billing email.
	 * @return int
	 */
	public static function paid_order_count( $user_id, $email ) {
		if ( ! $user_id && '' === $email ) {
			return 0;
		}
		$args = array(
			'status'   => wc_get_is_paid_statuses(),
			'limit'    => 1,
			'paginate' => true,
			'return'   => 'ids',
		);
		if ( $user_id ) {
			$args['customer_id'] = (int) $user_id;
		} else {
			$args['billing_email'] = $email;
		}
		$result = wc_get_orders( $args );
		return is_object( $result ) && isset( $result->total ) ? (int) $result->total : 0;
	}
}
