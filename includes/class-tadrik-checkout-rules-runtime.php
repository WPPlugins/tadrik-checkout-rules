<?php
/**
 * Per-request runtime: the rule registry, the engine, memoised outcomes, and the "should we run" gate.
 *
 * @package Tadrik_Checkout_Rules
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shared state for the WooCommerce adapter. No rule logic lives here.
 */
final class Tadrik_Checkout_Rules_Runtime {

	const OPTION_RULES = 'tadrik_checkout_rules_rules';
	const LOG_SOURCE   = 'tadrik-checkout-rules';
	const SESSION_SHIP = 'tadrik_checkout_rules_ship';

	/**
	 * @var Tadrik_Checkout_Rules_Runtime|null
	 */
	private static $instance = null;

	/**
	 * @var Tadrik_Checkout_Rules_Registry|null
	 */
	private $registry = null;

	/**
	 * @var Tadrik_Checkout_Rules_Engine|null
	 */
	private $engine = null;

	/**
	 * Stored rules as the engine got them.
	 *
	 * @var array|null
	 */
	private $rules = null;

	/**
	 * Memo: key => Outcome.
	 *
	 * @var array
	 */
	private $memo = array();

	/**
	 * Outcomes in the order they were computed: list of array( target, outcome ).
	 *
	 * @var array
	 */
	private $last = array();

	/**
	 * Messages already logged in this request.
	 *
	 * @var array
	 */
	private $logged = array();

	/**
	 * The one instance.
	 *
	 * @return Tadrik_Checkout_Rules_Runtime
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			add_filter( 'tadrik_checkout_rules_format_money', array( __CLASS__, 'format_money' ), 10, 3 );
		}
		return self::$instance;
	}

	/**
	 * Forget everything (tests, and after the rules are saved inside one request).
	 */
	public function reset() {
		$this->registry = null;
		$this->engine   = null;
		$this->rules    = null;
		$this->memo     = array();
		$this->last     = array();
	}

	/**
	 * Free registry plus whatever Pro registers through the action.
	 *
	 * @return Tadrik_Checkout_Rules_Registry
	 */
	public function registry() {
		if ( null === $this->registry ) {
			$registry = Tadrik_Checkout_Rules_Registry::free();
			do_action( 'tadrik_checkout_rules_registry', $registry );
			$this->registry = $registry;
		}
		return $this->registry;
	}

	/**
	 * The stored rules (list of arrays). Fail open: anything odd gives an empty list.
	 *
	 * @return array
	 */
	public function rules() {
		if ( null === $this->rules ) {
			$rules = array();
			if ( class_exists( 'Tadrik_Checkout_Rules_Store' ) ) {
				$rules = Tadrik_Checkout_Rules_Store::all();
			} else {
				$rules = get_option( self::OPTION_RULES, array() );
			}
			$this->rules = is_array( $rules ) ? array_values( array_filter( $rules, 'is_array' ) ) : array();
		}
		return $this->rules;
	}

	/**
	 * The engine, built once per request.
	 *
	 * @return Tadrik_Checkout_Rules_Engine
	 */
	public function engine() {
		if ( null === $this->engine ) {
			$this->engine = new Tadrik_Checkout_Rules_Engine( $this->registry(), $this->rules() );
		}
		return $this->engine;
	}

