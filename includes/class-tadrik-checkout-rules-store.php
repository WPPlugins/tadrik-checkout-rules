<?php
/**
 * Rule storage: one option holding every rule, a version counter that goes up on every change.
 *
 * Only get_option / update_option are used, so the tests run it with a tiny in-memory shim.
 *
 * @package Tadrik_Checkout_Rules
 */

defined( 'ABSPATH' ) || exit;

/**
 * Option CRUD for rules.
 */
final class Tadrik_Checkout_Rules_Store {

	const OPTION  = 'tadrik_checkout_rules_rules';
	const VERSION = 'tadrik_checkout_rules_version';

	/**
	 * The registry used to validate: the runtime's (Pro types included) when it exists.
	 *
	 * @return Tadrik_Checkout_Rules_Registry
	 */
	public static function registry() {
		if ( class_exists( 'Tadrik_Checkout_Rules_Runtime' ) && method_exists( 'Tadrik_Checkout_Rules_Runtime', 'instance' ) ) {
			return Tadrik_Checkout_Rules_Runtime::instance()->registry();
		}
		return Tadrik_Checkout_Rules_Registry::free();
	}

	/**
	 * The normalizer for the current registry.
	 *
	 * @return Tadrik_Checkout_Rules_Normalizer
	 */
	public static function normalizer() {
		return new Tadrik_Checkout_Rules_Normalizer( self::registry() );
	}

	/**
	 * Stored rules (upgraded to the current schema), sorted by priority, then id. Invalid rules are kept as they are.
	 *
	 * @return array
	 */
	public static function all() {
		$raw = get_option( self::OPTION, array() );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$norm  = new Tadrik_Checkout_Rules_Normalizer( Tadrik_Checkout_Rules_Registry::free() );
		$rules = array();
		foreach ( $raw as $rule ) {
			if ( is_array( $rule ) ) {
				$rules[] = $norm->upgrade( $rule );
			}
		}
		usort( $rules, array( __CLASS__, 'compare' ) );
		return $rules;
	}

	/**
	 * One rule by id.
	 *
	 * @param string $id Rule id.
	 * @return array|null
	 */
	public static function get( $id ) {
		foreach ( self::all() as $rule ) {
			if ( isset( $rule['id'] ) && (string) $id === (string) $rule['id'] ) {
				return $rule;
			}
		}
		return null;
	}

	/**
	 * Validate and store a rule. A rule without an id is new. Throws Tadrik_Checkout_Rules_Invalid with the first error.
	 *
	 * @param array $rule Raw rule.
	 * @return array The stored rule.
	 */
	public static function save( array $rule ) {
		$rules = self::all();
		$id    = isset( $rule['id'] ) && is_string( $rule['id'] ) ? $rule['id'] : '';
		$now   = time();

		$index = null;
		if ( '' !== $id ) {
			foreach ( $rules as $i => $r ) {
				if ( isset( $r['id'] ) && $r['id'] === $id ) {
					$index = $i;
					break;
				}
			}
		}

		if ( null !== $index ) {
			// Editing: keep the position and the creation time unless the caller sets them.
			if ( ! isset( $rule['priority'] ) ) {
				$rule['priority'] = isset( $rules[ $index ]['priority'] ) ? (int) $rules[ $index ]['priority'] : 0;
			}
			if ( isset( $rules[ $index ]['created_at'] ) ) {
				$rule['created_at'] = (int) $rules[ $index ]['created_at'];
			}
		} else {
			// New (also when an unknown id was sent): a fresh id at the end of the table.
			if ( '' !== $id && ! preg_match( '/^r_[a-z0-9]{8}$/', $id ) ) {
				throw new Tadrik_Checkout_Rules_Invalid( 'bad_id', 'id' );
			}
			$taken = array();
			$max   = 0;
			foreach ( $rules as $r ) {
				if ( isset( $r['id'] ) ) {
					$taken[ $r['id'] ] = true;
				}
				if ( isset( $r['priority'] ) ) {
					$max = max( $max, (int) $r['priority'] );
				}
			}
			if ( '' === $id || isset( $taken[ $id ] ) ) {
				$id = self::new_id( $taken );
			}
			$rule['id'] = $id;
			if ( ! isset( $rule['priority'] ) ) {
				$rule['priority'] = $rules ? $max + 10 : 10;
			}
			$rule['created_at'] = $now;
		}

		$rule['schema'] = 1;
		$clean          = self::normalizer()->rule( $rule );
		if ( '' === $clean['id'] ) {
			$clean['id'] = $id;
		}
		$clean['updated_at'] = $now;

		if ( null !== $index ) {
			$rules[ $index ] = $clean;
		} else {
			$rules[] = $clean;
		}
		self::write( $rules );
		return $clean;
	}

