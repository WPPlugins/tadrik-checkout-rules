<?php
defined( 'ABSPATH' ) || exit;

/** Shared helpers for actions. Free actions are not Pro. */
abstract class Tadrik_Checkout_Rules_Action_Base implements Tadrik_Checkout_Rules_Action {

	public function is_pro(): bool {
		return false;
	}

	/** A non-empty list of method ids / refs from $a[$key]. Throws methods_required (path = $key). */
	protected function methods( array $a, string $key = 'methods' ): array {
		$v = isset( $a[ $key ] ) ? $a[ $key ] : array();
		if ( is_string( $v ) ) {
			$v = array( $v );
		}
		if ( ! is_array( $v ) ) {
			$v = array();
		}
		$out = array();
		foreach ( $v as $m ) {
			if ( ! is_scalar( $m ) ) {
				continue;
			}
			$m = trim( (string) $m );
			if ( '' !== $m && preg_match( '/^[A-Za-z0-9_\-]+(:[A-Za-z0-9_\-]+)*$/', $m ) ) {
				$out[ $m ] = $m;
			}
		}
		if ( ! $out ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- internal code and path, never printed raw.
			throw new Tadrik_Checkout_Rules_Invalid( 'methods_required', $key );
		}
		return array_values( $out );
	}

	protected function rule_id( array $rule ): string {
		return isset( $rule['id'] ) ? (string) $rule['id'] : '';
	}
}
