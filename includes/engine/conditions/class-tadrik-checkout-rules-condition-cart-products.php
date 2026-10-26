<?php
defined( 'ABSPATH' ) || exit;

final class Tadrik_Checkout_Rules_Condition_Cart_Products extends Tadrik_Checkout_Rules_Condition_Base {
	public function type(): string {
		return 'cart_products';
	}

	public function ops(): array {
		return array( 'any', 'all', 'none' );
	}

	protected function normalize_value( string $op, $value ) {
		return $this->int_list( $value );
	}

	/** Product ids and variation ids in the cart. A product id matches all its variations; a variation id only itself. */
	public function evaluate( array $c, Tadrik_Checkout_Rules_Context $ctx ): array {
		$actual = array();
		foreach ( $ctx->lines() as $l ) {
			if ( $l['product_id'] > 0 ) {
				$actual[ $l['product_id'] ] = $l['product_id'];
			}
			if ( $l['variation_id'] > 0 ) {
				$actual[ $l['variation_id'] ] = $l['variation_id'];
			}
		}
		$actual = array_values( $actual );
		return $this->result( Tadrik_Checkout_Rules_Compare::set( $c['op'], $actual, $c['value'] ), $actual );
	}
}
