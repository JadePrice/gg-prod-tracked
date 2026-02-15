<?php
/**
 * Utility functions for Library Core
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Get plugin performance metrics
 */
function lc_get_performance_metrics() {
    global $lc_plugin_state;
    
    $load_time = microtime( true ) - $lc_plugin_state['start_time'];
    $memory_used = memory_get_usage( true ) - $lc_plugin_state['memory_start'];
    
    return [
        'load_time_ms' => round( $load_time * 1000, 2 ),
        'memory_used_kb' => round( $memory_used / 1024, 2 ),
        'peak_memory_kb' => round( memory_get_peak_usage( true ) / 1024, 2 ),
        'files_loaded' => count( $lc_plugin_state['files'][LC_STATUS_LOADED] ),
        'stubs_created' => count( LC_Stub_Factory::get_created_stubs() )
    ];
}

/**
 * Check if plugin is in degraded mode
 */
function lc_is_degraded_mode() {
    $stubs = LC_Stub_Factory::get_created_stubs();
    return count( $stubs ) > 5;
}

/**
 * Get plugin status summary
 */
function lc_get_status_summary() {
    global $lc_plugin_state;
    
    return [
        'version' => LC_VERSION,
        'status' => lc_is_degraded_mode() ? 'degraded' : 'healthy',
        'files' => [
            'loaded' => $lc_plugin_state['files'][LC_STATUS_LOADED],
            'missing' => $lc_plugin_state['files'][LC_STATUS_MISSING],
            'errors' => $lc_plugin_state['files'][LC_STATUS_ERROR]
        ],
        'classes' => [
            'stubs' => LC_Stub_Factory::get_created_stubs(),
            'real' => $lc_plugin_state['classes']['real']
        ],
        'performance' => lc_get_performance_metrics()
    ];
}

/**
 * Safe file operation using WP Filesystem
 */
function lc_safe_file_operation( $operation, $file, $content = '' ) {
    global $wp_filesystem;
    
    if ( ! $wp_filesystem ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        WP_Filesystem();
    }
    
    if ( ! $wp_filesystem ) {
        return false;
    }
    
    switch ( $operation ) {
        case 'write':
            return $wp_filesystem->put_contents( $file, $content );
        case 'read':
            return $wp_filesystem->get_contents( $file );
        case 'delete':
            return $wp_filesystem->delete( $file );
        case 'exists':
            return $wp_filesystem->exists( $file );
        default:
            return false;
    }
}