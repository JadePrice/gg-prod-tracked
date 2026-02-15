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
            // Legacy ingestion cron is deprecated; schedule registered Core jobs instead.
            if ( class_exists( 'LC_Jobs' ) ) {
                LC_Jobs::schedule_all();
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
            if ( class_exists( 'LC_Jobs' ) ) {
                foreach ( LC_Jobs::all() as $key => $job ) {
                    LC_Jobs::unschedule( (string) $key );
                }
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
    if ( function_exists( 'library_core_log_event' ) ) {
        library_core_log_event(
            'warning',
            'Legacy cron ingestion is deprecated. Use Core job registry instead.',
            [ 'hook' => 'lc_cron_ingest_hook' ]
        );
    }
}
