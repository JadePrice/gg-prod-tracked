<?php
/**
 * AJAX Handler Class
 *
 * Handles all AJAX requests for the plugin
 *
 * @package Legistar_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handles AJAX requests with security and error handling
 */
class Legistar_Sync_Ajax_Handler {
    
    /**
     * Register AJAX handlers
     */
    public function register_handlers() {
        // API testing
        add_action( 'wp_ajax_legistar_test_api', [ $this, 'test_api' ] );
        
        // Cache management
        add_action( 'wp_ajax_legistar_clear_cache', [ $this, 'clear_cache' ] );
        add_action( 'wp_ajax_legistar_clear_log', [ $this, 'clear_log' ] );
        
        // Sync operations
        add_action( 'wp_ajax_legistar_force_sync', [ $this, 'force_sync' ] );
        
        // Format validation
        add_action( 'wp_ajax_legistar_validate_format', [ $this, 'validate_format' ] );
        
        // Event debugging
        add_action( 'wp_ajax_legistar_find_event', [ $this, 'find_event' ] );
        add_action( 'wp_ajax_legistar_debug_event', [ $this, 'debug_event' ] );
        
        // TEC compatibility
        add_action( 'wp_ajax_legistar_tec_compatibility', [ $this, 'tec_compatibility' ] );
        add_action( 'wp_ajax_legistar_repair_tec', [ $this, 'repair_tec' ] );
        
        // Event repair
        add_action( 'wp_ajax_legistar_repair_events', [ $this, 'repair_events' ] );
        add_action( 'wp_ajax_legistar_verify_events', [ $this, 'verify_events' ] );
        add_action( 'wp_ajax_legistar_regenerate_tec', [ $this, 'regenerate_tec' ] );
        
        // Diagnostics
        add_action( 'wp_ajax_legistar_export_diagnostics', [ $this, 'export_diagnostics' ] );
    }
    
