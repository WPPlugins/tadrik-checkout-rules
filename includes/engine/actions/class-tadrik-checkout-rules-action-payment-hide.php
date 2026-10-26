<?php
defined( 'ABSPATH' ) || exit;

final class Tadrik_Checkout_Rules_Action_Payment_Hide extends Tadrik_Checkout_Rules_Action_Base {
	public function type(): string {
		return 'payment_hide';
	}

	public function target(): string {
		return 'payment';
	}

	public function normalize( array $a ): array {
		return array(
			'type'    => 'payment_hide',
			'methods' => $this->methods( $a ),
		);
	}

	public function apply( array $a, Tadrik_Checkout_Rules_Outcome $out, array $rule, Tadrik_Checkout_Rules_Context $ctx ): void {
		foreach ( $a['methods'] as $m ) {
			$out->hide( $m, $this->rule_id( $rule ) );
		}
	}
}
