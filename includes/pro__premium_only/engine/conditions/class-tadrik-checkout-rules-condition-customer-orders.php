<?php
defined( 'ABSPATH' ) || exit;

/** Past paid orders of the customer. The number comes from the context (lazy); guests are 0 unless the context says otherwise. */
final class Tadrik_Checkout_Rules_Condition_Customer_Orders extends Tadrik_Checkout_Rules_Condition_Base {
	public function type(): string {
		return 'customer_orders';
	}

	public function ops(): array {
		return array( 'gte', 'lte', 'gt', 'lt', 'eq' );
	}

	public function is_pro(): bool {
		return true;
	}

	protected function normalize_value( string $op, $value ) {
		return $this->number_value( $op, $value, true );
	}

	public function evaluate( array $c, Tadrik_Checkout_Rules_Context $ctx ): array {
		$n = $ctx->customer_orders();
		return $this->result( Tadrik_Checkout_Rules_Compare::number( $c['op'], (float) $n, $c['value'], 0 ), $n );
	}
}
