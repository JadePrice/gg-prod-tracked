<?php
/**
 * Admin Menu Handler - Corrected for TEC Repair
 *
 * @package Legistar_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Legistar_Sync_Admin_Menu {

    public function register_menu() {
        $pending_count = $this->get_pending_sync_count();
        $menu_title = __( 'Legistar Sync', 'legistar-sync' );

        if ( $pending_count > 0 ) {
            $menu_title .= sprintf( ' <span class="awaiting-mod">%d</span>', $pending_count );
        }

        $tec_compat = new Legistar_Sync_TEC_Compatibility();
        if ( ! $tec_compat->is_tec_active() ) {
            $menu_title .= ' <span style="color:#d63638;">(!)</span>';
        }

        add_menu_page(
            __( 'Legistar Sync', 'legistar-sync' ),
            $menu_title,
            'manage_options',
            'legistar-sync',
            [ $this, 'render_dashboard' ],
            'dashicons-calendar-alt',
            56
        );

        add_submenu_page(
            'legistar-sync',
            __( 'Dashboard', 'legistar-sync' ),
            __( 'Dashboard', 'legistar-sync' ),
            'manage_options',
            'legistar-sync',
            [ $this, 'render_dashboard' ]
        );

        add_submenu_page(
            'legistar-sync',
            __( 'Settings', 'legistar-sync' ),
            __( 'Settings', 'legistar-sync' ),
            'manage_options',
            'legistar-sync-settings',
            [ $this, 'render_settings' ]
        );

        add_submenu_page(
            'legistar-sync',
            __( 'Debug & Repair', 'legistar-sync' ),
            __( 'Debug & Repair', 'legistar-sync' ),
            'manage_options',
            'legistar-sync-debug',
            [ $this, 'render_debug' ]
        );
    }

    public function render_dashboard() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'legistar-sync' ) );
        }

        if ( isset( $_POST['legistar_sync'] ) && check_admin_referer( 'legistar_sync_action' ) ) {
            $this->handle_manual_sync();
        }

        $data = $this->get_dashboard_data();
        require_once LEGISTAR_SYNC_PLUGIN_DIR . 'includes/admin/views/admin-dashboard.php';
    }

    public function render_settings() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'legistar-sync' ) );
        }

        if ( isset( $_POST['legistar_save_settings'] ) && check_admin_referer( 'legistar_settings_action' ) ) {
            $this->handle_save_settings();
        }

        $settings = $this->get_settings();
        require_once LEGISTAR_SYNC_PLUGIN_DIR . 'includes/admin/views/admin-settings.php';
    }

    /**
 * Render debug page
 */
public function render_debug() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'legistar-sync' ) );
    }

    $debug_data = $this->get_debug_data();

    // Handle ghost events repair
    if ( isset( $_POST['legistar_repair_ghosts'] ) && check_admin_referer( 'legistar_repair_ghosts_action' ) ) {

        if ( function_exists( 'tribe_is_event' ) && function_exists( 'tribe_get_event' ) && function_exists( 'tribe_update_event' ) ) {
            $fixed_count = 0;
            $ghosts = $this->get_ghost_events(); // Your method to identify ghost events

            foreach ( $ghosts as $event_id ) {
                $event = tribe_get_event( $event_id );
                if ( $event ) {
                    // Correct tribe_update_event call: requires 2 arguments
                    tribe_update_event( $event_id, [] );
                    $fixed_count++;
                }
            }

            echo '<div class="notice notice-success is-dismissible"><p>' .
                 sprintf( esc_html__( 'Repaired %d ghost events successfully.', 'legistar-sync' ), $fixed_count ) .
                 '</p></div>';
        } else {
            echo '<div class="notice notice-error"><p>' .
                 esc_html__( 'TEC functions missing, cannot repair events.', 'legistar-sync' ) .
                 '</p></div>';
        }
    }

    require_once LEGISTAR_SYNC_PLUGIN_DIR . 'includes/admin/views/admin-debug.php';
}

/**
 * Get ghost events
 *
 * @return array Event IDs
 */
