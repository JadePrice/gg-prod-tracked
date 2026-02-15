<?php
/**
 * Version management for Library Core
 */
class LC_Version {
    
    private static $current_version = '2.0.0';
    private static $data_version = 1;
    
    /**
     * Get current plugin version
     */
    public static function get_plugin_version() {
        return self::$current_version;
    }
    
    /**
     * Get data schema version
     */
    public static function get_data_version() {
        return get_option( 'lc_data_version', self::$data_version );
    }
    
    /**
     * Update data version
     */
    public static function update_data_version( $new_version ) {
        update_option( 'lc_data_version', $new_version );
        LC_Error::log( 'system', 'Updated data version', [
            'old' => self::get_data_version(),
            'new' => $new_version,
        ] );
    }
    
    /**
     * Check if upgrade is needed
     */
    public static function needs_upgrade() {
        $current = self::get_data_version();
        return $current < self::$data_version;
    }
    
    /**
     * Get upgrade path
     */
    public static function get_upgrade_path() {
        $current = self::get_data_version();
        $target = self::$data_version;
        
        $upgrades = [];
        
        for ( $i = $current + 1; $i <= $target; $i++ ) {
            $method = "upgrade_to_v{$i}";
            if ( method_exists( __CLASS__, $method ) ) {
                $upgrades[] = $method;
            }
        }
        
        return $upgrades;
    }
    
    /**
     * Run upgrades
     */
    public static function run_upgrades() {
        $upgrades = self::get_upgrade_path();
        
        if ( empty( $upgrades ) ) {
            return [
                'success' => true,
                'message' => 'No upgrades needed',
            ];
        }
        
        $results = [];
        
        foreach ( $upgrades as $upgrade ) {
            try {
                $result = call_user_func( [ __CLASS__, $upgrade ] );
                $results[ $upgrade ] = [
                    'success' => true,
                    'result' => $result,
                ];
                
                // Update version after each successful upgrade
                $new_version = intval( str_replace( [ 'upgrade_to_v', 'v' ], '', $upgrade ) );
                self::update_data_version( $new_version );
                
            } catch ( Exception $e ) {
                $results[ $upgrade ] = [
                    'success' => false,
                    'error' => $e->getMessage(),
                ];
                
                LC_Error::log( 'upgrade', 'Upgrade failed', [
                    'method' => $upgrade,
                    'error' => $e->getMessage(),
                ] );
                
                // Stop on first failure
                break;
            }
        }
        
        return $results;
    }
    
    /**
     * Upgrade to version 1 (initial schema)
     */
    private static function upgrade_to_v1() {
        global $wpdb;
        
        // This is the initial schema creation
        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
        
        // Run table creation
        $db_class = 'LC_DB';
        if ( class_exists( $db_class ) ) {
            $db_class::create_tables();
        } else {
            // If LC_DB doesn't exist yet, we're in a catch-22
            throw new Exception( 'LC_DB class not found for initial schema creation' );
        }
        
        return 'Initial schema created';
    }
    
    /**
     * Get version info for diagnostics
     */
    public static function get_version_info() {
        global $wpdb;
        
        return [
            'plugin_version' => self::$current_version,
            'data_version' => self::get_data_version(),
            'target_data_version' => self::$data_version,
            'wp_version' => get_bloginfo( 'version' ),
            'php_version' => phpversion(),
            'mysql_version' => $wpdb->db_version(),
            'upgrade_needed' => self::needs_upgrade(),
        ];
    }
    
    /**
     * Compare versions
     */
    public static function compare_versions( $version1, $version2 ) {
        return version_compare( $version1, $version2 );
    }
    
    /**
     * Check if version meets requirements
     */
    public static function meets_requirements( $required, $current = null ) {
        if ( $current === null ) {
            $current = self::$current_version;
        }
        
        return version_compare( $current, $required, '>=' );
    }
}