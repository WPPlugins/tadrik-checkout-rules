<?php
/**
 * The Rules and Test a cart tabs: PHP prints the frame, the warnings and the recent orders;
 * assets/admin.js draws the table, the drawer and the test form.
 *
 * @package Tadrik_Checkout_Rules
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin screens.
 */
final class Tadrik_Checkout_Rules_Admin_Page {

	const HOOK = 'woocommerce_page_tadrik-checkout-rules';

	/**
	 * Register hooks.
	 */
	public function init() {
		// Priority 20: WooCommerce registers woocommerce_admin_styles / selectWoo on this hook at 10, and we need them registered.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
	}

	/**
	 * Load the scripts and styles on our page only.
	 *
	 * @param string $hook Admin page hook.
	 */
	public function enqueue( $hook ) {
		if ( self::HOOK !== $hook ) {
			return;
		}

		$deps = array( 'wp-api-fetch' );
		foreach ( array( 'jquery-ui-sortable', 'selectWoo' ) as $handle ) {
			if ( wp_script_is( $handle, 'registered' ) ) {
				wp_enqueue_script( $handle );
				$deps[] = $handle;
			}
		}
		$styles = array();
		if ( wp_style_is( 'woocommerce_admin_styles', 'registered' ) ) {
			wp_enqueue_style( 'woocommerce_admin_styles' );
			$styles[] = 'woocommerce_admin_styles';
		}

		wp_enqueue_style( 'tadrik-checkout-rules-admin', TADRIK_CHECKOUT_RULES_URL . 'assets/admin.css', $styles, TADRIK_CHECKOUT_RULES_VERSION );
		wp_enqueue_script( 'tadrik-checkout-rules-admin', TADRIK_CHECKOUT_RULES_URL . 'assets/admin.js', $deps, TADRIK_CHECKOUT_RULES_VERSION, true );

		$config = array(
			'restNamespace' => Tadrik_Checkout_Rules_Rest::NS,
			'ui'            => Tadrik_Checkout_Rules_Schema::ui(),
			'rulesUrl'      => Tadrik_Checkout_Rules_Menu::url( 'rules' ),
			'search'        => array(
				'url'    => admin_url( 'admin-ajax.php' ),
				'action' => 'woocommerce_json_search_products_and_variations',
				'nonce'  => wp_create_nonce( 'search-products' ),
			),
			'now'           => current_time( 'Y-m-d\TH:i' ),
		);
		wp_add_inline_script(
			'tadrik-checkout-rules-admin',
			'window.tadrikCR = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
			'before'
		);
	}

	/**
	 * The Rules tab.
	 */
	public function render_rules_tab() {
		$this->render_failopen();
		echo '<div id="tcr-rules" class="tcr-app" data-app="rules">';
		echo '<p class="tcr-loading">' . esc_html__( 'Loading…', 'tadrik-checkout-rules' ) . '</p>';
		echo '</div>';
		echo '<noscript><p>' . esc_html__( 'Checkout Rules needs JavaScript to show your rules.', 'tadrik-checkout-rules' ) . '</p></noscript>';
		$this->render_recent();
	}

	/**
	 * The Test a cart tab.
	 */
	public function render_test_tab() {
		echo '<div id="tcr-test" class="tcr-app" data-app="test">';
		echo '<p class="tcr-loading">' . esc_html__( 'Loading…', 'tadrik-checkout-rules' ) . '</p>';
		echo '</div>';
		echo '<noscript><p>' . esc_html__( 'Checkout Rules needs JavaScript to test a cart.', 'tadrik-checkout-rules' ) . '</p></noscript>';
	}

