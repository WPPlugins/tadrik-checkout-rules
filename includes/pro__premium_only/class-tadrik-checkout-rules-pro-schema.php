<?php
defined( 'ABSPATH' ) || exit;

/** Adds the Pro conditions and actions to the UI schema (filter tadrik_checkout_rules_ui_schema). Data only. */
final class Tadrik_Checkout_Rules_Pro_Schema {

	/** The Pro entries, in the shape of SPEC A4 "UI schema". Plain English; WP-side code may translate. */
	public static function entries(): array {
		$in_ops   = array(
			'in'     => 'matches',
			'not_in' => "doesn't match",
		);
		$all      = array( 'payment', 'shipping', 'checkout' );
		$postcode = function ( string $label, string $what ) use ( $in_ops, $all ) {
			return array(
				'label'    => $label,
				'group'    => 'Customer',
				'pro'      => true,
				'targets'  => $all,
				'ops'      => $in_ops,
				'field'    => array(
					'kind'        => 'patterns',
					'placeholder' => '10431, 104*, 10000...10999',
				),
				'sentence' => array(
					'in'     => 'the ' . $what . ' postcode matches {value}',
					'not_in' => 'the ' . $what . " postcode doesn't match {value}",
				),
			);
		};
		return array(
			'conditions' => array(
				'shipping_postcode' => $postcode( 'Shipping postcode', 'delivery' ),
				'billing_postcode'  => $postcode( 'Billing postcode', 'billing' ),
				'customer_orders'   => array(
					'label'    => 'Past orders',
					'group'    => 'Customer',
					'pro'      => true,
					'targets'  => $all,
					'ops'      => array(
						'eq'  => 'is exactly',
						'gte' => 'is at least',
						'lte' => 'is at most',
						'gt'  => 'is more than',
						'lt'  => 'is less than',
					),
					'field'    => array( 'kind' => 'int' ),
					'sentence' => array(
						'eq'  => "the customer has {value} past orders (0 reads: it's the customer's first order)",
						'gte' => 'the customer has at least {value} past orders',
						'lte' => 'the customer has at most {value} past orders',
						'gt'  => 'the customer has more than {value} past orders',
						'lt'  => 'the customer has fewer than {value} past orders',
					),
				),
				'customer_email'    => array(
					'label'    => 'Customer email',
					'group'    => 'Customer',
					'pro'      => true,
					'targets'  => $all,
					'ops'      => array(
						'in'     => 'is or ends with',
						'not_in' => "isn't and doesn't end with",
					),
					'field'    => array(
						'kind'        => 'codes',
						'placeholder' => 'name@example.com, @company.com',
					),
					'sentence' => array(
						'in'     => "the customer's email is or ends with {value}",
						'not_in' => "the customer's email isn't {value}",
					),
				),
				'day_time'          => array(
					'label'    => 'Day and time',
					'group'    => 'Time',
					'pro'      => true,
					'targets'  => $all,
					'ops'      => array(
						'in'     => 'is within',
						'not_in' => 'is outside',
					),
					'field'    => array( 'kind' => 'days_time' ),
					'sentence' => array(
						'in'     => "it's {days} between {from} and {to}",
						'not_in' => "it isn't {days} between {from} and {to}",
					),
				),
			),
			'actions'    => array(
				'shipping_rename' => array(
					'label'    => 'Rename a shipping method',
					'target'   => 'shipping',
					'pro'      => true,
					'fields'   => array(
						array(
							'key'    => 'method',
							'kind'   => 'select',
							'source' => 'shipping_methods',
							'label'  => 'Shipping method',
						),
						array(
							'key'       => 'label',
							'kind'      => 'text',
							'label'     => 'New name',
							'maxlength' => 80,
						),
					),
					'sentence' => 'Show {method} as “{label}”',
				),
				'quantity_limit'  => array(
					'label'    => 'Set quantity rules',
					'target'   => 'checkout',
					'pro'      => true,
					'fields'   => array(
						array(
							'key'   => 'products',
							'kind'  => 'products',
							'label' => 'Products',
						),
						array(
							'key'    => 'categories',
							'kind'   => 'multiselect',
							'source' => 'categories',
							'label'  => 'Categories',
						),
						array(
							'key'   => 'min',
							'kind'  => 'int',
							'label' => 'At least',
						),
						array(
							'key'   => 'max',
							'kind'  => 'int',
							'label' => 'At most',
						),
						array(
							'key'   => 'step',
							'kind'  => 'int',
							'label' => 'In packs of',
						),
						array(
							'key'   => 'message',
							'kind'  => 'textarea',
							'label' => 'Message shown to the customer',
							'help'  => 'Optional. You can use {product}, {min}, {max}, {step} and {suggest}.',
						),
					),
					'sentence' => '{scope}: at least {min}, at most {max}, in packs of {step}',
				),
			),
		);
	}

	/** Filter callback. Defensive: a malformed incoming schema is returned untouched. */
	public static function extend( $schema ) {
		if ( ! is_array( $schema ) ) {
			return $schema;
		}
		$e = self::entries();
		foreach ( array( 'conditions', 'actions' ) as $k ) {
			if ( ! isset( $schema[ $k ] ) || ! is_array( $schema[ $k ] ) ) {
				$schema[ $k ] = array();
			}
			foreach ( $e[ $k ] as $type => $def ) {
				$schema[ $k ][ $type ] = $def;
			}
		}
		if ( ! isset( $schema['pro'] ) || ! is_array( $schema['pro'] ) ) {
			$schema['pro'] = array();
		}
		$schema['pro']['active'] = true;
		$schema['pro']['locked'] = array();
		return $schema;
	}
}
