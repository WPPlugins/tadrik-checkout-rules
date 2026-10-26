<?php
defined( 'ABSPATH' ) || exit;

/**
 * Pro loader (SPEC A3). Present only in the Pro build. The shell requires the Pro engine folder and this folder's
 * class-*.php files, then calls boot(). Nothing here runs without a licence (or the dev constant).
 */
final class Tadrik_Checkout_Rules_Pro {

	/** Is Pro switched on for this request? */
	public static function active(): bool {
		if ( defined( 'TADRIK_CHECKOUT_RULES_DEV_PRO' ) && TADRIK_CHECKOUT_RULES_DEV_PRO ) {
			return true;
		}
		return class_exists( 'Tadrik_Checkout_Rules_License' ) && Tadrik_Checkout_Rules_License::is_pro();
	}

	public static function boot(): void {
		if ( ! self::active() ) {
			return;
		}
		try {
			add_action( 'tadrik_checkout_rules_registry', array( __CLASS__, 'register' ) );
			add_filter( 'tadrik_checkout_rules_ui_schema', array( 'Tadrik_Checkout_Rules_Pro_Schema', 'extend' ) );
			if ( class_exists( 'Tadrik_Checkout_Rules_Quantity_Hints' ) ) {
				Tadrik_Checkout_Rules_Quantity_Hints::init();
			}
			if ( class_exists( 'Tadrik_Checkout_Rules_Import_Export' ) ) {
				Tadrik_Checkout_Rules_Import_Export::init();
			}
		} catch ( \Throwable $e ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( 'Pro boot failed: ' . $e->getMessage(), array( 'source' => 'tadrik-checkout-rules' ) );
			}
		}
	}

	/** Adds the 5 Pro conditions and 2 Pro actions to a registry. */
	public static function register( Tadrik_Checkout_Rules_Registry $r ): void {
		$r->add_condition( new Tadrik_Checkout_Rules_Condition_Shipping_Postcode() );
		$r->add_condition( new Tadrik_Checkout_Rules_Condition_Billing_Postcode() );
		$r->add_condition( new Tadrik_Checkout_Rules_Condition_Customer_Orders() );
		$r->add_condition( new Tadrik_Checkout_Rules_Condition_Customer_Email() );
		$r->add_condition( new Tadrik_Checkout_Rules_Condition_Day_Time() );
		$r->add_action( new Tadrik_Checkout_Rules_Action_Shipping_Rename() );
		$r->add_action( new Tadrik_Checkout_Rules_Action_Quantity_Limit() );
	}
}
