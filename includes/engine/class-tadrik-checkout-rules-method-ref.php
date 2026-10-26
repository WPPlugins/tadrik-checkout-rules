<?php
defined( 'ABSPATH' ) || exit;

final class Tadrik_Checkout_Rules_Method_Ref {

	/**
	 * 'flat_rate' matches every flat_rate rate; 'flat_rate:3' matches instance 3 (and 'flat_rate:3:x'); an exact rate id always matches.
	 */
	public static function matches( string $ref, string $rate_id, string $method_id, int $instance_id ): bool {
		if ( '' === $ref ) {
			return false;
		}
		if ( $ref === $rate_id || $ref === $method_id ) {
			return true;
		}
		if ( false === strpos( $ref, ':' ) ) {
			return false;
		}
		if ( $instance_id > 0 && $ref === $method_id . ':' . $instance_id ) {
			return true;
		}
		return 0 === strpos( $rate_id, $ref . ':' );
	}

	/** Method id and instance id of a rate id, from the rates map when it has them. @return array array( string, int ) */
	public static function parts( string $rate_id, array $rates = array() ): array {
		if ( isset( $rates[ $rate_id ]['method_id'] ) ) {
			return array( (string) $rates[ $rate_id ]['method_id'], isset( $rates[ $rate_id ]['instance_id'] ) ? (int) $rates[ $rate_id ]['instance_id'] : 0 );
		}
		$bits = explode( ':', $rate_id );
		return array( $bits[0], isset( $bits[1] ) && ctype_digit( $bits[1] ) ? (int) $bits[1] : 0 );
	}

	/** True when any of the refs matches the rate. */
	public static function any( array $refs, string $rate_id, array $rates = array() ): bool {
		list( $m, $i ) = self::parts( $rate_id, $rates );
		foreach ( $refs as $ref ) {
			if ( self::matches( (string) $ref, $rate_id, $m, $i ) ) {
				return true;
			}
		}
		return false;
	}
}
