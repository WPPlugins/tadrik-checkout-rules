<?php
defined( 'ABSPATH' ) || exit;

/**
 * Immutable snapshot of a cart and customer. Pure data, no WordPress calls.
 *
 * Keys accepted by from_array(): cart_total, cart_quantity, cart_weight, decimals, lines, coupons, roles,
 * user_id, email, shipping, billing (address arrays), chosen_shipping, rates, now (DateTimeImmutable, string
 * or timestamp), timezone (name, used when now is a string/timestamp), customer_orders (int or callable).
 */
final class Tadrik_Checkout_Rules_Context {

	/** @var float */
	private $cart_total = 0.0;
	/** @var int */
	private $cart_quantity = 0;
	/** @var float */
	private $cart_weight = 0.0;
	/** @var int */
	private $decimals = 2;
	/** @var array */
	private $lines = array();
	/** @var array */
	private $coupons = array();
	/** @var array */
	private $roles = array( 'guest' );
	/** @var int */
	private $user_id = 0;
	/** @var string */
	private $email = '';
	/** @var array */
	private $addresses = array();
	/** @var array */
	private $chosen_shipping = array();
	/** @var array */
	private $rates = array();
	/** @var \DateTimeImmutable */
	private $now;
	/** @var int|callable|null */
	private $customer_orders = 0;
	/** @var int|null */
	private $orders_memo = null;

	private function __construct() {
		$this->now = new \DateTimeImmutable( 'now', new \DateTimeZone( 'UTC' ) );
	}

	public static function from_array( array $d ): self {
		$c = new self();

		$c->cart_total = isset( $d['cart_total'] ) ? (float) $d['cart_total'] : 0.0;
		$c->cart_weight = isset( $d['cart_weight'] ) ? (float) $d['cart_weight'] : 0.0;
		$c->decimals    = isset( $d['decimals'] ) ? max( 0, (int) $d['decimals'] ) : 2;

		$lines = array();
		if ( isset( $d['lines'] ) && is_array( $d['lines'] ) ) {
			$n = 0;
			foreach ( $d['lines'] as $l ) {
				if ( ! is_array( $l ) ) {
					continue;
				}
				++$n;
				$cats = array();
				if ( isset( $l['category_ids'] ) && is_array( $l['category_ids'] ) ) {
					foreach ( $l['category_ids'] as $cid ) {
						$cats[ (int) $cid ] = (int) $cid;
					}
				}
				$lines[] = array(
					'key'               => isset( $l['key'] ) ? (string) $l['key'] : 'line' . $n,
					'product_id'        => isset( $l['product_id'] ) ? (int) $l['product_id'] : 0,
					'variation_id'      => isset( $l['variation_id'] ) ? (int) $l['variation_id'] : 0,
					'quantity'          => isset( $l['quantity'] ) ? (int) $l['quantity'] : 1,
					'category_ids'      => array_values( $cats ),
					'shipping_class_id' => isset( $l['shipping_class_id'] ) ? (int) $l['shipping_class_id'] : 0,
					'name'              => isset( $l['name'] ) ? (string) $l['name'] : '',
				);
			}
		}
		$c->lines = $lines;

		if ( isset( $d['cart_quantity'] ) ) {
			$c->cart_quantity = (int) $d['cart_quantity'];
		} else {
			$q = 0;
			foreach ( $lines as $l ) {
				$q += $l['quantity'];
			}
			$c->cart_quantity = $q;
		}

		$coupons = array();
		if ( isset( $d['coupons'] ) && is_array( $d['coupons'] ) ) {
			foreach ( $d['coupons'] as $code ) {
				$code = strtolower( trim( (string) $code ) );
				if ( '' !== $code ) {
					$coupons[ $code ] = $code;
				}
			}
		}
		$c->coupons = array_values( $coupons );

		$c->user_id = isset( $d['user_id'] ) ? (int) $d['user_id'] : 0;
		$roles      = array();
		if ( isset( $d['roles'] ) && is_array( $d['roles'] ) ) {
			foreach ( $d['roles'] as $role ) {
				$role = strtolower( trim( (string) $role ) );
				if ( '' !== $role ) {
					$roles[ $role ] = $role;
				}
			}
		}
		$c->roles = $roles ? array_values( $roles ) : array( 'guest' );
		$c->email = isset( $d['email'] ) ? strtolower( trim( (string) $d['email'] ) ) : '';

		foreach ( array( 'shipping', 'billing' ) as $type ) {
			$a                  = isset( $d[ $type ] ) && is_array( $d[ $type ] ) ? $d[ $type ] : array();
			$c->addresses[ $type ] = array(
				'country'  => isset( $a['country'] ) ? strtoupper( trim( (string) $a['country'] ) ) : '',
				'state'    => isset( $a['state'] ) ? strtoupper( trim( (string) $a['state'] ) ) : '',
				'postcode' => isset( $a['postcode'] ) ? trim( (string) $a['postcode'] ) : '',
			);
		}

		$chosen = array();
		if ( isset( $d['chosen_shipping'] ) && is_array( $d['chosen_shipping'] ) ) {
			foreach ( $d['chosen_shipping'] as $id ) {
				if ( is_scalar( $id ) && '' !== (string) $id ) {
					$chosen[] = (string) $id;
				}
			}
		}
		$c->chosen_shipping = $chosen;
		$c->rates           = isset( $d['rates'] ) && is_array( $d['rates'] ) ? self::clean_rates( $d['rates'] ) : array();

		if ( isset( $d['now'] ) ) {
			$tz = new \DateTimeZone( 'UTC' );
			if ( ! empty( $d['timezone'] ) ) {
				try {
					$tz = new \DateTimeZone( (string) $d['timezone'] );
				} catch ( \Exception $e ) {
					$tz = new \DateTimeZone( 'UTC' );
				}
			}
			if ( $d['now'] instanceof \DateTimeImmutable ) {
				$c->now = $d['now'];
			} elseif ( $d['now'] instanceof \DateTimeInterface ) {
				$c->now = \DateTimeImmutable::createFromFormat( 'U', (string) $d['now']->getTimestamp() )->setTimezone( $d['now']->getTimezone() );
			} elseif ( is_int( $d['now'] ) ) {
				$c->now = ( new \DateTimeImmutable( '@' . $d['now'] ) )->setTimezone( $tz );
			} else {
				try {
					$c->now = new \DateTimeImmutable( (string) $d['now'], $tz );
				} catch ( \Exception $e ) {
					$c->now = new \DateTimeImmutable( 'now', $tz );
				}
			}
		}

		$c->customer_orders = isset( $d['customer_orders'] ) ? $d['customer_orders'] : 0;

		return $c;
	}

