<?php
defined( 'ABSPATH' ) || exit;

final class Tadrik_Checkout_Rules_Condition_Cart_Quantity extends Tadrik_Checkout_Rules_Condition_Base {
	public function type(): string {
		return 'cart_quantity';
	}

	public function ops(): array {
		return array( 'gte', 'lte', 'gt', 'lt', 'eq', 'between' );
	}

	protected function normalize_value( string $op, $value ) {
		return $this->number_value( $op, $value, true );
	}


	public function evaluate( array $c, Tadrik_Checkout_Rules_Context $ctx ): array {
		$actual = $ctx->cart_quantity();
		return $this->result( Tadrik_Checkout_Rules_Compare::number( $c['op'], (float) $actual, $c['value'], 0 ), $actual );
	}
}
