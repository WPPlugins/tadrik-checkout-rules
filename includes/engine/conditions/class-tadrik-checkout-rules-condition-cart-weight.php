<?php
defined( 'ABSPATH' ) || exit;

final class Tadrik_Checkout_Rules_Condition_Cart_Weight extends Tadrik_Checkout_Rules_Condition_Base {
	public function type(): string {
		return 'cart_weight';
	}

	public function ops(): array {
		return array( 'gte', 'lte', 'gt', 'lt', 'between' );
	}

	protected function normalize_value( string $op, $value ) {
		return $this->number_value( $op, $value );
	}


	public function evaluate( array $c, Tadrik_Checkout_Rules_Context $ctx ): array {
		$actual = $ctx->cart_weight();
		return $this->result( Tadrik_Checkout_Rules_Compare::number( $c['op'], $actual, $c['value'], 3 ), $actual );
	}
}
