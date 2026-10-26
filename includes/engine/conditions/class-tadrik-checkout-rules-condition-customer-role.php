<?php
defined( 'ABSPATH' ) || exit;

final class Tadrik_Checkout_Rules_Condition_Customer_Role extends Tadrik_Checkout_Rules_Condition_Base {
	public function type(): string {
		return 'customer_role';
	}

	public function ops(): array {
		return array( 'in', 'not_in' );
	}

	protected function normalize_value( string $op, $value ) {
		return $this->string_list( $value, '/[^a-z0-9_\-]/i', 'lower' );
	}

	/** 'in' = any role listed; 'not_in' = none listed. A guest has the pseudo-role guest. */
	public function evaluate( array $c, Tadrik_Checkout_Rules_Context $ctx ): array {
		$actual = $ctx->roles();
		return $this->result( Tadrik_Checkout_Rules_Compare::set( 'in' === $c['op'] ? 'any' : 'none', $actual, $c['value'] ), $actual );
	}
}