	/**
	 * The fail-open warnings (SPEC section 7), newest first.
	 */
	private function render_failopen() {
		if ( ! class_exists( 'Tadrik_Checkout_Rules_Activity' ) || ! method_exists( 'Tadrik_Checkout_Rules_Activity', 'failopen_warnings' ) ) {
			return;
		}
		$warnings = Tadrik_Checkout_Rules_Activity::failopen_warnings();
		if ( ! is_array( $warnings ) || ! $warnings ) {
			return;
		}
		$shown = 0;
		foreach ( $warnings as $w ) {
			if ( ! is_array( $w ) || $shown >= 3 ) {
				continue;
			}
			++$shown;
			$time   = $this->time_of( $w );
			$target = isset( $w['target'] ) && 'shipping' === $w['target'] ? 'shipping' : 'payment';
			$rules  = $this->rule_names( isset( $w['rules'] ) ? $w['rules'] : array() );
			$date   = $time ? wp_date( get_option( 'date_format' ), $time ) : '';

			if ( 'shipping' === $target ) {
				/* translators: 1: date, 2: rule names. */
				$text = __( 'On %1$s, your rules would have hidden every shipping method on a checkout (%2$s). Tadrik showed them all instead, so the customer could still pay. To stop an order on purpose, use “Stop the order with a message”.', 'tadrik-checkout-rules' );
			} else {
				/* translators: 1: date, 2: rule names. */
				$text = __( 'On %1$s, your rules would have hidden every payment method on a checkout (%2$s). Tadrik showed them all instead, so the customer could still pay. To stop an order on purpose, use “Stop the order with a message”.', 'tadrik-checkout-rules' );
			}
			echo '<div class="notice notice-warning inline tcr-failopen"><p>' . esc_html( sprintf( $text, $date, $rules ) ) . '</p></div>';
		}
	}

