<?php
/**
 * Uninstall script for Library Core
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Prevent direct access
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Load WordPress database class
global $wpdb;

// Remove options
$options = [
    'lc_data_version',
    'lc_plugin_version',
    'lc_db_version',
    'lc_activated_at',
    'lc_last_backup',
    'lc_settings'
];

foreach ( $options as $option ) {
    delete_option( $option );
    delete_site_option( $option );
}

// Clear transients with proper escaping
$transients = $wpdb->get_col( 
    $wpdb->prepare(
        "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like( '_transient_lc_' ) . '%',
        $wpdb->esc_like( '_transient_timeout_lc_' ) . '%'
    )
);

foreach ( $transients as $transient ) {
    $name = str_replace( '_transient_', '', $transient );
    delete_transient( $name );
}

// Clear cron jobs
$cron_hooks = [
    'lc_daily_maintenance',
    'lc_hourly_check',
    'lc_weekly_backup'
];

foreach ( $cron_hooks as $hook ) {
    $timestamp = wp_next_scheduled( $hook );
    if ( $timestamp ) {
        wp_unschedule_event( $timestamp, $hook );
    }
}

// Remove database tables (if user chose to remove data)
if ( defined( 'LC_REMOVE_ALL_DATA' ) && LC_REMOVE_ALL_DATA ) {
    $tables = [
        $wpdb->prefix . 'lc_events',
        $wpdb->prefix . 'lc_sources',
        $wpdb->prefix . 'lc_metadata'
    ];
    
    foreach ( $tables as $table ) {
        $wpdb->query( "DROP TABLE IF EXISTS {$table}" );
    }
}

// Remove upload directory
$upload_dir = wp_upload_dir();
$plugin_dir = $upload_dir['basedir'] . '/library-core/';

if ( file_exists( $plugin_dir ) ) {
    // Use WP Filesystem if available
    require_once ABSPATH . 'wp-admin/includes/file.php';
    
    if ( WP_Filesystem() ) {
        global $wp_filesystem;
        $wp_filesystem->rmdir( $plugin_dir, true );
    } else {
        // Fallback to PHP
        lc_recursive_rmdir( $plugin_dir );
    }
}

/**
 * Recursively remove directory (fallback)
 */
function lc_recursive_rmdir( $dir ) {
    if ( ! file_exists( $dir ) ) {
        return true;
    }
    
    if ( ! is_dir( $dir ) ) {
        return unlink( $dir );
    }
    
    foreach ( scandir( $dir ) as $item ) {
        if ( $item == '.' || $item == '..' ) {
            continue;
        }
        
        if ( ! lc_recursive_rmdir( $dir . DIRECTORY_SEPARATOR . $item ) ) {
            return false;
        }
    }
    
    return rmdir( $dir );
}