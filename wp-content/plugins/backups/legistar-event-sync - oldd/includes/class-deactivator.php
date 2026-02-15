<?php
/**
 * Deactivator Class
 *
 * @package Legistar_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handles plugin deactivation
 */
class Legistar_Sync_Deactivator {
    
    /**
     * Run deactivation tasks
     */
    public static function deactivate() {
        // Clear scheduled cron jobs
        self::clear_scheduled_events();
        
        // Optionally clear transients
        self::clear_transients();
        
        // Flush rewrite rules
        flush_rewrite_rules();
        
        // Log deactivation
        if ( class_exists( 'Legistar_Sync_Logger' ) ) {
            Legistar_Sync_Logger::log( 'Plugin deactivated', 'info', [
                'version' => LEGISTAR_SYNC_VERSION,
                'timestamp' => current_time( 'mysql' ),
            ] );
        }
    }
    
    /**
     * Clear all scheduled cron events
     */
    private static function clear_scheduled_events() {
        $cron_hooks = [
            'legistar_daily_sync',
            'legistar_hourly_sync',
            'legistar_cleanup',
        ];
        
        foreach ( $cron_hooks as $hook ) {
            $timestamp = wp_next_scheduled( $hook );
            if ( $timestamp ) {
                wp_unschedule_event( $timestamp, $hook );
            }
            
            // Clear all occurrences
            wp_clear_scheduled_hook( $hook );
        }
    }
    
    /**
     * Clear plugin transients
     */
    private static function clear_transients() {
        global $wpdb;
        
        // Clear Legistar-specific transients
        $wpdb->query(
            "DELETE FROM {$wpdb->options} 
             WHERE option_name LIKE '_transient_legistar_%' 
             OR option_name LIKE '_transient_timeout_legistar_%'"
        );
    }
    
    /**
     * Get cleanup options (for settings page)
     *
     * @return array Cleanup options
     */
    public static function get_cleanup_options() {
        return [
            'remove_events' => [
                'label' => __( 'Remove all synced events', 'legistar-sync' ),
                'description' => __( 'Delete all events created by this plugin from The Events Calendar.', 'legistar-sync' ),
                'warning' => __( 'This action cannot be undone!', 'legistar-sync' ),
            ],
            'remove_venues' => [
                'label' => __( 'Remove created venues', 'legistar-sync' ),
                'description' => __( 'Delete venues created by this plugin.', 'legistar-sync' ),
                'warning' => __( 'Only removes venues not used by other events.', 'legistar-sync' ),
            ],
            'remove_settings' => [
                'label' => __( 'Remove plugin settings', 'legistar-sync' ),
                'description' => __( 'Delete all plugin options from the database.', 'legistar-sync' ),
                'warning' => __( 'You will need to reconfigure settings if you reactivate the plugin.', 'legistar-sync' ),
            ],
            'remove_logs' => [
                'label' => __( 'Remove debug logs', 'legistar-sync' ),
                'description' => __( 'Delete all debug and sync logs.', 'legistar-sync' ),
                'warning' => __( 'Historical sync information will be lost.', 'legistar-sync' ),
            ],
        ];
    }
    
    /**
     * Perform cleanup based on selected options
     *
     * @param array $options Cleanup options selected by user
     * @return array Results of cleanup operations
     */
    public static function cleanup( $options = [] ) {
        $results = [
            'success' => true,
            'counts' => [],
            'errors' => [],
        ];
        
        // Remove events
        if ( ! empty( $options['remove_events'] ) ) {
            $event_count = self::remove_synced_events();
            $results['counts']['events'] = $event_count;
        }
        
        // Remove venues
        if ( ! empty( $options['remove_venues'] ) ) {
            $venue_count = self::remove_synced_venues();
            $results['counts']['venues'] = $venue_count;
        }
        
        // Remove settings
        if ( ! empty( $options['remove_settings'] ) ) {
            self::remove_plugin_options();
            $results['counts']['settings'] = true;
        }
        
        // Remove logs
        if ( ! empty( $options['remove_logs'] ) ) {
            self::remove_debug_logs();
            $results['counts']['logs'] = true;
        }
        
        return $results;
    }
    
    /**
     * Remove all events created by this plugin
     *
     * @return int Number of events removed
     */
    private static function remove_synced_events() {
        global $wpdb;
        
        // Get all Legistar event IDs
        $event_ids = $wpdb->get_col(
            "SELECT post_id FROM {$wpdb->postmeta} 
             WHERE meta_key = '_legistar_event_id'"
        );
        
        if ( empty( $event_ids ) ) {
            return 0;
        }
        
        $count = 0;
        foreach ( $event_ids as $event_id ) {
            if ( wp_delete_post( $event_id, true ) ) {
                $count++;
            }
        }
        
        return $count;
    }
    
    /**
     * Remove venues created by this plugin
     *
     * @return int Number of venues removed
     */
    private static function remove_synced_venues() {
        global $wpdb;
        
        // Get all venues that might have been created by plugin
        $venues = get_posts( [
            'post_type' => 'tribe_venue',
            'posts_per_page' => -1,
            'fields' => 'ids',
        ] );
        
        if ( empty( $venues ) ) {
            return 0;
        }
        
        $count = 0;
        foreach ( $venues as $venue_id ) {
            // Check if venue is used by non-Legistar events
            $used_by_others = $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->postmeta} pm1
                 LEFT JOIN {$wpdb->postmeta} pm2 ON pm1.post_id = pm2.post_id
                 WHERE pm1.meta_key = '_EventVenueID' 
                 AND pm1.meta_value = %d
                 AND pm2.meta_key != '_legistar_event_id'",
                $venue_id
            ) );
            
            // Only delete if not used by other events
            if ( $used_by_others == 0 ) {
                if ( wp_delete_post( $venue_id, true ) ) {
                    $count++;
                }
            }
        }
        
        return $count;
    }
    
    /**
     * Remove all plugin options
     */
    private static function remove_plugin_options() {
        $options = [
            'legistar_last_sync',
            'legistar_last_sync_result',
            'legistar_sync_stats',
            'legistar_debug_log',
            'legistar_api_base_url',
            'legistar_sync_frequency',
            'legistar_days_forward',
            'legistar_days_back',
            'legistar_enabled_jurisdictions',
            'legistar_auto_sync_enabled',
            'legistar_sync_version',
        ];
        
        foreach ( $options as $option ) {
            delete_option( $option );
        }
    }
    
    /**
     * Remove debug logs
     */
    private static function remove_debug_logs() {
        delete_option( 'legistar_debug_log' );
        delete_option( 'legistar_sync_stats' );
        delete_option( 'legistar_last_sync_result' );
    }
}