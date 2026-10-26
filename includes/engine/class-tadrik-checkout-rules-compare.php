<?php
defined( 'ABSPATH' ) || exit;

final class Tadrik_Checkout_Rules_Compare {

	private static function scaled( $n, int $decimals ): int {
		return (int) round( (float) $n * pow( 10, $decimals ) );
	}

	/**
	 * Numeric comparison at the given decimals. Ops: gte lte gt lt eq between (inclusive; expected is array( min, max )).
	 *
	 * @param mixed $expected number, or array( min, max ) for between.
	 */
	public static function number( string $op, float $actual, $expected, int $decimals = 2 ): bool {
		$a = self::scaled( $actual, $decimals );
		if ( 'between' === $op ) {
			if ( ! is_array( $expected ) || count( $expected ) < 2 ) {
				return false;
			}
			$vals = array_values( $expected );
			return $a >= self::scaled( $vals[0], $decimals ) && $a <= self::scaled( $vals[1], $decimals );
		}
		if ( is_array( $expected ) ) {
			return false;
		}
		$e = self::scaled( $expected, $decimals );
		switch ( $op ) {
			case 'gte':
				return $a >= $e;
			case 'lte':
				return $a <= $e;
			case 'gt':
				return $a > $e;
			case 'lt':
				return $a < $e;
			case 'eq':
				return $a === $e;
		}
		return false;
	}

	/** Set comparison. Ops: any all none only (only = actual is not empty and every actual item is expected). */
	public static function set( string $op, array $actual, array $expected ): bool {
		$a     = array_map( 'strval', array_values( $actual ) );
		$e     = array_map( 'strval', array_values( $expected ) );
		$inter = array_intersect( $a, $e );
		switch ( $op ) {
			case 'any':
				return count( $inter ) > 0;
			case 'none':
				return 0 === count( $inter );
			case 'all':
				return count( $e ) > 0 && 0 === count( array_diff( $e, $a ) );
			case 'only':
				return count( $a ) > 0 && 0 === count( array_diff( $a, $e ) );
		}
		return false;
	}

	/** Character length without depending on mbstring. */
	public static function length( string $s ): int {
		if ( function_exists( 'mb_strlen' ) ) {
			return (int) mb_strlen( $s, 'UTF-8' );
		}
		return (int) preg_match_all( '/./us', $s );
	}

	/** Money text for message placeholders. A host can swap it through the tadrik_checkout_rules_format_money filter. */
	public static function money( float $n, int $decimals ): string {
		$text = number_format( $n, $decimals, '.', '' );
		if ( function_exists( 'apply_filters' ) ) {
			$fn = 'apply_filters';
			$out = $fn( 'tadrik_checkout_rules_format_money', $text, $n, $decimals );
			if ( is_string( $out ) ) {
				return $out;
			}
		}
		return $text;
	}
}
