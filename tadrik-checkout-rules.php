<?php
/**
 * Plugin Name:          Tadrik Checkout Rules – Hide Payment & Shipping Methods for WooCommerce
 * Description:          Show each customer only the payment and shipping methods that fit: rules by cart total, country, role, product or category, plus a minimum order.
 * Version:              1.0.0
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Tadrik
 * Author URI:           https://tadrik.com/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          tadrik-checkout-rules
 * Domain Path:          /languages
 * WC requires at least: 8.6
 * WC tested up to:      11.2
 *
 * @package Tadrik_Checkout_Rules
 */

defined( 'ABSPATH' ) || exit;

// A second copy of this plugin (for example the free and the Pro folder both active) does nothing.
if ( defined( 'TADRIK_CHECKOUT_RULES_VERSION' ) ) {
	return;
}

define( 'TADRIK_CHECKOUT_RULES_VERSION', '1.0.0' );
// BUILD-FLAG: build.sh rewrites the next line to true for the launch zip (everything free). Keep it false here.
define( 'TADRIK_CHECKOUT_RULES_LAUNCH', true );
define( 'TADRIK_CHECKOUT_RULES_FILE', __FILE__ );
define( 'TADRIK_CHECKOUT_RULES_DIR', plugin_dir_path( __FILE__ ) );
define( 'TADRIK_CHECKOUT_RULES_URL', plugin_dir_url( __FILE__ ) );

// Freemius first, before anything else runs. Works with or without the freemius/ folder.
require_once TADRIK_CHECKOUT_RULES_DIR . 'includes/freemius.php';
require_once TADRIK_CHECKOUT_RULES_DIR . 'includes/class-tadrik-checkout-rules-uninstall.php';

/*
 * Clean-up when the plugin is deleted. With Freemius active it runs on Freemius's own
 * "after_uninstall" event (Freemius needs that slot, so there is no uninstall.php).
 * Without it, WordPress's uninstall hook does the same.
 */
if ( function_exists( 'tadrik_checkout_rules_fs' ) && tadrik_checkout_rules_fs() ) {
	tadrik_checkout_rules_fs()->add_action( 'after_uninstall', array( 'Tadrik_Checkout_Rules_Uninstall', 'run' ) );
} else {
	register_uninstall_hook( __FILE__, array( 'Tadrik_Checkout_Rules_Uninstall', 'run' ) );
}

add_action( 'before_woocommerce_init', 'tadrik_checkout_rules_declare_compatibility' );

/**
 * Tell WooCommerce this plugin works with order storage in its own tables (HPOS)
 * and with the block cart and checkout.
 */
function tadrik_checkout_rules_declare_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', TADRIK_CHECKOUT_RULES_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', TADRIK_CHECKOUT_RULES_FILE, true );
	}
}

add_action( 'plugins_loaded', 'tadrik_checkout_rules_boot' );

/**
 * Load the plugin once WooCommerce is available.
 */
function tadrik_checkout_rules_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'tadrik_checkout_rules_missing_woocommerce_notice' );
		return;
	}

	require_once TADRIK_CHECKOUT_RULES_DIR . 'includes/class-tadrik-checkout-rules.php';

	Tadrik_Checkout_Rules::instance()->init();
}

/**
 * Shown when WooCommerce is missing. The plugin then loads nothing else.
 */
function tadrik_checkout_rules_missing_woocommerce_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>';
	echo esc_html__( 'Tadrik Checkout Rules needs WooCommerce. Install and activate WooCommerce to use it.', 'tadrik-checkout-rules' );
	echo '</p></div>';
}