	/**
	 * The last 10 orders a rule changed.
	 */
	private function render_recent() {
		$rows = array();
		if ( class_exists( 'Tadrik_Checkout_Rules_Activity' ) && method_exists( 'Tadrik_Checkout_Rules_Activity', 'recent' ) ) {
			$rows = Tadrik_Checkout_Rules_Activity::recent( 10 );
		}
		echo '<section class="tcr-recent" aria-labelledby="tcr-recent-title">';
		echo '<h2 id="tcr-recent-title">' . esc_html__( 'Recent orders your rules changed', 'tadrik-checkout-rules' ) . '</h2>';
		if ( ! is_array( $rows ) || ! $rows ) {
			echo '<p class="tcr-muted">' . esc_html__( 'None yet.', 'tadrik-checkout-rules' ) . '</p></section>';
			return;
		}
		echo '<table class="widefat striped tcr-recent-table"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Order', 'tadrik-checkout-rules' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'When', 'tadrik-checkout-rules' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Rule', 'tadrik-checkout-rules' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Effect', 'tadrik-checkout-rules' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$order_id = isset( $row['order_id'] ) ? absint( $row['order_id'] ) : ( isset( $row['order'] ) ? absint( $row['order'] ) : 0 );
			$time     = $this->time_of( $row );
			$effect   = isset( $row['effect'] ) && is_scalar( $row['effect'] ) ? (string) $row['effect'] : '';

			echo '<tr><td>';
			if ( $order_id ) {
				$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
				$url   = $order ? $order->get_edit_order_url() : '';
				if ( $url ) {
					echo '<a href="' . esc_url( $url ) . '">#' . esc_html( (string) $order_id ) . '</a>';
				} else {
					echo '#' . esc_html( (string) $order_id );
				}
			}
			echo '</td><td>';
			if ( $time ) {
				/* translators: %s: how long ago, for example "3 hours". */
				echo esc_html( sprintf( __( '%s ago', 'tadrik-checkout-rules' ), human_time_diff( $time, time() ) ) );
			}
			echo '</td><td>' . esc_html( $this->rule_names( isset( $row['rules'] ) ? $row['rules'] : ( isset( $row['rule'] ) ? $row['rule'] : array() ) ) ) . '</td>';
			echo '<td>' . esc_html( $this->effect_label( $effect ) ) . '</td></tr>';
		}
		echo '</tbody></table></section>';
	}

	/**
	 * Method title for a gateway or shipping id ("flat_rate:1" -> "Flat rate"); the id itself when unknown.
	 *
	 * @param string $id Method id.
	 * @return string
	 */
	private function method_title( $id ) {
		$id = (string) $id;
		if ( ! function_exists( 'WC' ) || ! WC() ) {
			return $id;
		}
		$type = false !== strpos( $id, ':' ) ? substr( $id, 0, strpos( $id, ':' ) ) : $id;
		if ( 'pickup_location' === $type ) {
			return __( 'Local pickup', 'tadrik-checkout-rules' );
		}
		if ( WC()->payment_gateways() ) {
			$gateways = WC()->payment_gateways()->payment_gateways();
			if ( isset( $gateways[ $id ] ) && method_exists( $gateways[ $id ], 'get_method_title' ) && '' !== $gateways[ $id ]->get_method_title() ) {
				return wp_strip_all_tags( $gateways[ $id ]->get_method_title() );
			}
		}
		if ( WC()->shipping() ) {
			$methods = WC()->shipping()->get_shipping_methods();
			if ( isset( $methods[ $type ] ) && '' !== $methods[ $type ]->get_method_title() ) {
				return wp_strip_all_tags( $methods[ $type ]->get_method_title() );
			}
		}
		return $id;
	}

	/**
	 * Turn a stored effect ("Hid shipping: flat_rate:1; Hid payment: bacs") into method titles.
	 *
	 * @param string $effect Stored effect text.
	 * @return string
	 */
	private function effect_label( $effect ) {
		$out = array();
		foreach ( explode( '; ', $effect ) as $part ) {
			if ( preg_match( '/^Hid (payment|shipping): (.+)$/', $part, $m ) ) {
				$title = $this->method_title( $m[2] );
				/* translators: %s: payment method name, for example Cash on delivery. */
				$out[] = 'payment' === $m[1] ? sprintf( __( 'Hid payment: %s', 'tadrik-checkout-rules' ), $title ) : sprintf( __( 'Hid shipping: %s', 'tadrik-checkout-rules' ), $title );
			} elseif ( preg_match( '/^Renamed (\S+) to (.+)$/', $part, $m ) ) {
				/* translators: 1: method name, 2: the new label. */
				$out[] = sprintf( __( 'Renamed %1$s to %2$s', 'tadrik-checkout-rules' ), $this->method_title( $m[1] ), $m[2] );
			} else {
				$out[] = $part;
			}
		}
		return implode( '; ', $out );
	}

	/**
	 * A timestamp from an activity row.
	 *
	 * @param array $row Row.
	 * @return int
	 */
	private function time_of( array $row ) {
		foreach ( array( 'time', 'ts', 'at', 'date' ) as $key ) {
			if ( isset( $row[ $key ] ) ) {
				return is_numeric( $row[ $key ] ) ? (int) $row[ $key ] : (int) strtotime( (string) $row[ $key ] );
			}
		}
		return 0;
	}

	/**
	 * Rule ids (or names) as a readable list of rule names.
	 *
	 * @param mixed $rules Id, name or list of them.
	 * @return string
	 */
	private function rule_names( $rules ) {
		$names = array();
		foreach ( (array) $rules as $r ) {
			if ( is_array( $r ) ) {
				// Activity rows carry array( id, name ).
				$id = isset( $r['id'] ) ? (string) $r['id'] : '';
				$names[] = ! empty( $r['name'] ) ? (string) $r['name'] : $id;
				continue;
			}
			if ( ! is_scalar( $r ) ) {
				continue;
			}
			$rule = Tadrik_Checkout_Rules_Store::get( (string) $r );
			if ( $rule && ! empty( $rule['name'] ) ) {
				$names[] = (string) $rule['name'];
			} else {
				$names[] = (string) $r;
			}
		}
		return implode( ', ', array_unique( $names ) );
	}
}
