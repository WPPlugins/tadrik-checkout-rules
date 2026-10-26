<?php
defined( 'ABSPATH' ) || exit;

/** Full emails ("a@b.com") or a domain ("@b.com"), case-insensitive. Entries that are neither are dropped. */
final class Tadrik_Checkout_Rules_Condition_Customer_Email extends Tadrik_Checkout_Rules_Condition_Base {
	public function type(): string {
		return 'customer_email';
	}

	public function ops(): array {
		return array( 'in', 'not_in' );
	}

	public function is_pro(): bool {
		return true;
	}

	protected function normalize_value( string $op, $value ) {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\r\n,\s]+/', $value );
		}
		if ( ! is_array( $value ) ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'value_required', 'value' );
		}
		$out = array();
		foreach ( $value as $v ) {
			if ( ! is_scalar( $v ) ) {
				continue;
			}
			$v = strtolower( trim( (string) $v ) );
			if ( preg_match( '/^@[a-z0-9][a-z0-9.\-]*\.[a-z0-9\-]{2,}$/', $v ) || preg_match( '/^[^@\s]+@[a-z0-9][a-z0-9.\-]*\.[a-z0-9\-]{2,}$/', $v ) ) {
				$out[ $v ] = $v;
			}
		}
		if ( ! $out ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'value_required', 'value' );
		}
		return array_slice( array_values( $out ), 0, 200 );
	}

	public function evaluate( array $c, Tadrik_Checkout_Rules_Context $ctx ): array {
		$email = $ctx->email();
		$found = false;
		if ( '' !== $email ) {
			foreach ( $c['value'] as $v ) {
				if ( '@' === $v[0] ) {
					$len = strlen( $v );
					if ( strlen( $email ) > $len && substr( $email, -$len ) === $v ) {
						$found = true;
						break;
					}
				} elseif ( $email === $v ) {
					$found = true;
					break;
				}
			}
		}
		return $this->result( 'in' === $c['op'] ? $found : ! $found, $email );
	}
}
