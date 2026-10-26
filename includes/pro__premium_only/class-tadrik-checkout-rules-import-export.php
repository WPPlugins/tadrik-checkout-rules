<?php
defined( 'ABSPATH' ) || exit;

/**
 * Rules as JSON. export() and parse() are plain PHP (unit-tested); init() adds the REST routes
 * GET /export and POST /import to the tadrik-checkout-rules/v1 namespace.
 *
 * File format: { "format": "tadrik-checkout-rules", "schema": 1, "rules": [ ...rules as stored... ] }.
 * No timestamps in the envelope, so exporting what you just imported gives the same text.
 */
final class Tadrik_Checkout_Rules_Import_Export {

	const FORMAT    = 'tadrik-checkout-rules';
	const MAX_RULES = 500;
	const MAX_BYTES = 1048576;

	/** @param array $rules rules as stored (list). */
	public static function export( array $rules ): string {
		$list = array();
		foreach ( $rules as $r ) {
			if ( is_array( $r ) ) {
				$list[] = $r;
			}
		}
		usort(
			$list,
			function ( $a, $b ) {
				$pa = isset( $a['priority'] ) ? (int) $a['priority'] : 0;
				$pb = isset( $b['priority'] ) ? (int) $b['priority'] : 0;
				return $pa === $pb ? strcmp( isset( $a['id'] ) ? (string) $a['id'] : '', isset( $b['id'] ) ? (string) $b['id'] : '' ) : $pa - $pb;
			}
		);
		$json = json_encode(
			array(
				'format' => self::FORMAT,
				'schema' => 1,
				'rules'  => $list,
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
		return false === $json ? '' : $json;
	}

	/**
	 * Reads an export (or a bare list of rules). Rules that don't pass the normalizer are rejected whole, never
	 * half-imported.
	 *
	 * @param bool $keep_ids false drops ids and timestamps so the store assigns new ones (a real import).
	 * @return array array( 'rules' => clean rules, 'rejected' => list of array( index, name, code, path ), 'error' => string )
	 */
	public static function parse( string $json, Tadrik_Checkout_Rules_Registry $registry, bool $keep_ids = true ): array {
		$res = array(
			'rules'    => array(),
			'rejected' => array(),
			'error'    => '',
		);
		if ( '' === trim( $json ) || strlen( $json ) > self::MAX_BYTES ) {
			$res['error'] = 'file_invalid';
			return $res;
		}
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			$res['error'] = 'file_invalid';
			return $res;
		}
		if ( isset( $data['rules'] ) && is_array( $data['rules'] ) ) {
			if ( isset( $data['format'] ) && self::FORMAT !== $data['format'] ) {
				$res['error'] = 'file_invalid';
				return $res;
			}
			$list = $data['rules'];
		} else {
			$list = $data;
		}
		$list = array_values( $list );
		if ( count( $list ) > self::MAX_RULES ) {
			$res['error'] = 'too_many_rules';
			return $res;
		}
		$norm = new Tadrik_Checkout_Rules_Normalizer( $registry );
		foreach ( $list as $i => $raw ) {
			if ( ! is_array( $raw ) ) {
				$res['rejected'][] = array(
					'index' => $i,
					'name'  => '',
					'code'  => 'file_invalid',
					'path'  => '',
				);
				continue;
			}
			try {
				$clean = $norm->rule( $raw );
			} catch ( Tadrik_Checkout_Rules_Invalid $e ) {
				$res['rejected'][] = array(
					'index' => $i,
					'name'  => isset( $raw['name'] ) && is_scalar( $raw['name'] ) ? (string) $raw['name'] : '',
					'code'  => $e->error_code(),
					'path'  => $e->path(),
				);
				continue;
			}
			if ( '' === $clean['id'] ) {
				unset( $clean['id'] );
			}
			if ( ! $keep_ids ) {
				unset( $clean['id'], $clean['created_at'], $clean['updated_at'] );
			}
			$res['rules'][] = $clean;
		}
		return $res;
	}

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes(): void {
		$perm = function () {
			return current_user_can( 'manage_woocommerce' );
		};
		register_rest_route(
			'tadrik-checkout-rules/v1',
			'/export',
			array(
				'methods'             => 'GET',
				'permission_callback' => $perm,
				'callback'            => array( __CLASS__, 'rest_export' ),
			)
		);
		register_rest_route(
			'tadrik-checkout-rules/v1',
			'/import',
			array(
				'methods'             => 'POST',
				'permission_callback' => $perm,
				'callback'            => array( __CLASS__, 'rest_import' ),
			)
		);
	}

	public static function rest_export() {
		try {
			$rules = class_exists( 'Tadrik_Checkout_Rules_Store' ) ? Tadrik_Checkout_Rules_Store::all() : array();
			return rest_ensure_response(
				array(
					'json'     => self::export( $rules ),
					'filename' => 'checkout-rules-' . gmdate( 'Y-m-d' ) . '.json',
					'count'    => count( $rules ),
				)
			);
		} catch ( \Throwable $e ) {
			return new WP_Error( 'tadrik_checkout_rules_export_failed', 'Could not export the rules.', array( 'status' => 500 ) );
		}
	}

	/** Body: { json: "<file text>" }. Imported rules are added after the existing ones, as new rules. */
	public static function rest_import( $request ) {
		try {
			if ( ! class_exists( 'Tadrik_Checkout_Rules_Store' ) || ! class_exists( 'Tadrik_Checkout_Rules_Runtime' ) ) {
				return new WP_Error( 'tadrik_checkout_rules_unavailable', 'Rules storage is not available.', array( 'status' => 500 ) );
			}
			$json = (string) $request->get_param( 'json' );
			$res  = self::parse( $json, Tadrik_Checkout_Rules_Runtime::instance()->registry(), false );
			if ( '' !== $res['error'] ) {
				return new WP_Error( 'tadrik_checkout_rules_' . $res['error'], "That file isn't a Checkout Rules export.", array( 'status' => 400 ) );
			}
			$max = 0;
			foreach ( Tadrik_Checkout_Rules_Store::all() as $r ) {
				$max = max( $max, isset( $r['priority'] ) ? (int) $r['priority'] : 0 );
			}
			$saved = 0;
			foreach ( $res['rules'] as $i => $rule ) {
				$rule['priority'] = $max + 10 * ( $i + 1 );
				Tadrik_Checkout_Rules_Store::save( $rule );
				++$saved;
			}
			return rest_ensure_response(
				array(
					'imported' => $saved,
					'rejected' => $res['rejected'],
				)
			);
		} catch ( \Throwable $e ) {
			return new WP_Error( 'tadrik_checkout_rules_import_failed', 'Could not import the rules.', array( 'status' => 500 ) );
		}
	}
}
