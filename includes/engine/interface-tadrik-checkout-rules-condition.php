<?php
defined( 'ABSPATH' ) || exit;

interface Tadrik_Checkout_Rules_Condition {
	public function type(): string;
	public function ops(): array;
	public function targets(): array;
	public function is_pro(): bool;
	/** Returns clean array( type, op, value ); throws Tadrik_Checkout_Rules_Invalid. */
	public function normalize( array $c ): array;
	/** Returns array( 'result' => bool, 'actual' => mixed ). */
	public function evaluate( array $c, Tadrik_Checkout_Rules_Context $ctx ): array;
}
