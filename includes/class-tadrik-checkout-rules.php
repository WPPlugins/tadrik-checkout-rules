<?php
/**
 * Wires the plugin's parts together.
 *
 * Every part is optional: a file that isn't there, or a class that doesn't exist, is skipped.
 * That is what lets the free build (no `pro__premium_only/` folder) and a build with only
 * some parts written both load without a fatal error.
 *
 * @package Tadrik_Checkout_Rules
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
final class Tadrik_Checkout_Rules {

	/**
	 * Files to load, relative to includes/, in this order. PRODUCT-SPECIFIC.
	 */
	const FILES = array(
		'class-tadrik-checkout-rules-runtime.php',
		'class-tadrik-checkout-rules-context-factory.php',
		'class-tadrik-checkout-rules-payments.php',
		'class-tadrik-checkout-rules-shipping.php',
		'class-tadrik-checkout-rules-validation.php',
		'class-tadrik-checkout-rules-activity.php',
		'class-tadrik-checkout-rules-store.php',
		'class-tadrik-checkout-rules-schema.php',
		'class-tadrik-checkout-rules-preview.php',
		'class-tadrik-checkout-rules-rest.php',
		'class-tadrik-checkout-rules-admin-page.php',
	);

	/**
	 * Folders of plain PHP (no WordPress calls) to load, relative to includes/.
	 * Within each: interface-*.php, then class-*.php, then conditions/ and actions/.
	 * PRODUCT-SPECIFIC.
	 */
	const PURE_DIRS = array( 'engine' );

	/**
	 * Parts to start, by name: 'always' on every request, 'admin' only in wp-admin.
	 * The class is Tadrik_Checkout_Rules_ plus the name in Title_Case ('admin-page' becomes Admin_Page).
	 * A part's init() registers its hooks. PRODUCT-SPECIFIC.
	 */
	const PARTS = array(
		'payments'   => 'always',
		'shipping'   => 'always',
		'validation' => 'always',
		'activity'   => 'always',
		'rest'       => 'always',
		'admin-page' => 'admin',
	);

	/**
	 * The one instance.
	 *
	 * @var Tadrik_Checkout_Rules|null
	 */
	private static $instance = null;

	/**
	 * Started parts, by name.
	 *
	 * @var array
	 */
	private $parts = array();

	/**
	 * Get the one instance.
	 *
	 * @return Tadrik_Checkout_Rules
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * A started part, or null when it isn't there (yet).
	 *
	 * @param string $name Part name, for example 'admin-page'.
	 * @return object|null
	 */
	public function part( $name ) {
		return isset( $this->parts[ $name ] ) ? $this->parts[ $name ] : null;
	}

	/**
	 * Load the files and register the hooks.
	 */
	public function init() {
		$this->load_files();
		$this->boot_pro();
		$this->start_parts();

		if ( is_admin() ) {
			require_once TADRIK_CHECKOUT_RULES_DIR . 'includes/tadrik/class-tadrik-checkout-rules-more-tools.php';
			require_once TADRIK_CHECKOUT_RULES_DIR . 'includes/class-tadrik-checkout-rules-menu.php';

			require_once TADRIK_CHECKOUT_RULES_DIR . 'includes/class-tadrik-checkout-rules-review-ask.php';
			require_once TADRIK_CHECKOUT_RULES_DIR . 'includes/class-tadrik-checkout-rules-survey.php';

			( new Tadrik_Checkout_Rules_Menu() )->init();
			( new Tadrik_Checkout_Rules_Review_Ask() )->init();
			( new Tadrik_Checkout_Rules_Survey() )->init();

			add_filter( 'plugin_action_links_' . plugin_basename( TADRIK_CHECKOUT_RULES_FILE ), array( $this, 'action_links' ) );
		}
	}

	/**
	 * Add a link to the plugin's page on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		$link = '<a href="' . esc_url( Tadrik_Checkout_Rules_Menu::url() ) . '">' . esc_html__( 'Checkout Rules', 'tadrik-checkout-rules' ) . '</a>';
		array_unshift( $links, $link );
		return $links;
	}

	/**
	 * Require the product's files, then the Pro loader if it's in this build.
	 */
	private function load_files() {
		// The licence class is needed on every request (Pro check), not only in wp-admin.
		require_once TADRIK_CHECKOUT_RULES_DIR . 'includes/class-tadrik-checkout-rules-license.php';

		$dir = TADRIK_CHECKOUT_RULES_DIR . 'includes/';

		foreach ( self::PURE_DIRS as $pure ) {
			$this->require_pure_dir( $dir . trailingslashit( $pure ) );
		}
		foreach ( self::FILES as $file ) {
			if ( file_exists( $dir . $file ) ) {
				require_once $dir . $file;
			}
		}

		// Pro code exists only in the Pro build. Its pure PHP folder follows the free one.
		$pro_dir = $dir . 'pro__premium_only/';
		if ( is_dir( $pro_dir ) ) {
			$this->require_pure_dir( $pro_dir . 'engine/' );
			$pro_files = glob( $pro_dir . 'class-*.php' );
			if ( $pro_files ) {
				sort( $pro_files );
				foreach ( $pro_files as $file ) {
					require_once $file;
				}
			}
		}
	}

	/**
	 * Load a folder of plain PHP in dependency order.
	 *
	 * @param string $base Folder path with a trailing slash.
	 */
	private function require_pure_dir( $base ) {
		if ( ! is_dir( $base ) ) {
			return;
		}
		foreach ( array( 'interface-*.php', 'class-*.php', 'conditions/*.php', 'actions/*.php' ) as $pattern ) {
			$files = glob( $base . $pattern );
			if ( ! $files ) {
				continue;
			}
			sort( $files );
			foreach ( $files as $file ) {
				require_once $file;
			}
		}
	}

	/**
	 * Let the Pro loader register itself (Pro build only).
	 */
	private function boot_pro() {
		if ( class_exists( 'Tadrik_Checkout_Rules_Pro' ) && method_exists( 'Tadrik_Checkout_Rules_Pro', 'boot' ) ) {
			Tadrik_Checkout_Rules_Pro::boot();
		}
	}

	/**
	 * Create each part and let it register its hooks.
	 */
	private function start_parts() {
		foreach ( self::PARTS as $name => $where ) {
			if ( 'admin' === $where && ! is_admin() ) {
				continue;
			}
			$class = 'Tadrik_Checkout_Rules_' . str_replace( ' ', '_', ucwords( str_replace( '-', ' ', $name ) ) );
			if ( ! class_exists( $class ) ) {
				continue;
			}
			$part = new $class();
			if ( method_exists( $part, 'init' ) ) {
				$part->init();
			}
			$this->parts[ $name ] = $part;
		}
	}
}
