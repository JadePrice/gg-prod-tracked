<?php
/**
 * Plugin Name: Glass Core
 * Description: Canonical data layer for civic documents - ingestion, normalization, versioning, and REST API
 * Version: 2.0.0
 * Author: GlassGovernment.org
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * 
 * This is infrastructure. Changes must maintain backward compatibility.
 * See docs/API.md for contract specifications.
 * See docs/MAINTENANCE.md for version bump policy.
 */

// ============================================================================
// SECURITY CHECK
// ============================================================================
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ============================================================================
// CONSTANTS
// ============================================================================
define( 'LC_VERSION', '2.0.0' );
define( 'LC_API_VERSION', 1 );
define( 'LC_PATH', plugin_dir_path( __FILE__ ) );
define( 'LC_URL', plugin_dir_url( __FILE__ ) );
define( 'LC_MIN_DATA_VERSION', 1 );
define( 'LC_LOG_PREFIX', '[Library Core]' );

// Log level constants
define( 'LC_LOG_DEBUG', 'debug' );
define( 'LC_LOG_INFO', 'info' );
define( 'LC_LOG_WARNING', 'warning' );
define( 'LC_LOG_ERROR', 'error' );
define( 'LC_LOG_CRITICAL', 'critical' );

// Status constants
define( 'LC_STATUS_LOADED', 'loaded' );
define( 'LC_STATUS_MISSING', 'missing' );
define( 'LC_STATUS_ERROR', 'errors' );

// ============================================================================
// GLOBAL STATE - Track plugin status
// ============================================================================
global $lc_plugin_state;
$lc_plugin_state = [
    'files' => [
        LC_STATUS_LOADED => [],
        'stubs' => [],
        LC_STATUS_MISSING => [],
        LC_STATUS_ERROR => []
    ],
    'classes' => [
        'stubs' => [],
        'real' => []
    ],
    'start_time' => microtime( true ),
    'memory_start' => memory_get_usage( true )
];

// ============================================================================
// LOAD CORE COMPONENTS
// ============================================================================

// Load interfaces first
require_once LC_PATH . 'includes/interfaces/interface-lc-event.php';
require_once LC_PATH . 'includes/interfaces/interface-lc-storage.php';

// Load core utilities and security
require_once LC_PATH . 'includes/lc-security.php';
require_once LC_PATH . 'includes/lc-utils.php';

// Load core classes
require_once LC_PATH . 'includes/class-lc-logger.php';
require_once LC_PATH . 'includes/class-lc-stub-factory.php';

// Load loader system
require_once LC_PATH . 'includes/lc-loader.php';

// Initialize logger immediately
LC_Logger::init();

// ============================================================================
// PLUGIN LIFECYCLE
// ============================================================================
require_once LC_PATH . 'includes/lc-activation.php';

// ============================================================================
// INITIALIZATION
// ============================================================================
add_action( 'init', 'lc_initialize_plugin', 5 );
function lc_initialize_plugin() {
    // Set up error handling
    if ( class_exists( 'LC_Error' ) ) {
        LC_Error::init();
    }
    
    // Check for upgrades
    if ( class_exists( 'LC_DB' ) ) {
        LC_DB::upgrade_if_needed();
    }
    
    // Initialize registry
    if ( class_exists( 'LC_Registry' ) ) {
        LC_Registry::init();
    }
    
    // Register CPT
    if ( class_exists( 'LC_CPT' ) ) {
        LC_CPT::register();
    }
    
    // Load translations
    load_plugin_textdomain( 'library-core', false, dirname( plugin_basename( __FILE__ ) ) . '/languages/' );
}

// REST API
add_action( 'rest_api_init', function() {
    if ( class_exists( 'LC_REST' ) ) {
        LC_REST::register_routes();
    }
} );

// ============================================================================
// ADMIN INTERFACE
// ============================================================================
if ( is_admin() ) {
    require_once LC_PATH . 'includes/lc-admin.php';
}

// ============================================================================
// FINAL READY MESSAGE
// ============================================================================
add_action( 'plugins_loaded', function() {
    LC_Logger::log( 'info', 'Library Core plugin infrastructure ready', [
        'version' => LC_VERSION,
        'status' => 'operational',
        'note' => 'Stubs provide fallback functionality for missing components'
    ] );
}, 999 );