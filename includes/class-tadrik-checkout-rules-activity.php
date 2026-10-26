<?php
/**
 * Activity log: which orders a rule changed, and when the rules would have emptied a list (fail open).
 *
 * @package Tadrik_Checkout_Rules
 */

defined( 'ABSPATH' ) || exit;

/**
 * Order meta, a ring buffer option and the fail-open warnings.
 */
final class Tadrik_Checkout_Rules_Activity {

	const BUFFER      = 'tadrik_checkout_rules_activity';
	const FAILOPEN    = 'tadrik_checkout_rules_failopen';
	const META        = '_tadrik_checkout_rules';
	const BUFFER_SIZE = 50;
	const FAILOPEN_MAX = 20;
	/** Don't write the same warning more often than this (seconds). */
	const FAILOPEN_GAP = 3600;

	/**
	 * Signatures noted in this request.
	 *
	 * @var array
	 */
	private static $noted = array();

	/**
	 * Register the hooks.
	 */
	public function init() {
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'record_classic' ), 20, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'record' ), 20, 1 );
	}

	/**
	 * Classic checkout passes an order id.
	 *
	 * @param int $order_id Order id.
	 */
	public function record_classic( $order_id ) {
		$this->record( $order_id );
	}

	/**
	 * Note the rules that changed this order's checkout (meta + ring buffer). Does nothing when nothing changed.
	 *
	 * @param WC_Order|int $order The order or its id.
	 */
	public function record( $order ) {
		try {
			if ( is_numeric( $order ) ) {
				$order = wc_get_order( (int) $order );
			}
			if ( ! ( $order instanceof WC_Order ) ) {
				return;
			}
			$runtime = Tadrik_Checkout_Rules_Runtime::instance();
			$ids     = array();
			$effects = array();
			foreach ( $runtime->last_outcomes() as $pair ) {
				list( $target, $out ) = $pair;
				if ( ! $out->changed() ) {
					continue;
				}
				foreach ( $out->hidden() as $id => $unused ) {
					unset( $unused );
					$effects[] = ( 'payment' === $target ? 'Hid payment: ' : 'Hid shipping: ' ) . $id;
				}
				foreach ( $out->labels() as $id => $label ) {
					$effects[] = 'Renamed ' . $id . ' to ' . $label;
				}
				foreach ( $out->rule_ids() as $rid ) {
					$ids[ $rid ] = $rid;
				}
			}
			foreach ( $runtime->recalled_shipping() as $summary ) {
				foreach ( (array) $summary['rules'] as $rid ) {
					$ids[ $rid ] = $rid;
				}
				$effects = array_merge( $effects, (array) $summary['effects'] );
			}
			if ( ! $ids ) {
				return;
			}
			$effects = array_values( array_unique( $effects ) );
			$rules   = array();
			foreach ( $ids as $rid ) {
				$rules[] = array(
					'id'   => $rid,
					'name' => $runtime->rule_name( $rid ),
				);
			}
			$order->update_meta_data( self::META, array_values( $ids ) );
			$order->save_meta_data();

			$buffer   = get_option( self::BUFFER, array() );
			$buffer   = is_array( $buffer ) ? $buffer : array();
			$buffer[] = array(
				'time'     => time(),
				'order_id' => (int) $order->get_id(),
				'rules'    => $rules,
				'effect'   => implode( '; ', $effects ),
			);
			update_option( self::BUFFER, array_slice( $buffer, -self::BUFFER_SIZE ), false );
		} catch ( \Throwable $e ) {
			Tadrik_Checkout_Rules_Runtime::instance()->log( 'activity', $e );
		}
	}

	/**
	 * Recent orders a rule changed, newest first.
	 *
	 * @param int $limit How many.
	 * @return array List of array( time, order_id, rules => list of array( id, name ), effect ).
	 */
	public static function recent( $limit = 10 ) {
		$buffer = get_option( self::BUFFER, array() );
		if ( ! is_array( $buffer ) ) {
			return array();
		}
		return array_slice( array_reverse( $buffer ), 0, max( 0, (int) $limit ) );
	}

	/**
	 * Fail-open warnings, newest first: list of array( time, target, rules => list of array( id, name ) ).
	 *
	 * @return array
	 */
	public static function failopen_warnings() {
		$list = get_option( self::FAILOPEN, array() );
		return is_array( $list ) ? array_reverse( $list ) : array();
	}

	/**
	 * Clear the fail-open warnings (the owner dismissed them).
	 */
	public static function dismiss_failopen() {
		delete_option( self::FAILOPEN );
	}

	/**
	 * Note that the rules would have hidden every method of a list and Tadrik showed them all instead.
	 * Written at most once an hour for the same target and rules.
	 *
	 * @param string $target   payment | shipping.
	 * @param array  $rule_ids Rules that would have emptied the list.
	 */
	public static function note_failopen( $target, array $rule_ids ) {
		try {
			sort( $rule_ids );
			$sig = $target . '|' . implode( ',', $rule_ids );
			if ( isset( self::$noted[ $sig ] ) ) {
				return;
			}
			self::$noted[ $sig ] = true;

			$list = get_option( self::FAILOPEN, array() );
			$list = is_array( $list ) ? $list : array();
			$now  = time();
			foreach ( $list as $entry ) {
				if ( isset( $entry['sig'], $entry['time'] ) && $entry['sig'] === $sig && ( $now - (int) $entry['time'] ) < self::FAILOPEN_GAP ) {
					return;
				}
			}
			$runtime = Tadrik_Checkout_Rules_Runtime::instance();
			$rules   = array();
			foreach ( $rule_ids as $rid ) {
				$rules[] = array(
					'id'   => $rid,
					'name' => $runtime->rule_name( $rid ),
				);
			}
			$list[] = array(
				'time'   => $now,
				'target' => $target,
				'rules'  => $rules,
				'sig'    => $sig,
			);
			update_option( self::FAILOPEN, array_slice( $list, -self::FAILOPEN_MAX ), false );
		} catch ( \Throwable $e ) {
			Tadrik_Checkout_Rules_Runtime::instance()->log( 'failopen', $e );
		}
	}
}
