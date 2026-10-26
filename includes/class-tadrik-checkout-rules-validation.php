<?php
/**
 * Stops the orders the rules say can't go through ("Stop the order with a message"), in the classic and
 * the block checkout, and refuses a payment method the rules hide when someone posts it directly.
 *
 * @package Tadrik_Checkout_Rules
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cart and checkout validation.
 */
final class Tadrik_Checkout_Rules_Validation {

	/**
	 * Error codes already shown in this request, so a message is never shown twice.
	 *
	 * @var array
	 */
	private $shown = array();

	/**
	 * Register the hooks.
	 */
	public function init() {
		Tadrik_Checkout_Rules_Runtime::instance();
		add_action( 'woocommerce_check_cart_items', array( $this, 'classic_cart_check' ) );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'classic_checkout_check' ), 10, 2 );
		add_action( 'woocommerce_store_api_cart_errors', array( $this, 'store_api_cart_errors' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'store_api_place_order' ), 10, 2 );
	}

	/**
	 * Classic cart and checkout page: show each message as an error notice.
	 * Skipped during REST requests, where store_api_cart_errors does the work (WooCommerce's Store API also fires
	 * this action and would show the message twice).
	 */
	public function classic_cart_check() {
		try {
			if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
				return;
			}
			foreach ( $this->errors() as $error ) {
				if ( isset( $this->shown[ $error['code'] ] ) ) {
					continue;
				}
				$this->shown[ $error['code'] ] = true;
				wc_add_notice( esc_html( $error['message'] ), 'error' );
			}
		} catch ( \Throwable $e ) {
			Tadrik_Checkout_Rules_Runtime::instance()->log( 'validation-cart', $e );
		}
	}

	/**
	 * Classic final gate, when the order is placed. WooCommerce's validate_checkout() also runs the cart check, so
	 * messages already shown by classic_cart_check() are skipped here.
	 *
	 * @param array    $data   Posted checkout data.
	 * @param WP_Error $errors Validation errors.
	 */
	public function classic_checkout_check( $data, $errors ) {
		try {
			if ( ! ( $errors instanceof WP_Error ) ) {
				return;
			}
			foreach ( $this->errors() as $error ) {
				if ( isset( $this->shown[ $error['code'] ] ) ) {
					continue;
				}
				$this->shown[ $error['code'] ] = true;
				$errors->add( $error['code'], esc_html( $error['message'] ) );
			}
			$payment = is_array( $data ) && isset( $data['payment_method'] ) ? (string) $data['payment_method'] : '';
			if ( $this->payment_hidden( $payment ) ) {
				$errors->add( 'tadrik_checkout_rules_payment_hidden', esc_html( self::payment_message() ) );
			}
		} catch ( \Throwable $e ) {
			Tadrik_Checkout_Rules_Runtime::instance()->log( 'validation-checkout', $e );
		}
	}

	/**
	 * Block checkout: the Store API's cart validation asks for errors; the cart and checkout blocks show them.
	 *
	 * @param WP_Error $errors Errors so far.
	 * @param WC_Cart  $cart   The cart.
	 */
	public function store_api_cart_errors( $errors, $cart = null ) {
		unset( $cart );
		try {
			if ( ! ( $errors instanceof WP_Error ) ) {
				return;
			}
			foreach ( $this->errors() as $error ) {
				$errors->add( $error['code'], wp_strip_all_tags( $error['message'] ) );
			}
		} catch ( \Throwable $e ) {
			Tadrik_Checkout_Rules_Runtime::instance()->log( 'validation-store-api-cart', $e );
		}
	}

	/**
	 * Block checkout, when the order is placed: a hard stop.
	 *
	 * @param WC_Order        $order   The order being built.
	 * @param WP_REST_Request $request The request.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException To refuse the order.
	 */
	public function store_api_place_order( $order, $request = null ) {
		unset( $order );
		$stop = null;
		try {
			$messages = array();
			foreach ( $this->errors() as $error ) {
				$messages[] = wp_strip_all_tags( $error['message'] );
			}
			if ( $messages ) {
				$stop = array( 'tadrik_checkout_rules_blocked', implode( ' ', $messages ) );
			} elseif ( is_object( $request ) && $this->payment_hidden( (string) $request->get_param( 'payment_method' ) ) ) {
				$stop = array( 'tadrik_checkout_rules_payment_hidden', self::payment_message() );
			}
		} catch ( \Throwable $e ) {
			Tadrik_Checkout_Rules_Runtime::instance()->log( 'validation-store-api-order', $e );
			return;
		}
		if ( $stop ) {
			if ( class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the exception only stops the order; WooCommerce escapes the message when it prints it.
				throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( $stop[0], $stop[1], 400 );
			}
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the exception only stops the order; WooCommerce escapes the message when it prints it.
			throw new \Exception( $stop[1] ); // Very old WooCommerce: the generic exception still stops the order.
		}
	}

	/**
	 * Messages of the matching "Stop the order" rules for the live cart.
	 *
	 * @return array List of array( code, message, rule ).
	 */
	private function errors() {
		$runtime = Tadrik_Checkout_Rules_Runtime::instance();
		if ( ! $runtime->should_run() ) {
			return array();
		}
		$out = $runtime->outcome( 'checkout', Tadrik_Checkout_Rules_Context_Factory::from_cart(), array() );
		return $out->errors();
	}

	/**
	 * Do the rules hide this payment method for the live cart? (Fail open: an empty or unknown answer is "no".)
	 *
	 * @param string $gateway_id Posted payment method.
	 * @return bool
	 */
	private function payment_hidden( $gateway_id ) {
		if ( '' === $gateway_id ) {
			return false;
		}
		$runtime = Tadrik_Checkout_Rules_Runtime::instance();
		if ( ! $runtime->should_run() ) {
			return false;
		}
		$offered = array_map( 'strval', array_keys( (array) WC()->payment_gateways->get_available_payment_gateways() ) );
		if ( in_array( $gateway_id, $offered, true ) ) {
			return false;
		}
		// Not on offer. Is it us? Ask the engine about every enabled gateway and see whether this one is hidden.
		$ids = Tadrik_Checkout_Rules_Context_Factory::preview_payment_ids();
		$out = $runtime->outcome( 'payment', Tadrik_Checkout_Rules_Context_Factory::from_cart(), $ids );
		return ! $out->failed_open() && isset( $out->hidden()[ $gateway_id ] );
	}

	/**
	 * Shown when a hidden payment method is posted directly.
	 *
	 * @return string
	 */
	private static function payment_message() {
		return __( "That payment method isn't available for this order. Please choose another.", 'tadrik-checkout-rules' );
	}
}
