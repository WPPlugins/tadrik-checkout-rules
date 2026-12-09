<?php
/**
 * Clean-up when the plugin is deleted (not when it is only deactivated).
 *
 * Removes the plugin's own options. Orders are left exactly as they are: they are the
 * store's records.
 *
 * @package Tadrik_Checkout_Rules
 */

defined( 'ABSPATH' ) || exit;

/**
 * Uninstall.
 */
final class Tadrik_Checkout_Rules_Uninstall {

	/**
	 * Options this plugin owns. PRODUCT-SPECIFIC: list every option the product saves.
	 */
	const OPTIONS = array(
		'tadrik_checkout_rules_rules',
		'tadrik_checkout_rules_version',
		'tadrik_checkout_rules_activity',
		'tadrik_checkout_rules_failopen',
		'tadrik_checkout_rules_review_ask',
	);

	/**
	 * Delete the plugin's options on this site, or on every site of a network.
	 */
	public static function run() {
		if ( is_multisite() ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
				switch_to_blog( $site_id );
				self::run_site();
				restore_current_blog();
			}
		} else {
			self::run_site();
		}
	}

	/**
	 * Delete the options on the current site.
	 */
	private static function run_site() {
		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}
	}
}
