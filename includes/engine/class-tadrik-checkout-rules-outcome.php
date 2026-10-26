<?php
defined( 'ABSPATH' ) || exit;

/**
 * What the matching rules want done for one target. Actions record intentions; finalize() resolves them
 * against the real list of ids (gateway ids, shipping rate ids) and applies the fail-open rule.
 */
final class Tadrik_Checkout_Rules_Outcome {

	/** @var string */
	private $target;
	/** @var array list of array( ref, rule ) */
	private $hides = array();
	/** @var array list of array( refs, rule ) */
	private $onlys = array();
	/** @var array list of array( ref, label, rule ) */
	private $renames = array();
	/** @var array */
	private $errors = array();
	/** @var array */
	private $error_keys = array();
	/** @var array */
	private $error_texts = array();
	/** @var array */
	private $line_limits = array();
	/** @var array */
	private $available = array();
	/** @var array */
	private $hidden = array();
	/** @var array */
	private $labels = array();
	/** @var array */
	private $label_rules = array();
	/** @var bool */
	private $failed_open = false;
	/** @var array */
	private $involved = array();

	public function __construct( string $target ) {
		$this->target = $target;
	}

	public function hide( string $id_or_ref, string $rule_id ): void {
		$this->hides[] = array( $id_or_ref, $rule_id );
	}

	public function only( array $ids_or_refs, string $rule_id ): void {
		$this->onlys[] = array( array_values( array_map( 'strval', $ids_or_refs ) ), $rule_id );
	}

	/** First call per id wins. */
	public function rename( string $id, string $label, string $rule_id ): void {
		$this->renames[] = array( $id, $label, $rule_id );
	}

	/** Deduplicated by code and by message text. */
	public function block( string $code, string $message, string $rule_id ): void {
		if ( isset( $this->error_keys[ $code ] ) || isset( $this->error_texts[ $message ] ) ) {
			return;
		}
		$this->error_keys[ $code ]      = true;
		$this->error_texts[ $message ] = true;
		$this->errors[]                 = array(
			'code'    => $code,
			'message' => $message,
			'rule'    => $rule_id,
		);
	}

	/** First rule per cart line wins. $limits: min, max, step (int or null). */
	public function limit_line( string $line_key, array $limits, string $rule_id ): void {
		if ( isset( $this->line_limits[ $line_key ] ) ) {
			return;
		}
		$this->line_limits[ $line_key ] = array_merge(
			array(
				'min'  => null,
				'max'  => null,
				'step' => null,
			),
			$limits,
			array( 'rule' => $rule_id )
		);
	}

	/**
	 * Resolves hide/only/rename against the input ids. Fail open: if nothing would be left, everything stays.
	 *
	 * @param array $input_ids ids in WooCommerce order (gateway ids, or shipping rate ids).
	 * @param array $rates     rate_id => array( method_id, instance_id ) (shipping only).
	 */
	public function finalize( array $input_ids, array $rates = array() ): void {
		$ids    = array_values( array_unique( array_map( 'strval', $input_ids ) ) );
		$hidden = array();

		foreach ( $ids as $id ) {
			foreach ( $this->hides as $h ) {
				if ( $this->ref_matches( $h[0], $id, $rates ) ) {
					$hidden[ $id ][] = $h[1];
				}
			}
			foreach ( $this->onlys as $o ) {
				$allowed = false;
				foreach ( $o[0] as $ref ) {
					if ( $this->ref_matches( $ref, $id, $rates ) ) {
						$allowed = true;
						break;
					}
				}
				if ( ! $allowed ) {
					$hidden[ $id ][] = $o[1];
				}
			}
		}
		foreach ( $hidden as $id => $rule_ids ) {
			$hidden[ $id ] = array_values( array_unique( $rule_ids ) );
		}

		$available = array();
		foreach ( $ids as $id ) {
			if ( ! isset( $hidden[ $id ] ) ) {
				$available[] = $id;
			}
		}

		$this->failed_open = false;
		$this->involved    = array();
		if ( $ids && ! $available ) {
			$this->failed_open = true;
			foreach ( $hidden as $rule_ids ) {
				foreach ( $rule_ids as $r ) {
					$this->involved[ $r ] = $r;
				}
			}
			$available = $ids;
			$hidden    = array();
		}
		$this->available = $available;
		$this->hidden    = $hidden;

		$this->labels      = array();
		$this->label_rules = array();
		foreach ( $this->renames as $r ) {
			foreach ( $available as $id ) {
				if ( ! isset( $this->labels[ $id ] ) && $this->ref_matches( $r[0], $id, $rates ) ) {
					$this->labels[ $id ]      = $r[1];
					$this->label_rules[ $id ] = $r[2];
				}
			}
		}
	}

	private function ref_matches( string $ref, string $id, array $rates ): bool {
		if ( 'payment' === $this->target ) {
			return $ref === $id;
		}
		list( $m, $i ) = Tadrik_Checkout_Rules_Method_Ref::parts( $id, $rates );
		return Tadrik_Checkout_Rules_Method_Ref::matches( $ref, $id, $m, $i );
	}

	/** Ids that stay, in input order. */
	public function available(): array {
		return $this->available;
	}

	/** id => list of rule ids that hid it. */
	public function hidden(): array {
		return $this->hidden;
	}

	/** id => new label. */
	public function labels(): array {
		return $this->labels;
	}

	/** List of array( code, message, rule ). */
	public function errors(): array {
		return $this->errors;
	}

	/** line_key => array( min, max, step, rule ). */
	public function line_limits(): array {
		return $this->line_limits;
	}

	public function failed_open(): bool {
		return $this->failed_open;
	}

	public function changed(): bool {
		return (bool) ( $this->hidden || $this->labels || $this->errors || $this->line_limits );
	}

	/** Rules that changed something (or, after a fail open, the rules that would have emptied the list). */
	public function rule_ids(): array {
		$out = $this->involved;
		foreach ( $this->hidden as $rule_ids ) {
			foreach ( $rule_ids as $r ) {
				$out[ $r ] = $r;
			}
		}
		foreach ( $this->label_rules as $r ) {
			$out[ $r ] = $r;
		}
		foreach ( $this->errors as $e ) {
			$out[ $e['rule'] ] = $e['rule'];
		}
		foreach ( $this->line_limits as $l ) {
			$out[ $l['rule'] ] = $l['rule'];
		}
		return array_values( $out );
	}
}
