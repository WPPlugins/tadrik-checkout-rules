<?php
defined( 'ABSPATH' ) || exit;

/**
 * Shared helpers for conditions. Subclasses define type(), ops(), normalize_value() and evaluate().
 * Free conditions apply to every target by default.
 */
abstract class Tadrik_Checkout_Rules_Condition_Base implements Tadrik_Checkout_Rules_Condition {

	public function is_pro(): bool {
		return false;
	}

	public function targets(): array {
		return array( 'payment', 'shipping', 'checkout' );
	}

	/** Clean value for this op. Throws Tadrik_Checkout_Rules_Invalid with path 'value'. */
	abstract protected function normalize_value( string $op, $value );

	public function normalize( array $c ): array {
		$op = isset( $c['op'] ) && is_string( $c['op'] ) ? $c['op'] : '';
		if ( ! in_array( $op, $this->ops(), true ) ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'bad_op', 'op' );
		}
		return array(
			'type'  => $this->type(),
			'op'    => $op,
			'value' => $this->normalize_value( $op, array_key_exists( 'value', $c ) ? $c['value'] : null ),
		);
	}

	protected function is_empty( $v ): bool {
		return null === $v || '' === $v || array() === $v;
	}

	/** One non-negative number. */
	protected function one_number( $v, bool $int ) {
		if ( $this->is_empty( $v ) ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'value_required', 'value' );
		}
		if ( is_string( $v ) ) {
			$v = trim( $v );
		}
		if ( ! is_numeric( $v ) || (float) $v < 0 ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'value_not_number', 'value' );
		}
		$f = (float) $v;
		if ( $int ) {
			return (int) round( $f );
		}
		return ( floor( $f ) === $f && $f < 1e15 ) ? (int) $f : $f;
	}

	/** A number, or array( min, max ) for between. */
	protected function number_value( string $op, $v, bool $int = false ) {
		if ( 'between' !== $op ) {
			if ( is_array( $v ) ) {
				throw new Tadrik_Checkout_Rules_Invalid( 'value_not_number', 'value' );
			}
			return $this->one_number( $v, $int );
		}
		if ( $this->is_empty( $v ) ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'value_required', 'value' );
		}
		if ( ! is_array( $v ) || 2 !== count( $v ) ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'value_not_number', 'value' );
		}
		$v = array_values( $v );
		$a = $this->one_number( $v[0], $int );
		$b = $this->one_number( $v[1], $int );
		if ( $a > $b ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'between_order', 'value' );
		}
		return array( $a, $b );
	}

	/** A list of ints (ids). */
	protected function int_list( $v, bool $allow_zero = false, int $max = 100 ): array {
		if ( is_scalar( $v ) && ! $this->is_empty( $v ) ) {
			$v = array( $v );
		}
		if ( ! is_array( $v ) || ! $v ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'value_required', 'value' );
		}
		$out = array();
		foreach ( $v as $x ) {
			if ( ! is_numeric( $x ) ) {
				throw new Tadrik_Checkout_Rules_Invalid( 'value_not_number', 'value' );
			}
			$n = (int) $x;
			if ( $n > 0 || ( $allow_zero && 0 === $n ) ) {
				$out[ $n ] = $n;
			}
		}
		if ( ! $out ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'value_required', 'value' );
		}
		return array_slice( array_values( $out ), 0, $max );
	}

	/**
	 * A list of strings, cleaned by a regex (characters that do not match are dropped) and a case mode.
	 *
	 * @param string $strip regex of characters to remove.
	 * @param string $case  'lower', 'upper' or ''.
	 */
	protected function string_list( $v, string $strip, string $case = '', int $max = 100 ): array {
		if ( is_string( $v ) && '' !== trim( $v ) ) {
			$v = array( $v );
		}
		if ( ! is_array( $v ) ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'value_required', 'value' );
		}
		$out = array();
		foreach ( $v as $x ) {
			if ( ! is_scalar( $x ) ) {
				continue;
			}
			$s = preg_replace( $strip, '', trim( (string) $x ) );
			if ( 'lower' === $case ) {
				$s = strtolower( $s );
			} elseif ( 'upper' === $case ) {
				$s = strtoupper( $s );
			}
			if ( '' !== $s ) {
				$out[ $s ] = $s;
			}
		}
		if ( ! $out ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'value_required', 'value' );
		}
		return array_slice( array_values( $out ), 0, $max );
	}

	protected function result( bool $result, $actual ): array {
		return array(
			'result' => $result,
			'actual' => $actual,
		);
	}
}
