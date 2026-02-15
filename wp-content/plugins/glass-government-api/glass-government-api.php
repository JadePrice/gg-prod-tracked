<?php
/**
 * Plugin Name: Glass Government API
 * Description: Canonical Glass Government API hub. Consolidates fetchers, adapters (Legistar, MuckRock, Data.gov), and UI components.
 * Version: 1.0.0
 * Author: Glass Government
 */

if (!defined('ABSPATH')) {
    exit;
}

// Core constants
define('GG_API_VERSION', '1.0.0');
define('GG_API_PATH', plugin_dir_path(__FILE__));
define('GG_API_URL', plugin_dir_url(__FILE__));

/**
 * Load Global Config if present
 */
$gg_api_global_config = defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR . '/glass-government-api-config.php' : '';
if ($gg_api_global_config && file_exists($gg_api_global_config)) {
    require_once $gg_api_global_config;
}
if (file_exists(GG_API_PATH . 'config.php')) {
    require_once GG_API_PATH . 'config.php';
}

/**
 * 1. Load Base API Components
 */
require_once GG_API_PATH . 'includes/sanitize.php';
require_once GG_API_PATH . 'includes/class-meta.php';
require_once GG_API_PATH . 'includes/class-cache.php';
require_once GG_API_PATH . 'includes/class-fetcher.php';
require_once GG_API_PATH . 'includes/class-adapters.php';
require_once GG_API_PATH . 'includes/class-cron.php';
require_once GG_API_PATH . 'includes/class-settings.php';
require_once GG_API_PATH . 'admin/notices.php';
require_once GG_API_PATH . 'admin/class-status-page.php';
require_once GG_API_PATH . 'admin/class-admin.php';
require_once GG_API_PATH . 'public/class-renderer.php';
require_once GG_API_PATH . 'includes/class-plugin.php';

/**
 * 2. Load Unified Adapters & Modules
 */

// A. Legistar Connector (formerly glass-legistar-connector)
$legistar_path = GG_API_PATH . 'adapters/legistar/glass-legistar-connector.php';
if ( file_exists( $legistar_path ) ) {
    require_once $legistar_path;
}

// B. Pipeline Runner (formerly glass-government-e2e)
$pipeline_path = GG_API_PATH . 'adapters/pipeline/glass-government-e2e.php';
if ( file_exists( $pipeline_path ) ) {
    require_once $pipeline_path;
}

// C. Universal Events Calendar (formerly universal-events)
$calendar_path = GG_API_PATH . 'public/calendar/universal-events.php';
if ( file_exists( $calendar_path ) ) {
    require_once $calendar_path;
}

// D. Open Records App (formerly glassgovernment-records)
$records_path = GG_API_PATH . 'public/records/government-records.php';
if ( file_exists( $records_path ) && ! class_exists( 'GlassGov_Records_App' ) ) {
    // Note: We might want to wrap this in a class if it's just procedural.
    require_once $records_path;
}

/**
 * Initialize main plugin
 */
function gg_api() {
    return GG_API_Plugin::get_instance();
}

register_activation_hook(__FILE__, array('GG_API_Cron', 'activate'));
register_deactivation_hook(__FILE__, array('GG_API_Cron', 'deactivate'));

add_action('plugins_loaded', 'gg_api');

/**
 * Backward Compatibility Shims
 */
add_action('init', function() {
    // Ensure any missing namespaces or constants from merged plugins are handled here if needed.
}, 10);