<?php
/**
 * Plugin Name: Legistar Event Sync
 * Plugin URI: https://github.com/yourusername/legistar-event-sync
 * Description: Syncs Legistar events to The Events Calendar using universal format with version control
 * Version: 5.0.0
 * Author: Glass Government
 * Author URI: https://glassgovernment.org
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: legistar-sync
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

// ==================== SECURITY CHECK ====================
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ==================== PLUGIN CONSTANTS ====================
define( 'LEGISTAR_SYNC_VERSION', '5.0.0' );
define( 'LEGISTAR_SYNC_PLUGIN_FILE', __FILE__ );
define( 'LEGISTAR_SYNC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'LEGISTAR_SYNC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'LEGISTAR_SYNC_INCLUDES_DIR', LEGISTAR_SYNC_PLUGIN_DIR . 'includes/' );

// ==================== PHP VERSION CHECK ====================
if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
    add_action( 'admin_notices', 'legistar_sync_php_version_notice' );
    return;
}

/**
 * Display PHP version notice
 */
function legistar_sync_php_version_notice() {
    ?>
    <div class="notice notice-error">
        <p>
            <strong>Legistar Event Sync:</strong> 
            This plugin requires PHP 7.4 or higher. 
            Your version: <?php echo PHP_VERSION; ?>
        </p>
    </div>
    <?php
}



// ==================== UNIVERSAL AUTOLOADER ====================
/**
 * Recursively require all PHP class files starting with "class-" in includes/
 */
function legistar_sync_load_classes( $dir = null ) {
    if ( ! $dir ) {
        $dir = LEGISTAR_SYNC_INCLUDES_DIR;
    }

    $files = scandir( $dir );
    foreach ( $files as $file ) {
        if ( $file === '.' || $file === '..' ) {
            continue;
        }

        $path = $dir . $file;
        if ( is_dir( $path ) ) {
            // Recursive load for subdirectories
            legistar_sync_load_classes( $path . '/' );
        } elseif ( is_file( $path ) && preg_match( '/^class-.*\.php$/i', $file ) ) {
            require_once $path;
        }
    }
}

// Call once before initializing plugin
legistar_sync_load_classes();

// ==================== ACTIVATION & DEACTIVATION ====================
register_activation_hook( __FILE__, 'legistar_sync_activate' );
register_deactivation_hook( __FILE__, 'legistar_sync_deactivate' );

/**
 * Plugin activation
 */
function legistar_sync_activate() {
    require_once LEGISTAR_SYNC_INCLUDES_DIR . 'class-activator.php';
    Legistar_Sync_Activator::activate();
}

/**
 * Plugin deactivation
 */
function legistar_sync_deactivate() {
    require_once LEGISTAR_SYNC_INCLUDES_DIR . 'class-deactivator.php';
    Legistar_Sync_Deactivator::deactivate();
}

// ==================== INITIALIZE PLUGIN ====================
add_action( 'plugins_loaded', 'legistar_sync_init' );

function legistar_sync_init() {
    // Set memory and execution limits
    @ini_set( 'memory_limit', '256M' );
    @ini_set( 'max_execution_time', '300' );
    
    // Load text domain
    load_plugin_textdomain( 
        'legistar-sync', 
        false, 
        dirname( plugin_basename( __FILE__ ) ) . '/languages' 
    );

    // Initialize main plugin class
    try {
        if ( class_exists( 'Legistar_Sync' ) ) {
            $plugin = Legistar_Sync::get_instance();
            $plugin->run();
        } else {
            error_log( 'Legistar_Sync class not found after autoloading.');
        }
    } catch ( Exception $e ) {
        legistar_sync_fatal_error( $e );
    }
}

// ==================== HELPER FUNCTIONS ====================

/**
 * Get the main plugin instance
 * 
 * @return Legistar_Sync
 */
function legistar_sync() {
    return Legistar_Sync::get_instance();
}

/**
 * Log a message (wrapper for backward compatibility)
 * 
 * @param mixed  $message Message to log
 * @param string $level   Log level (info, error, warning, success)
 * @param array  $context Additional context
 */
function legistar_log( $message, $level = 'info', $context = [] ) {
    Legistar_Sync_Logger::log( $message, $level, $context );
}