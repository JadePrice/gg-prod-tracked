<?php
/**
 * Uninstall Script
 * 
 * Handles complete cleanup when plugin is deleted (not just deactivated)
 *
 * @package Legistar_Sync
 */

// Exit if not called from WordPress
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

/**
 * Legistar Sync Uninstall Process
 * 
 * This script runs when the plugin is DELETED (not deactivated).
 * It removes all plugin data from the database.
 */

// =============================================================================
// CONFIGURATION - What to remove
// =============================================================================

// Check if user wants to keep event data
// This can be set in wp-config.php: define('LEGISTAR_KEEP_EVENTS_ON_UNINSTALL', true);
$keep_events = defined( 'LEGISTAR_KEEP_EVENTS_ON_UNINSTALL' ) && LEGISTAR_KEEP_EVENTS_ON_UNINSTALL;

// =============================================================================
// STEP 1: Clear Scheduled Cron Jobs
// =============================================================================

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
    wp_clear_scheduled_hook( $hook );
}

// =============================================================================
// STEP 2: Remove Plugin Options
// =============================================================================

$options = [
    // Settings
    'legistar_api_base_url',
    'legistar_sync_frequency',
    'legistar_days_forward',
    'legistar_days_back',
    'legistar_enabled_jurisdictions',
    'legistar_auto_sync_enabled',
    'legistar_skip_canceled',
    'legistar_default_event_duration',
    'legistar_enable_debug_logging',
    'legistar_clear_cache_on_sync',
    
    // Sync data
    'legistar_last_sync',
    'legistar_last_sync_result',
    'legistar_sync_stats',
    'legistar_sync_version',
    
    // Debug/logs
    'legistar_debug_log',
    
    // Any other options that might exist
    'legistar_plugin_version',
    'legistar_db_version',
];

foreach ( $options as $option ) {
    delete_option( $option );
}

// =============================================================================
// STEP 3: Clear Transients
// =============================================================================

global $wpdb;

$wpdb->query(
    "DELETE FROM {$wpdb->options} 
     WHERE option_name LIKE '_transient_legistar_%' 
     OR option_name LIKE '_transient_timeout_legistar_%'"
);

// =============================================================================
// STEP 4: Remove Events (Optional)
// =============================================================================

if ( ! $keep_events ) {
    // Get all Legistar event IDs
    $event_ids = $wpdb->get_col(
        "SELECT DISTINCT post_id FROM {$wpdb->postmeta} 
         WHERE meta_key = '_legistar_event_id'"
    );
    
    if ( ! empty( $event_ids ) ) {
        foreach ( $event_ids as $event_id ) {
            // Force delete (bypass trash)
            wp_delete_post( $event_id, true );
        }
    }
    
    // Clean up any orphaned metadata
    $wpdb->query(
        "DELETE FROM {$wpdb->postmeta} 
         WHERE meta_key LIKE '_legistar_%'"
    );
}

// =============================================================================
// STEP 5: Remove Venues (if no other events use them)
// =============================================================================

if ( ! $keep_events ) {
    // Get all venues created by this plugin
    $venue_ids = $wpdb->get_col(
        "SELECT DISTINCT post_id FROM {$wpdb->postmeta} 
         WHERE meta_key = '_legistar_created' 
         AND meta_value = '1'"
    );
    
    if ( ! empty( $venue_ids ) ) {
        foreach ( $venue_ids as $venue_id ) {
            // Check if venue is used by other (non-Legistar) events
            $used_by_others = $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->postmeta} pm1
                 LEFT JOIN {$wpdb->postmeta} pm2 ON pm1.post_id = pm2.post_id
                 WHERE pm1.meta_key = '_EventVenueID' 
                 AND pm1.meta_value = %d
                 AND (pm2.meta_key IS NULL OR pm2.meta_key != '_legistar_event_id')",
                $venue_id
            ) );
            
            // Only delete if not used by other events
            if ( $used_by_others == 0 ) {
                wp_delete_post( $venue_id, true );
            }
        }
    }
}

// =============================================================================
// STEP 6: Remove Custom Taxonomy Terms
// =============================================================================

if ( ! $keep_events ) {
    // Remove jurisdiction terms
    if ( taxonomy_exists( 'legistar_jurisdiction' ) ) {
        $jurisdiction_terms = get_terms( [
            'taxonomy' => 'legistar_jurisdiction',
            'hide_empty' => false,
            'fields' => 'ids',
        ] );
        
        if ( ! empty( $jurisdiction_terms ) && ! is_wp_error( $jurisdiction_terms ) ) {
            foreach ( $jurisdiction_terms as $term_id ) {
                wp_delete_term( $term_id, 'legistar_jurisdiction' );
            }
        }
    }
    
    // Note: We don't delete meeting_type taxonomy terms as they might be used by other events
    // Users can manually clean these up if needed
}

// =============================================================================
// STEP 7: Clean up TEC Custom Tables
// =============================================================================

if ( ! $keep_events && ! empty( $event_ids ) ) {
    // Remove from TEC custom table if it exists
    $tec_table = $wpdb->prefix . 'tribe_events';
    
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$tec_table'" ) === $tec_table ) {
        foreach ( $event_ids as $event_id ) {
            $wpdb->delete(
                $tec_table,
                [ 'post_id' => $event_id ],
                [ '%d' ]
            );
        }
    }
}

// =============================================================================
// STEP 8: Clear TEC Cache
// =============================================================================

if ( function_exists( 'tribe_events_delete_calendar_cache' ) ) {
    tribe_events_delete_calendar_cache();
}

// Clear all TEC transients
$wpdb->query(
    "DELETE FROM {$wpdb->options} 
     WHERE option_name LIKE '_transient_%tribe%' 
     OR option_name LIKE '_transient_timeout_%tribe%'"
);

// =============================================================================
// STEP 9: Flush Rewrite Rules
// =============================================================================

flush_rewrite_rules();

// =============================================================================
// CLEANUP COMPLETE
// =============================================================================

// Optional: Log uninstall (only if WP_DEBUG is enabled)
if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
    error_log( sprintf(
        'Legistar Sync uninstalled. Events %s. Removed %d options, cleared cron jobs.',
        $keep_events ? 'preserved' : 'deleted',
        count( $options )
    ) );
}

/**
 * Uninstall Summary:
 * 
 * ✓ Cleared all scheduled cron jobs
 * ✓ Removed all plugin options and settings
 * ✓ Deleted all transients
 * ✓ Removed events and metadata (unless LEGISTAR_KEEP_EVENTS_ON_UNINSTALL is true)
 * ✓ Cleaned up venues created by plugin
 * ✓ Removed custom taxonomy terms
 * ✓ Cleaned TEC custom tables
 * ✓ Cleared TEC cache
 * ✓ Flushed rewrite rules
 * 
 * The database is now clean and the plugin can be safely removed.
 */