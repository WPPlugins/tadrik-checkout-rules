<?php
defined( 'ABSPATH' ) || exit;

final class Tadrik_Checkout_Rules_Registry {

	const PRO_TYPES = array( 'shipping_postcode', 'billing_postcode', 'customer_orders', 'customer_email', 'day_time', 'shipping_rename', 'quantity_limit' );

	/** @var array */
	private $conditions = array();
	/** @var array */
	private $actions = array();

	/** The 12 free conditions and 5 free actions. */
	public static function free(): self {
		$r = new self();
		foreach ( array(
			'Cart_Total',
			'Cart_Quantity',
			'Cart_Weight',
			'Cart_Products',
			'Cart_Categories',
			'Cart_Shipping_Classes',
			'Coupon',
			'Customer_Role',
			'Shipping_Country',
			'Billing_Country',
			'Shipping_Method',
			'Shipping_Available',
		) as $name ) {
			$class = 'Tadrik_Checkout_Rules_Condition_' . $name;
			$r->add_condition( new $class() );
		}
		foreach ( array( 'Payment_Hide', 'Payment_Only', 'Shipping_Hide', 'Shipping_Only', 'Checkout_Block' ) as $name ) {
			$class = 'Tadrik_Checkout_Rules_Action_' . $name;
			$r->add_action( new $class() );
		}
		return $r;
	}

	public function add_condition( Tadrik_Checkout_Rules_Condition $c ): void {
		$this->conditions[ $c->type() ] = $c;
	}

	public function add_action( Tadrik_Checkout_Rules_Action $a ): void {
		$this->actions[ $a->type() ] = $a;
	}

	public function condition( string $type ): ?Tadrik_Checkout_Rules_Condition {
		return isset( $this->conditions[ $type ] ) ? $this->conditions[ $type ] : null;
	}

	public function action( string $type ): ?Tadrik_Checkout_Rules_Action {
		return isset( $this->actions[ $type ] ) ? $this->actions[ $type ] : null;
	}

	/** @return string[] */
	public function condition_types(): array {
		return array_keys( $this->conditions );
	}

	/** @return string[] */
	public function action_types(): array {
		return array_keys( $this->actions );
	}
}
