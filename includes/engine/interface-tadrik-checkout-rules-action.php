<?php
defined( 'ABSPATH' ) || exit;

interface Tadrik_Checkout_Rules_Action {
	public function type(): string;
	/** 'payment' | 'shipping' | 'checkout' */
	public function target(): string;
	public function is_pro(): bool;
	/** Throws Tadrik_Checkout_Rules_Invalid. */
	public function normalize( array $a ): array;
	public function apply( array $a, Tadrik_Checkout_Rules_Outcome $out, array $rule, Tadrik_Checkout_Rules_Context $ctx ): void;
}
