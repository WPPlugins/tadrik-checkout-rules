<?php
defined( 'ABSPATH' ) || exit;

final class Tadrik_Checkout_Rules_Condition_Shipping_Method extends Tadrik_Checkout_Rules_Condition_Base {
	public function type(): string {
		return 'shipping_method';
	}

	public function ops(): array {
		return array( 'in', 'not_in' );
	}

	public function targets(): array {
		return array( 'payment', 'checkout' );
	}

	protected function normalize_value( string $op, $value ) {
		return $this->string_list( $value, '/[^A-Za-z0-9_:\-]/' );
	}

	/** The rate ids the customer picked, matched against method refs. */
	public function evaluate( array $c, Tadrik_Checkout_Rules_Context $ctx ): array {
		$actual = $ctx->chosen_shipping();
		$found  = false;
		foreach ( $actual as $id ) {
			if ( Tadrik_Checkout_Rules_Method_Ref::any( $c['value'], $id, $ctx->rates() ) ) {
				$found = true;
				break;
			}
		}
		return $this->result( 'in' === $c['op'] ? $found : ! $found, $actual );
	}
}
