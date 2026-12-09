<?php
/**
 * A single, dismissible review request on the plugin's own admin screen, after its first real result.
 * WordPress.org guideline 11: no nags, dismissible, own screens only. Nothing is sent anywhere.
 *
 * @package Tadrik_Checkout_Rules
 */

defined( 'ABSPATH' ) || exit;

/**
 * Review ask.
 */
final class Tadrik_Checkout_Rules_Review_Ask {

	const OPTION      = 'tadrik_checkout_rules_review_ask';
	const ACTION      = 'tadrik_checkout_rules_review_ask';
	const SNOOZE_DAYS = 14;
	const REVIEW_URL  = 'https://wordpress.org/support/plugin/tadrik-checkout-rules/reviews/#new-post';
	const SCREEN      = 'woocommerce_page_tadrik-checkout-rules';
	const CAPABILITY  = 'manage_woocommerce';

	/**
	 * Register hooks (admin only).
	 */
	public function init() {
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'ajax' ) );
	}

	/**
	 * Pure rule: should the notice show?
	 *
	 * @param array $state      Saved state: array( 'hide_until' => int, 'never' => bool ).
	 * @param bool  $has_result Whether the plugin has had its first real result.
	 * @param int   $now        Current time.
	 * @param bool  $can        Whether the user can manage_woocommerce.
	 * @param bool  $on_screen  Whether this is the plugin's own admin screen.
	 * @return bool
	 */
	public static function should_show( array $state, $has_result, $now, $can, $on_screen ) {
		if ( ! $can || ! $on_screen || ! $has_result ) {
			return false;
		}
		if ( ! empty( $state['never'] ) ) {
			return false;
		}
		return (int) ( isset( $state['hide_until'] ) ? $state['hide_until'] : 0 ) <= (int) $now;
	}

	/**
	 * Pure rule: the new state after a button.
	 *
	 * @param array  $state  Saved state.
	 * @param string $choice review | later | never.
	 * @param int    $now    Current time.
	 * @return array
	 */
	public static function next_state( array $state, $choice, $now ) {
		if ( 'later' === $choice ) {
			$state['hide_until'] = (int) $now + self::SNOOZE_DAYS * 86400;
		} elseif ( 'review' === $choice || 'never' === $choice ) {
			$state['never'] = true;
		}
		return $state;
	}

	/**
	 * Saved state.
	 *
	 * @return array
	 */
	private static function state() {
		$state = get_option( self::OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Whether the plugin has had its first real result.
	 *
	 * @return bool
	 */
	public static function has_result() {
		return class_exists( 'Tadrik_Checkout_Rules_Activity' ) && (bool) Tadrik_Checkout_Rules_Activity::recent( 1 );
	}

	/**
	 * Print the notice.
	 */
	public function render() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! self::should_show( self::state(), self::has_result(), time(), current_user_can( self::CAPABILITY ), self::SCREEN === $screen->id ) ) {
			return;
		}
		$nonce = wp_create_nonce( self::ACTION );
		?>
		<div class="notice notice-info" id="tadrik-checkout-rules-review-ask">
			<p><?php echo esc_html( __( 'Your checkout rules are now changing real orders. If Checkout Rules helps, a short review on WordPress.org helps other store owners find it.', 'tadrik-checkout-rules' ) ); ?></p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( self::REVIEW_URL ); ?>" target="_blank" rel="noopener noreferrer" data-choice="review"><?php esc_html_e( 'Leave a review', 'tadrik-checkout-rules' ); ?></a>
				<button type="button" class="button" data-choice="later"><?php esc_html_e( 'Not now', 'tadrik-checkout-rules' ); ?></button>
				<button type="button" class="button-link" data-choice="never"><?php esc_html_e( 'Don\'t ask again', 'tadrik-checkout-rules' ); ?></button>
			</p>
		</div>
		<?php
		$js = 'document.addEventListener("click",function(e){var b=e.target.closest("#tadrik-checkout-rules-review-ask [data-choice]");if(!b){return;}'
			. 'var box=document.getElementById("tadrik-checkout-rules-review-ask"),d=new FormData();d.append("action",' . wp_json_encode( self::ACTION ) . ');'
			. 'd.append("_wpnonce",' . wp_json_encode( $nonce ) . ');d.append("choice",b.getAttribute("data-choice"));'
			. 'fetch(' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ',{method:"POST",credentials:"same-origin",body:d});'
			. 'if(b.tagName!=="A"){e.preventDefault();}box.style.display="none";});';
		wp_print_inline_script_tag( $js );
	}

	/**
	 * Save a button press.
	 */
	public function ajax() {
		check_ajax_referer( self::ACTION );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( null, 403 );
		}
		$choice = isset( $_POST['choice'] ) ? sanitize_key( wp_unslash( $_POST['choice'] ) ) : '';
		if ( ! in_array( $choice, array( 'review', 'later', 'never' ), true ) ) {
			wp_send_json_error( null, 400 );
		}
		update_option( self::OPTION, self::next_state( self::state(), $choice, time() ), false );
		wp_send_json_success();
	}
}
