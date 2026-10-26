<?php
defined( 'ABSPATH' ) || exit;

/**
 * Minimum, maximum and pack size (step) per cart line, for chosen products (a variation id matches only that
 * variation; a product id matches all its variations) or categories. The first matching rule wins per line
 * (Outcome::limit_line). Lines that break the winning limits add a message through Outcome::block.
 */
final class Tadrik_Checkout_Rules_Action_Quantity_Limit extends Tadrik_Checkout_Rules_Action_Base {

	public function type(): string {
		return 'quantity_limit';
	}

	public function target(): string {
		return 'checkout';
	}

	public function is_pro(): bool {
		return true;
	}

	/** int or null. Empty and 0 mean "not set". Throws quantity_limits_required for junk. */
	private function limit( array $a, string $key ) {
		if ( ! isset( $a[ $key ] ) || '' === $a[ $key ] || null === $a[ $key ] ) {
			return null;
		}
		if ( ! is_numeric( $a[ $key ] ) || (float) $a[ $key ] < 0 ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- internal code and path, never printed raw.
			throw new Tadrik_Checkout_Rules_Invalid( 'quantity_limits_required', $key );
		}
		$n = (int) round( (float) $a[ $key ] );
		return 0 === $n ? null : $n;
	}

	private function ids( $v ): array {
		$out = array();
		if ( is_array( $v ) ) {
			foreach ( $v as $x ) {
				if ( is_numeric( $x ) && (int) $x > 0 ) {
					$out[ (int) $x ] = (int) $x;
				}
			}
		}
		return array_slice( array_values( $out ), 0, 100 );
	}

	public function normalize( array $a ): array {
		$products   = $this->ids( isset( $a['products'] ) ? $a['products'] : array() );
		$categories = $this->ids( isset( $a['categories'] ) ? $a['categories'] : array() );
		if ( ! $products && ! $categories ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'scope_required', 'products' );
		}
		$min  = $this->limit( $a, 'min' );
		$max  = $this->limit( $a, 'max' );
		$step = $this->limit( $a, 'step' );
		if ( null === $min && null === $max && null === $step ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- internal code and path, never printed raw.
			throw new Tadrik_Checkout_Rules_Invalid( 'quantity_limits_required', 'min' );
		}
		if ( null !== $step && $step < 2 ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'step_positive', 'step' );
		}
		if ( null !== $min && null !== $max && $min > $max ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'min_gt_max', 'min' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- the engine is WordPress-free (SPEC A1.1).
		$msg = isset( $a['message'] ) && is_scalar( $a['message'] ) ? trim( strip_tags( (string) $a['message'] ) ) : '';
		if ( Tadrik_Checkout_Rules_Compare::length( $msg ) > 300 ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'message_too_long', 'message' );
		}
		return array(
			'type'       => 'quantity_limit',
			'products'   => $products,
			'categories' => $categories,
			'min'        => $min,
			'max'        => $max,
			'step'       => $step,
			'count'      => 'line',
			'message'    => $msg,
		);
	}

	/** Does the action's scope cover this product / variation / category set? */
	public static function in_scope( array $a, int $product_id, int $variation_id, array $category_ids ): bool {
		$products = isset( $a['products'] ) ? $a['products'] : array();
		if ( in_array( $product_id, $products, true ) || ( $variation_id > 0 && in_array( $variation_id, $products, true ) ) ) {
			return true;
		}
		$cats = isset( $a['categories'] ) ? $a['categories'] : array();
		return (bool) array_intersect( $cats, $category_ids );
	}

	/** The next valid quantity at or above $qty (within max when there is one). */
	public static function suggest( int $qty, array $lim ): int {
		$min  = isset( $lim['min'] ) ? $lim['min'] : null;
		$max  = isset( $lim['max'] ) ? $lim['max'] : null;
		$step = isset( $lim['step'] ) ? $lim['step'] : null;
		$t    = max( 1, $qty );
		if ( null !== $min ) {
			$t = max( $t, $min );
		}
		if ( null !== $step ) {
			$t = (int) ( ceil( $t / $step ) * $step );
		}
		if ( null !== $max && $t > $max ) {
			$t = null !== $step && $max >= $step ? (int) ( floor( $max / $step ) * $step ) : $max;
		}
		return $t;
	}

	/** Which limit does $qty break? 'min' | 'max' | 'step' | '' (fine). */
	public static function violation( int $qty, array $lim ): string {
		if ( isset( $lim['min'] ) && null !== $lim['min'] && $qty < $lim['min'] ) {
			return 'min';
		}
		if ( isset( $lim['max'] ) && null !== $lim['max'] && $qty > $lim['max'] ) {
			return 'max';
		}
		if ( isset( $lim['step'] ) && null !== $lim['step'] && 0 !== $qty % $lim['step'] ) {
			return 'step';
		}
		return '';
	}

	public function apply( array $a, Tadrik_Checkout_Rules_Outcome $out, array $rule, Tadrik_Checkout_Rules_Context $ctx ): void {
		$id  = $this->rule_id( $rule );
		$lim = array(
			'min'  => $a['min'],
			'max'  => $a['max'],
			'step' => $a['step'],
		);
		foreach ( $ctx->lines() as $line ) {
			if ( ! self::in_scope( $a, $line['product_id'], $line['variation_id'], $line['category_ids'] ) ) {
				continue;
			}
			$out->limit_line( $line['key'], $lim, $id );
			$won = $out->line_limits();
			if ( ! isset( $won[ $line['key'] ] ) || $won[ $line['key'] ]['rule'] !== $id ) {
				continue; // An earlier rule owns this line.
			}
			$kind = self::violation( $line['quantity'], $lim );
			if ( '' === $kind ) {
				continue;
			}
			$out->block( 'tadrik_checkout_rules_' . $id . '_' . md5( $line['key'] ), $this->message( $a, $kind, $line, $lim ), $id );
		}
	}

	private function message( array $a, string $kind, array $line, array $lim ): string {
		$defaults = array(
			'min'  => 'You need at least {min} of {product}.',
			'max'  => 'You can buy at most {max} of {product}.',
			'step' => '{product} is sold in packs of {step}. Change the quantity to {suggest}.',
		);
		$text = '' !== $a['message'] ? $a['message'] : $defaults[ $kind ];
		return strtr(
			$text,
			array(
				'{product}' => '' !== $line['name'] ? $line['name'] : 'this product',
				'{min}'     => null === $lim['min'] ? '' : (string) $lim['min'],
				'{max}'     => null === $lim['max'] ? '' : (string) $lim['max'],
				'{step}'    => null === $lim['step'] ? '' : (string) $lim['step'],
				'{suggest}' => (string) self::suggest( $line['quantity'], $lim ),
			)
		);
	}
}
