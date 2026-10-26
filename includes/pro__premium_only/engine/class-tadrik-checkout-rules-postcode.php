<?php
defined( 'ABSPATH' ) || exit;

/**
 * Postcode patterns. Pure PHP. Case, spaces and hyphens do not matter ("SW1A 1AA" = "sw1a1aa", "00-950" = "00950").
 * Pattern forms: exact ("10431"), wildcard ("104*", "SW1?", "*"), numeric range ("10000...10999").
 */
final class Tadrik_Checkout_Rules_Postcode {

	/** Upper case, no spaces or hyphens. Used for postcodes and for matching. */
	public static function normalize( string $p ): string {
		return strtoupper( preg_replace( '/[\s\-]+/', '', trim( $p ) ) );
	}

	/** Stored form of a pattern: upper case, no whitespace (hyphens kept). */
	public static function clean_pattern( string $p ): string {
		return strtoupper( preg_replace( '/\s+/', '', trim( $p ) ) );
	}

	/** Is this a pattern we understand? */
	public static function valid_pattern( string $p ): bool {
		$n = self::normalize( $p );
		if ( '' === $n ) {
			return false;
		}
		if ( false !== strpos( $n, '...' ) ) {
			return null !== self::range( $n );
		}
		return (bool) preg_match( '/^[A-Z0-9*?]+$/', $n );
	}

	/** @return array|null array( low, high, length ) for "10000...10999", else null (also when low > high). */
	private static function range( string $n ) {
		if ( ! preg_match( '/^(\d+)\.\.\.(\d+)$/', $n, $m ) ) {
			return null;
		}
		if ( (int) $m[1] > (int) $m[2] ) {
			return null;
		}
		return array( (int) $m[1], (int) $m[2], strlen( $m[1] ) );
	}

	public static function matches( string $postcode, string $pattern ): bool {
		$pc = self::normalize( $postcode );
		$n  = self::normalize( $pattern );
		if ( '' === $pc || '' === $n ) {
			return false;
		}
		if ( false !== strpos( $n, '...' ) ) {
			$r = self::range( $n );
			if ( null === $r || ! ctype_digit( $pc ) || strlen( $pc ) !== $r[2] ) {
				return false;
			}
			$v = (int) $pc;
			return $v >= $r[0] && $v <= $r[1];
		}
		if ( ! preg_match( '/^[A-Z0-9*?]+$/', $n ) ) {
			return false;
		}
		$re = '/^' . str_replace( array( '\*', '\?' ), array( '.*', '.' ), preg_quote( $n, '/' ) ) . '$/D';
		return 1 === preg_match( $re, $pc );
	}
}
