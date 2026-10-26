<?php
/**
 * What the admin screen needs from PHP: the UI schema (conditions, actions, sources), recipes,
 * every user-visible string and the validation messages. The screen has no strings of its own.
 *
 * @package Tadrik_Checkout_Rules
 */

defined( 'ABSPATH' ) || exit;

/**
 * UI schema, recipes, strings.
 */
final class Tadrik_Checkout_Rules_Schema {

	/**
	 * Cached sources for the request.
	 *
	 * @var array|null
	 */
	private static $sources = null;

	/**
	 * The schema the drawer is built from (SPEC A4), filtered by tadrik_checkout_rules_ui_schema.
	 *
	 * @return array
	 */
	public static function ui() {
		$registry = Tadrik_Checkout_Rules_Store::registry();

		$conditions = array();
		foreach ( self::condition_defs() as $type => $def ) {
			$obj = $registry->condition( $type );
			if ( null === $obj ) {
				continue;
			}
			$ops = array();
			foreach ( $obj->ops() as $op ) {
				$ops[ $op ] = isset( $def['ops'][ $op ] ) ? $def['ops'][ $op ] : $op;
			}
			$conditions[ $type ] = array(
				'label'    => $def['label'],
				'group'    => $def['group'],
				'pro'      => false,
				'targets'  => $obj->targets(),
				'ops'      => $ops,
				'field'    => $def['field'],
				'sentence' => $def['sentence'],
			);
		}

		$actions = array();
		foreach ( self::action_defs() as $type => $def ) {
			$obj = $registry->action( $type );
			if ( null === $obj ) {
				continue;
			}
			$actions[ $type ] = array(
				'label'    => $def['label'],
				'target'   => $obj->target(),
				'pro'      => false,
				'fields'   => $def['fields'],
				'sentence' => $def['sentence'],
			);
		}

		$locked = array();
		foreach ( Tadrik_Checkout_Rules_Registry::PRO_TYPES as $type ) {
			if ( null === $registry->condition( $type ) && null === $registry->action( $type ) ) {
				$locked[] = $type;
			}
		}

		$ui = array(
			'conditions'  => $conditions,
			'actions'     => $actions,
			'sources'     => self::sources(),
			'recipes'     => self::recipes(),
			'pro'         => array(
				'active'      => class_exists( 'Tadrik_Checkout_Rules_License' ) && Tadrik_Checkout_Rules_License::is_pro(),
				'launch'      => class_exists( 'Tadrik_Checkout_Rules_License' ) && Tadrik_Checkout_Rules_License::is_launch(),
				'upgrade_url' => class_exists( 'Tadrik_Checkout_Rules_License' ) ? Tadrik_Checkout_Rules_License::upgrade_url() : '',
				'locked'      => $locked,
			),
			'money'       => self::money_settings(),
			'weight_unit' => function_exists( 'get_option' ) ? (string) get_option( 'woocommerce_weight_unit', 'kg' ) : 'kg',
			'errors'      => self::error_messages(),
			'strings'     => self::strings(),
			'summary'     => self::summary_strings(),
			'base_country' => self::base_country(),
		);

		$filtered = apply_filters( 'tadrik_checkout_rules_ui_schema', $ui );
		return is_array( $filtered ) ? $filtered : $ui;
	}

	/**
	 * Words the live sentence is joined with.
	 *
	 * @return array
	 */
	public static function summary_strings() {
		return array(
			'when'       => __( 'when', 'tadrik-checkout-rules' ),
			'and'        => __( 'and', 'tadrik-checkout-rules' ),
			'or'         => __( 'or', 'tadrik-checkout-rules' ),
			'always'     => __( 'always', 'tadrik-checkout-rules' ),
			'deleted'    => __( '(deleted)', 'tadrik-checkout-rules' ),
			'guest'      => __( 'a guest', 'tadrik-checkout-rules' ),
			'between_to' => __( 'and', 'tadrik-checkout-rules' ),
			'list_or'    => __( ' or ', 'tadrik-checkout-rules' ),
			'list_and'   => __( ' and ', 'tadrik-checkout-rules' ),
		);
	}

