<?php
defined( 'ABSPATH' ) || exit;

final class Tadrik_Checkout_Rules_Condition_Shipping_Country extends Tadrik_Checkout_Rules_Condition_Base {
	public function type(): string {
		return 'shipping_country';
	}

	public function ops(): array {
		return array( 'in', 'not_in' );
	}

	protected function normalize_value( string $op, $value ) {
		return $this->string_list( $value, '/[^A-Za-z0-9:_\-]/', 'upper' );
	}

	/** Values are "GR" (country) or "GR:I" (country and state). */
	public function evaluate( array $c, Tadrik_Checkout_Rules_Context $ctx ): array {
		$a      = $ctx->address( 'shipping' );
		$actual = '' === $a['state'] ? $a['country'] : $a['country'] . ':' . $a['state'];
		$found  = false;
		foreach ( $c['value'] as $v ) {
			$bits = explode( ':', $v, 2 );
			if ( '' === $a['country'] || $bits[0] !== $a['country'] ) {
				continue;
			}
			if ( ! isset( $bits[1] ) || $bits[1] === $a['state'] ) {
				$found = true;
				break;
			}
		}
		return $this->result( 'in' === $c['op'] ? $found : ! $found, $actual );
	}
}
