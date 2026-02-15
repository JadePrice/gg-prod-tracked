<?php
/**
 * TEC Compatibility Class
 *
 * Detects and validates The Events Calendar plugin compatibility
 *
 * @package Legistar_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handles The Events Calendar compatibility checks
 */
class Legistar_Sync_TEC_Compatibility {
    
    /**
     * Minimum supported TEC version
     */
    const MIN_TEC_VERSION = '6.0.0';
    
    /**
     * Recommended TEC version
     */
    const RECOMMENDED_TEC_VERSION = '6.2.0';
    
    /**
     * Cached TEC active status
     *
     * @var bool|null
     */
    private $is_active = null;
    
    /**
     * Cached TEC version
     *
     * @var string|null
     */
    private $version = null;
    
    /**
     * Check if The Events Calendar is active
     *
     * @return bool
     */
    public function is_tec_active() {
        // Return cached result if available
        if ( null !== $this->is_active ) {
            return $this->is_active;
        }
        
        // Method 1: Check for main TEC class
        if ( class_exists( 'Tribe__Events__Main' ) ) {
            $this->is_active = true;
            return true;
        }
        
        // Method 2: Check for tribe_events function
        if ( function_exists( 'tribe_is_event' ) ) {
            $this->is_active = true;
            return true;
        }
        
        // Method 3: Check if post type exists
        if ( post_type_exists( 'tribe_events' ) ) {
            $this->is_active = true;
            return true;
        }
        
        // Method 4: Check active plugins
        if ( ! function_exists( 'is_plugin_active' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        
        $tec_plugins = [
            'the-events-calendar/the-events-calendar.php',
            'the-events-calendar-pro/the-events-calendar-pro.php',
        ];
        
        foreach ( $tec_plugins as $plugin ) {
            if ( is_plugin_active( $plugin ) ) {
                $this->is_active = true;
                return true;
            }
        }
        
        // TEC is not active
        $this->is_active = false;
        return false;
    }
    
    /**
     * Get The Events Calendar version
     *
     * @return string|false Version number or false if not available
     */
    public function get_tec_version() {
        // Return cached version if available
        if ( null !== $this->version ) {
            return $this->version;
        }
        
        // Method 1: Check TEC constant
        if ( defined( 'Tribe__Events__Main::VERSION' ) ) {
            $this->version = Tribe__Events__Main::VERSION;
            return $this->version;
        }
        
        // Method 2: Check plugin data
        if ( defined( 'TRIBE_EVENTS_FILE' ) && file_exists( TRIBE_EVENTS_FILE ) ) {
            if ( ! function_exists( 'get_plugin_data' ) ) {
                require_once ABSPATH . 'wp-admin/includes/plugin.php';
            }
            
            $plugin_data = get_plugin_data( TRIBE_EVENTS_FILE );
            if ( ! empty( $plugin_data['Version'] ) ) {
                $this->version = $plugin_data['Version'];
                return $this->version;
            }
        }
        
        // Method 3: Check from active plugins list
        $tec_paths = [
            WP_PLUGIN_DIR . '/the-events-calendar/the-events-calendar.php',
            WP_PLUGIN_DIR . '/the-events-calendar-pro/the-events-calendar-pro.php',
        ];
        
        if ( ! function_exists( 'get_plugin_data' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        
        foreach ( $tec_paths as $path ) {
            if ( file_exists( $path ) ) {
                $plugin_data = get_plugin_data( $path );
                if ( ! empty( $plugin_data['Version'] ) ) {
                    $this->version = $plugin_data['Version'];
                    return $this->version;
                }
            }
        }
        
        $this->version = false;
        return false;
    }
    
    /**
     * Check if TEC version meets minimum requirements
     *
     * @return bool
     */
    public function meets_minimum_version() {
        $version = $this->get_tec_version();
        
        if ( ! $version ) {
            return false;
        }
        
        return version_compare( $version, self::MIN_TEC_VERSION, '>=' );
    }
    
    /**
     * Check if TEC version is recommended version or higher
     *
     * @return bool
     */
    public function is_recommended_version() {
        $version = $this->get_tec_version();
        
        if ( ! $version ) {
            return false;
        }
        
        return version_compare( $version, self::RECOMMENDED_TEC_VERSION, '>=' );
    }
    
    /**
     * Get comprehensive compatibility status
     *
     * @return array Compatibility information
     */
    public function get_compatibility_status() {
        $status = [
            'is_active' => $this->is_tec_active(),
            'version' => $this->get_tec_version(),
            'meets_minimum' => false,
            'is_recommended' => false,
            'features' => [],
            'missing_features' => [],
            'warnings' => [],
            'errors' => [],
        ];
        
        if ( ! $status['is_active'] ) {
            $status['errors'][] = __( 'The Events Calendar is not installed or activated.', 'legistar-sync' );
            return $status;
        }
        
        if ( ! $status['version'] ) {
            $status['warnings'][] = __( 'Unable to detect TEC version.', 'legistar-sync' );
        } else {
            $status['meets_minimum'] = $this->meets_minimum_version();
            $status['is_recommended'] = $this->is_recommended_version();
            
            if ( ! $status['meets_minimum'] ) {
                $status['errors'][] = sprintf(
                    /* translators: 1: Current version, 2: Minimum required version */
                    __( 'TEC version %1$s is below minimum required version %2$s.', 'legistar-sync' ),
                    $status['version'],
                    self::MIN_TEC_VERSION
                );
            } elseif ( ! $status['is_recommended'] ) {
                $status['warnings'][] = sprintf(
                    /* translators: 1: Current version, 2: Recommended version */
                    __( 'TEC version %1$s works but %2$s or higher is recommended.', 'legistar-sync' ),
                    $status['version'],
                    self::RECOMMENDED_TEC_VERSION
                );
            }
        }
        
        // Check for specific features
        $status['features'] = $this->check_tec_features();
        $status['missing_features'] = $this->get_missing_features( $status['features'] );
        
        return $status;
    }
    
    /**
     * Check which TEC features are available
     *
     * @return array Feature availability
     */
    public function check_tec_features() {
        $features = [
            'post_type' => post_type_exists( 'tribe_events' ),
            'venue_post_type' => post_type_exists( 'tribe_venue' ),
            'organizer_post_type' => post_type_exists( 'tribe_organizer' ),
            'event_category_taxonomy' => taxonomy_exists( 'tribe_events_cat' ),
            'create_event_function' => function_exists( 'tribe_create_event' ),
            'update_event_function' => function_exists( 'tribe_update_event' ),
            'create_venue_function' => function_exists( 'tribe_create_venue' ),
            'custom_tables' => $this->check_custom_tables(),
            'api_available' => class_exists( 'Tribe__Events__Main' ),
            'timezone_support' => function_exists( 'tribe_get_timezone_string' ),
        ];
        
        return $features;
    }
    
    /**
     * Get list of missing features
     *
     * @param array $features Feature availability array
     * @return array Missing feature names
     */
    private function get_missing_features( $features ) {
        $missing = [];
        
        $feature_labels = [
            'post_type' => __( 'Events Post Type', 'legistar-sync' ),
            'venue_post_type' => __( 'Venue Post Type', 'legistar-sync' ),
            'organizer_post_type' => __( 'Organizer Post Type', 'legistar-sync' ),
            'event_category_taxonomy' => __( 'Event Categories', 'legistar-sync' ),
            'create_event_function' => __( 'Create Event Function', 'legistar-sync' ),
            'update_event_function' => __( 'Update Event Function', 'legistar-sync' ),
            'create_venue_function' => __( 'Create Venue Function', 'legistar-sync' ),
            'custom_tables' => __( 'Custom Database Tables', 'legistar-sync' ),
            'api_available' => __( 'TEC API', 'legistar-sync' ),
            'timezone_support' => __( 'Timezone Support', 'legistar-sync' ),
        ];
        
        foreach ( $features as $key => $available ) {
            if ( ! $available && isset( $feature_labels[ $key ] ) ) {
                $missing[] = $feature_labels[ $key ];
            }
        }
        
        return $missing;
    }
    
    /**
     * Check if TEC custom database tables exist
     *
     * @return bool
     */
    public function check_custom_tables() {
        global $wpdb;
        
        $tables_to_check = [
            $wpdb->prefix . 'tribe_events',
            $wpdb->prefix . 'tribe_event_tickets',
        ];
        
        foreach ( $tables_to_check as $table ) {
            $result = $wpdb->get_var( "SHOW TABLES LIKE '$table'" );
            if ( $result !== $table ) {
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Get available TEC API functions
     *
     * @return array List of available functions
     */
    public function get_available_functions() {
        $functions = [
            'tribe_create_event',
            'tribe_update_event',
            'tribe_delete_event',
            'tribe_create_venue',
            'tribe_update_venue',
            'tribe_create_organizer',
            'tribe_is_event',
            'tribe_get_event',
            'tribe_get_events',
            'tribe_get_timezone_string',
            'tribe_events_delete_calendar_cache',
        ];
        
        $available = [];
        foreach ( $functions as $function ) {
            if ( function_exists( $function ) ) {
                $available[] = $function;
            }
        }
        
        return $available;
    }
    
    /**
     * Verify TEC database structure
     *
     * @return array Database verification results
     */
    public function verify_database() {
        global $wpdb;
        
        $results = [
            'tables_exist' => [],
            'tables_missing' => [],
            'table_structure' => [],
        ];
        
        $expected_tables = [
            'tribe_events' => [
                'post_id',
                'event_id',
                'start_date',
                'end_date',
                'duration',
                'timezone',
            ],
        ];
        
        foreach ( $expected_tables as $table_suffix => $expected_columns ) {
            $table_name = $wpdb->prefix . $table_suffix;
            
            // Check if table exists
            $table_exists = $wpdb->get_var( "SHOW TABLES LIKE '$table_name'" ) === $table_name;
            
            if ( $table_exists ) {
                $results['tables_exist'][] = $table_suffix;
                
                // Check table structure
                $columns = $wpdb->get_results( "SHOW COLUMNS FROM $table_name" );
                $column_names = wp_list_pluck( $columns, 'Field' );
                
                $missing_columns = array_diff( $expected_columns, $column_names );
                
                if ( ! empty( $missing_columns ) ) {
                    $results['table_structure'][ $table_suffix ] = [
                        'status' => 'incomplete',
                        'missing_columns' => $missing_columns,
                    ];
                } else {
                    $results['table_structure'][ $table_suffix ] = [
                        'status' => 'complete',
                        'columns' => count( $column_names ),
                    ];
                }
            } else {
                $results['tables_missing'][] = $table_suffix;
            }
        }
        
        return $results;
    }
    
    /**
     * Attempt to repair TEC database issues
     *
     * @return array Repair results
     */
    public function attempt_repair() {
        $results = [
            'success' => false,
            'actions_taken' => [],
            'errors' => [],
        ];
        
        if ( ! $this->is_tec_active() ) {
            $results['errors'][] = __( 'TEC is not active, cannot repair.', 'legistar-sync' );
            return $results;
        }
        
        // Try to trigger TEC's database update routine
        if ( class_exists( 'Tribe__Events__Main' ) ) {
            try {
                // Clear TEC cache
                if ( function_exists( 'tribe_events_delete_calendar_cache' ) ) {
                    tribe_events_delete_calendar_cache();
                    $results['actions_taken'][] = __( 'Cleared TEC cache', 'legistar-sync' );
                }
                
                // Flush rewrite rules
                if ( method_exists( 'Tribe__Events__Main', 'flushRewriteRules' ) ) {
                    $tec_main = Tribe__Events__Main::instance();
                    $tec_main->flushRewriteRules();
                    $results['actions_taken'][] = __( 'Flushed rewrite rules', 'legistar-sync' );
                }
                
                // Clear transients
                global $wpdb;
                $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_%tribe%'" );
                $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_%tribe%'" );
                $results['actions_taken'][] = __( 'Cleared TEC transients', 'legistar-sync' );
                
                $results['success'] = true;
                
            } catch ( Exception $e ) {
                $results['errors'][] = $e->getMessage();
            }
        } else {
            $results['errors'][] = __( 'TEC main class not found.', 'legistar-sync' );
        }
        
        return $results;
    }
    
    /**
     * Get admin notice for TEC status
     *
     * @return string HTML notice or empty string
     */
    public function get_admin_notice() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return '';
        }
        
        $status = $this->get_compatibility_status();
        
        // Critical error: TEC not active
        if ( ! $status['is_active'] ) {
            return sprintf(
                '<div class="notice notice-error"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
                esc_html__( 'Legistar Event Sync:', 'legistar-sync' ),
                esc_html__( 'The Events Calendar plugin is required but not installed.', 'legistar-sync' ),
                esc_url( admin_url( 'plugin-install.php?s=the+events+calendar&tab=search&type=term' ) ),
                esc_html__( 'Install The Events Calendar', 'legistar-sync' )
            );
        }
        
        // Error: Version too old
        if ( ! $status['meets_minimum'] ) {
            return sprintf(
                '<div class="notice notice-error"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
                esc_html__( 'Legistar Event Sync:', 'legistar-sync' ),
                sprintf(
                    /* translators: 1: Current version, 2: Minimum version */
                    esc_html__( 'The Events Calendar version %1$s is installed, but version %2$s or higher is required.', 'legistar-sync' ),
                    esc_html( $status['version'] ),
                    esc_html( self::MIN_TEC_VERSION )
                ),
                esc_url( admin_url( 'plugins.php' ) ),
                esc_html__( 'Update Plugin', 'legistar-sync' )
            );
        }
        
        // Warning: Not recommended version
        if ( ! $status['is_recommended'] ) {
            return sprintf(
                '<div class="notice notice-warning is-dismissible"><p><strong>%s</strong> %s</p></div>',
                esc_html__( 'Legistar Event Sync:', 'legistar-sync' ),
                sprintf(
                    /* translators: 1: Current version, 2: Recommended version */
                    esc_html__( 'You have The Events Calendar version %1$s. For best results, version %2$s or higher is recommended.', 'legistar-sync' ),
                    esc_html( $status['version'] ),
                    esc_html( self::RECOMMENDED_TEC_VERSION )
                )
            );
        }
        
        // Warning: Missing features
        if ( ! empty( $status['missing_features'] ) ) {
            return sprintf(
                '<div class="notice notice-warning is-dismissible"><p><strong>%s</strong> %s: %s</p></div>',
                esc_html__( 'Legistar Event Sync:', 'legistar-sync' ),
                esc_html__( 'Some TEC features are not available', 'legistar-sync' ),
                esc_html( implode( ', ', $status['missing_features'] ) )
            );
        }
        
        return '';
    }
    
    /**
     * Display admin notice
     */
    public function display_admin_notice() {
        echo wp_kses_post( $this->get_admin_notice() );
    }
    
    /**
     * Get diagnostic information for debugging
     *
     * @return array Diagnostic data
     */
    public function get_diagnostics() {
        return [
            'compatibility_status' => $this->get_compatibility_status(),
            'database_verification' => $this->verify_database(),
            'available_functions' => $this->get_available_functions(),
            'php_version' => phpversion(),
            'wp_version' => get_bloginfo( 'version' ),
            'active_plugins' => get_option( 'active_plugins' ),
            'tec_options' => [
                'tribe_events_calendar_options' => get_option( 'tribe_events_calendar_options' ),
                'tribe_events_db_version' => get_option( 'tribe_events_db_version' ),
            ],
        ];
    }
}