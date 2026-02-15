<?php
/**
 * Plugin lifecycle hooks for Library Core
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Register hooks
register_activation_hook( LC_PATH . 'library-core.php', 'lc_activate' );
register_deactivation_hook( LC_PATH . 'library-core.php', 'lc_deactivate' );
register_uninstall_hook( LC_PATH . 'uninstall.php', 'lc_uninstall' );

function lc_activate() {
    LC_Logger::log( 'system', 'Plugin activation started', [
        'version' => LC_VERSION,
        'wp_version' => get_bloginfo( 'version' ),
        'php_version' => phpversion()
    ], LC_LOG_INFO );
    
    // Always update version options
    update_option( 'lc_data_version', LC_MIN_DATA_VERSION );
    update_option( 'lc_plugin_version', LC_VERSION );
    update_option( 'lc_activated_at', time() );
    
    // Try to create tables if DB class exists
    if ( class_exists( 'LC_DB' ) ) {
        try {
            $result = LC_DB::create_tables_safe();
            LC_Logger::log( 'system', 'Database table creation attempted', [
                'success' => $result,
                'class_type' => method_exists( 'LC_DB', 'is_stub' ) && LC_DB::is_stub() ? 'stub' : 'real'
            ], LC_LOG_INFO );
        } catch ( Exception $e ) {
            LC_Logger::log( LC_LOG_ERROR, 'Database setup had issues', [
                'error' => $e->getMessage(),
                'plugin_state' => 'Active but database may need setup'
            ] );
        }
    }
    
    // Setup cron jobs
    if ( class_exists( 'LC_Cron' ) ) {
        LC_Cron::schedule_jobs();
    }
    
    // Register CPT if available
    if ( class_exists( 'LC_CPT' ) ) {
        LC_CPT::register();
    }
    
    flush_rewrite_rules();
    
    // Set transient for welcome notice
    set_transient( 'lc_show_welcome', true, 30 );
    
    LC_Logger::log( 'system', 'Plugin activation completed', [
        'status' => 'success',
        'next_action' => 'Configure plugin settings'
    ], LC_LOG_INFO );
}

function lc_deactivate() {
    LC_Logger::log( 'system', 'Plugin deactivation started', [], LC_LOG_INFO );
    
    if ( class_exists( 'LC_Cron' ) ) {
        LC_Cron::clear_jobs();
    }
    
    flush_rewrite_rules();
    
    LC_Logger::log( 'system', 'Plugin deactivated', [], LC_LOG_INFO );
}