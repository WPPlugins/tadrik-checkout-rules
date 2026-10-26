<?php
/**
 * The WooCommerce submenu page and its tabs.
 *
 * @package Tadrik_Checkout_Rules
 */

defined( 'ABSPATH' ) || exit;

/**
 * Submenu and tab router.
 */
final class Tadrik_Checkout_Rules_Menu {

	const SLUG       = 'tadrik-checkout-rules';
	const CAPABILITY = 'manage_woocommerce';

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 60 );
	}

	/**
	 * Add the page under WooCommerce.
	 */
	public function add_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Checkout Rules', 'tadrik-checkout-rules' ),
			__( 'Checkout Rules', 'tadrik-checkout-rules' ),
			self::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Address of one tab.
	 *
	 * @param string $tab Tab slug.
	 * @return string
	 */
	public static function url( $tab = 'rules' ) {
		return add_query_arg(
			array(
				'page' => self::SLUG,
				'tab'  => sanitize_key( $tab ),
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Tabs as slug => label. The filter can add tabs (print them on the
	 * tadrik_checkout_rules_render_tab_{slug} action); "More Tadrik tools" is always last.
	 *
	 * PRODUCT-SPECIFIC: the default tabs before "tools".
	 *
	 * @return array
	 */
	private function tabs() {
		$tabs = array(
			'rules' => __( 'Rules', 'tadrik-checkout-rules' ),
			'test'  => __( 'Test a cart', 'tadrik-checkout-rules' ),
		);

		$filtered = apply_filters( 'tadrik_checkout_rules_tabs', $tabs );
		$tabs     = array();
		if ( is_array( $filtered ) ) {
			foreach ( $filtered as $slug => $label ) {
				$slug = sanitize_key( $slug );
				if ( '' !== $slug && 'tools' !== $slug && is_string( $label ) ) {
					$tabs[ $slug ] = $label;
				}
			}
		}

		$tabs['tools'] = __( 'More Tadrik tools', 'tadrik-checkout-rules' );
		return $tabs;
	}

	/**
	 * Print the page.
	 */
	public function render() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to see this page.', 'tadrik-checkout-rules' ), '', array( 'response' => 403 ) );
		}

		$tabs = $this->tabs();
		// A tab name only picks which of our own tabs to show; nothing is saved here.
		$current = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $tabs[ $current ] ) ) {
			reset( $tabs );
			$current = (string) key( $tabs );
		}

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Checkout Rules', 'tadrik-checkout-rules' ) . '</h1>';
		echo '<p>' . esc_html__( 'Decide which payment and shipping methods each customer sees, and which orders can\'t go through.', 'tadrik-checkout-rules' ) . '</p>';

		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Checkout Rules', 'tadrik-checkout-rules' ) . '">';
		foreach ( $tabs as $slug => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
				esc_url( self::url( $slug ) ),
				$slug === $current ? ' nav-tab-active' : '',
				$slug === $current ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';

		echo '<div class="tadrik-tab tadrik-tab-' . esc_attr( $current ) . '">';
		$this->render_tab( $current );
		echo '</div></div>';
	}

	/**
	 * Print one tab. PRODUCT-SPECIFIC: map the product's tabs to its screens.
	 *
	 * @param string $tab Tab slug.
	 */
	private function render_tab( $tab ) {
		if ( 'tools' === $tab ) {
			Tadrik_Checkout_Rules_More_Tools::render();
			return;
		}
		if ( 'rules' === $tab ) {
			$this->render_part( 'admin-page', 'render_rules_tab' );
			return;
		}
		if ( 'test' === $tab ) {
			$this->render_part( 'admin-page', 'render_test_tab' );
			return;
		}
		do_action( 'tadrik_checkout_rules_render_tab_' . $tab );
	}

	/**
	 * Call a part's screen, or say it isn't there yet.
	 *
	 * @param string $part   Part name in the main class, for example 'admin-page'.
	 * @param string $method Method to call.
	 */
	private function render_part( $part, $method ) {
		$object = Tadrik_Checkout_Rules::instance()->part( $part );
		if ( is_object( $object ) && method_exists( $object, $method ) ) {
			$object->$method();
			return;
		}
		echo '<p>' . esc_html__( 'This screen is not available in this build.', 'tadrik-checkout-rules' ) . '</p>';
	}
}