    /**
     * Test API connection
     */
    public function test_api() {
        check_ajax_referer( 'legistar_test_api', 'nonce' );
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'Insufficient permissions', 'legistar-sync' ),
            ], 403 );
        }
        
        $jurisdiction = isset( $_POST['jurisdiction'] ) ? sanitize_key( $_POST['jurisdiction'] ) : 'madison';
        
        if ( ! in_array( $jurisdiction, [ 'madison', 'dane' ] ) ) {
            wp_send_json_error( [
                'error' => __( 'Invalid jurisdiction', 'legistar-sync' ),
            ] );
        }
        
        try {
            // Load API class
            require_once LEGISTAR_SYNC_INCLUDES_DIR . 'api/class-legistar-api.php';
            $api = new Legistar_Sync_API();
            
            // Test with minimal parameters
            $result = $api->fetch_events( $jurisdiction, [
                'days' => 1,
                'limit' => 5,
            ] );
            
            if ( $result['success'] ) {
                wp_send_json_success( [
                    'jurisdiction' => $jurisdiction,
                    'count' => $result['count'],
                    'sample_event' => $result['events'][0] ?? null,
                ] );
            } else {
                wp_send_json_error( [
                    'error' => $result['error'] ?? __( 'Unknown error', 'legistar-sync' ),
                ] );
            }
            
        } catch ( Exception $e ) {
            Legistar_Sync_Logger::error( 'API test failed', [
                'jurisdiction' => $jurisdiction,
                'error' => $e->getMessage(),
            ] );
            
            wp_send_json_error( [
                'error' => $e->getMessage(),
            ] );
        }
    }
    
    /**
     * Clear all caches and logs
     */
    public function clear_cache() {
        check_ajax_referer( 'legistar_clear_cache', 'nonce' );
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'Insufficient permissions', 'legistar-sync' ),
            ], 403 );
        }
        
        try {
            // Clear plugin options
            delete_option( 'legistar_last_sync' );
            delete_option( 'legistar_last_sync_result' );
            delete_option( 'legistar_sync_stats' );
            
            // Clear transients
            global $wpdb;
            $wpdb->query(
                "DELETE FROM {$wpdb->options} 
                 WHERE option_name LIKE '_transient_legistar_%' 
                 OR option_name LIKE '_transient_timeout_legistar_%'"
            );
            
            Legistar_Sync_Logger::info( 'Cache cleared via AJAX' );
            
            wp_send_json_success( [
                'message' => __( 'Cache cleared successfully', 'legistar-sync' ),
            ] );
            
        } catch ( Exception $e ) {
            Legistar_Sync_Logger::error( 'Cache clear failed', [
                'error' => $e->getMessage(),
            ] );
            
            wp_send_json_error( [
                'message' => $e->getMessage(),
            ] );
        }
    }
    
    /**
     * Clear debug log
     */
    public function clear_log() {
        check_ajax_referer( 'legistar_clear_cache', 'nonce' );
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'Insufficient permissions', 'legistar-sync' ),
            ], 403 );
        }
        
        Legistar_Sync_Logger::clear_logs();
        
        wp_send_json_success( [
            'message' => __( 'Debug log cleared', 'legistar-sync' ),
        ] );
    }
    
    /**
     * Force immediate sync
     */
    public function force_sync() {
        check_ajax_referer( 'legistar_force_sync', 'nonce' );
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'Insufficient permissions', 'legistar-sync' ),
            ], 403 );
        }
        
        try {
            // Check TEC is active
            $tec_compat = new Legistar_Sync_TEC_Compatibility();
            if ( ! $tec_compat->is_tec_active() ) {
                wp_send_json_error( [
                    'error' => __( 'The Events Calendar is not active', 'legistar-sync' ),
                ] );
            }
            
            // Load sync manager
            require_once LEGISTAR_SYNC_INCLUDES_DIR . 'sync/class-sync-manager.php';
            $sync_manager = new Legistar_Sync_Sync_Manager();
            
            // Perform sync
            $results = $sync_manager->perform_full_sync();
            
            if ( isset( $results['error'] ) ) {
                wp_send_json_error( [
                    'error' => $results['error'],
                ] );
            } else {
                wp_send_json_success( [
                    'results' => $results,
                    'message' => __( 'Sync completed successfully', 'legistar-sync' ),
                ] );
            }
            
        } catch ( Exception $e ) {
            Legistar_Sync_Logger::error( 'Force sync failed', [
                'error' => $e->getMessage(),
            ] );
            
            wp_send_json_error( [
                'error' => $e->getMessage(),
            ] );
        }
    }
    
    /**
     * Validate universal event format
     */
    public function validate_format() {
        check_ajax_referer( 'legistar_validate_format', 'nonce' );
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'Insufficient permissions', 'legistar-sync' ),
            ], 403 );
        }
        
        // Get event data from POST
        $event_json = isset( $_POST['event'] ) ? stripslashes( $_POST['event'] ) : '';
        $event = json_decode( $event_json, true );
        
        if ( ! $event ) {
            wp_send_json_error( [
                'error' => __( 'Invalid JSON data', 'legistar-sync' ),
            ] );
        }
        
        try {
            // Load validator
            require_once LEGISTAR_SYNC_INCLUDES_DIR . 'sync/class-event-validator.php';
            $validator = new Legistar_Sync_Event_Validator();
            
            $is_valid = $validator->validate( $event );
            
            if ( $is_valid ) {
                wp_send_json_success( [
                    'message' => __( 'Event format is valid', 'legistar-sync' ),
                    'event' => $event,
                ] );
            } else {
                wp_send_json_error( [
                    'error' => __( 'Event format is invalid', 'legistar-sync' ),
                    'errors' => $validator->get_errors(),
                ] );
            }
            
        } catch ( Exception $e ) {
            wp_send_json_error( [
                'error' => $e->getMessage(),
            ] );
        }
    }
    
    /**
     * Find event by Legistar ID
     */
    public function find_event() {
        check_ajax_referer( 'legistar_debug', 'nonce' );
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'Insufficient permissions', 'legistar-sync' ),
            ], 403 );
        }
        
        $event_id = isset( $_POST['event_id'] ) ? sanitize_text_field( $_POST['event_id'] ) : '';
        
        if ( empty( $event_id ) ) {
            wp_send_json_error( [
                'error' => __( 'No event ID provided', 'legistar-sync' ),
            ] );
        }
        
        global $wpdb;
        $post_id = $wpdb->get_var( $wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} 
             WHERE meta_key = '_legistar_event_id' 
             AND meta_value = %s 
             LIMIT 1",
            $event_id
        ) );
        
        if ( $post_id ) {
            wp_send_json_success( [
                'post_id' => (int) $post_id,
                'edit_url' => get_edit_post_link( $post_id, 'raw' ),
            ] );
        } else {
            wp_send_json_error( [
                'error' => sprintf(
                    /* translators: %s: Event ID */
                    __( 'Event not found: %s', 'legistar-sync' ),
                    $event_id
                ),
            ] );
        }
    }
    
    /**
     * Debug specific event
     */
    public function debug_event() {
        check_ajax_referer( 'legistar_debug', 'nonce' );
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'Insufficient permissions', 'legistar-sync' ),
            ], 403 );
        }
        
        $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
        
        if ( ! $post_id ) {
            wp_send_json_error( [
                'error' => __( 'Invalid post ID', 'legistar-sync' ),
            ] );
        }
        
        $post = get_post( $post_id );
        
        if ( ! $post || $post->post_type !== 'tribe_events' ) {
            wp_send_json_error( [
                'error' => __( 'Not a TEC event', 'legistar-sync' ),
            ] );
        }
        
        // Get all meta
        $meta = get_post_meta( $post_id );
        
        $debug_info = [
            'Event Title' => $post->post_title,
            'Post Status' => $post->post_status,
            'Post ID' => $post_id,
            'Legistar Event ID' => $meta['_legistar_event_id'][0] ?? 'Not set',
            'Jurisdiction' => $meta['_legistar_jurisdiction'][0] ?? 'Not set',
            '_EventStartDate' => $meta['_EventStartDate'][0] ?? 'Not set',
            '_EventEndDate' => $meta['_EventEndDate'][0] ?? 'Not set',
            '_EventStartDateUTC' => $meta['_EventStartDateUTC'][0] ?? 'Not set',
            '_EventEndDateUTC' => $meta['_EventEndDateUTC'][0] ?? 'Not set',
            '_EventTimezone' => $meta['_EventTimezone'][0] ?? 'Not set',
            '_EventTimezoneAbbr' => $meta['_EventTimezoneAbbr'][0] ?? 'Not set',
            '_EventDuration' => $meta['_EventDuration'][0] ?? 'Not set',
            '_EventVenueID' => $meta['_EventVenueID'][0] ?? 'Not set',
            'Version' => $meta['_legistar_version'][0] ?? 'Not set',
            'Source URL' => $meta['_legistar_source_url'][0] ?? 'Not set',
        ];
        
        // Check TEC custom table
        global $wpdb;
        $tec_row = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}tribe_events WHERE post_id = %d",
            $post_id
        ) );
        
        if ( $tec_row ) {
            $debug_info['TEC Table - start_date'] = $tec_row->start_date ?? 'NULL';
            $debug_info['TEC Table - end_date'] = $tec_row->end_date ?? 'NULL';
            $debug_info['TEC Table - timezone'] = $tec_row->timezone ?? 'NULL';
            $debug_info['TEC Table - duration'] = $tec_row->duration ?? 'NULL';
        } else {
            $debug_info['TEC Table'] = '⚠️ Not found in custom table - THIS IS A PROBLEM!';
        }
        
        wp_send_json_success( $debug_info );
    }
    
    /**
     * Get TEC compatibility status
     */
    public function tec_compatibility() {
        check_ajax_referer( 'legistar_repair', 'nonce' );
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'Insufficient permissions', 'legistar-sync' ),
            ], 403 );
        }
        
        $tec_compat = new Legistar_Sync_TEC_Compatibility();
        $diagnostics = $tec_compat->get_diagnostics();
        
        wp_send_json_success( $diagnostics );
    }
    
    /**
     * Attempt TEC repair
     */
    public function repair_tec() {
        check_ajax_referer( 'legistar_repair', 'nonce' );
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'Insufficient permissions', 'legistar-sync' ),
            ], 403 );
        }
        
        $tec_compat = new Legistar_Sync_TEC_Compatibility();
        $results = $tec_compat->attempt_repair();
        
        if ( $results['success'] ) {
            wp_send_json_success( $results );
        } else {
            wp_send_json_error( $results );
        }
    }
    
    /**
     * Repair all Legistar events
     */
    public function repair_events() {
        check_ajax_referer( 'legistar_repair', 'nonce' );
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'Insufficient permissions', 'legistar-sync' ),
            ], 403 );
        }
        
        try {
            // Load repair class
            require_once LEGISTAR_SYNC_INCLUDES_DIR . 'tec/class-tec-repair.php';
            $repair = new Legistar_Sync_TEC_Repair();
            
            $results = $repair->repair_all_events();
            
            wp_send_json_success( $results );
            
        } catch ( Exception $e ) {
            Legistar_Sync_Logger::error( 'Event repair failed', [
                'error' => $e->getMessage(),
            ] );
            
            wp_send_json_error( [
                'error' => $e->getMessage(),
            ] );
        }
    }
    
    /**
     * Verify all events
     */
    public function verify_events() {
        check_ajax_referer( 'legistar_repair', 'nonce' );
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'Insufficient permissions', 'legistar-sync' ),
            ], 403 );
        }
        
        try {
            global $wpdb;
            
            // Count total Legistar events
            $total = $wpdb->get_var(
                "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} 
                 WHERE meta_key = '_legistar_event_id'"
            );
            
            // Count events with TEC table entries
            $with_tec_table = $wpdb->get_var(
                "SELECT COUNT(DISTINCT pm.post_id) 
                 FROM {$wpdb->postmeta} pm
                 INNER JOIN {$wpdb->prefix}tribe_events te ON pm.post_id = te.post_id
                 WHERE pm.meta_key = '_legistar_event_id'"
            );
            
            $issues = $total - $with_tec_table;
            
            wp_send_json_success( [
                'total' => (int) $total,
                'valid' => (int) $with_tec_table,
                'issues' => (int) $issues,
                'message' => sprintf(
                    /* translators: 1: Valid count, 2: Total count, 3: Issues count */
                    __( '%1$d of %2$d events are valid. %3$d issues found.', 'legistar-sync' ),
                    $with_tec_table,
                    $total,
                    $issues
                ),
            ] );
            
        } catch ( Exception $e ) {
            wp_send_json_error( [
                'error' => $e->getMessage(),
            ] );
        }
    }
    
    /**
     * Regenerate TEC custom tables
     */
    public function regenerate_tec() {
        check_ajax_referer( 'legistar_repair', 'nonce' );
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'Insufficient permissions', 'legistar-sync' ),
            ], 403 );
        }
        
        $tec_compat = new Legistar_Sync_TEC_Compatibility();
        
        if ( ! $tec_compat->is_tec_active() ) {
            wp_send_json_error( [
                'error' => __( 'TEC is not active', 'legistar-sync' ),
            ] );
        }
        
        try {
            $results = [
                'success' => false,
                'actions_taken' => [],
                'errors' => [],
            ];
            
            // Clear TEC cache
            if ( function_exists( 'tribe_events_delete_calendar_cache' ) ) {
                tribe_events_delete_calendar_cache();
                $results['actions_taken'][] = __( 'Cleared TEC cache', 'legistar-sync' );
            }
            
            // Flush rewrite rules
            if ( class_exists( 'Tribe__Events__Main' ) ) {
                $tec_main = Tribe__Events__Main::instance();
                if ( method_exists( $tec_main, 'flushRewriteRules' ) ) {
                    $tec_main->flushRewriteRules();
                    $results['actions_taken'][] = __( 'Flushed rewrite rules', 'legistar-sync' );
                }
            }
            
            // Clear transients
            global $wpdb;
            $wpdb->query(
                "DELETE FROM {$wpdb->options} 
                 WHERE option_name LIKE '_transient_%tribe%' 
                 OR option_name LIKE '_transient_timeout_%tribe%'"
            );
            $results['actions_taken'][] = __( 'Cleared TEC transients', 'legistar-sync' );
            
            $results['success'] = true;
            $results['message'] = __( 'TEC tables regeneration triggered', 'legistar-sync' );
            
            wp_send_json_success( $results );
            
        } catch ( Exception $e ) {
            Legistar_Sync_Logger::error( 'TEC regeneration failed', [
                'error' => $e->getMessage(),
            ] );
            
            wp_send_json_error( [
                'error' => $e->getMessage(),
            ] );
        }
    }
    
    /**
     * Export full diagnostics
     */
    public function export_diagnostics() {
        check_ajax_referer( 'legistar_debug', 'nonce' );
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'Insufficient permissions', 'legistar-sync' ),
            ], 403 );
        }
        
        $tec_compat = new Legistar_Sync_TEC_Compatibility();
        $logger = new Legistar_Sync_Logger();
        
        $diagnostics = [
            'plugin_version' => LEGISTAR_SYNC_VERSION,
            'timestamp' => current_time( 'mysql' ),
            'site_url' => get_site_url(),
            'tec_diagnostics' => $tec_compat->get_diagnostics(),
            'sync_status' => [
                'last_sync' => get_option( 'legistar_last_sync', 0 ),
                'last_results' => get_option( 'legistar_last_sync_result', [] ),
            ],
            'settings' => [
                'api_base_url' => get_option( 'legistar_api_base_url' ),
                'enabled_jurisdictions' => get_option( 'legistar_enabled_jurisdictions' ),
                'auto_sync_enabled' => get_option( 'legistar_auto_sync_enabled' ),
            ],
            'debug_log' => $logger->get_recent_logs( 100 ),
            'system_info' => [
                'php_version' => phpversion(),
                'wp_version' => get_bloginfo( 'version' ),
                'memory_limit' => ini_get( 'memory_limit' ),
                'max_execution_time' => ini_get( 'max_execution_time' ),
                'debug_mode' => defined( 'WP_DEBUG' ) && WP_DEBUG,
            ],
        ];
        
        // Add event counts
        global $wpdb;
        $diagnostics['event_counts'] = [
            'total_events' => wp_count_posts( 'tribe_events' )->publish ?? 0,
            'legistar_events' => $wpdb->get_var(
                "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} 
                 WHERE meta_key = '_legistar_event_id'"
            ),
        ];
        
        wp_send_json_success( $diagnostics );
    }
}