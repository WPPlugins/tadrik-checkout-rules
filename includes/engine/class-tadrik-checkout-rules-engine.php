<?php
defined( 'ABSPATH' ) || exit;

final class Tadrik_Checkout_Rules_Engine {

	/** @var Tadrik_Checkout_Rules_Registry */
	private $registry;
	/** @var Tadrik_Checkout_Rules_Normalizer */
	private $normalizer;
	/** @var array prepared rules: array( status, rule, errors ), sorted by priority then id */
	private $rules = array();
	/** @var array */
	private $trace = array();
	/** @var array */
	private $untargeted_logged = array();

	/** @param array $rules stored rules, any order. */
	public function __construct( Tadrik_Checkout_Rules_Registry $registry, array $rules ) {
		$this->registry   = $registry;
		$this->normalizer = new Tadrik_Checkout_Rules_Normalizer( $registry );
		$prepared         = array();
		foreach ( $rules as $raw ) {
			if ( is_array( $raw ) ) {
				$prepared[] = $this->normalizer->prepare( $raw );
			}
		}
		usort(
			$prepared,
			function ( $a, $b ) {
				$pa = isset( $a['rule']['priority'] ) ? (int) $a['rule']['priority'] : 0;
				$pb = isset( $b['rule']['priority'] ) ? (int) $b['rule']['priority'] : 0;
				if ( $pa !== $pb ) {
					return $pa < $pb ? -1 : 1;
				}
				$ia = isset( $a['rule']['id'] ) ? (string) $a['rule']['id'] : '';
				$ib = isset( $b['rule']['id'] ) ? (string) $b['rule']['id'] : '';
				return strcmp( $ia, $ib );
			}
		);
		$this->rules = $prepared;
	}

	/**
	 * Evaluates every rule aimed at $target and returns what they want done.
	 * The trace accumulates across run() calls on the same engine.
	 *
	 * @param string $target    payment | shipping | checkout
	 * @param array  $input_ids gateway ids / shipping rate ids as WooCommerce offered them.
	 */
	public function run( string $target, Tadrik_Checkout_Rules_Context $ctx, array $input_ids = array() ): Tadrik_Checkout_Rules_Outcome {
		$out = new Tadrik_Checkout_Rules_Outcome( $target );

		foreach ( $this->rules as $p ) {
			$rule        = $p['rule'];
			$rule_target = $this->rule_target( $rule );

			if ( 'on' !== $p['status'] ) {
				if ( '' === $rule_target ) {
					$key = isset( $rule['id'] ) ? (string) $rule['id'] : '';
					if ( isset( $this->untargeted_logged[ $key ] ) && '' !== $key ) {
						continue;
					}
					$this->untargeted_logged[ $key ] = true;
				} elseif ( $rule_target !== $target ) {
					continue;
				}
				$this->log( $rule, $rule_target, false, $p['status'], array() );
				continue;
			}
			if ( $rule_target !== $target ) {
				continue;
			}

			$reasons = array();
			try {
				$matched = $this->matches( $rule, $ctx, $reasons );
				if ( $matched ) {
					$action = $this->registry->action( $rule['action']['type'] );
					if ( null === $action ) {
						throw new Tadrik_Checkout_Rules_Invalid( 'unknown_type', 'action.type' );
					}
					$action->apply( $rule['action'], $out, $rule, $ctx );
				}
				$this->log( $rule, $rule_target, $matched, null, $reasons );
			} catch ( \Throwable $e ) {
				$this->log( $rule, $rule_target, false, 'error', $reasons );
			}
		}

		$out->finalize( $input_ids, $ctx->rates() );
		return $out;
	}

	/**
	 * Do the rule's conditions hold? Stops at the first result that decides it. $reasons gets one entry per
	 * condition evaluated: type, op, expected, actual, result.
	 */
	public function matches( array $rule, Tadrik_Checkout_Rules_Context $ctx, ?array &$reasons = null ): bool {
		$reasons    = array();
		$conditions = isset( $rule['conditions'] ) && is_array( $rule['conditions'] ) ? $rule['conditions'] : array();
		if ( ! $conditions ) {
			return true;
		}
		$any = isset( $rule['match'] ) && 'any' === $rule['match'];
		foreach ( $conditions as $c ) {
			$type = isset( $c['type'] ) ? (string) $c['type'] : '';
			$cond = $this->registry->condition( $type );
			if ( null === $cond ) {
				throw new Tadrik_Checkout_Rules_Invalid( 'unknown_type', 'conditions.type' );
			}
			$r         = $cond->evaluate( $c, $ctx );
			$reasons[] = array(
				'type'     => $type,
				'op'       => isset( $c['op'] ) ? $c['op'] : '',
				'expected' => isset( $c['value'] ) ? $c['value'] : null,
				'actual'   => $r['actual'],
				'result'   => (bool) $r['result'],
			);
			if ( $any && $r['result'] ) {
				return true;
			}
			if ( ! $any && ! $r['result'] ) {
				return false;
			}
		}
		return ! $any;
	}

	/** List of array( rule, name, target, matched, skipped, reasons ). */
	public function trace(): array {
		return $this->trace;
	}

	private function rule_target( array $rule ): string {
		if ( isset( $rule['action']['type'] ) && is_string( $rule['action']['type'] ) ) {
			$action = $this->registry->action( $rule['action']['type'] );
			if ( null !== $action ) {
				return $action->target();
			}
		}
		return '';
	}

	private function log( array $rule, string $target, bool $matched, ?string $skipped, array $reasons ): void {
		$this->trace[] = array(
			'rule'    => isset( $rule['id'] ) ? (string) $rule['id'] : '',
			'name'    => isset( $rule['name'] ) && is_scalar( $rule['name'] ) ? (string) $rule['name'] : '',
			'target'  => $target,
			'matched' => $matched,
			'skipped' => $skipped,
			'reasons' => $reasons,
		);
	}
}
