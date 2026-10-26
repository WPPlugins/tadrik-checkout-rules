<?php
/**
 * Hides, narrows and renames shipping rates according to the rules.
 *
 * @package Tadrik_Checkout_Rules
 */

defined( 'ABSPATH' ) || exit;

/**
 * Filters on woocommerce_package_rates and woocommerce_cart_shipping_packages.
 */
final class Tadrik_Checkout_Rules_Shipping {

	/**
	 * Register the hooks.
	 */
	public function init() {
		Tadrik_Checkout_Rules_Runtime::instance();
		add_filter( 'woocommerce_cart_shipping_packages', array( $this, 'add_package_hash' ), 100 );
		add_filter( 'woocommerce_package_rates', array( $this, 'filter_rates' ), 100, 2 );
	}

	/**
	 * WooCommerce caches the rates of a package in the session under a hash of the package. The rules also depend on
	 * things the package doesn't carry (role, rule version, billing address, the minute), so they go in as a package
	 * key: when any of them changes, the hash changes and the rates are worked out again.
	 *
	 * @param array $packages Shipping packages.
	 * @return array
	 */
	public function add_package_hash( $packages ) {
		try {
			$runtime = Tadrik_Checkout_Rules_Runtime::instance();
			if ( ! is_array( $packages ) || ! $packages || ! $runtime->should_run() ) {
				return $packages;
			}
			$ctx = Tadrik_Checkout_Rules_Context_Factory::from_cart();
			$sig = array(
				'v'     => class_exists( 'Tadrik_Checkout_Rules_Store' ) ? Tadrik_Checkout_Rules_Store::version() : (int) get_option( 'tadrik_checkout_rules_version', 0 ),
				'roles' => $ctx->roles(),
				'user'  => $ctx->user_id(),
			);
			if ( $runtime->uses( 'billing_country' ) || $runtime->uses( 'billing_postcode' ) ) {
				$sig['billing'] = $ctx->address( 'billing' );
			}
			if ( $runtime->uses( 'customer_email' ) ) {
				$sig['email'] = $ctx->email();
			}
			if ( $runtime->uses( 'day_time' ) ) {
				$sig['minute'] = $ctx->now()->format( 'YmdHi' );
			}
			if ( $runtime->uses( 'customer_orders' ) ) {
				$sig['orders'] = $ctx->customer_orders();
			}
			$hash = md5( (string) wp_json_encode( $sig ) );
			foreach ( $packages as $key => $package ) {
				if ( is_array( $package ) ) {
					$packages[ $key ]['tadrik_checkout_rules'] = array(
						'h' => $hash,
						'k' => (string) $key,
					);
				}
			}
			return $packages;
		} catch ( \Throwable $e ) {
			Tadrik_Checkout_Rules_Runtime::instance()->log( 'shipping-hash', $e );
			return $packages;
		}
	}

	/**
	 * Remove, narrow and rename the rates of one package. A throw leaves WooCommerce's rates untouched.
	 *
	 * @param array $rates   Rate id => WC_Shipping_Rate.
	 * @param array $package The package.
	 * @return array
	 */
	public function filter_rates( $rates, $package ) {
		try {
			$runtime = Tadrik_Checkout_Rules_Runtime::instance();
			if ( ! is_array( $rates ) || ! $rates || ! $runtime->should_run() ) {
				return $rates;
			}
			$key = isset( $package['tadrik_checkout_rules']['k'] ) ? $package['tadrik_checkout_rules']['k'] : '0';
			$ctx = Tadrik_Checkout_Rules_Context_Factory::from_cart( is_array( $package ) ? $package : null )->with_rates( self::rate_map( $rates ) );
			$out = $runtime->outcome( 'shipping', $ctx, array_map( 'strval', array_keys( $rates ) ) );

			if ( $out->failed_open() ) {
				Tadrik_Checkout_Rules_Activity::note_failopen( 'shipping', $out->rule_ids() );
			}
			$hidden = $out->hidden();
			$labels = $out->labels();
			$kept   = array();
			foreach ( $rates as $id => $rate ) {
				if ( isset( $hidden[ (string) $id ] ) ) {
					continue;
				}
				if ( isset( $labels[ (string) $id ] ) && is_object( $rate ) && method_exists( $rate, 'set_label' ) ) {
					$rate->set_label( $labels[ (string) $id ] );
				}
				$kept[ $id ] = $rate;
			}
			$runtime->remember_shipping( $key, self::summary( $out ) );
			return $kept;
		} catch ( \Throwable $e ) {
			Tadrik_Checkout_Rules_Runtime::instance()->log( 'shipping', $e );
			return $rates;
		}
	}

	/**
	 * What the engine needs to know about each rate.
	 *
	 * @param array $rates Rate id => WC_Shipping_Rate.
	 * @return array rate_id => array( method_id, instance_id, label )
	 */
	public static function rate_map( array $rates ) {
		$map = array();
		foreach ( $rates as $id => $rate ) {
			$bits = explode( ':', (string) $id );
			$info = array(
				'method_id'   => $bits[0],
				'instance_id' => isset( $bits[1] ) && ctype_digit( $bits[1] ) ? (int) $bits[1] : 0,
				'label'       => (string) $id,
			);
			if ( is_object( $rate ) ) {
				if ( method_exists( $rate, 'get_method_id' ) ) {
					$info['method_id'] = (string) $rate->get_method_id();
				}
				if ( method_exists( $rate, 'get_instance_id' ) ) {
					$info['instance_id'] = (int) $rate->get_instance_id();
				}
				if ( method_exists( $rate, 'get_label' ) ) {
					$info['label'] = (string) $rate->get_label();
				}
			}
			$map[ (string) $id ] = $info;
		}
		return $map;
	}

	/**
	 * Short record of what happened to one package (kept in the session for the activity log).
	 *
	 * @param Tadrik_Checkout_Rules_Outcome $out Outcome.
	 * @return array Array( rules => ids, effects => strings ).
	 */
	private static function summary( $out ) {
		$effects = array();
		foreach ( $out->hidden() as $id => $unused ) {
			unset( $unused );
			$effects[] = 'Hid shipping: ' . $id;
		}
		foreach ( $out->labels() as $id => $label ) {
			$effects[] = 'Renamed ' . $id . ' to ' . $label;
		}
		return array(
			'rules'   => $out->changed() ? $out->rule_ids() : array(),
			'effects' => $effects,
		);
	}
}
