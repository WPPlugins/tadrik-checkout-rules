<?php
defined( 'ABSPATH' ) || exit;

final class Tadrik_Checkout_Rules_Invalid extends \InvalidArgumentException {
	/** @var string */
	private $error_code;
	/** @var string */
	private $path;

	public function __construct( string $error_code, string $path = '' ) {
		parent::__construct( $error_code );
		$this->error_code = $error_code;
		$this->path       = $path;
	}

	public function error_code(): string {
		return $this->error_code;
	}

	public function path(): string {
		return $this->path;
	}
}
