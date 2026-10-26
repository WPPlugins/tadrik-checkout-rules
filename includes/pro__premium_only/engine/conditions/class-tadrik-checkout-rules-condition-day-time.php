<?php
defined( 'ABSPATH' ) || exit;

/**
 * Days (ISO 1 = Monday .. 7 = Sunday) and a time window "HH:MM" to "HH:MM", both ends inclusive, in the timezone
 * of the context's now(). When from is later than to, the window crosses midnight and the day named is the day it
 * starts on (Friday 22:00 to 02:00 includes Saturday 01:00 when Friday is listed).
 */
final class Tadrik_Checkout_Rules_Condition_Day_Time extends Tadrik_Checkout_Rules_Condition_Base {
	public function type(): string {
		return 'day_time';
	}

	public function ops(): array {
		return array( 'in', 'not_in' );
	}

	public function is_pro(): bool {
		return true;
	}

	/** "9:05" or "09:05" to minutes since midnight, or -1. */
	private function minutes( $t ): int {
		if ( ! is_string( $t ) || ! preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', trim( $t ), $m ) ) {
			return -1;
		}
		return (int) $m[1] * 60 + (int) $m[2];
	}

	protected function normalize_value( string $op, $value ) {
		if ( ! is_array( $value ) ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'days_required', 'value.days' );
		}
		$days = array();
		if ( isset( $value['days'] ) && is_array( $value['days'] ) ) {
			foreach ( $value['days'] as $d ) {
				if ( is_numeric( $d ) && (int) $d >= 1 && (int) $d <= 7 ) {
					$days[ (int) $d ] = (int) $d;
				}
			}
		}
		if ( ! $days ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'days_required', 'value.days' );
		}
		ksort( $days );
		$from = $this->minutes( isset( $value['from'] ) ? $value['from'] : null );
		$to   = $this->minutes( isset( $value['to'] ) ? $value['to'] : null );
		if ( $from < 0 ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'bad_time', 'value.from' );
		}
		if ( $to < 0 ) {
			throw new Tadrik_Checkout_Rules_Invalid( 'bad_time', 'value.to' );
		}
		return array(
			'days' => array_values( $days ),
			'from' => sprintf( '%02d:%02d', intdiv( $from, 60 ), $from % 60 ),
			'to'   => sprintf( '%02d:%02d', intdiv( $to, 60 ), $to % 60 ),
		);
	}

	public function evaluate( array $c, Tadrik_Checkout_Rules_Context $ctx ): array {
		$now  = $ctx->now();
		$day  = (int) $now->format( 'N' );
		$prev = 1 === $day ? 7 : $day - 1;
		$t    = (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' );
		$from = $this->minutes( $c['value']['from'] );
		$to   = $this->minutes( $c['value']['to'] );
		$days = $c['value']['days'];

		if ( $from <= $to ) {
			$in = in_array( $day, $days, true ) && $t >= $from && $t <= $to;
		} elseif ( $t >= $from ) {
			$in = in_array( $day, $days, true );
		} elseif ( $t <= $to ) {
			$in = in_array( $prev, $days, true );
		} else {
			$in = false;
		}
		return $this->result( 'in' === $c['op'] ? $in : ! $in, $now->format( 'D H:i' ) );
	}
}
