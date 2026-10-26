<?php
defined( 'ABSPATH' ) || exit;

final class Tadrik_Checkout_Rules_Condition_Coupon extends Tadrik_Checkout_Rules_Condition_Base {
	public function type(): string {
		return 'coupon';
	}

	public function ops(): array {
		return array( 'used', 'not_used', 'any', 'none' );
	}

	protected function normalize_value( string $op, $value ) {
		if ( 'used' === $op || 'not_used' === $op ) {
			return array();
		}
		return $this->string_list( $value, '/[^a-z0-9_\-\.@ ]/i', 'lower' );
	}


	public function evaluate( array $c, Tadrik_Checkout_Rules_Context $ctx ): array {
		$actual = $ctx->coupons();
		switch ( $c['op'] ) {
			case 'used':
				$r = count( $actual ) > 0;
				break;
			case 'not_used':
				$r = 0 === count( $actual );
				break;
			default:
				$r = Tadrik_Checkout_Rules_Compare::set( $c['op'], $actual, $c['value'] );
		}
		return $this->result( $r, $actual );
	}
}
