<?php
defined( 'ABSPATH' ) || exit;

final class Tadrik_Checkout_Rules_Action_Checkout_Block extends Tadrik_Checkout_Rules_Action_Base {
	public function type(): string {
		return 'checkout_block';
	}

	public function target(): string {
		return 'checkout';
	}

	public function normalize( array $a ): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- the engine is WordPress-free (SPEC A1.1).
		$msg = isset( $a['message'] ) && is_scalar( $a['message'] ) ? trim( strip_tags( (string) $a['message'] ) ) : '';
		if ( '' === $msg ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'message_required', 'message' );
		}
		if ( Tadrik_Checkout_Rules_Compare::length( $msg ) > 300 ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'message_too_long', 'message' );
		}
		return array(
			'type'    => 'checkout_block',
			'message' => $msg,
		);
	}

	/** Fills {cart_total}, {threshold} and {missing}. The threshold is the first cart_total condition with op lt/lte. */
	public function apply( array $a, Tadrik_Checkout_Rules_Outcome $out, array $rule, Tadrik_Checkout_Rules_Context $ctx ): void {
		$dec       = $ctx->decimals();
		$total     = $ctx->cart_total();
		$threshold = null;
		$conds     = isset( $rule['conditions'] ) && is_array( $rule['conditions'] ) ? $rule['conditions'] : array();
		foreach ( $conds as $c ) {
			if ( isset( $c['type'], $c['op'], $c['value'] ) && 'cart_total' === $c['type'] && in_array( $c['op'], array( 'lt', 'lte' ), true ) && is_numeric( $c['value'] ) ) {
				$threshold = (float) $c['value'];
				break;
			}
		}
		$map = array(
			'{cart_total}' => Tadrik_Checkout_Rules_Compare::money( $total, $dec ),
			'{threshold}'  => '',
			'{missing}'    => '',
		);
		if ( null !== $threshold ) {
			$map['{threshold}'] = Tadrik_Checkout_Rules_Compare::money( $threshold, $dec );
			$map['{missing}']   = Tadrik_Checkout_Rules_Compare::money( max( 0.0, $threshold - $total ), $dec );
		}
		$id = $this->rule_id( $rule );
		$out->block( 'tadrik_checkout_rules_' . ( '' === $id ? md5( $a['message'] ) : $id ), strtr( $a['message'], $map ), $id );
	}
}
