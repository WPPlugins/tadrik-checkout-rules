<?php
defined( 'ABSPATH' ) || exit;

final class Tadrik_Checkout_Rules_Condition_Cart_Shipping_Classes extends Tadrik_Checkout_Rules_Condition_Base {
	public function type(): string {
		return 'cart_shipping_classes';
	}

	public function ops(): array {
		return array( 'any', 'none', 'only' );
	}

	protected function normalize_value( string $op, $value ) {
		return $this->int_list( $value, true );
	}

	/** Class id 0 means no shipping class. */
	public function evaluate( array $c, Tadrik_Checkout_Rules_Context $ctx ): array {
		$actual = array();
		foreach ( $ctx->lines() as $l ) {
			$actual[ $l['shipping_class_id'] ] = $l['shipping_class_id'];
		}
		$actual = array_values( $actual );
		return $this->result( Tadrik_Checkout_Rules_Compare::set( $c['op'], $actual, $c['value'] ), $actual );
	}
}
