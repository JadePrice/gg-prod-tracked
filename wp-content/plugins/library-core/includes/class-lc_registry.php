<?php
/**
 * Event registry - central source of truth for all events
 */
class LC_Registry {
    
    private static $events = [];
    private static $sources = [];
    
    /**
     * Initialize registry
     */
    public static function init() {
        // Load all sources
        self::load_sources();
    }
    
    /**
     * Load source adapters
     */
    private static function load_sources() {
        $source_dir = LC_PATH . 'includes/adapters/';
        
        if ( ! file_exists( $source_dir ) ) {
            return;
        }
        
        $files = scandir( $source_dir );
        
        foreach ( $files as $file ) {
            if ( $file === '.' || $file === '..' || $file === 'interface-lc-adapter.php' ) {
                continue;
            }
            
            if ( substr( $file, -4 ) === '.php' ) {
                $class_name = str_replace( '.php', '', $file );
                $class_name = str_replace( 'class-', '', $class_name );
                $class_name = str_replace( '-', '_', $class_name );
                $class_name = ucfirst( $class_name );
                
                require_once $source_dir . $file;
                
                if ( class_exists( $class_name ) ) {
                    $source_system = str_replace( 'LC_Adapter_', '', $class_name );
                    $source_system = strtolower( $source_system );
                    
                    self::$sources[ $source_system ] = $class_name;
                }
            }
        }
    }
    
    /**
     * Get all registered sources
     */
    public static function get_sources() {
        return self::$sources;
    }
    
    /**
     * Get source adapter instance
     */
    public static function get_source( $source_system ) {
        if ( ! isset( self::$sources[ $source_system ] ) ) {
            return null;
        }
        
        $class_name = self::$sources[ $source_system ];
        
        if ( class_exists( $class_name ) ) {
            return new $class_name();
        }
        
        return null;
    }
    
    /**
     * Register an event
     */
    public static function register_event( $event_id, $data ) {
        self::$events[ $event_id ] = $data;
    }
    
    /**
     * Get registered event
     */
    public static function get_event( $event_id ) {
        return self::$events[ $event_id ] ?? null;
    }
    
    /**
     * Get all registered events
     */
    public static function get_events() {
        return self::$events;
    }
    
    /**
     * Clear registry
     */
    public static function clear() {
        self::$events = [];
    }
}