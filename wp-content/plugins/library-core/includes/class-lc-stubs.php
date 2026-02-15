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
    // ============================================================================
    // LC_Error (legacy compatibility - uses LC_Logger)
    // ============================================================================
    if ( ! class_exists( 'LC_Error' ) ) {
        LC_Stub_Factory::create( 'LC_Error', [
            'info' => [
                'description' => 'Legacy error logging stub - uses LC_Logger internally',
                'created' => date( 'c' )
            ],
            'static_methods' => [
                'init' => '() { 
                    // Already handled by LC_Logger
                    return true; 
                }',
                
                'log' => '( $category, $message, $data = null ) { 
                    LC_Logger::log( $category, "[LC_Error stub] " . $message, $data, "info" ); 
                    return true; 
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
                }',
                
                'test_logging' => '() { 
                    LC_Logger::log( "test", "Test from LC_Error stub" );
                    return [
                        "success" => true,
                        "message" => "Using LC_Error stub (forwards to LC_Logger)",
                        "warning" => "Real class-lc-error.php not loaded"
                    ]; 
                }'
            ]
        ] );
    }

    // ============================================================================
    // LC_Version
    // ============================================================================
    if ( ! class_exists( 'LC_Version' ) ) {
        LC_Stub_Factory::create( 'LC_Version', [
            'info' => [
                'description' => 'Version management stub',
                'critical' => true
            ],
            'constants' => [
                'SCHEMA_VERSION' => 1
            ],
            'static_methods' => [
                'get_plugin_version' => '() { 
                    return LC_VERSION; 
                }',
                
                'get_data_version' => '() { 
                    $version = get_option( "lc_data_version", 0 );
                    LC_Logger::log( "system", "LC_Version stub: Current data version: " . $version, null, "debug" );
                    return $version;
                }',
                
                'update_data_version' => '( $version ) { 
                    update_option( "lc_data_version", $version ); 
                    LC_Logger::log( "system", "LC_Version stub: Updated data version to " . $version );
                    return true; 
                }',
                
                'needs_upgrade' => '() { 
                    $current = self::get_data_version();
                    $needs = $current < LC_MIN_DATA_VERSION;
                    if ( $needs ) {
                        LC_Logger::log( "warning", "LC_Version stub: Database upgrade needed", [
                            "current" => $current,
                            "required" => LC_MIN_DATA_VERSION
                        ] );
                    }
                    return $needs;
                }',
                
                'get_upgrade_path' => '() { 
                    LC_Logger::log( "warning", "LC_Version stub: No upgrade path available (stub)" );
                    return []; 
                }',
                
                'run_upgrades' => '() { 
                    LC_Logger::log( "error", "LC_Version stub: Cannot run database upgrades with stub" );
                    return [ 
                        "success" => false, 
                        "message" => "Cannot run database upgrades with stub class",
                        "action" => "Check includes/class-lc-version.php file"
                    ]; 
                }',
                
                'get_version_info' => '() { 
                    return [
                        "plugin_version" => LC_VERSION,
                        "data_version" => self::get_data_version(),
                        "min_data_version" => LC_MIN_DATA_VERSION,
                        "wp_version" => get_bloginfo( "version" ),
                        "php_version" => phpversion(),
                        "is_stub" => true,
                        "warning" => "Using LC_Version stub - limited functionality"
                    ]; 
                }'
            ]
        ] );
    }

    // ============================================================================
    // LC_DB (Critical - database operations)
    // ============================================================================
    if ( ! class_exists( 'LC_DB' ) ) {
        LC_Stub_Factory::create( 'LC_DB', [
            'info' => [
                'description' => 'Database management stub',
                'critical' => true,
                'warning' => 'Database operations will fail'
            ],
            'static_methods' => [
                'create_tables' => '() { 
                    LC_Logger::log( "critical", "LC_DB stub: CANNOT CREATE DATABASE TABLES", [
                        "action_required" => "Install includes/class-lc-db.php",
                        "plugin_state" => "Limited functionality"
                    ] );
                    return false; 
                }',
                
                'upgrade_if_needed' => '() { 
                    LC_Logger::log( "warning", "LC_DB stub: Cannot check/run database upgrades" );
                    return false; 
                }',
                
                'test_connection' => '() { 
                    LC_Logger::log( "debug", "LC_DB stub: Database connection test unavailable" );
                    return false; 
                }',
                
                'get_table_info' => '() { 
                    LC_Logger::log( "warning", "LC_DB stub: No table information available" );
                    return [ 
                        "status" => "stub",
                        "message" => "Database class not loaded",
                        "tables" => []
                    ]; 
                }',
                
                'get_size_info' => '() { 
                    return []; 
                }',
                
                'repair_tables' => '() { 
                    LC_Logger::log( "error", "LC_DB stub: Cannot repair database tables" );
                    return [ 
                        "status" => "stub_error",
                        "message" => "Cannot repair tables with stub class",
                        "action" => "Load includes/class-lc-db.php"
                    ]; 
                }',
                
                'create_tables_safe' => '() { 
                    // Safe version that never throws
                    try {
                        return self::create_tables();
                    } catch ( Exception $e ) {
                        LC_Logger::log( "error", "LC_DB stub: Safe table creation failed", [
                            "error" => $e->getMessage()
                        ] );
                        return false;
                    }
                }'
            ]
        ] );
    }

    // ============================================================================
    // LC_Event
    // ============================================================================
    if ( ! class_exists( 'LC_Event' ) ) {
        LC_Stub_Factory::create( 'LC_Event', [
            'info' => [
                'description' => 'Universal Event model stub'
            ],
            'instance_methods' => [
                '__construct' => '() { 
                    $this->stub_warning = true;
                }',
                
                'validate' => '() { 
                    LC_Logger::log( "debug", "LC_Event stub: Validation called" );
                    return []; 
                }',
                
                'to_array' => '() { 
                    LC_Logger::log( "debug", "LC_Event stub: Converting to array" );
                    return [ 
                        "stub" => true,
                        "class" => "LC_Event",
                        "warning" => "Using stub - data may be incomplete"
                    ]; 
                }'
            ],
            'static_methods' => [
                'from_normalized' => '( $data ) { 
                    LC_Logger::log( "debug", "LC_Event stub: Creating event from normalized data", [
                        "data_keys" => array_keys( $data )
                    ] );
                    $event = new self();
                    $event->source_data = $data;
                    return $event;
                }'
            ]
        ] );
    }

    // ============================================================================
    // LC_Storage
    // ============================================================================
    if ( ! class_exists( 'LC_Storage' ) ) {
        LC_Stub_Factory::create( 'LC_Storage', [
            'info' => [
                'description' => 'Event storage stub - no persistence'
            ],
            'instance_methods' => [
                '__construct' => '() { 
                    LC_Logger::log( "warning", "LC_Storage stub: Created - data will not persist" );
                }',
                
                'store_event' => '( $event, $force_update = false ) { 
                    LC_Logger::log( "error", "LC_Storage stub: Cannot store events", [
                        "event_type" => is_object( $event ) ? get_class( $event ) : gettype( $event ),
                        "action" => "Load includes/class-lc-storage.php"
                    ] );
                    return 0; 
                }',
                
                'get_event' => '( $event_id ) { 
                    LC_Logger::log( "warning", "LC_Storage stub: Cannot retrieve events" );
                    return null; 
                }',
                
                'query_events' => '( $args = [] ) { 
                    LC_Logger::log( "warning", "LC_Storage stub: Cannot query events", [
                        "args" => $args
                    ] );
                    return [
                        "events" => [],
                        "total" => 0,
                        "pages" => 0,
                        "page" => $args["page"] ?? 1,
                        "warning" => "Using LC_Storage stub - no data available"
                    ]; 
                }'
            ]
        ] );
    }

    // ============================================================================
    // LC_Schema
    // ============================================================================
    if ( ! class_exists( 'LC_Schema' ) ) {
        LC_Stub_Factory::create( 'LC_Schema', [
            'info' => [
                'description' => 'Schema validation stub'
            ],
            'static_methods' => [
                'get_event_schema' => '() { 
                    LC_Logger::log( "warning", "LC_Schema stub: Returning empty schema" );
                    return []; 
                }',
                
                'validate_event' => '( $event ) { 
                    LC_Logger::log( "debug", "LC_Schema stub: Validation skipped (stub)" );
                    return []; 
                }',
                
                'get_rest_schema' => '() { 
                    return []; 
                }'
            ]
        ] );
    }

    // ============================================================================
    // LC_REST
    // ============================================================================
    if ( ! class_exists( 'LC_REST' ) ) {
        LC_Stub_Factory::create( 'LC_REST', [
            'info' => [
                'description' => 'REST API stub - no endpoints'
            ],
            'static_methods' => [
                'register_routes' => '() { 
                    LC_Logger::log( "warning", "LC_REST stub: No REST routes registered" );
                    // Still register a basic health endpoint
                    register_rest_route( "library-core/v" . LC_API_VERSION, "/health", [
                        "methods" => "GET",
                        "callback" => function() {
                            return [
                                "status" => "ok",
                                "plugin" => "Library Core",
                                "version" => LC_VERSION,
                                "stub" => true
                            ];
                        },
                        "permission_callback" => "__return_true"
                    ] );
                    return true;
                }'
            ]
        ] );
    }

    // ============================================================================
    // LC_Cron
    // ============================================================================
    if ( ! class_exists( 'LC_Cron' ) ) {
        LC_Stub_Factory::create( 'LC_Cron', [
            'info' => [
                'description' => 'Cron job management stub'
            ],
            'static_methods' => [
                'schedule_jobs' => '() { 
                    LC_Logger::log( "warning", "LC_Cron stub: No cron jobs scheduled" );
                    return true; 
                }',
                
                'clear_jobs' => '() { 
                    LC_Logger::log( "debug", "LC_Cron stub: No cron jobs to clear" );
                    return true; 
                }'
            ]
        ] );
    }

    // ============================================================================
    // LC_CPT
    // ============================================================================
    if ( ! class_exists( 'LC_CPT' ) ) {
        LC_Stub_Factory::create( 'LC_CPT', [
            'info' => [
                'description' => 'Custom Post Type stub'
            ],
            'static_methods' => [
                'register' => '() { 
                    LC_Logger::log( "info", "LC_CPT stub: No custom post types registered" );
                    return true; 
                }'
            ]
        ] );
    }

    // ============================================================================
    // LC_Registry
    // ============================================================================
    if ( ! class_exists( 'LC_Registry' ) ) {
        LC_Stub_Factory::create( 'LC_Registry', [
            'info' => [
                'description' => 'Event registry stub'
            ],
            'static_methods' => [
                'init' => '() { 
                    LC_Logger::log( "debug", "LC_Registry stub: Initialized (empty)" );
                    return true; 
                }',
                
                'get_sources' => '() { 
                    return []; 
                }',
                
                'register_event' => '( $event_id, $data ) { 
                    LC_Logger::log( "debug", "LC_Registry stub: Event registration simulated", [
                        "event_id" => $event_id
                    ] );
                    return true; 
                }'
            ]
        ] );
    }
}

// ============================================================================
// STUB HELPER FUNCTIONS
// ============================================================================

/**
 * Check if we're running with stub classes
 */
function lc_has_stub_classes() {
    $stubs = LC_Stub_Factory::get_created_stubs();
    return ! empty( $stubs );
}

/**
 * Get critical stub warnings
 */
function lc_get_critical_stubs() {
    $stubs = LC_Stub_Factory::get_created_stubs();
    $critical = [];
    
    $critical_stubs = ['LC_DB', 'LC_Version'];
    foreach ( $critical_stubs as $stub ) {
        if ( in_array( $stub, $stubs ) ) {
            $critical[] = $stub;
        }
    }
    
    return $critical;
}

/**
 * Get stub status summary
 */
function lc_get_stub_status() {
    $stubs = LC_Stub_Factory::get_created_stubs();
    
    return [
        'total' => count( $stubs ),
        'list' => $stubs,
        'critical' => lc_get_critical_stubs(),
        'has_critical' => ! empty( lc_get_critical_stubs() ),
        'status' => empty( $stubs ) ? 'full' : ( count( $stubs ) > 5 ? 'degraded' : 'partial' )
    ];
}