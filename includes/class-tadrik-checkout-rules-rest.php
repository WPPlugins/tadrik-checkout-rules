<?php
/**
 * REST routes for the admin screen. Every route needs manage_woocommerce and the wp_rest nonce
 * (wp.apiFetch adds it).
 *
 * @package Tadrik_Checkout_Rules
 */

defined( 'ABSPATH' ) || exit;

/**
 * Rules REST API.
 */
final class Tadrik_Checkout_Rules_Rest {

	const NS = 'tadrik-checkout-rules/v1';

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Register the routes.
	 */
	public function routes() {
		$perm = array( $this, 'permission' );
		$id   = '(?P<id>r_[a-z0-9]{8})';

		register_rest_route(
			self::NS,
			'/rules',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_rules' ),
					'permission_callback' => $perm,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_rule' ),
					'permission_callback' => $perm,
				),
			)
		);
		register_rest_route(
			self::NS,
			'/rules/order',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'reorder' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/rules/' . $id,
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_rule' ),
					'permission_callback' => $perm,
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_rule' ),
					'permission_callback' => $perm,
				),
			)
		);
		register_rest_route(
			self::NS,
			'/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => $perm,
			)
		);
	}

	/**
	 * Who may use the routes: shop managers and admins. Others get 401 (logged out) or 403.
	 *
	 * @return true|WP_Error
	 */
	public function permission() {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}
		return new WP_Error(
			'tadrik_checkout_rules_forbidden',
			__( 'You do not have permission to do this.', 'tadrik-checkout-rules' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * GET /rules.
	 *
	 * @return WP_REST_Response
	 */
	public function list_rules() {
		return new WP_REST_Response( $this->payload() );
	}

	/**
	 * POST /rules.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function create_rule( $request ) {
		$raw = $this->body( $request );
		unset( $raw['id'] );
		return $this->save( $raw, 201 );
	}

	/**
	 * PUT /rules/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function update_rule( $request ) {
		$id = (string) $request['id'];
		if ( null === Tadrik_Checkout_Rules_Store::get( $id ) ) {
			return $this->not_found();
		}
		$raw       = $this->body( $request );
		$raw['id'] = $id;
		return $this->save( $raw, 200 );
	}

	/**
	 * DELETE /rules/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function delete_rule( $request ) {
		if ( ! Tadrik_Checkout_Rules_Store::delete( (string) $request['id'] ) ) {
			return $this->not_found();
		}
		return new WP_REST_Response( array_merge( array( 'deleted' => true ), $this->payload() ) );
	}

	/**
	 * POST /rules/order with { ids: [...] }.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function reorder( $request ) {
		$body = $this->body( $request );
		$ids  = isset( $body['ids'] ) && is_array( $body['ids'] ) ? $body['ids'] : array();
		Tadrik_Checkout_Rules_Store::reorder( array_map( 'sanitize_text_field', array_filter( $ids, 'is_scalar' ) ) );
		return new WP_REST_Response( $this->payload() );
	}

	/**
	 * POST /preview.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function preview( $request ) {
		return new WP_REST_Response( Tadrik_Checkout_Rules_Preview::run( $this->body( $request ) ) );
	}

	/**
	 * Validate and store one rule; a bad rule gives 400 with { code, path, message, errors }.
	 *
	 * @param array $raw    Raw rule.
	 * @param int   $status Status on success.
	 * @return WP_REST_Response
	 */
	private function save( array $raw, $status ) {
		try {
			$rule = Tadrik_Checkout_Rules_Store::save( $raw );
		} catch ( Tadrik_Checkout_Rules_Invalid $e ) {
			$all = array();
			foreach ( Tadrik_Checkout_Rules_Store::normalizer()->errors( $raw ) as $err ) {
				$all[] = $this->error_row( $err['code'], $err['path'] );
			}
			$first = $this->error_row( $e->error_code(), $e->path() );
			if ( ! $all ) {
				$all[] = $first;
			}
			return new WP_REST_Response( array_merge( $first, array( 'errors' => $all ) ), 400 );
		}
		return new WP_REST_Response( array_merge( array( 'rule' => $rule ), $this->payload() ), $status );
	}

	/**
	 * One error as { code, path, message }.
	 *
	 * @param string $code Error code.
	 * @param string $path Field path.
	 * @return array
	 */
	private function error_row( $code, $path ) {
		$messages = Tadrik_Checkout_Rules_Schema::error_messages();
		return array(
			'code'    => $code,
			'path'    => $path,
			'message' => isset( $messages[ $code ] ) ? $messages[ $code ] : __( 'Check this rule.', 'tadrik-checkout-rules' ),
		);
	}

	/**
	 * What the screen redraws from: rules, their statuses, deleted references, product names, version.
	 *
	 * @return array
	 */
	private function payload() {
		$rules   = Tadrik_Checkout_Rules_Store::all();
		$norm    = Tadrik_Checkout_Rules_Store::normalizer();
		$status  = array();
		$missing = array();
		foreach ( $rules as $rule ) {
			$id = isset( $rule['id'] ) ? (string) $rule['id'] : '';
			if ( '' === $id ) {
				continue;
			}
			$status[ $id ] = $norm->status( $rule );
			$m             = Tadrik_Checkout_Rules_Schema::missing( $rule );
			if ( $m ) {
				$missing[ $id ] = $m;
			}
		}
		return array(
			'rules'    => $rules,
			'statuses' => (object) $status,
			'missing'  => (object) $missing,
			'products' => (object) Tadrik_Checkout_Rules_Schema::product_names( $rules ),
			'version'  => Tadrik_Checkout_Rules_Store::version(),
		);
	}

	/**
	 * The JSON body as an array.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	private function body( $request ) {
		$body = $request->get_json_params();
		return is_array( $body ) ? $body : array();
	}

	/**
	 * A 404.
	 *
	 * @return WP_REST_Response
	 */
	private function not_found() {
		return new WP_REST_Response(
			array(
				'code'    => 'not_found',
				'path'    => '',
				'message' => __( 'That rule no longer exists. Reload the page.', 'tadrik-checkout-rules' ),
			),
			404
		);
	}
}
