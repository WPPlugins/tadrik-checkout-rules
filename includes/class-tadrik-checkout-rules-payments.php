<?php
/**
 * Hides payment methods that the rules say don't fit this order.
 *
 * @package Tadrik_Checkout_Rules
 */

defined( 'ABSPATH' ) || exit;

/**
 * Filter on woocommerce_available_payment_gateways. Applies to the classic and the block checkout alike.
 */
final class Tadrik_Checkout_Rules_Payments {

	/**
	 * Register the hook.
	 */
	public function init() {
		Tadrik_Checkout_Rules_Runtime::instance();
		add_filter( 'woocommerce_available_payment_gateways', array( $this, 'filter_gateways' ), 100 );
	}

	/**
	 * Remove the gateways the rules hide. Anything that goes wrong leaves the list as WooCommerce built it.
	 *
	 * @param array $gateways Gateway id => gateway.
	 * @return array
	 */
	public function filter_gateways( $gateways ) {
		try {
			$runtime = Tadrik_Checkout_Rules_Runtime::instance();
			if ( ! is_array( $gateways ) || ! $gateways || ! $runtime->should_run() ) {
				return $gateways;
			}
			$out = $runtime->outcome( 'payment', Tadrik_Checkout_Rules_Context_Factory::from_cart(), array_map( 'strval', array_keys( $gateways ) ) );
			if ( $out->failed_open() ) {
				Tadrik_Checkout_Rules_Activity::note_failopen( 'payment', $out->rule_ids() );
				return $gateways;
			}
			$hidden = $out->hidden();
			if ( ! $hidden ) {
				return $gateways;
			}
			$kept = array();
			foreach ( $gateways as $id => $gateway ) {
				if ( ! isset( $hidden[ (string) $id ] ) ) {
					$kept[ $id ] = $gateway;
				}
			}
			return $kept;
		} catch ( \Throwable $e ) {
			Tadrik_Checkout_Rules_Runtime::instance()->log( 'payments', $e );
			return $gateways;
		}
	}
}
