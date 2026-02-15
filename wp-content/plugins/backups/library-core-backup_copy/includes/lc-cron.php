<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Library Core - Scheduled ingestion
 */
if ( ! class_exists( 'LC_Cron' ) ) {
    class LC_Cron {

        /**
         * Schedule hourly ingestion
         */
        public static function schedule() {
            if ( ! wp_next_scheduled( 'lc_cron_ingest_hook' ) ) {
                wp_schedule_event( time(), 'hourly', 'lc_cron_ingest_hook' );
            }
        }

        /**
         * Unschedule ingestion (if plugin deactivated)
         */
        public static function unschedule() {
            $timestamp = wp_next_scheduled( 'lc_cron_ingest_hook' );
            if ( $timestamp ) {
                wp_unschedule_event( $timestamp, 'lc_cron_ingest_hook' );
            }
        }
    }
}

// --- Schedule the cron on plugin activation ---
register_activation_hook( __FILE__, [ 'LC_Cron', 'schedule' ] );

// --- Unschedule the cron on plugin deactivation ---
register_deactivation_hook( __FILE__, [ 'LC_Cron', 'unschedule' ] );

// --- Hook ingestion function to cron ---
add_action( 'lc_cron_ingest_hook', 'lc_cron_run_ingestion' );

/**
 * Safe wrapper for ingestion
 */
function lc_cron_run_ingestion() {
    if ( function_exists( 'lc_ingest_legistar' ) ) {
        $result = lc_ingest_legistar();

        if ( function_exists( 'library_core_log_event' ) ) {
            library_core_log_event(
                'info',
                'Hourly cron ingestion executed',
                $result
            );
        }
    }
}
