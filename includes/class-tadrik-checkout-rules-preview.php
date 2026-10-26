<?php
/**
 * Test a cart: runs the rules against a made-up cart and reports what each rule did. Orders nothing, touches no cart.
 *
 * Input (all keys optional), translated to the keys Context_Factory::from_preview() reads (role, email, orders,
 * shipping, billing, items, coupons, shipping_method, now):
 *   customer         array( role => 'guest'|slug, email => string, orders => int )
 *   ship_to          array( country => 'GR', state => 'I', postcode => '10431' )
 *   billing_same     bool
 *   billing          array( country, state, postcode )   used when billing_same is false
 *   items            list of array( product_id => int, variation_id => int, quantity => int )
 *   coupons          string[] lowercased codes
 *   shipping_method  string rate id, '' for none picked yet
 *   when             'Y-m-d H:i' in the site's timezone, '' for now
 *
 * @package Tadrik_Checkout_Rules
 */

defined( 'ABSPATH' ) || exit;

/**
 * Preview runner.
 */
final class Tadrik_Checkout_Rules_Preview {

	/**
	 * Clean the posted input into the shape above.
	 *
	 * @param array $in Raw input.
	 * @return array
	 */
	public static function clean_input( array $in ) {
		$customer = isset( $in['customer'] ) && is_array( $in['customer'] ) ? $in['customer'] : array();
		$role     = isset( $customer['role'] ) ? sanitize_key( (string) $customer['role'] ) : 'guest';
		$out      = array(
			'customer'        => array(
				'role'   => '' === $role ? 'guest' : $role,
				'email'  => isset( $customer['email'] ) ? sanitize_email( (string) $customer['email'] ) : '',
				'orders' => isset( $customer['orders'] ) ? max( 0, (int) $customer['orders'] ) : 0,
			),
			'ship_to'         => self::address( isset( $in['ship_to'] ) ? $in['ship_to'] : array() ),
			'billing_same'    => ! array_key_exists( 'billing_same', $in ) || (bool) filter_var( $in['billing_same'], FILTER_VALIDATE_BOOLEAN ),
			'billing'         => self::address( isset( $in['billing'] ) ? $in['billing'] : array() ),
			'items'           => array(),
			'coupons'         => array(),
			'shipping_method' => isset( $in['shipping_method'] ) && is_scalar( $in['shipping_method'] ) ? preg_replace( '/[^A-Za-z0-9_:\-\.]/', '', (string) $in['shipping_method'] ) : '',
			'when'            => isset( $in['when'] ) && is_scalar( $in['when'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}$/', (string) $in['when'] ) ? str_replace( 'T', ' ', (string) $in['when'] ) : '',
		);
		if ( $out['billing_same'] ) {
			$out['billing'] = $out['ship_to'];
		}

		$items = isset( $in['items'] ) && is_array( $in['items'] ) ? $in['items'] : array();
		foreach ( array_slice( $items, 0, 50 ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$product = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
			$var     = isset( $item['variation_id'] ) ? absint( $item['variation_id'] ) : 0;
			$qty     = isset( $item['quantity'] ) ? absint( $item['quantity'] ) : 1;
			if ( $product > 0 && 0 === $var && function_exists( 'wc_get_product' ) ) {
				// The product search also returns variations: a variation id arrives as product_id.
				$p = wc_get_product( $product );
				if ( $p && $p->is_type( 'variation' ) ) {
					$var     = $product;
					$product = (int) $p->get_parent_id();
				}
			}
			if ( $product > 0 || $var > 0 ) {
				$out['items'][] = array(
					'product_id'   => $product,
					'variation_id' => $var,
					'quantity'     => max( 1, min( 9999, $qty ) ),
				);
			}
		}

		$coupons = isset( $in['coupons'] ) ? $in['coupons'] : array();
		if ( is_string( $coupons ) ) {
			$coupons = explode( ',', $coupons );
		}
		if ( is_array( $coupons ) ) {
			foreach ( array_slice( $coupons, 0, 20 ) as $code ) {
				$code = is_scalar( $code ) ? strtolower( trim( wp_strip_all_tags( (string) $code ) ) ) : '';
				if ( '' !== $code ) {
					$out['coupons'][ $code ] = $code;
				}
			}
		}
		$out['coupons'] = array_values( $out['coupons'] );
		return $out;
	}

	/**
	 * Run the rules for a test cart.
	 *
	 * @param array $input Posted input, see the file comment.
	 * @return array array( payment, shipping, errors, lines, trace, ok, failed_open, rules )
	 */
	public static function run( array $input ) {
		$input = self::clean_input( $input );

		if ( ! class_exists( 'Tadrik_Checkout_Rules_Context_Factory' ) || ! method_exists( 'Tadrik_Checkout_Rules_Context_Factory', 'from_preview' ) ) {
			return self::empty_result( 'unavailable' );
		}

		try {
			// The factory's own key names (see Context_Factory::from_preview).
			$factory = array(
				'role'            => $input['customer']['role'],
				'email'           => $input['customer']['email'],
				'orders'          => $input['customer']['orders'],
				'shipping'        => $input['ship_to'],
				'billing'         => $input['billing'],
				'items'           => $input['items'],
				'coupons'         => $input['coupons'],
				'shipping_method' => $input['shipping_method'],
			);
			if ( '' !== $input['when'] ) {
				$factory['now'] = $input['when'];
			}
			$ctx   = Tadrik_Checkout_Rules_Context_Factory::from_preview( $factory );
			$rates = (array) Tadrik_Checkout_Rules_Context_Factory::preview_rates( $input['ship_to'] );
			$ctx   = $ctx->with_rates( $rates );
			$pay   = (array) Tadrik_Checkout_Rules_Context_Factory::preview_payment_ids();

			$engine = new Tadrik_Checkout_Rules_Engine( Tadrik_Checkout_Rules_Store::registry(), Tadrik_Checkout_Rules_Store::all() );
			$names  = array();
			foreach ( Tadrik_Checkout_Rules_Store::all() as $rule ) {
				if ( isset( $rule['id'] ) ) {
					$names[ $rule['id'] ] = self::rule_name( $rule );
				}
			}

			$pay_out  = $engine->run( 'payment', $ctx, array_keys( array_flip( array_map( 'strval', $pay ) ) ) );
			$ship_ids = array_map( 'strval', array_keys( $rates ) );
			$ship_out = $engine->run( 'shipping', $ctx, $ship_ids );
			$chk_out  = $engine->run( 'checkout', $ctx, array() );

			$gateway_titles = self::gateway_titles();

			$payment = array();
			foreach ( $pay as $id ) {
				$id        = (string) $id;
				$hidden_by = isset( $pay_out->hidden()[ $id ] ) ? $pay_out->hidden()[ $id ] : array();
				$payment[] = array(
					'id'     => $id,
					'label'  => isset( $gateway_titles[ $id ] ) ? $gateway_titles[ $id ] : $id,
					'state'  => $hidden_by ? 'hidden' : 'shown',
					'by'     => self::named( $hidden_by, $names ),
				);
			}

			$rename_rules = array();
			foreach ( Tadrik_Checkout_Rules_Store::all() as $rule ) {
				if ( isset( $rule['action']['type'], $rule['id'] ) && 'shipping_rename' === $rule['action']['type'] ) {
					foreach ( $engine->trace() as $t ) {
						if ( $t['rule'] === $rule['id'] && $t['matched'] ) {
							$rename_rules[] = $rule['id'];
						}
					}
				}
			}

			$labels   = $ship_out->labels();
			$shipping = array();
			foreach ( $rates as $rate_id => $rate ) {
				$rate_id   = (string) $rate_id;
				$hidden_by = isset( $ship_out->hidden()[ $rate_id ] ) ? $ship_out->hidden()[ $rate_id ] : array();
				$renamed   = isset( $labels[ $rate_id ] ) ? $labels[ $rate_id ] : '';
				$entry     = array(
					'id'      => $rate_id,
					'label'   => isset( $rate['label'] ) ? (string) $rate['label'] : $rate_id,
					'state'   => $hidden_by ? 'hidden' : ( '' !== $renamed ? 'renamed' : 'shown' ),
					'by'      => self::named( $hidden_by, $names ),
					'renamed' => $renamed,
				);
				if ( '' !== $renamed && ! $hidden_by ) {
					$entry['by'] = self::named( $rename_rules, $names );
				}
				$shipping[] = $entry;
			}

			$errors = array();
			foreach ( $chk_out->errors() as $e ) {
				$rule     = isset( $e['rule'] ) ? (string) $e['rule'] : '';
				$errors[] = array(
					'code'    => isset( $e['code'] ) ? (string) $e['code'] : '',
					'message' => isset( $e['message'] ) ? (string) $e['message'] : '',
					'rule'    => $rule,
					'name'    => isset( $names[ $rule ] ) ? $names[ $rule ] : '',
				);
			}

			$lines = array();
			foreach ( $ctx->lines() as $line ) {
				$lines[] = array(
					'name'     => isset( $line['name'] ) ? (string) $line['name'] : '',
					'quantity' => isset( $line['quantity'] ) ? (int) $line['quantity'] : 0,
				);
			}

			return array(
				'payment'     => $payment,
				'shipping'    => $shipping,
				'errors'      => $errors,
				'ok'          => 0 === count( $errors ),
				'lines'       => $lines,
				'trace'       => self::trace( $engine->trace() ),
				'failed_open' => array(
					'payment'  => $pay_out->failed_open(),
					'shipping' => $ship_out->failed_open(),
				),
				'cart_total'  => $ctx->cart_total(),
			);
		} catch ( \Throwable $e ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( 'Test a cart failed: ' . $e->getMessage(), array( 'source' => 'tadrik-checkout-rules' ) );
			}
			return self::empty_result( 'failed' );
		}
	}

	/**
	 * Trace entries as the screen shows them: one per rule, only the latest run of each rule per target.
	 *
	 * @param array $trace Engine trace.
	 * @return array
	 */
	private static function trace( array $trace ) {
		$out = array();
		foreach ( $trace as $t ) {
			$reasons = array();
			foreach ( isset( $t['reasons'] ) && is_array( $t['reasons'] ) ? $t['reasons'] : array() as $r ) {
				$reasons[] = array(
					'type'     => isset( $r['type'] ) ? (string) $r['type'] : '',
					'op'       => isset( $r['op'] ) ? (string) $r['op'] : '',
					'expected' => isset( $r['expected'] ) ? $r['expected'] : null,
					'actual'   => isset( $r['actual'] ) ? $r['actual'] : null,
					'result'   => ! empty( $r['result'] ),
				);
			}
			$out[] = array(
				'rule'    => (string) $t['rule'],
				'name'    => (string) $t['name'],
				'target'  => (string) $t['target'],
				'matched' => ! empty( $t['matched'] ),
				'skipped' => isset( $t['skipped'] ) ? $t['skipped'] : null,
				'reasons' => $reasons,
			);
		}
		return $out;
	}

	/**
	 * Rule ids to array( id, name ) pairs.
	 *
	 * @param array $ids   Rule ids.
	 * @param array $names id => name.
	 * @return array
	 */
	private static function named( array $ids, array $names ) {
		$out = array();
		foreach ( array_values( array_unique( array_map( 'strval', $ids ) ) ) as $id ) {
			$out[] = array(
				'id'   => $id,
				'name' => isset( $names[ $id ] ) ? $names[ $id ] : $id,
			);
		}
		return $out;
	}

	/**
	 * A name for a rule: its own, or its id when it has none.
	 *
	 * @param array $rule Stored rule.
	 * @return string
	 */
	private static function rule_name( array $rule ) {
		$name = isset( $rule['name'] ) && is_scalar( $rule['name'] ) ? trim( (string) $rule['name'] ) : '';
		return '' !== $name ? $name : ( isset( $rule['id'] ) ? (string) $rule['id'] : '' );
	}

	/**
	 * Gateway id => title.
	 *
	 * @return array
	 */
	private static function gateway_titles() {
		$out = array();
		foreach ( Tadrik_Checkout_Rules_Schema::sources()['gateways'] as $o ) {
			$out[ $o['value'] ] = $o['label'];
		}
		if ( function_exists( 'WC' ) && WC() && WC()->payment_gateways() ) {
			foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gw ) {
				if ( ! empty( $gw->title ) ) {
					$out[ (string) $id ] = wp_strip_all_tags( $gw->title );
				}
			}
		}
		return $out;
	}

	/**
	 * Clean one address.
	 *
	 * @param mixed $a Raw address.
	 * @return array
	 */
	private static function address( $a ) {
		$a = is_array( $a ) ? $a : array();
		return array(
			'country'  => isset( $a['country'] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $a['country'] ) ) : '',
			'state'    => isset( $a['state'] ) ? strtoupper( preg_replace( '/[^A-Za-z0-9\-]/', '', (string) $a['state'] ) ) : '',
			'postcode' => isset( $a['postcode'] ) ? trim( preg_replace( '/[^A-Za-z0-9 \-]/', '', (string) $a['postcode'] ) ) : '',
		);
	}

	/**
	 * The result when nothing could be run.
	 *
	 * @param string $problem unavailable | failed.
	 * @return array
	 */
	private static function empty_result( $problem ) {
		return array(
			'payment'     => array(),
			'shipping'    => array(),
			'errors'      => array(),
			'ok'          => true,
			'lines'       => array(),
			'trace'       => array(),
			'failed_open' => array(
				'payment'  => false,
				'shipping' => false,
			),
			'problem'     => $problem,
		);
	}
}
