<?php
/**
 * Localization for Dashboard JavaScript
 */

// Only load if we're on our admin page
add_action( 'admin_enqueue_scripts', function( $hook ) {
    if ( $hook === 'toplevel_page_library-core' ) {
        wp_localize_script( 'library-core-dashboard', 'libraryCore', [
            'refreshing' => __( 'Refreshing...', 'library-core' ),
            'refreshed'  => __( 'Stats refreshed successfully.', 'library-core' ),
        ] );
    }
} );