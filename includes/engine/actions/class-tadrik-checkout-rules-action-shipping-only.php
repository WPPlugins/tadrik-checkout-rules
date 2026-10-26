<?php
defined( 'ABSPATH' ) || exit;

final class Tadrik_Checkout_Rules_Action_Shipping_Only extends Tadrik_Checkout_Rules_Action_Base {
	public function type(): string {
		return 'shipping_only';
	}

	public function target(): string {
		return 'shipping';
	}

	public function normalize( array $a ): array {
		return array(
			'type'    => 'shipping_only',
			'methods' => $this->methods( $a ),
		);
	}

	public function apply( array $a, Tadrik_Checkout_Rules_Outcome $out, array $rule, Tadrik_Checkout_Rules_Context $ctx ): void {
		$out->only( $a['methods'], $this->rule_id( $rule ) );
	}
}
