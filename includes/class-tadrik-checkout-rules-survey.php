<?php
/**
 * Opt-in deactivation survey. On the Plugins screen only. Nothing is sent unless the user clicks
 * "Send & deactivate". Never sends the site address, an email address or any personal data.
 *
 * @package Tadrik_Checkout_Rules
 */

defined( 'ABSPATH' ) || exit;

/**
 * Deactivation survey.
 */
final class Tadrik_Checkout_Rules_Survey {

	const ACTION   = 'tadrik_checkout_rules_feedback';
	const ENDPOINT = 'https://ops.tadrik.com/feedback';
	const MAX_TEXT = 500;
	const CODES    = array( 'short_time', 'did_not_work', 'could_not_set_up', 'better_plugin', 'missing_feature', 'other' );

	/**
	 * Register hooks (admin only).
	 */
	public function init() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'ajax' ) );
	}

	/**
	 * Reason labels by code.
	 *
	 * @return array
	 */
	public static function reasons() {
		return array(
			'short_time'       => __( 'I only needed it for a short time', 'tadrik-checkout-rules' ),
			'did_not_work'     => __( 'It didn\'t work on my store', 'tadrik-checkout-rules' ),
			'could_not_set_up' => __( 'I couldn\'t get it set up', 'tadrik-checkout-rules' ),
			'better_plugin'    => __( 'I found a better plugin', 'tadrik-checkout-rules' ),
			'missing_feature'  => __( 'It\'s missing a feature I need', 'tadrik-checkout-rules' ),
			'other'            => __( 'Other', 'tadrik-checkout-rules' ),
		);
	}

	/**
	 * Pure: the exact data that is sent. No site address, no email, no user data.
	 *
	 * @param string $reason One of CODES.
	 * @param string $text   Free text (cut to 500 characters).
	 * @param array  $env    array( 'version' => plugin, 'wp' => , 'wc' => , 'php' => ).
	 * @return array|null Null for an unknown reason.
	 */
	public static function build_payload( $reason, $text, array $env ) {
		if ( ! in_array( $reason, self::CODES, true ) ) {
			return null;
		}
		$text = (string) $text;
		$text = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::MAX_TEXT ) : substr( $text, 0, self::MAX_TEXT );
		return array(
			'plugin'  => 'tadrik-checkout-rules',
			'version' => (string) ( isset( $env['version'] ) ? $env['version'] : '' ),
			'reason'  => $reason,
			'text'    => $text,
			'wp'      => (string) ( isset( $env['wp'] ) ? $env['wp'] : '' ),
			'wc'      => (string) ( isset( $env['wc'] ) ? $env['wc'] : '' ),
			'php'     => (string) ( isset( $env['php'] ) ? $env['php'] : '' ),
		);
	}

	/**
	 * Load the modal on plugins.php only.
	 *
	 * @param string $hook Admin page hook.
	 */
	public function enqueue( $hook ) {
		if ( 'plugins.php' !== $hook || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		wp_enqueue_style( 'tadrik-checkout-rules-survey', TADRIK_CHECKOUT_RULES_URL . 'assets/deactivation-survey.css', array(), TADRIK_CHECKOUT_RULES_VERSION );
		wp_enqueue_script( 'tadrik-checkout-rules-survey', TADRIK_CHECKOUT_RULES_URL . 'assets/deactivation-survey.js', array(), TADRIK_CHECKOUT_RULES_VERSION, true );
		wp_localize_script(
			'tadrik-checkout-rules-survey',
			'tadrikSurvey',
			array(
				'plugin'  => plugin_basename( TADRIK_CHECKOUT_RULES_FILE ),
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::ACTION,
				'nonce'   => wp_create_nonce( self::ACTION ),
				'reasons' => self::reasons(),
				'i18n'    => array(
					'title'     => __( 'Quick question before you go: why are you deactivating?', 'tadrik-checkout-rules' ),
					'textLabel' => __( 'Anything we should know? (optional)', 'tadrik-checkout-rules' ),
					'privacy'   => __( 'Only the reason, your note and the WordPress, WooCommerce and PHP versions are sent, and only if you click "Send & deactivate". No site address, no email.', 'tadrik-checkout-rules' ),
					'skip'      => __( 'Skip & deactivate', 'tadrik-checkout-rules' ),
					'send'      => __( 'Send & deactivate', 'tadrik-checkout-rules' ),
					'close'     => __( 'Close', 'tadrik-checkout-rules' ),
				),
			)
		);
	}

	/**
	 * Send the answer, then let deactivation go ahead whatever happens.
	 */
	public function ajax() {
		check_ajax_referer( self::ACTION );
		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_send_json_error( null, 403 );
		}
		$reason  = isset( $_POST['reason'] ) ? sanitize_key( wp_unslash( $_POST['reason'] ) ) : '';
		$text    = isset( $_POST['text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['text'] ) ) : '';
		$payload = self::build_payload(
			$reason,
			$text,
			array(
				'version' => TADRIK_CHECKOUT_RULES_VERSION,
				'wp'      => get_bloginfo( 'version' ),
				'wc'      => defined( 'WC_VERSION' ) ? WC_VERSION : '',
				'php'     => PHP_VERSION,
			)
		);
		if ( $payload ) {
			wp_remote_post(
				self::ENDPOINT,
				array(
					'timeout'  => 3,
					'blocking' => false,
					'headers'  => array( 'Content-Type' => 'application/json' ),
					'body'     => wp_json_encode( $payload ),
				)
			);
		}
		wp_send_json_success();
	}
}