	/**
	 * Validation messages by error code (SPEC section 7).
	 *
	 * @return array
	 */
	public static function error_messages() {
		return array(
			'name_too_long'            => __( 'Keep the name under 120 characters.', 'tadrik-checkout-rules' ),
			'action_required'          => __( 'Choose what should happen.', 'tadrik-checkout-rules' ),
			'methods_required'         => __( 'Pick at least one method.', 'tadrik-checkout-rules' ),
			'message_required'         => __( 'Write the message your customer will see.', 'tadrik-checkout-rules' ),
			'message_too_long'         => __( 'Keep the message under 300 characters.', 'tadrik-checkout-rules' ),
			'conditions_too_many'      => __( 'A rule can have up to 20 conditions.', 'tadrik-checkout-rules' ),
			'unknown_type'             => __( 'This condition isn\'t available. Remove it or upgrade to Pro.', 'tadrik-checkout-rules' ),
			'bad_op'                   => __( 'Choose how to compare.', 'tadrik-checkout-rules' ),
			'value_required'           => __( 'Fill in a value.', 'tadrik-checkout-rules' ),
			'value_not_number'         => __( 'Use a number, like 300 or 49.90.', 'tadrik-checkout-rules' ),
			'between_order'            => __( 'The first number must be smaller than the second.', 'tadrik-checkout-rules' ),
			'condition_not_for_target' => __( 'This condition doesn\'t work with this action.', 'tadrik-checkout-rules' ),
			'quantity_limits_required' => __( 'Set a minimum, a maximum or a pack size.', 'tadrik-checkout-rules' ),
			'min_gt_max'               => __( 'The minimum is bigger than the maximum.', 'tadrik-checkout-rules' ),
			'step_positive'            => __( 'Pack size must be 2 or more.', 'tadrik-checkout-rules' ),
			'scope_required'           => __( 'Pick the products or categories this applies to.', 'tadrik-checkout-rules' ),
			'bad_time'                 => __( 'Use 24-hour time, like 09:00.', 'tadrik-checkout-rules' ),
			'days_required'            => __( 'Pick at least one day.', 'tadrik-checkout-rules' ),
			'pattern_invalid'          => __( 'Use postcodes like 10431, 104*, or 10000...10999.', 'tadrik-checkout-rules' ),
			'label_required'           => __( 'Write the new name.', 'tadrik-checkout-rules' ),
			'bad_id'                   => __( 'This rule has a broken id. Reload the page and try again.', 'tadrik-checkout-rules' ),
		);
	}

