<?php
/**
 * Plugin Name: GG Dashboards
 * Description: Public shortcode-first dashboards for Legistar, MuckRock, and Data.gov using stored Library Core records.
 * Version: 0.1.0
 * Author: Glass Government
 * Text Domain: gg-dashboards
 * Requires PHP: 7.4
 */

namespace GG_Dashboards;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'GGD_VERSION', '0.1.0' );
define( 'GGD_PATH', plugin_dir_path( __FILE__ ) );
define( 'GGD_URL', plugin_dir_url( __FILE__ ) );

// Strict mode only exposes explicitly stored hash fields.
if ( ! defined( 'GG_DASHBOARDS_STRICT_HASH' ) ) {
    define( 'GG_DASHBOARDS_STRICT_HASH', true );
}

require_once GGD_PATH . 'includes/class-data.php';
require_once GGD_PATH . 'includes/class-shortcodes.php';

add_action( 'plugins_loaded', static function (): void {
    Shortcodes::get_instance();
} );
