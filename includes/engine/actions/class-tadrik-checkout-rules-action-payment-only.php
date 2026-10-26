<?php
defined( 'ABSPATH' ) || exit;

final class Tadrik_Checkout_Rules_Action_Payment_Only extends Tadrik_Checkout_Rules_Action_Base {
	public function type(): string {
		return 'payment_only';
	}

	public function target(): string {
		return 'payment';
	}

	public function normalize( array $a ): array {
		return array(
			'type'    => 'payment_only',
			'methods' => $this->methods( $a ),
		);
	}

	public function apply( array $a, Tadrik_Checkout_Rules_Outcome $out, array $rule, Tadrik_Checkout_Rules_Context $ctx ): void {
		$out->only( $a['methods'], $this->rule_id( $rule ) );
	}
}
