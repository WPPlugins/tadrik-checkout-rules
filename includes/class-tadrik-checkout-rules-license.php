<?php
/**
 * Licence state. The plugin only reads it; Pro code is not in the strict free build at all; the launch build turns it on for everyone.
 *
 * @package Tadrik_Checkout_Rules
 */

defined( 'ABSPATH' ) || exit;

/**
 * Licence helpers.
 */
final class Tadrik_Checkout_Rules_License {

	/**
	 * The Freemius object, or false.
	 *
	 * @return object|false
	 */
	private static function fs() {
		return function_exists( 'tadrik_checkout_rules_fs' ) ? tadrik_checkout_rules_fs() : false;
	}

	/**
	 * True in the launch build: every feature, Pro ones included, is free.
	 *
	 * The main plugin file defines TADRIK_CHECKOUT_RULES_LAUNCH. It is false in the source tree
	 * and set to true only by `build.sh` (default mode) for the launch zip. Freemius stays off.
	 * The paid path below (Freemius can_use_premium_code) is kept for later.
	 *
	 * @return bool
	 */
	public static function is_launch() {
		return defined( 'TADRIK_CHECKOUT_RULES_LAUNCH' ) && true === TADRIK_CHECKOUT_RULES_LAUNCH;
	}

	/**
	 * True when this site may use Pro code.
	 *
	 * @return bool
	 */
	public static function is_pro() {
		if ( self::is_launch() ) {
			return true;
		}
		try {
			$fs = self::fs();
			if ( $fs && method_exists( $fs, 'can_use_premium_code' ) ) {
				return (bool) $fs->can_use_premium_code();
			}
		} catch ( \Throwable $e ) {
			return false;
		}
		return false;
	}

	/**
	 * Where "See Pro" goes.
	 *
	 * @return string
	 */
	public static function upgrade_url() {
		try {
			$fs = self::fs();
			if ( $fs && method_exists( $fs, 'get_upgrade_url' ) ) {
				return (string) $fs->get_upgrade_url();
			}
		} catch ( \Throwable $e ) {
			return 'https://tadrik.com/checkout-rules/';
		}
		return 'https://tadrik.com/checkout-rules/';
	}

	/**
	 * Where "Try Pro free" goes.
	 *
	 * @return string
	 */
	public static function trial_url() {
		try {
			$fs = self::fs();
			if ( $fs && method_exists( $fs, 'get_trial_url' ) ) {
				return (string) $fs->get_trial_url();
			}
		} catch ( \Throwable $e ) {
			return self::upgrade_url();
		}
		return self::upgrade_url();
	}
}