	/**
	 * Is any rule switched on? When none is, every hook returns at once and leaves no trace.
	 *
	 * @return bool
	 */
	public function has_active_rules() {
		foreach ( $this->rules() as $rule ) {
			if ( ! empty( $rule['enabled'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Does any enabled rule use this condition type? (Shipping cache key.)
	 *
	 * @param string $condition_type Condition type, for example 'day_time'.
	 * @return bool
	 */
	public function uses( $condition_type ) {
		foreach ( $this->rules() as $rule ) {
			if ( empty( $rule['enabled'] ) || empty( $rule['conditions'] ) || ! is_array( $rule['conditions'] ) ) {
				continue;
			}
			foreach ( $rule['conditions'] as $c ) {
				if ( isset( $c['type'] ) && $c['type'] === $condition_type ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * The name of a stored rule, or its id when it has none.
	 *
	 * @param string $id Rule id.
	 * @return string
	 */
	public function rule_name( $id ) {
		foreach ( $this->rules() as $rule ) {
			if ( isset( $rule['id'] ) && $rule['id'] === $id ) {
				return isset( $rule['name'] ) && '' !== (string) $rule['name'] ? (string) $rule['name'] : (string) $id;
			}
		}
		return (string) $id;
	}

	/**
	 * Should the rules run for this request? Only for a shopper with a cart on the front end
	 * (or the shopper's AJAX / Store API requests). Not in wp-admin pages, cron, CLI or the pay-for-order page.
	 *
	 * @return bool
	 */
	public function should_run() {
		$run = true;
		if ( ! function_exists( 'WC' ) ) {
			$run = false;
		} elseif ( defined( 'WP_CLI' ) && WP_CLI ) {
			$run = false;
		} elseif ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			$run = false;
		} elseif ( is_admin() && ! wp_doing_ajax() ) {
			$run = false;
		} elseif ( ! ( WC()->cart instanceof WC_Cart ) || WC()->cart->is_empty() ) {
			$run = false;
		} elseif ( did_action( 'wp' ) && function_exists( 'is_checkout_pay_page' ) && is_checkout_pay_page() ) {
			$run = false;
		}
		if ( $run && ! $this->has_active_rules() ) {
			$run = false;
		}
		/**
		 * Return true to make Tadrik Checkout Rules skip this request.
		 *
		 * @param bool $skip Default false.
		 */
		if ( $run && apply_filters( 'tadrik_checkout_rules_skip', false ) ) {
			$run = false;
		}
		return $run;
	}

	/**
	 * Run the engine for one target. Memoised by target, context hash and ids.
	 *
	 * @param string                           $target payment | shipping | checkout.
	 * @param Tadrik_Checkout_Rules_Context $ctx    The context.
	 * @param array                            $ids    Gateway ids or shipping rate ids as WooCommerce offered them.
	 * @return Tadrik_Checkout_Rules_Outcome
	 * @throws \RuntimeException When the test-only filter forces an error.
	 */
	public function outcome( $target, Tadrik_Checkout_Rules_Context $ctx, array $ids ) {
		/**
		 * Test-only: return true to make the adapter throw, to prove the checkout is left unchanged and logged.
		 *
		 * @param bool   $force  Default false.
		 * @param string $target The target being evaluated.
		 */
		if ( apply_filters( 'tadrik_checkout_rules_force_error', false, $target ) ) {
			throw new \RuntimeException( 'tadrik_checkout_rules_force_error' );
		}
		$key = $target . '|' . $ctx->hash() . '|' . md5( implode( ',', array_map( 'strval', $ids ) ) );
		if ( ! isset( $this->memo[ $key ] ) ) {
			$this->memo[ $key ] = $this->engine()->run( $target, $ctx, $ids );
			$this->last[]       = array( $target, $this->memo[ $key ] );
		}
		return $this->memo[ $key ];
	}

	/**
	 * Outcomes computed so far in this request: list of array( target, Outcome ).
	 *
	 * @return array
	 */
	public function last_outcomes() {
		return $this->last;
	}

	/**
	 * Remember what the rules did to one shipping package, so the order can be recorded even when WooCommerce
	 * reads the rates from its cache and our filter does not run again.
	 *
	 * @param int|string $package_key Package key.
	 * @param array      $summary     Array( rules => ids, effects => strings ).
	 */
	public function remember_shipping( $package_key, array $summary ) {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		$all = WC()->session->get( self::SESSION_SHIP );
		$all = is_array( $all ) ? $all : array();
		if ( $summary['rules'] ) {
			$all[ (string) $package_key ] = $summary;
		} else {
			unset( $all[ (string) $package_key ] );
		}
		WC()->session->set( self::SESSION_SHIP, $all );
	}

	/**
	 * Shipping summaries remembered in the session.
	 *
	 * @return array
	 */
	public function recalled_shipping() {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return array();
		}
		$all = WC()->session->get( self::SESSION_SHIP );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * Write to the WooCommerce log, once per distinct message per request.
	 *
	 * @param string     $where Short place name.
	 * @param \Throwable $e     What went wrong.
	 */
	public function log( $where, $e ) {
		try {
			$msg = $where . ': ' . get_class( $e ) . ': ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')';
			if ( isset( $this->logged[ $msg ] ) ) {
				return;
			}
			$this->logged[ $msg ] = true;
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( $msg, array( 'source' => self::LOG_SOURCE ) );
			}
		} catch ( \Throwable $ignore ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			unset( $ignore ); // Logging must never break a checkout.
		}
	}

	/**
	 * Money for the {cart_total}, {threshold} and {missing} placeholders: the store's own formatting as plain text.
	 *
	 * @param string $text     Default text from the engine.
	 * @param float  $number   The amount.
	 * @param int    $decimals Price decimals.
	 * @return string
	 */
	public static function format_money( $text, $number = 0.0, $decimals = 2 ) {
		if ( ! function_exists( 'wc_price' ) ) {
			return $text;
		}
		$html  = wc_price( (float) $number, array( 'decimals' => (int) $decimals ) );
		$plain = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		return trim( str_replace( "\xC2\xA0", ' ', $plain ) );
	}
}