	/**
	 * Every other string on the screen (SPEC section 7), translated.
	 *
	 * @return array
	 */
	public static function strings() {
		return array(
			'actions'         => __( 'Actions', 'tadrik-checkout-rules' ),
			'copy_suffix'     => __( '(copy)', 'tadrik-checkout-rules' ),
			'moved'           => __( 'Rule moved.', 'tadrik-checkout-rules' ),
			'add_rule'        => __( 'Add a rule', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'col_on'          => __( 'On', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'col_rule'        => __( 'Rule', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'col_when'        => __( 'When', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'col_then'        => __( 'Then', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'col_status'      => __( 'Status', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'edit'            => __( 'Edit', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'duplicate'       => __( 'Duplicate', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'move_up'         => __( 'Move up', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'move_down'       => __( 'Move down', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'delete'          => __( 'Delete', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'drag'            => __( 'Drag to reorder', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'pill_on'         => __( 'On', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'pill_off'        => __( 'Off', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'pill_needs_pro'  => __( 'Needs Pro', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'pill_check'      => __( 'Check this rule', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'saved'           => __( 'Rule saved.', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'deleted'         => __( 'Rule deleted.', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'turned_off'      => __( 'Rule turned off.', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			/* translators: %s: the reason. */
			'save_failed'     => __( 'Couldn\'t save the rule: %s', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'load_failed'     => __( 'Couldn\'t load your rules. Reload the page and try again.', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'delete_confirm'  => __( 'Delete this rule? This can\'t be undone.', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'discard_confirm' => __( 'Close without saving your changes?', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'empty'           => __( 'No rules yet. Start from a common one, or write your own.', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'write_own'       => __( 'Write my own', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'pro_tag'         => __( 'Pro', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'drawer_new'      => __( 'New rule', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'drawer_edit'     => __( 'Edit rule', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'sec_what'        => __( 'What should happen?', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'sec_when'        => __( 'When?', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'match_all'       => __( 'All of these are true', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'match_any'       => __( 'Any of these is true', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'add_condition'   => __( '+ Add a condition', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'no_conditions'   => __( 'No conditions: this rule always applies.', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'message_label'   => __( 'Message shown to the customer', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'placeholder_words' => array(
				'cart_total' => __( 'the cart total', 'tadrik-checkout-rules' ),
				'threshold'  => __( 'the minimum', 'tadrik-checkout-rules' ),
				'missing'    => __( 'the missing amount', 'tadrik-checkout-rules' ),
			),
			'message_help'    => __( 'Plain text. You can use {cart_total}, {threshold} and {missing}.', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'name_label'      => __( 'Rule name', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'name_help'       => __( 'Only you see this.', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'enable'          => __( 'Turn this rule on', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'save_rule'       => __( 'Save rule', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'cancel'          => __( 'Cancel', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'delete_rule'     => __( 'Delete rule', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'pro_line'        => __( 'Postcode, past orders, email and day-and-time conditions are in Pro.', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'see_pro'         => __( 'See Pro', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'choose_action'   => __( 'Choose…', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'choose_cond'     => __( 'Choose a condition…', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'remove'          => __( 'Remove', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'close'           => __( 'Close', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'condition_n'     => __( 'Condition', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'compare'         => __( 'Compare', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'value'           => __( 'Value', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'saving'          => __( 'Saving…', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'live_sentence'   => __( 'This rule reads', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'recent_title'    => __( 'Recent orders your rules changed', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_intro'        => __( 'Build a test cart and see what your customer would see, and which rule did it. Nothing is ordered.', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_show'         => __( 'Show me', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_working'      => __( 'Checking…', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_payment'      => __( 'Payment methods', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_shipping'     => __( 'Shipping methods', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_order'        => __( 'Would the order go through?', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_shown'        => __( 'Shown', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			/* translators: %s: rule name. */
			'tt_hidden_by'    => __( 'Hidden by %s', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			/* translators: %s: rule name. */
			'tt_renamed_by'   => __( 'Renamed by %s', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_foot'         => __( 'Shipping prices aren\'t worked out here. You see the methods of the shipping zone that matches this address, and what your rules do to them.', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_yes'          => __( 'Yes', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_no'           => __( 'No', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_failed_open'  => __( 'Every method would have been hidden, so Tadrik shows them all.', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_none_rules'   => __( 'No rules changed anything for this cart.', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_no_methods'   => __( 'No methods to show.', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_unavailable'  => __( 'Test a cart needs the full plugin to be loaded. Reload the page.', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_customer'     => __( 'Customer', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_role'         => __( 'Role', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_ships_to'     => __( 'Ships to', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_country'      => __( 'Country', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_state'        => __( 'State or region code', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_billing_same' => __( 'Billing address is the same', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_billing'      => __( 'Billing address', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_products'     => __( 'Products', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_add_product'  => __( 'Add a product', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_qty'          => __( 'Quantity', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_coupons'      => __( 'Coupon codes', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_coupons_help' => __( 'Separate several codes with a comma.', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_picked'       => __( 'Shipping method picked', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_picked_none'  => __( 'None picked yet', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_why'          => __( 'Why', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_rules_ran'    => __( 'Rules that ran', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_skipped'      => __( 'Skipped', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_matched'      => __( 'Applied', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_not_matched'  => __( 'Not applied', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_email'        => __( 'Email', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_postcode'     => __( 'Postcode', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_orders'       => __( 'Past orders', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_when'         => __( 'Day and time', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'tt_error'        => __( 'Something went wrong while testing. Your checkout is not affected.', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'search_products' => __( 'Search for a product…', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'pick_items'      => __( 'Pick one or more…', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'codes_hint'      => __( 'Type a code and press Enter', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'and_word'        => __( 'and', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'min_label'       => __( 'Minimum', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			'max_label'       => __( 'Maximum', 'tadrik-checkout-rules' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
		);
	}

	/**
	 * Starter rules for the empty state (SPEC section 7). Amounts use the store's currency.
	 *
	 * @return array
	 */
	public static function recipes() {
		$base = self::base_country();
		$msg  = __( 'Orders start at {threshold}. Add {missing} more to check out.', 'tadrik-checkout-rules' );

		return array(
			array(
				'id'    => 'free_shipping_only',
				'title' => __( 'Hide the other shipping methods when free shipping is on offer', 'tadrik-checkout-rules' ),
				'pro'   => false,
				'rule'  => array(
					'name'       => __( 'Only free shipping when it\'s on offer', 'tadrik-checkout-rules' ),
					'enabled'    => true,
					'match'      => 'all',
					'conditions' => array(
						array(
							'type'  => 'shipping_available',
							'op'    => 'any',
							'value' => array( 'free_shipping' ),
						),
					),
					'action'     => array(
						'type'    => 'shipping_only',
						'methods' => array( 'free_shipping', 'local_pickup', 'pickup_location' ),
					),
				),
			),
			array(
				/* translators: %s: amount with the currency symbol, for example €300. */
				'title' => sprintf( __( 'No cash on delivery over %s', 'tadrik-checkout-rules' ), self::money_text( 300 ) ),
				'id'    => 'no_cod_over',
				'pro'   => false,
				'rule'  => array(
					/* translators: %s: amount with the currency symbol, for example €300. */
					'name'       => sprintf( __( 'No cash on delivery over %s', 'tadrik-checkout-rules' ), self::money_text( 300 ) ),
					'enabled'    => true,
					'match'      => 'all',
					'conditions' => array(
						array(
							'type'  => 'cart_total',
							'op'    => 'gte',
							'value' => 300,
						),
					),
					'action'     => array(
						'type'    => 'payment_hide',
						'methods' => array( 'cod' ),
					),
				),
			),
			array(
				'id'    => 'bank_transfer_trade',
				'title' => __( 'Bank transfer only for trade customers', 'tadrik-checkout-rules' ),
				'pro'   => false,
				'rule'  => array(
					'name'       => __( 'Bank transfer only for trade customers', 'tadrik-checkout-rules' ),
					'enabled'    => true,
					'match'      => 'all',
					'conditions' => array(
						array(
							'type'  => 'customer_role',
							'op'    => 'not_in',
							'value' => array( 'wholesale_customer' ),
						),
					),
					'action'     => array(
						'type'    => 'payment_hide',
						'methods' => array( 'bacs' ),
					),
				),
			),
			array(
				'id'    => 'minimum_order',
				/* translators: %s: amount with the currency symbol, for example €50. */
				'title' => sprintf( __( 'A minimum order of %s', 'tadrik-checkout-rules' ), self::money_text( 50 ) ),
				'pro'   => false,
				'rule'  => array(
					/* translators: %s: amount with the currency symbol, for example €50. */
					'name'       => sprintf( __( 'A minimum order of %s', 'tadrik-checkout-rules' ), self::money_text( 50 ) ),
					'enabled'    => true,
					'match'      => 'all',
					'conditions' => array(
						array(
							'type'  => 'cart_total',
							'op'    => 'lt',
							'value' => 50,
						),
					),
					'action'     => array(
						'type'    => 'checkout_block',
						'message' => $msg,
					),
				),
			),
			array(
				'id'    => 'no_free_shipping_bulky',
				'title' => __( 'No free shipping for bulky items', 'tadrik-checkout-rules' ),
				'pro'   => false,
				'rule'  => array(
					'name'       => __( 'No free shipping for bulky items', 'tadrik-checkout-rules' ),
					'enabled'    => true,
					'match'      => 'all',
					'conditions' => array(
						array(
							'type'  => 'cart_weight',
							'op'    => 'gte',
							'value' => 20,
						),
					),
					'action'     => array(
						'type'    => 'shipping_hide',
						'methods' => array( 'free_shipping' ),
					),
				),
			),
			array(
				'id'    => 'cod_only_home',
				'title' => __( 'Cash on delivery only in my country', 'tadrik-checkout-rules' ),
				'pro'   => false,
				'rule'  => array(
					'name'       => __( 'Cash on delivery only in my country', 'tadrik-checkout-rules' ),
					'enabled'    => true,
					'match'      => 'all',
					'conditions' => array(
						array(
							'type'  => 'shipping_country',
							'op'    => 'not_in',
							'value' => '' !== $base ? array( $base ) : array(),
						),
					),
					'action'     => array(
						'type'    => 'payment_hide',
						'methods' => array( 'cod' ),
					),
				),
			),
			array(
				'id'    => 'packs_of_6',
				'title' => __( 'Sell in packs of 6', 'tadrik-checkout-rules' ),
				'pro'   => true,
				'rule'  => array(
					'name'       => __( 'Sell in packs of 6', 'tadrik-checkout-rules' ),
					'enabled'    => true,
					'match'      => 'all',
					'conditions' => array(),
					'action'     => array(
						'type'       => 'quantity_limit',
						'products'   => array(),
						'categories' => array(),
						'min'        => null,
						'max'        => null,
						'step'       => 6,
						'count'      => 'line',
						'message'    => __( '{product} is sold in packs of {step}. Change the quantity to {suggest}.', 'tadrik-checkout-rules' ),
					),
				),
			),
			array(
				'id'    => 'no_cod_first_order',
				'title' => __( 'No cash on delivery on a customer\'s first order', 'tadrik-checkout-rules' ),
				'pro'   => true,
				'rule'  => array(
					'name'       => __( 'No cash on delivery on a customer\'s first order', 'tadrik-checkout-rules' ),
					'enabled'    => true,
					'match'      => 'all',
					'conditions' => array(
						array(
							'type'  => 'customer_orders',
							'op'    => 'eq',
							'value' => 0,
						),
					),
					'action'     => array(
						'type'    => 'payment_hide',
						'methods' => array( 'cod' ),
					),
				),
			),
		);
	}

	/**
	 * The store's money settings for the JS formatter.
	 *
	 * @return array
	 */
	public static function money_settings() {
		$symbol = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '€';
		$pos    = (string) get_option( 'woocommerce_currency_pos', 'left' );
		$dec    = (int) get_option( 'woocommerce_price_num_decimals', 2 );
		return array(
			'symbol'   => $symbol,
			'decimals' => max( 0, min( 4, $dec ) ),
			'position' => in_array( $pos, array( 'left', 'right', 'left_space', 'right_space' ), true ) ? $pos : 'left',
			'dec_sep'  => (string) get_option( 'woocommerce_price_decimal_sep', '.' ),
			'thou_sep' => (string) get_option( 'woocommerce_price_thousand_sep', ',' ),
		);
	}

	/**
	 * A whole amount with the currency symbol, as the store would write it.
	 *
	 * @param int $amount Amount.
	 * @return string
	 */
	public static function money_text( $amount ) {
		$m = self::money_settings();
		$n = (string) (int) $amount;
		switch ( $m['position'] ) {
			case 'right':
				return $n . $m['symbol'];
			case 'left_space':
				return $m['symbol'] . ' ' . $n;
			case 'right_space':
				return $n . ' ' . $m['symbol'];
			default:
				return $m['symbol'] . $n;
		}
	}

	/**
	 * The store's base country code.
	 *
	 * @return string
	 */
	public static function base_country() {
		if ( function_exists( 'WC' ) && WC() && isset( WC()->countries ) && WC()->countries ) {
			return (string) WC()->countries->get_base_country();
		}
		return '';
	}

	/**
	 * Lists the pickers are filled from: array of {value,label} per source.
	 *
	 * @return array
	 */
	public static function sources() {
		if ( null !== self::$sources ) {
			return self::$sources;
		}
		self::$sources = array(
			'gateways'         => self::gateways(),
			'shipping_methods' => self::shipping_methods(),
			'roles'            => self::roles(),
			'countries'        => self::countries(),
			'categories'       => self::categories(),
			'shipping_classes' => self::shipping_classes(),
		);
		return self::$sources;
	}

	/**
	 * Forget the cached sources (tests, long requests).
	 */
	public static function reset_cache() {
		self::$sources = null;
	}

	/**
	 * Rules that point to something that no longer exists: list of array( kind, value ).
	 *
	 * @param array $rule Stored rule.
	 * @return array
	 */
	public static function missing( array $rule ) {
		$src     = self::sources();
		$have    = array();
		foreach ( array( 'gateways', 'roles', 'categories', 'shipping_classes' ) as $k ) {
			$have[ $k ] = array();
			foreach ( $src[ $k ] as $o ) {
				$have[ $k ][ (string) $o['value'] ] = true;
			}
		}
		$methods = array();
		foreach ( $src['shipping_methods'] as $o ) {
			$methods[ (string) $o['value'] ] = true;
		}

		$missing = array();
		$check_methods = function ( $list ) use ( &$missing, $methods ) {
			foreach ( (array) $list as $ref ) {
				$ref   = (string) $ref;
				$parts = explode( ':', $ref );
				$short = $parts[0] . ( isset( $parts[1] ) ? ':' . $parts[1] : '' );
				if ( ! isset( $methods[ $short ] ) && ! isset( $methods[ $parts[0] ] ) ) {
					$missing[] = array(
						'kind'  => 'shipping_method',
						'value' => $ref,
					);
				} elseif ( isset( $parts[1] ) && ! isset( $methods[ $short ] ) ) {
					$missing[] = array(
						'kind'  => 'shipping_method',
						'value' => $ref,
					);
				}
			}
		};

		$action = isset( $rule['action'] ) && is_array( $rule['action'] ) ? $rule['action'] : array();
		$type   = isset( $action['type'] ) ? (string) $action['type'] : '';
		if ( in_array( $type, array( 'payment_hide', 'payment_only' ), true ) ) {
			foreach ( (array) ( isset( $action['methods'] ) ? $action['methods'] : array() ) as $id ) {
				if ( ! isset( $have['gateways'][ (string) $id ] ) ) {
					$missing[] = array(
						'kind'  => 'gateway',
						'value' => (string) $id,
					);
				}
			}
		} elseif ( in_array( $type, array( 'shipping_hide', 'shipping_only' ), true ) ) {
			$check_methods( isset( $action['methods'] ) ? $action['methods'] : array() );
		}

		$conditions = isset( $rule['conditions'] ) && is_array( $rule['conditions'] ) ? $rule['conditions'] : array();
		foreach ( $conditions as $c ) {
			if ( ! is_array( $c ) || empty( $c['type'] ) || ! isset( $c['value'] ) || ! is_array( $c['value'] ) ) {
				continue;
			}
			switch ( $c['type'] ) {
				case 'cart_categories':
					foreach ( $c['value'] as $id ) {
						if ( ! isset( $have['categories'][ (string) $id ] ) ) {
							$missing[] = array(
								'kind'  => 'category',
								'value' => (string) $id,
							);
						}
					}
					break;
				case 'cart_shipping_classes':
					foreach ( $c['value'] as $id ) {
						if ( ! isset( $have['shipping_classes'][ (string) $id ] ) ) {
							$missing[] = array(
								'kind'  => 'shipping_class',
								'value' => (string) $id,
							);
						}
					}
					break;
				case 'cart_products':
					foreach ( $c['value'] as $id ) {
						if ( function_exists( 'get_post_status' ) && false === get_post_status( (int) $id ) ) {
							$missing[] = array(
								'kind'  => 'product',
								'value' => (string) $id,
							);
						}
					}
					break;
				case 'shipping_method':
				case 'shipping_available':
					$check_methods( $c['value'] );
					break;
			}
		}
		return $missing;
	}

	/**
	 * Names of the products the rules point to: id => name. Deleted products are left out.
	 *
	 * @param array $rules Stored rules.
	 * @return array
	 */
	public static function product_names( array $rules ) {
		$ids = array();
		foreach ( $rules as $rule ) {
			$conditions = isset( $rule['conditions'] ) && is_array( $rule['conditions'] ) ? $rule['conditions'] : array();
			foreach ( $conditions as $c ) {
				if ( is_array( $c ) && isset( $c['type'], $c['value'] ) && 'cart_products' === $c['type'] && is_array( $c['value'] ) ) {
					foreach ( $c['value'] as $id ) {
						$ids[ (int) $id ] = true;
					}
				}
			}
		}
		$names = array();
		foreach ( array_keys( $ids ) as $id ) {
			if ( function_exists( 'wc_get_product' ) ) {
				$p = wc_get_product( $id );
				if ( $p ) {
					$names[ $id ] = wp_strip_all_tags( html_entity_decode( $p->get_formatted_name(), ENT_QUOTES, 'UTF-8' ) );
				}
			}
		}
		return $names;
	}

	/**
	 * Payment gateways (all registered ones, enabled or not).
	 *
	 * @return array
	 */
	private static function gateways() {
		$out = array();
		if ( function_exists( 'WC' ) && WC() && WC()->payment_gateways() ) {
			foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gw ) {
				$title = method_exists( $gw, 'get_method_title' ) ? $gw->get_method_title() : '';
				if ( '' === $title ) {
					$title = isset( $gw->title ) ? $gw->title : (string) $id;
				}
				$out[] = array(
					'value' => (string) $id,
					'label' => wp_strip_all_tags( $title ),
				);
			}
		}
		return $out;
	}

	/**
	 * Shipping methods: every type ("Flat rate (every zone)") and every zone instance ("Flat rate · Greece").
	 *
	 * @return array
	 */
	private static function shipping_methods() {
		$out   = array();
		$seen  = array();
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->shipping() ) {
			return $out;
		}
		foreach ( WC()->shipping()->get_shipping_methods() as $id => $method ) {
			$title = wp_strip_all_tags( $method->get_method_title() );
			if ( 'pickup_location' === (string) $id ) {
				// WooCommerce 11 registers the block-checkout pickup as its own method, also titled "Local pickup".
				$label = __( 'Local pickup (block checkout)', 'tadrik-checkout-rules' );
			} else {
				/* translators: %s: shipping method name, for example Flat rate. */
				$label = sprintf( __( '%s (every zone)', 'tadrik-checkout-rules' ), $title );
			}
			$out[]        = array(
				'value' => (string) $id,
				'label' => $label,
			);
			$seen[ $id ] = true;
		}
		if ( ! isset( $seen['pickup_location'] ) ) {
			$out[] = array(
				'value' => 'pickup_location',
				'label' => __( 'Local pickup (block checkout)', 'tadrik-checkout-rules' ),
			);
		}
		if ( class_exists( 'WC_Shipping_Zones' ) ) {
			$zones   = WC_Shipping_Zones::get_zones();
			$zones[] = array( 'zone_id' => 0 );
			foreach ( $zones as $z ) {
				$zone = WC_Shipping_Zones::get_zone( isset( $z['zone_id'] ) ? (int) $z['zone_id'] : 0 );
				if ( ! $zone ) {
					continue;
				}
				$zone_name = $zone->get_zone_name();
				if ( '' === $zone_name ) {
					$zone_name = __( 'Locations not covered by your other zones', 'tadrik-checkout-rules' );
				}
				foreach ( $zone->get_shipping_methods( false ) as $instance ) {
					$out[] = array(
						'value' => $instance->id . ':' . $instance->get_instance_id(),
						'label' => wp_strip_all_tags( $instance->get_method_title() ) . ' · ' . wp_strip_all_tags( $zone_name ),
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Roles, guest first.
	 *
	 * @return array
	 */
	private static function roles() {
		$out = array(
			array(
				'value' => 'guest',
				'label' => __( 'Guest (not logged in)', 'tadrik-checkout-rules' ),
			),
		);
		if ( function_exists( 'wp_roles' ) ) {
			foreach ( wp_roles()->get_names() as $slug => $name ) {
				$out[] = array(
					'value' => (string) $slug,
					'label' => translate_user_role( $name ),
				);
			}
		}
		return $out;
	}

	/**
	 * Countries.
	 *
	 * @return array
	 */
	private static function countries() {
		$out = array();
		if ( function_exists( 'WC' ) && WC() && isset( WC()->countries ) && WC()->countries ) {
			foreach ( WC()->countries->get_countries() as $code => $name ) {
				$out[] = array(
					'value' => (string) $code,
					'label' => html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ),
				);
			}
		}
		return $out;
	}

	/**
	 * Product categories, capped at 2,000 like WooCommerce's coupon screen.
	 *
	 * @return array
	 */
	private static function categories() {
		$out   = array();
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'number'     => 2000,
				'orderby'    => 'name',
			)
		);
		if ( is_array( $terms ) ) {
			foreach ( $terms as $t ) {
				$out[] = array(
					'value' => (string) $t->term_id,
					'label' => html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ),
				);
			}
		}
		return $out;
	}

	/**
	 * Shipping classes, plus "no shipping class" as 0.
	 *
	 * @return array
	 */
	private static function shipping_classes() {
		$out = array(
			array(
				'value' => '0',
				'label' => __( 'No shipping class', 'tadrik-checkout-rules' ),
			),
		);
		if ( function_exists( 'WC' ) && WC() && WC()->shipping() ) {
			foreach ( WC()->shipping()->get_shipping_classes() as $c ) {
				$out[] = array(
					'value' => (string) $c->term_id,
					'label' => html_entity_decode( $c->name, ENT_QUOTES, 'UTF-8' ),
				);
			}
		}
		return $out;
	}

	/**
	 * Conditions: labels, group, ops, field, sentence per op. Targets and the op list come from the registry.
	 *
	 * @return array
	 */
	private static function condition_defs() {
		$cart = __( 'Cart', 'tadrik-checkout-rules' );
		$cust = __( 'Customer', 'tadrik-checkout-rules' );
		$ship = __( 'Shipping', 'tadrik-checkout-rules' );

		$num_ops = array(
			'gte'     => __( 'is at least', 'tadrik-checkout-rules' ),
			'lte'     => __( 'is at most', 'tadrik-checkout-rules' ),
			'gt'      => __( 'is more than', 'tadrik-checkout-rules' ),
			'lt'      => __( 'is less than', 'tadrik-checkout-rules' ),
			'eq'      => __( 'is exactly', 'tadrik-checkout-rules' ),
			'between' => __( 'is between', 'tadrik-checkout-rules' ),
		);

		return array(
			'cart_total'            => array(
				'label'    => __( 'Cart total', 'tadrik-checkout-rules' ),
				'group'    => $cart,
				'ops'      => $num_ops,
				'field'    => array( 'kind' => 'money' ),
				'sentence' => array(
					'gte'     => __( 'the cart total is at least {value}', 'tadrik-checkout-rules' ),
					'lte'     => __( 'the cart total is at most {value}', 'tadrik-checkout-rules' ),
					'gt'      => __( 'the cart total is more than {value}', 'tadrik-checkout-rules' ),
					'lt'      => __( 'the cart total is less than {value}', 'tadrik-checkout-rules' ),
					'between' => __( 'the cart total is between {value}', 'tadrik-checkout-rules' ),
				),
			),
			'cart_quantity'         => array(
				'label'    => __( 'Number of items', 'tadrik-checkout-rules' ),
				'group'    => $cart,
				'ops'      => $num_ops,
				'field'    => array( 'kind' => 'int' ),
				'sentence' => array(
					'gte'     => __( 'the cart has at least {value} items', 'tadrik-checkout-rules' ),
					'lte'     => __( 'the cart has at most {value} items', 'tadrik-checkout-rules' ),
					'gt'      => __( 'the cart has more than {value} items', 'tadrik-checkout-rules' ),
					'lt'      => __( 'the cart has fewer than {value} items', 'tadrik-checkout-rules' ),
					'eq'      => __( 'the cart has exactly {value} items', 'tadrik-checkout-rules' ),
					'between' => __( 'the cart has between {value} items', 'tadrik-checkout-rules' ),
				),
			),
			'cart_weight'           => array(
				'label'    => __( 'Cart weight', 'tadrik-checkout-rules' ),
				'group'    => $cart,
				'ops'      => $num_ops,
				'field'    => array(
					'kind' => 'number',
					'unit' => 'weight',
				),
				'sentence' => array(
					'gte'     => __( 'the cart weighs at least {value}', 'tadrik-checkout-rules' ),
					'lte'     => __( 'the cart weighs at most {value}', 'tadrik-checkout-rules' ),
					'gt'      => __( 'the cart weighs more than {value}', 'tadrik-checkout-rules' ),
					'lt'      => __( 'the cart weighs less than {value}', 'tadrik-checkout-rules' ),
					'between' => __( 'the cart weighs between {value}', 'tadrik-checkout-rules' ),
				),
			),
			'cart_products'         => array(
				'label'    => __( 'Products in the cart', 'tadrik-checkout-rules' ),
				'group'    => $cart,
				'ops'      => array(
					'any'  => __( 'has any of', 'tadrik-checkout-rules' ),
					'all'  => __( 'has all of', 'tadrik-checkout-rules' ),
					'none' => __( 'has none of', 'tadrik-checkout-rules' ),
				),
				'field'    => array( 'kind' => 'products' ),
				'sentence' => array(
					'any'  => __( 'the cart has any of {value}', 'tadrik-checkout-rules' ),
					'all'  => __( 'the cart has all of {value}', 'tadrik-checkout-rules' ),
					'none' => __( 'the cart has none of {value}', 'tadrik-checkout-rules' ),
				),
			),
			'cart_categories'       => array(
				'label'    => __( 'Categories in the cart', 'tadrik-checkout-rules' ),
				'group'    => $cart,
				'ops'      => array(
					'any'  => __( 'has a product from', 'tadrik-checkout-rules' ),
					'all'  => __( 'has products from each of', 'tadrik-checkout-rules' ),
					'none' => __( 'has nothing from', 'tadrik-checkout-rules' ),
					'only' => __( 'has only products from', 'tadrik-checkout-rules' ),
				),
				'field'    => array(
					'kind'   => 'multiselect',
					'source' => 'categories',
				),
				'sentence' => array(
					'any'  => __( 'the cart has a product from {value}', 'tadrik-checkout-rules' ),
					'all'  => __( 'the cart has products from each of {value}', 'tadrik-checkout-rules' ),
					'none' => __( 'the cart has nothing from {value}', 'tadrik-checkout-rules' ),
					'only' => __( 'the cart has only products from {value}', 'tadrik-checkout-rules' ),
				),
			),
			'cart_shipping_classes' => array(
				'label'    => __( 'Shipping classes in the cart', 'tadrik-checkout-rules' ),
				'group'    => $cart,
				'ops'      => array(
					'any'  => __( 'a product is in', 'tadrik-checkout-rules' ),
					'none' => __( 'no product is in', 'tadrik-checkout-rules' ),
					'only' => __( 'every product is in', 'tadrik-checkout-rules' ),
				),
				'field'    => array(
					'kind'   => 'multiselect',
					'source' => 'shipping_classes',
				),
				'sentence' => array(
					'any'  => __( 'a product is in shipping class {value}', 'tadrik-checkout-rules' ),
					'none' => __( 'no product is in shipping class {value}', 'tadrik-checkout-rules' ),
					'only' => __( 'every product is in shipping class {value}', 'tadrik-checkout-rules' ),
				),
			),
			'coupon'                => array(
				'label'    => __( 'Coupon used', 'tadrik-checkout-rules' ),
				'group'    => $cart,
				'ops'      => array(
					'used'     => __( 'a coupon is used', 'tadrik-checkout-rules' ),
					'not_used' => __( 'no coupon is used', 'tadrik-checkout-rules' ),
					'any'      => __( 'one of these coupons is used', 'tadrik-checkout-rules' ),
					'none'     => __( 'none of these coupons is used', 'tadrik-checkout-rules' ),
				),
				'field'    => array(
					'kind'     => 'codes',
					'none_ops' => array( 'used', 'not_used' ),
				),
				'sentence' => array(
					'used'     => __( 'a coupon is used', 'tadrik-checkout-rules' ),
					'not_used' => __( 'no coupon is used', 'tadrik-checkout-rules' ),
					'any'      => __( 'coupon {value} is used', 'tadrik-checkout-rules' ),
					'none'     => __( 'coupon {value} isn\'t used', 'tadrik-checkout-rules' ),
				),
			),
			'customer_role'         => array(
				'label'    => __( 'Customer role', 'tadrik-checkout-rules' ),
				'group'    => $cust,
				'ops'      => array(
					'in'     => __( 'is', 'tadrik-checkout-rules' ),
					'not_in' => __( 'isn\'t', 'tadrik-checkout-rules' ),
				),
				'field'    => array(
					'kind'   => 'multiselect',
					'source' => 'roles',
				),
				'sentence' => array(
					'in'     => __( 'the customer is {value}', 'tadrik-checkout-rules' ),
					'not_in' => __( 'the customer isn\'t {value}', 'tadrik-checkout-rules' ),
				),
			),
			'shipping_country'      => array(
				'label'    => __( 'Shipping country', 'tadrik-checkout-rules' ),
				'group'    => $ship,
				'ops'      => array(
					'in'     => __( 'ships to', 'tadrik-checkout-rules' ),
					'not_in' => __( 'doesn\'t ship to', 'tadrik-checkout-rules' ),
				),
				'field'    => array(
					'kind'   => 'multiselect',
					'source' => 'countries',
				),
				'sentence' => array(
					'in'     => __( 'the order ships to {value}', 'tadrik-checkout-rules' ),
					'not_in' => __( 'the order doesn\'t ship to {value}', 'tadrik-checkout-rules' ),
				),
			),
			'billing_country'       => array(
				'label'    => __( 'Billing country', 'tadrik-checkout-rules' ),
				'group'    => $cust,
				'ops'      => array(
					'in'     => __( 'is in', 'tadrik-checkout-rules' ),
					'not_in' => __( 'isn\'t in', 'tadrik-checkout-rules' ),
				),
				'field'    => array(
					'kind'   => 'multiselect',
					'source' => 'countries',
				),
				'sentence' => array(
					'in'     => __( 'the billing address is in {value}', 'tadrik-checkout-rules' ),
					'not_in' => __( 'the billing address isn\'t in {value}', 'tadrik-checkout-rules' ),
				),
			),
			'shipping_method'       => array(
				'label'    => __( 'Shipping method picked', 'tadrik-checkout-rules' ),
				'group'    => $ship,
				'ops'      => array(
					'in'     => __( 'picked', 'tadrik-checkout-rules' ),
					'not_in' => __( 'didn\'t pick', 'tadrik-checkout-rules' ),
				),
				'field'    => array(
					'kind'   => 'multiselect',
					'source' => 'shipping_methods',
				),
				'sentence' => array(
					'in'     => __( 'the customer picked {value}', 'tadrik-checkout-rules' ),
					'not_in' => __( 'the customer didn\'t pick {value}', 'tadrik-checkout-rules' ),
				),
			),
			'shipping_available'    => array(
				'label'    => __( 'Shipping methods on offer', 'tadrik-checkout-rules' ),
				'group'    => $ship,
				'ops'      => array(
					'any'  => __( 'is on offer', 'tadrik-checkout-rules' ),
					'none' => __( 'isn\'t on offer', 'tadrik-checkout-rules' ),
				),
				'field'    => array(
					'kind'   => 'multiselect',
					'source' => 'shipping_methods',
				),
				'sentence' => array(
					'any'  => __( '{value} is on offer', 'tadrik-checkout-rules' ),
					'none' => __( '{value} isn\'t on offer', 'tadrik-checkout-rules' ),
				),
			),
		);
	}

	/**
	 * Actions: label, fields, sentence. The target comes from the registry.
	 *
	 * @return array
	 */
	private static function action_defs() {
		$pay_methods  = array(
			'key'    => 'methods',
			'kind'   => 'multiselect',
			'source' => 'gateways',
			'label'  => __( 'Payment methods', 'tadrik-checkout-rules' ),
		);
		$ship_methods = array(
			'key'    => 'methods',
			'kind'   => 'multiselect',
			'source' => 'shipping_methods',
			'label'  => __( 'Shipping methods', 'tadrik-checkout-rules' ),
		);
		return array(
			'payment_hide'   => array(
				'label'    => __( 'Hide payment methods', 'tadrik-checkout-rules' ),
				'fields'   => array( $pay_methods ),
				'sentence' => __( 'Hide {methods}', 'tadrik-checkout-rules' ),
			),
			'payment_only'   => array(
				'label'    => __( 'Only offer these payment methods', 'tadrik-checkout-rules' ),
				'fields'   => array( $pay_methods ),
				'sentence' => __( 'Only offer {methods}', 'tadrik-checkout-rules' ),
			),
			'shipping_hide'  => array(
				'label'    => __( 'Hide shipping methods', 'tadrik-checkout-rules' ),
				'fields'   => array( $ship_methods ),
				'sentence' => __( 'Hide {methods}', 'tadrik-checkout-rules' ),
			),
			'shipping_only'  => array(
				'label'    => __( 'Only offer these shipping methods', 'tadrik-checkout-rules' ),
				'fields'   => array( $ship_methods ),
				'sentence' => __( 'Only offer {methods}', 'tadrik-checkout-rules' ),
			),
			'checkout_block' => array(
				'label'    => __( 'Stop the order with a message', 'tadrik-checkout-rules' ),
				'fields'   => array(
					array(
						'key'   => 'message',
						'kind'  => 'textarea',
						'label' => __( 'Message shown to the customer', 'tadrik-checkout-rules' ),
					),
				),
				/* translators: %s: the message. The curly quotes are part of the sentence. */
				'sentence' => __( 'Stop the order: “{message}”', 'tadrik-checkout-rules' ),
			),
		);
	}
}
