<?php
/**
 * Activator Class
 *
 * @package Legistar_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handles plugin activation
 */
class Legistar_Sync_Activator {
    
    /**
     * Run activation tasks
     */
    public static function activate() {
        // Schedule cron job
        self::schedule_cron();
        
        // Initialize options
        self::init_options();
        
        // Check TEC compatibility
        self::check_tec_compatibility();
        
        // Flush rewrite rules
        flush_rewrite_rules();
        
        // Log activation
        if ( class_exists( 'Legistar_Sync_Logger' ) ) {
            Legistar_Sync_Logger::log( 'Plugin activated', 'info', [
                'version' => LEGISTAR_SYNC_VERSION,
                'php_version' => phpversion(),
                'wp_version' => get_bloginfo( 'version' ),
            ] );
        }
    }
    
    /**
     * Schedule cron job
     */
    private static function schedule_cron() {
        if ( ! wp_next_scheduled( 'legistar_daily_sync' ) ) {
            wp_schedule_event( time(), 'daily', 'legistar_daily_sync' );
        }
    }
    
    /**
     * Initialize plugin options
     */
    private static function init_options() {
        // Sync tracking options
        add_option( 'legistar_last_sync', 0 );
        add_option( 'legistar_last_sync_result', [] );
        add_option( 'legistar_sync_stats', [] );
        add_option( 'legistar_debug_log', [] );
        
        // Plugin settings with defaults
        add_option( 'legistar_api_base_url', 'https://legistar.glassgovernment.org/events/' );
        add_option( 'legistar_sync_frequency', 'daily' );
        add_option( 'legistar_days_forward', 90 );
        add_option( 'legistar_days_back', 0 );
        add_option( 'legistar_enabled_jurisdictions', [ 'madison', 'dane' ] );
        add_option( 'legistar_auto_sync_enabled', true );
        
        // Plugin version
        add_option( 'legistar_sync_version', LEGISTAR_SYNC_VERSION );
    }
    
    /**
     * Check TEC compatibility and show notice if not installed
     */
    private static function check_tec_compatibility() {
        require_once LEGISTAR_SYNC_INCLUDES_DIR . 'tec/class-tec-compatibility.php';
        $tec_compat = new Legistar_Sync_TEC_Compatibility();
        
        if ( ! $tec_compat->is_tec_active() ) {
            // Store notice to show on next admin page load
            set_transient( 'legistar_sync_tec_notice', true, 30 );
        }
    }
}