<?php
defined( 'ABSPATH' ) || exit;

final class Tadrik_Checkout_Rules_Condition_Cart_Categories extends Tadrik_Checkout_Rules_Condition_Base {
	public function type(): string {
		return 'cart_categories';
	}

	public function ops(): array {
		return array( 'any', 'all', 'none', 'only' );
	}

	protected function normalize_value( string $op, $value ) {
		return $this->int_list( $value );
	}

	/** 'only' = every line has at least one of the categories (empty cart is false). The others compare the union. */
	public function evaluate( array $c, Tadrik_Checkout_Rules_Context $ctx ): array {
		$union  = array();
		$all_in = count( $ctx->lines() ) > 0;
		foreach ( $ctx->lines() as $l ) {
			foreach ( $l['category_ids'] as $id ) {
				$union[ $id ] = $id;
			}
			if ( ! array_intersect( $l['category_ids'], $c['value'] ) ) {
				$all_in = false;
			}
		}
		$union = array_values( $union );
		if ( 'only' === $c['op'] ) {
			return $this->result( $all_in, $union );
		}
		return $this->result( Tadrik_Checkout_Rules_Compare::set( $c['op'], $union, $c['value'] ), $union );
	}
}
