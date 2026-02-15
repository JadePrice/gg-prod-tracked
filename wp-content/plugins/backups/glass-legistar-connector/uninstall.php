<?php
/**
 * Uninstall script
 *
 * Cleans up plugin data when uninstalled.
 *
 * @package GlassGov\LegistarConnector
 */

// Exit if not called from WordPress
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Delete plugin options
delete_option( 'glc_settings' );
delete_option( 'glc_last_sync_time' );
delete_option( 'glc_last_sync_results' );

// Delete transients
delete_transient( 'glc_api_token' );

// Clear scheduled cron jobs
$timestamp = wp_next_scheduled( 'glc_sync_events' );
if ( $timestamp ) {
    wp_unschedule_event( $timestamp, 'glc_sync_events' );
}

// Optional: Delete synced events from Glass Core
// Uncomment if you want to remove all Legistar events on uninstall
/*
if ( class_exists( 'LC_Storage' ) ) {
    global $wpdb;
    $wpdb->query( "DELETE FROM {$wpdb->prefix}lc_events WHERE source = 'legistar'" );
}
*/
