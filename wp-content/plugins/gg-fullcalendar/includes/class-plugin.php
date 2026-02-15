<?php

namespace GGFC;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main Plugin Class
 */
class Plugin {
	/**
	 * Instance of this class.
	 *
	 * @var Plugin
	 */
	private static $instance = null;

	/**
	 * Get instance of this class.
	 *
	 * @return Plugin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		$this->init_hooks();
		
		// Initialize components
		Assets::get_instance();
		Shortcode::get_instance();
		Rest_Adapter::get_instance();
	}

	/**
	 * Initialize hooks
	 */
	private function init_hooks() {
		// Public by default. To restrict: define('GGFC_PUBLIC_EVENTS', false) in wp-config.php.
		if ( ! defined( 'GGFC_PUBLIC_EVENTS' ) ) {
			define( 'GGFC_PUBLIC_EVENTS', true );
		}
	}
}