	private static function clean_rates( array $rates ): array {
		$out = array();
		foreach ( $rates as $id => $r ) {
			$id   = (string) $id;
			$bits = explode( ':', $id );
			$r    = is_array( $r ) ? $r : array();
			$out[ $id ] = array(
				'method_id'   => isset( $r['method_id'] ) ? (string) $r['method_id'] : $bits[0],
				'instance_id' => isset( $r['instance_id'] ) ? (int) $r['instance_id'] : ( isset( $bits[1] ) && ctype_digit( $bits[1] ) ? (int) $bits[1] : 0 ),
				'label'       => isset( $r['label'] ) ? (string) $r['label'] : $id,
			);
		}
		return $out;
	}

	/** New context with the rates offered to one shipping package (rate_id => info). */
	public function with_rates( array $rates ): self {
		$c        = clone $this;
		$c->rates = self::clean_rates( $rates );
		return $c;
	}

	public function cart_total(): float {
		return $this->cart_total;
	}

	public function cart_quantity(): int {
		return $this->cart_quantity;
	}

	public function cart_weight(): float {
		return $this->cart_weight;
	}

	public function decimals(): int {
		return $this->decimals;
	}

	public function lines(): array {
		return $this->lines;
	}

	public function coupons(): array {
		return $this->coupons;
	}

	public function roles(): array {
		return $this->roles;
	}

	public function user_id(): int {
		return $this->user_id;
	}

	public function email(): string {
		return $this->email;
	}

	public function address( string $type ): array {
		return isset( $this->addresses[ $type ] ) ? $this->addresses[ $type ] : array(
			'country'  => '',
			'state'    => '',
			'postcode' => '',
		);
	}

	public function chosen_shipping(): array {
		return $this->chosen_shipping;
	}

	public function rates(): array {
		return $this->rates;
	}

	public function now(): \DateTimeImmutable {
		return $this->now;
	}

	/** Paid orders of this customer. Lazy when a callable was given; asked once. */
	public function customer_orders(): int {
		if ( null === $this->orders_memo ) {
			$v                 = $this->customer_orders;
			$this->orders_memo = (int) ( is_callable( $v ) ? call_user_func( $v ) : $v );
		}
		return $this->orders_memo;
	}

	/** Stable md5 of everything except now and customer_orders. */
	public function hash(): string {
		return md5(
			(string) json_encode(
				array(
					$this->cart_total,
					$this->cart_quantity,
					$this->cart_weight,
					$this->decimals,
					$this->lines,
					$this->coupons,
					$this->roles,
					$this->user_id,
					$this->email,
					$this->addresses,
					$this->chosen_shipping,
					$this->rates,
				)
			)
		);
	}
}