	/**
	 * Delete a rule.
	 *
	 * @param string $id Rule id.
	 * @return bool True when something was removed.
	 */
	public static function delete( $id ) {
		$rules = self::all();
		$kept  = array();
		foreach ( $rules as $r ) {
			if ( ! isset( $r['id'] ) || (string) $id !== (string) $r['id'] ) {
				$kept[] = $r;
			}
		}
		if ( count( $kept ) === count( $rules ) ) {
			return false;
		}
		self::write( $kept );
		return true;
	}

	/**
	 * Put the listed ids first, in that order, with priority = index * 10. Rules not listed follow in their old order.
	 *
	 * @param array $ids Rule ids.
	 */
	public static function reorder( array $ids ) {
		$by_id = array();
		foreach ( self::all() as $r ) {
			if ( isset( $r['id'] ) ) {
				$by_id[ $r['id'] ] = $r;
			}
		}
		$ordered = array();
		foreach ( $ids as $id ) {
			$id = is_scalar( $id ) ? (string) $id : '';
			if ( isset( $by_id[ $id ] ) ) {
				$ordered[] = $by_id[ $id ];
				unset( $by_id[ $id ] );
			}
		}
		foreach ( $by_id as $r ) {
			$ordered[] = $r;
		}
		foreach ( $ordered as $i => $r ) {
			$ordered[ $i ]['priority'] = $i * 10;
		}
		self::write( $ordered );
	}

	/**
	 * The save counter. It keys the shipping cache.
	 *
	 * @return int
	 */
	public static function version() {
		return (int) get_option( self::VERSION, 0 );
	}

	/**
	 * Write the option, bump the version and the WooCommerce shipping cache version.
	 *
	 * @param array $rules Rules.
	 */
	private static function write( array $rules ) {
		update_option( self::OPTION, array_values( $rules ), true );
		update_option( self::VERSION, self::version() + 1, true );
		if ( class_exists( 'WC_Cache_Helper' ) && method_exists( 'WC_Cache_Helper', 'get_transient_version' ) ) {
			WC_Cache_Helper::get_transient_version( 'shipping', true );
		}
	}

	/**
	 * A rule id: r_ and 8 characters of a-z0-9.
	 *
	 * @param array $taken Ids in use, as keys.
	 * @return string
	 */
	private static function new_id( array $taken ) {
		$chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
		do {
			$id = 'r_';
			for ( $i = 0; $i < 8; $i++ ) {
				$id .= $chars[ random_int( 0, 35 ) ];
			}
		} while ( isset( $taken[ $id ] ) );
		return $id;
	}

	/**
	 * Sort order: priority, then id.
	 *
	 * @param array $a Rule.
	 * @param array $b Rule.
	 * @return int
	 */
	public static function compare( $a, $b ) {
		$pa = isset( $a['priority'] ) ? (int) $a['priority'] : 0;
		$pb = isset( $b['priority'] ) ? (int) $b['priority'] : 0;
		if ( $pa !== $pb ) {
			return $pa < $pb ? -1 : 1;
		}
		return strcmp( isset( $a['id'] ) ? (string) $a['id'] : '', isset( $b['id'] ) ? (string) $b['id'] : '' );
	}
}
