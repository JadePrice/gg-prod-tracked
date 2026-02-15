<?php
/**
 * Stub definitions for Library Core
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Create all stub classes
 */
function lc_create_stubs() {
    // LC_Error
    if ( ! class_exists( 'LC_Error' ) ) {
        LC_Stub_Factory::create( 'LC_Error', [
            'info' => [
                'description' => 'Legacy error logging stub - uses LC_Logger internally',
                'created' => date( 'c' )
            ],
            'static_methods' => [
                'init' => '() { return true; }',
                'log' => '( $category, $message, $data = null ) { 
                    return LC_Logger::log( $category, "[LC_Error stub] " . $message, $data, LC_LOG_INFO ); 
                }',
                'get_recent_logs' => '( $limit = 100 ) { 
                    return LC_Logger::get_recent_logs( $limit ); 
                }',
                'clear_logs' => '() { 
                    return LC_Logger::clear_logs(); 
                }',
                'get_log_stats' => '() { 
                    $stats = LC_Logger::get_stats();
                    $stats["stub"] = true;
                    $stats["stub_class"] = "LC_Error";
                    return $stats;
                }'
            ]
        ] );
    }

    // LC_Version
    if ( ! class_exists( 'LC_Version' ) ) {
        LC_Stub_Factory::create( 'LC_Version', [
            'info' => ['description' => 'Version management stub', 'critical' => true],
            'constants' => ['SCHEMA_VERSION' => 1],
            'static_methods' => [
                'get_plugin_version' => '() { return LC_VERSION; }',
                'get_data_version' => '() { 
                    $version = get_option( "lc_data_version", 0 );
                    LC_Logger::log( "system", "LC_Version stub: Current data version: " . $version, null, LC_LOG_DEBUG );
                    return $version;
                }',
                'update_data_version' => '( $version ) { 
                    update_option( "lc_data_version", $version ); 
                    return true; 
                }',
                'needs_upgrade' => '() { 
                    $current = self::get_data_version();
                    return $current < LC_MIN_DATA_VERSION;
                }'
            ]
        ] );
    }

    // LC_DB
    if ( ! class_exists( 'LC_DB' ) ) {
        LC_Stub_Factory::create( 'LC_DB', [
            'info' => [
                'description' => 'Database management stub',
                'critical' => true,
                'warning' => 'Database operations will fail'
            ],
            'static_methods' => [
                'create_tables' => '() { 
                    LC_Logger::log( LC_LOG_CRITICAL, "LC_DB stub: CANNOT CREATE DATABASE TABLES", [
                        "action_required" => "Install includes/class-lc-db.php",
                        "plugin_state" => "Limited functionality"
                    ] );
                    return false; 
                }',
                'create_tables_safe' => '() { 
                    try {
                        return self::create_tables();
                    } catch ( Exception $e ) {
                        LC_Logger::log( LC_LOG_ERROR, "LC_DB stub: Safe table creation failed", [
                            "error" => $e->getMessage()
                        ] );
                        return false;
                    }
                }'
            ]
        ] );
    }

    // Remaining stubs would follow similar pattern...
    // LC_Event, LC_Storage, LC_Schema, LC_REST, LC_Cron, LC_CPT, LC_Registry
}