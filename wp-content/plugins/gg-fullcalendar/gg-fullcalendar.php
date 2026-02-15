<?php
/**
 * Plugin Name: GG FullCalendar
 * Description: Glass Government-styled FullCalendar wrapper with presets + REST events adapter.
 * Version: 0.4.1
 * Author: Jade
 * Text Domain: ggfc
 * Requires PHP: 8.0
 */

namespace GGFC;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Define constants
 */
define( 'GGFC_VERSION', '0.4.1' );
define( 'GGFC_PATH', plugin_dir_path( __FILE__ ) );
define( 'GGFC_URL', plugin_dir_url( __FILE__ ) );

/**
 * Autoload classes
 */
spl_autoload_register( function ( $class ) {
	$prefix = __NAMESPACE__ . '\\';
	$base_dir = GGFC_PATH . 'includes/';

	$len = strlen( $prefix );
	if ( strncmp( $prefix, $class, $len ) !== 0 ) {
		return;
	}

	$relative_class = substr( $class, $len );
	$file = $base_dir . 'class-' . strtolower( str_replace( '_', '-', $relative_class ) ) . '.php';

	if ( file_exists( $file ) ) {
		require $file;
	}
} );

/**
 * Initialize the plugin
 */
add_action( 'plugins_loaded', function () {
	Plugin::get_instance();
} );
