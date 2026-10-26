<?php
/**
 * Loads every free engine file in dependency order. WP-side code: require_once this one file.
 */
defined( 'ABSPATH' ) || exit;

$tadrik_checkout_rules_engine_dir = __DIR__ . '/';

foreach ( array(
	'interface-tadrik-checkout-rules-condition.php',
	'interface-tadrik-checkout-rules-action.php',
	'class-tadrik-checkout-rules-invalid.php',
	'class-tadrik-checkout-rules-compare.php',
	'class-tadrik-checkout-rules-method-ref.php',
	'class-tadrik-checkout-rules-context.php',
	'class-tadrik-checkout-rules-outcome.php',
	'class-tadrik-checkout-rules-condition-base.php',
	'class-tadrik-checkout-rules-action-base.php',
	'class-tadrik-checkout-rules-registry.php',
	'class-tadrik-checkout-rules-normalizer.php',
	'class-tadrik-checkout-rules-engine.php',
) as $tadrik_checkout_rules_file ) {
	require_once $tadrik_checkout_rules_engine_dir . $tadrik_checkout_rules_file;
}

foreach ( array( 'conditions', 'actions' ) as $tadrik_checkout_rules_sub ) {
	$tadrik_checkout_rules_files = glob( $tadrik_checkout_rules_engine_dir . $tadrik_checkout_rules_sub . '/class-tadrik-checkout-rules-*.php' );
	sort( $tadrik_checkout_rules_files );
	foreach ( $tadrik_checkout_rules_files as $tadrik_checkout_rules_file ) {
		require_once $tadrik_checkout_rules_file;
	}
}

unset( $tadrik_checkout_rules_engine_dir, $tadrik_checkout_rules_file, $tadrik_checkout_rules_files, $tadrik_checkout_rules_sub );
