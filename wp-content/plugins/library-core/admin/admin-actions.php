<?php
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'admin_init', 'library_core_handle_admin_actions' );

function library_core_handle_admin_actions() {

    // Save Legistar domains
    if (
        isset( $_POST['library_legistar_domains'] ) &&
        check_admin_referer( 'library_core_legistar_save' )
    ) {
        $lines = array_filter( array_map(
            'sanitize_text_field',
            explode( "\n", wp_unslash( $_POST['library_legistar_domains'] ) )
        ) );

        update_option( 'library_legistar_domains', $lines );

        if ( function_exists( 'library_core_log_event' ) ) {
            library_core_log_event( 'info', 'Legistar domains updated', $lines );
        }

        add_action( 'admin_notices', function () {
            echo '<div class="notice notice-success is-dismissible"><p>Legistar domains saved.</p></div>';
        });
    }

    // Manual ingestion trigger
    if (
        isset( $_POST['library_trigger_ingestion'] ) &&
        check_admin_referer( 'library_core_ingestion' )
    ) {
        if ( function_exists( 'lc_ingest_legistar' ) ) {
            lc_ingest_legistar();
        }

        if ( function_exists( 'library_core_log_event' ) ) {
            library_core_log_event(
                'info',
                'Manual ingestion triggered by ' . wp_get_current_user()->user_login
            );
        }

        add_action( 'admin_notices', function () {
            echo '<div class="notice notice-success is-dismissible"><p>Ingestion triggered.</p></div>';
        });
    }
}
