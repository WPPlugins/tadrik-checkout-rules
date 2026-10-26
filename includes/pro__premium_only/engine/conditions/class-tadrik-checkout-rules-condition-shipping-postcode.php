<?php
defined( 'ABSPATH' ) || exit;

/** Shipping postcode matches any of the patterns (see Tadrik_Checkout_Rules_Postcode). */
final class Tadrik_Checkout_Rules_Condition_Shipping_Postcode extends Tadrik_Checkout_Rules_Condition_Base {
	public function type(): string {
		return 'shipping_postcode';
	}

	public function ops(): array {
		return array( 'in', 'not_in' );
	}

	public function is_pro(): bool {
		return true;
	}

	protected function normalize_value( string $op, $value ) {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\r\n,]+/', $value );
		}
		if ( ! is_array( $value ) ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'value_required', 'value' );
		}
		$out = array();
		foreach ( $value as $p ) {
			if ( ! is_scalar( $p ) || '' === trim( (string) $p ) ) {
				continue;
			}
			$p = Tadrik_Checkout_Rules_Postcode::clean_pattern( (string) $p );
			if ( ! Tadrik_Checkout_Rules_Postcode::valid_pattern( $p ) ) {
				throw new Tadrik_Checkout_Rules_Invalid( 'pattern_invalid', 'value' );
			}
			$out[ $p ] = $p;
		}
		if ( ! $out ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'value_required', 'value' );
		}
		return array_slice( array_values( $out ), 0, 200 );
	}

	public function evaluate( array $c, Tadrik_Checkout_Rules_Context $ctx ): array {
		$a     = $ctx->address( 'shipping' );
		$found = false;
		foreach ( $c['value'] as $p ) {
			if ( Tadrik_Checkout_Rules_Postcode::matches( $a['postcode'], $p ) ) {
				$found = true;
				break;
			}
		}
		return $this->result( 'in' === $c['op'] ? $found : ! $found, $a['postcode'] );
	}
}
