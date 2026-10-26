<?php
defined( 'ABSPATH' ) || exit;

/** Show a shipping method under another name. The first matching rule wins per method (Outcome::rename). */
final class Tadrik_Checkout_Rules_Action_Shipping_Rename extends Tadrik_Checkout_Rules_Action_Base {
	public function type(): string {
		return 'shipping_rename';
	}

	public function target(): string {
		return 'shipping';
	}

	public function is_pro(): bool {
		return true;
	}

	public function normalize( array $a ): array {
		$m     = $this->methods( $a, 'method' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- the engine is WordPress-free (SPEC A1.1).
		$label = isset( $a['label'] ) && is_scalar( $a['label'] ) ? trim( strip_tags( (string) $a['label'] ) ) : '';
		if ( '' === $label ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'label_required', 'label' );
		}
		if ( Tadrik_Checkout_Rules_Compare::length( $label ) > 80 ) {
			$label = function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 80 ) : substr( $label, 0, 80 );
		}
		return array(
			'type'   => 'shipping_rename',
			'method' => $m[0],
			'label'  => $label,
		);
	}

	public function apply( array $a, Tadrik_Checkout_Rules_Outcome $out, array $rule, Tadrik_Checkout_Rules_Context $ctx ): void {
		$out->rename( $a['method'], $a['label'], $this->rule_id( $rule ) );
	}
}
