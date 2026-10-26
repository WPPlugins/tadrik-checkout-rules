<?php
defined( 'ABSPATH' ) || exit;

final class Tadrik_Checkout_Rules_Action_Shipping_Hide extends Tadrik_Checkout_Rules_Action_Base {
	public function type(): string {
		return 'shipping_hide';
	}

	public function target(): string {
		return 'shipping';
	}

	public function normalize( array $a ): array {
		return array(
			'type'    => 'shipping_hide',
			'methods' => $this->methods( $a ),
		);
	}

	public function apply( array $a, Tadrik_Checkout_Rules_Outcome $out, array $rule, Tadrik_Checkout_Rules_Context $ctx ): void {
		foreach ( $a['methods'] as $m ) {
			$out->hide( $m, $this->rule_id( $rule ) );
		}
	}
}