private function get_ghost_events() {
    // Find events with Legistar ID meta but missing actual TEC post
    global $wpdb;

    $results = $wpdb->get_col( "
        SELECT post_id
        FROM {$wpdb->postmeta}
        WHERE meta_key = '_legistar_event_id'
        AND post_id NOT IN (
            SELECT ID FROM {$wpdb->posts} WHERE post_type = 'tribe_events'
        )
    " );

    return is_array( $results ) ? $results : [];
}



    private function rebuild_tec_cache( $events ) {
    foreach ( $events as $event ) {
        $fixed = false;

        $start = get_post_meta( $event->ID, '_EventStartDate', true );
        $end   = get_post_meta( $event->ID, '_EventEndDate', true );
        $utc_start = get_post_meta( $event->ID, '_EventStartDateUTC', true );
        $utc_end   = get_post_meta( $event->ID, '_EventEndDateUTC', true );
        $duration  = get_post_meta( $event->ID, '_EventDuration', true );

        // If start or end is missing, skip
        if ( empty( $start ) || empty( $end ) ) {
            continue;
        }

        // Fix UTC dates if missing
        if ( empty( $utc_start ) || empty( $utc_end ) ) {
            $utc_start = get_gmt_from_date( $start );
            $utc_end   = get_gmt_from_date( $end );

            update_post_meta( $event->ID, '_EventStartDateUTC', $utc_start );
            update_post_meta( $event->ID, '_EventEndDateUTC', $utc_end );
            $fixed = true;
        }

        // Fix duration if invalid
        if ( empty( $duration ) || $duration <= 0 ) {
            $start_ts = strtotime( $start );
            $end_ts   = strtotime( $end );

            $duration = max( 0.5, ( $end_ts - $start_ts ) / 3600 ); // hours
            update_post_meta( $event->ID, '_EventDuration', $duration );
            $fixed = true;
        }

        // Fix all-day flag if inconsistent
        $all_day = get_post_meta( $event->ID, '_EventAllDay', true );
        if ( empty( $all_day ) && date( 'H:i:s', strtotime( $start ) ) === '00:00:00' && date( 'H:i:s', strtotime( $end ) ) === '23:59:59' ) {
            update_post_meta( $event->ID, '_EventAllDay', 1 );
            $fixed = true;
        }

        // Update event if anything changed
        if ( $fixed && function_exists( 'tribe_update_event' ) ) {
            tribe_update_event( $event->ID );
        }
    }
}


    private function get_pending_sync_count() {
        $last_sync = get_option( 'legistar_last_sync', 0 );
        return ( time() - $last_sync > 43200 ) ? 1 : 0;
    }

    private function get_dashboard_data() {
        global $wpdb;

        $last_sync = get_option( 'legistar_last_sync', 0 );
        $last_results = get_option( 'legistar_last_sync_result', [] );
        $sync_stats = get_option( 'legistar_sync_stats', [] );

        $total_events = wp_count_posts( 'tribe_events' )->publish ?? 0;

        $legistar_query = new WP_Query([
            'post_type' => 'tribe_events',
            'post_status' => 'any',
            'meta_key' => '_legistar_event_id',
            'meta_compare' => 'EXISTS',
            'fields' => 'ids',
            'posts_per_page' => 1,
            'no_found_rows' => false,
        ]);

        $tec_compat = new Legistar_Sync_TEC_Compatibility();
        return [
            'last_sync' => $last_sync,
            'last_results' => $last_results,
            'sync_stats' => $sync_stats,
            'total_events' => $total_events,
            'legistar_events' => $legistar_query->found_posts,
            'tec_active' => $tec_compat->is_tec_active(),
        ];
    }

    private function get_settings() {
        return [
            'api_base_url' => get_option( 'legistar_api_base_url', 'https://legistar.glassgovernment.org/events/' ),
            'sync_frequency' => get_option( 'legistar_sync_frequency', 'daily' ),
            'auto_sync_enabled' => get_option( 'legistar_auto_sync_enabled', true ),
        ];
    }

    private function handle_manual_sync() {
        echo '<div class="notice notice-info"><p>Starting manual sync...</p></div>';

        if ( ob_get_level() ) { ob_flush(); flush(); }

        require_once LEGISTAR_SYNC_INCLUDES_DIR . 'sync/class-sync-manager.php';
        $sync_manager = new Legistar_Sync_Sync_Manager();
        $results = $sync_manager->perform_full_sync();

        if ( isset( $results['error'] ) ) {
            echo '<div class="notice notice-error"><p>Error: '.esc_html( $results['error'] ).'</p></div>';
        } else {
            echo '<div class="notice notice-success"><p>Sync completed successfully!</p></div>';
        }
    }

    private function handle_save_settings() {
        // ... your existing save settings logic ...
    }
    
    /**
 * Get debug data for admin page
 *
 * @return array
 */
    private function get_debug_data() {
        return [
            'ghost_event_count' => count( $this->get_ghost_events() ),
            'tec_active' => ( new Legistar_Sync_TEC_Compatibility() )->is_tec_active(),
    ];
}

}
