<?php
defined( 'ABSPATH' ) || exit;

final class Tadrik_Checkout_Rules_Condition_Shipping_Available extends Tadrik_Checkout_Rules_Condition_Base {
	public function type(): string {
		return 'shipping_available';
	}

	public function ops(): array {
		return array( 'any', 'none' );
	}

	public function targets(): array {
		return array( 'shipping' );
	}

	protected function normalize_value( string $op, $value ) {
		return $this->string_list( $value, '/[^A-Za-z0-9_:\-]/' );
	}

	/** Reads the rates WooCommerce offered (the context rates), before any rule ran. */
	public function evaluate( array $c, Tadrik_Checkout_Rules_Context $ctx ): array {
		$rates  = $ctx->rates();
		$actual = array_keys( $rates );
		$found  = false;
		foreach ( $actual as $id ) {
			if ( Tadrik_Checkout_Rules_Method_Ref::any( $c['value'], (string) $id, $rates ) ) {
				$found = true;
				break;
			}
		}
		return $this->result( 'any' === $c['op'] ? $found : ! $found, $actual );
	}
}
