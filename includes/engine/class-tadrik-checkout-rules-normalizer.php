<?php
defined( 'ABSPATH' ) || exit;

/**
 * Turns raw rule data into a clean rule (schema in SPEC A4) and reports every problem with a code and a path.
 */
final class Tadrik_Checkout_Rules_Normalizer {

	/** @var Tadrik_Checkout_Rules_Registry */
	private $registry;

	public function __construct( Tadrik_Checkout_Rules_Registry $registry ) {
		$this->registry = $registry;
	}

	/** Full clean rule; throws Tadrik_Checkout_Rules_Invalid for the first error. */
	public function rule( array $raw ): array {
		$errors = array();
		$clean  = $this->build( $raw, $errors );
		if ( $errors ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- internal code and path, never printed raw.
			throw new Tadrik_Checkout_Rules_Invalid( $errors[0]['code'], $errors[0]['path'] );
		}
		return $clean;
	}

	/** All errors: list of array( code, path ). */
	public function errors( array $raw ): array {
		$errors = array();
		$this->build( $raw, $errors );
		return $errors;
	}

	/** 'on' | 'off' | 'needs_pro' | 'invalid'. */
	public function status( array $rule ): string {
		$p = $this->prepare( $rule );
		return $p['status'];
	}

	/** Schema N to current. Version 1 is current, so this is the identity. */
	public function upgrade( array $rule ): array {
		return $rule;
	}

	/**
	 * Status plus the clean rule (the raw rule when it has errors) in one pass. Used by the engine.
	 *
	 * @return array array( 'status' => string, 'rule' => array, 'errors' => array )
	 */
	public function prepare( array $rule ): array {
		$errors = array();
		$clean  = $this->build( $rule, $errors );
		$invalid = false;
		$pro     = false;
		foreach ( $errors as $e ) {
			if ( 'unknown_type' === $e['code'] && in_array( $this->type_at( $rule, $e['path'] ), Tadrik_Checkout_Rules_Registry::PRO_TYPES, true ) ) {
				$pro = true;
			} else {
				$invalid = true;
			}
		}
		if ( $invalid ) {
			$status = 'invalid';
		} elseif ( $pro ) {
			$status = 'needs_pro';
		} elseif ( $clean['enabled'] ) {
			$status = 'on';
		} else {
			$status = 'off';
		}
		return array(
			'status' => $status,
			'rule'   => $errors ? $rule : $clean,
			'errors' => $errors,
		);
	}

	private function type_at( array $rule, string $path ): string {
		if ( 'action.type' === $path ) {
			return isset( $rule['action']['type'] ) && is_string( $rule['action']['type'] ) ? $rule['action']['type'] : '';
		}
		if ( preg_match( '/^conditions\.(\d+)\.type$/', $path, $m ) ) {
			$i = (int) $m[1];
			return isset( $rule['conditions'][ $i ]['type'] ) && is_string( $rule['conditions'][ $i ]['type'] ) ? $rule['conditions'][ $i ]['type'] : '';
		}
		return '';
	}

	private function build( array $raw, array &$errors ): array {
		$raw = $this->upgrade( $raw );
		$out = array();

		$id = isset( $raw['id'] ) && is_scalar( $raw['id'] ) ? (string) $raw['id'] : '';
		if ( '' !== $id && ! preg_match( '/^r_[a-z0-9]{8}$/', $id ) ) {
			$errors[] = array(
				'code' => 'bad_id',
				'path' => 'id',
			);
		}
		$out['id']     = $id;
		$out['schema'] = 1;

		// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- the engine is WordPress-free (SPEC A1.1).
		$name = isset( $raw['name'] ) && is_scalar( $raw['name'] ) ? trim( strip_tags( (string) $raw['name'] ) ) : '';
		if ( Tadrik_Checkout_Rules_Compare::length( $name ) > 120 ) {
			$errors[] = array(
				'code' => 'name_too_long',
				'path' => 'name',
			);
		}
		$out['name'] = $name;

		$out['enabled'] = array_key_exists( 'enabled', $raw ) ? (bool) filter_var( $raw['enabled'], FILTER_VALIDATE_BOOLEAN ) : true;
		$out['priority'] = isset( $raw['priority'] ) ? max( 0, (int) $raw['priority'] ) : 0;
		$out['match']    = ( isset( $raw['match'] ) && 'any' === $raw['match'] ) ? 'any' : 'all';

		$action_obj = null;
		$action     = array();
		if ( ! isset( $raw['action'] ) || ! is_array( $raw['action'] ) || empty( $raw['action']['type'] ) || ! is_string( $raw['action']['type'] ) ) {
			$errors[] = array(
				'code' => 'action_required',
				'path' => 'action',
			);
		} else {
			$action_obj = $this->registry->action( $raw['action']['type'] );
			if ( null === $action_obj ) {
				$errors[] = array(
					'code' => 'unknown_type',
					'path' => 'action.type',
				);
			} else {
				try {
					$action = $action_obj->normalize( $raw['action'] );
				} catch ( Tadrik_Checkout_Rules_Invalid $e ) {
					$errors[] = array(
						'code' => $e->error_code(),
						'path' => '' === $e->path() ? 'action' : 'action.' . $e->path(),
					);
				}
			}
		}

		$conditions = array();
		$list       = isset( $raw['conditions'] ) && is_array( $raw['conditions'] ) ? array_values( $raw['conditions'] ) : array();
		if ( count( $list ) > 20 ) {
			$errors[] = array(
				'code' => 'conditions_too_many',
				'path' => 'conditions',
			);
		}
		foreach ( $list as $i => $c ) {
			$base = 'conditions.' . $i;
			if ( ! is_array( $c ) || empty( $c['type'] ) || ! is_string( $c['type'] ) ) {
				$errors[] = array(
					'code' => 'unknown_type',
					'path' => $base . '.type',
				);
				continue;
			}
			$cond = $this->registry->condition( $c['type'] );
			if ( null === $cond ) {
				$errors[] = array(
					'code' => 'unknown_type',
					'path' => $base . '.type',
				);
				continue;
			}
			if ( null !== $action_obj && ! in_array( $action_obj->target(), $cond->targets(), true ) ) {
				$errors[] = array(
					'code' => 'condition_not_for_target',
					'path' => $base . '.type',
				);
			}
			try {
				$conditions[] = $cond->normalize( $c );
			} catch ( Tadrik_Checkout_Rules_Invalid $e ) {
				$errors[] = array(
					'code' => $e->error_code(),
					'path' => '' === $e->path() ? $base : $base . '.' . $e->path(),
				);
			}
		}
		$out['conditions'] = $conditions;
		$out['action']     = $action;

		if ( isset( $raw['created_at'] ) ) {
			$out['created_at'] = (int) $raw['created_at'];
		}
		if ( isset( $raw['updated_at'] ) ) {
			$out['updated_at'] = (int) $raw['updated_at'];
		}
		return $out;
	}
}
