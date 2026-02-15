<?php
/**
 * Plugin Name: Library Core old
 * Description: Canonical data layer for civic documents - ingestion, normalization, versioning, and REST API
 * Version: 2.0.0
 * Author: GlassGovernment.org
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * 
 * This is infrastructure. Changes must maintain backward compatibility.
 * See docs/API.md for contract specifications.
 * See docs/MAINTENANCE.md for version bump policy.
 */

// ============================================================================
// SECURITY CHECK
// ============================================================================
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ============================================================================
// CONSTANTS
// ============================================================================
define( 'LC_VERSION', '2.0.0' );
define( 'LC_API_VERSION', 1 );
define( 'LC_PATH', plugin_dir_path( __FILE__ ) );
define( 'LC_URL', plugin_dir_url( __FILE__ ) );
define( 'LC_MIN_DATA_VERSION', 1 );
define( 'LC_LOG_PREFIX', '[Library Core]' );

// ============================================================================
// GLOBAL STATE - Track plugin status
// ============================================================================
global $lc_plugin_state;
$lc_plugin_state = [
    'files' => [
        'loaded' => [],
        'stubs' => [],
        'missing' => [],
        'errors' => []
    ],
    'classes' => [
        'stubs' => [],
        'real' => []
    ],
    'start_time' => microtime( true ),
    'memory_start' => memory_get_usage( true )
];

// ============================================================================
// CORE LOGGING SYSTEM (Always available - no dependencies)
// ============================================================================
if ( ! class_exists( 'LC_Logger' ) ) {
    class LC_Logger {
        private static $initialized = false;
        private static $log_dir;
        private static $log_file;
        private static $log_levels = ['debug', 'info', 'warning', 'error', 'critical'];
        private static $current_level = 'info';
        
        /**
         * Initialize logging system
         */
        public static function init() {
            if ( self::$initialized ) {
                return;
            }
            
            // Set log level from constant or default
            if ( defined( 'LC_LOG_LEVEL' ) && in_array( LC_LOG_LEVEL, self::$log_levels ) ) {
                self::$current_level = LC_LOG_LEVEL;
            }
            
            // Setup log directory
            $upload_dir = wp_upload_dir();
            self::$log_dir = $upload_dir['basedir'] . '/library-core/logs/';
            
            if ( ! file_exists( self::$log_dir ) ) {
                if ( ! wp_mkdir_p( self::$log_dir ) ) {
                    error_log( LC_LOG_PREFIX . ' Failed to create log directory: ' . self::$log_dir );
                    self::$log_dir = null;
                    self::$initialized = true;
                    return;
                }
                
                // Add protection
                $htaccess = self::$log_dir . '.htaccess';
                if ( ! file_exists( $htaccess ) ) {
                    @file_put_contents( $htaccess, "Order deny,allow\nDeny from all\n" );
                }
            }
            
            self::$log_file = self::$log_dir . 'library-core-' . date( 'Y-m' ) . '.log';
            self::$initialized = true;
            
            self::log( 'system', 'Logger initialized', [
                'log_level' => self::$current_level,
                'log_file' => self::$log_file,
                'php_version' => phpversion(),
                'wp_version' => get_bloginfo( 'version' )
            ], 'debug' );
        }
        
        /**
         * Log a message
         */
        public static function log( $category, $message, $data = null, $level = 'info' ) {
            self::init();
            
            // Check log level
            $level_index = array_search( $level, self::$log_levels );
            $current_index = array_search( self::$current_level, self::$log_levels );
            
            if ( $level_index < $current_index ) {
                return true; // Skip lower priority logs
            }
            
            $log_entry = [
                'timestamp'     => date( 'c' ),
                'category'      => sanitize_key( $category ),
                'level'         => $level,
                'message'       => wp_strip_all_tags( $message ),
                'data'          => $data,
                'memory'        => memory_get_usage( true ),
                'peak_memory'   => memory_get_peak_usage( true ),
                'wp_user'       => get_current_user_id(),
                'request_uri'   => $_SERVER['REQUEST_URI'] ?? '',
                'pid'           => getmypid()
            ];
            
            $log_line = json_encode( $log_entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . PHP_EOL;
            
            // Write to file
            $file_result = true;
            if ( self::$log_file && is_writable( dirname( self::$log_file ) ) ) {
                $file_result = @file_put_contents( self::$log_file, $log_line, FILE_APPEND | LOCK_EX ) !== false;
            }
            
            // Always log to PHP error log for critical/error levels
            if ( in_array( $level, ['error', 'critical'] ) ) {
                error_log( LC_LOG_PREFIX . " [$level] $category: $message" );
                if ( $data ) {
                    error_log( LC_LOG_PREFIX . ' Data: ' . json_encode( $data ) );
                }
            }
            
            return $file_result;
        }
        
        /**
         * Get recent logs
         */
        public static function get_recent_logs( $limit = 100, $level = null ) {
            self::init();
            
            $logs = [];
            if ( ! self::$log_file || ! file_exists( self::$log_file ) ) {
                return $logs;
            }
            
            $lines = @file( self::$log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
            if ( ! $lines ) {
                return $logs;
            }
            
            $lines = array_slice( $lines, -$limit );
            
            foreach ( $lines as $line ) {
                $log = json_decode( $line, true );
                if ( $log && ( ! $level || $log['level'] === $level ) ) {
                    $logs[] = $log;
                }
            }
            
            return array_reverse( $logs );
        }
        
        /**
         * Clear logs
         */
        public static function clear_logs() {
            self::init();
            
            if ( self::$log_file && file_exists( self::$log_file ) ) {
                @unlink( self::$log_file );
            }
            
            // Clear old logs (> 30 days)
            $files = glob( self::$log_dir . '*.log' );
            $cutoff = time() - ( 30 * 24 * 60 * 60 );
            
            foreach ( $files as $file ) {
                if ( filemtime( $file ) < $cutoff ) {
                    @unlink( $file );
                }
            }
            
            return true;
        }
        
        /**
         * Get log statistics
         */
        public static function get_stats() {
            self::init();
            
            return [
                'log_file'      => self::$log_file,
                'exists'        => file_exists( self::$log_file ),
                'size'          => file_exists( self::$log_file ) ? filesize( self::$log_file ) : 0,
                'writable'      => is_writable( self::$log_dir ),
                'log_level'     => self::$current_level,
                'initialized'   => self::$initialized
            ];
        }
        
        /**
         * Log file operations
         */
        public static function log_file_operation( $operation, $file, $status, $details = null ) {
            global $lc_plugin_state;
            
            $lc_plugin_state['files'][$status][] = $file;
            
            return self::log( 'filesystem', $operation . ' ' . $file, [
                'file' => $file,
                'status' => $status,
                'details' => $details,
                'backtrace' => debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 3 )
            ], $status === 'errors' ? 'warning' : 'debug' );
        }
        
        /**
         * Log class operations
         */
        public static function log_class_operation( $operation, $class, $type, $details = null ) {
            global $lc_plugin_state;
            
            $lc_plugin_state['classes'][$type][] = $class;
            
            return self::log( 'classes', $operation . ' ' . $class, [
                'class' => $class,
                'type' => $type,
                'details' => $details
            ], 'debug' );
        }
    }
}

// Initialize logger immediately
LC_Logger::init();

// ============================================================================
// FILE LOADER WITH COMPREHENSIVE LOGGING
// ============================================================================
function lc_load_file( $file ) {
    $path = LC_PATH . 'includes/' . $file;
    
    // Check file exists
    if ( ! file_exists( $path ) ) {
        LC_Logger::log_file_operation( 'Missing', $file, 'missing', 'File not found' );
        return false;
    }
    
    // Check readability
    if ( ! is_readable( $path ) ) {
        LC_Logger::log_file_operation( 'Unreadable', $file, 'errors', 'Permission denied' );
        return false;
    }
    
    // Check file size
    $size = filesize( $path );
    if ( $size === 0 ) {
        LC_Logger::log_file_operation( 'Empty', $file, 'errors', 'File is 0 bytes' );
        return false;
    }
    
    // FIXED: Optional syntax checking - non-blocking if unavailable
    $syntax_check = lc_check_php_syntax( $path );
    if ( $syntax_check === false ) {
        // Syntax check unavailable - log warning once and continue
        static $syntax_check_warned = false;
        if ( ! $syntax_check_warned ) {
            LC_Logger::log( 'warning', 'PHP syntax checking unavailable - files will load without pre-validation', [
                'reason' => 'shell_exec disabled or PHP CLI unavailable'
            ] );
            $syntax_check_warned = true;
        }
    } elseif ( $syntax_check !== true ) {
        // Actual syntax error detected
        LC_Logger::log_file_operation( 'Syntax error', $file, 'errors', $syntax_check );
        return false;
    }
    
    // Try to load the file
    try {
        require_once $path;
        LC_Logger::log_file_operation( 'Loaded', $file, 'loaded', [
            'size' => $size,
            'md5' => md5_file( $path )
        ] );
        return true;
    } catch ( Exception $e ) {
        LC_Logger::log_file_operation( 'Load failed', $file, 'errors', [
            'exception' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ] );
        return false;
    }
}

// FIXED: Safe optional syntax checking
if ( ! function_exists( 'lc_check_php_syntax' ) ) {
    /**
     * Check PHP syntax if possible, return false if checking unavailable
     * 
     * @param string $filename Path to PHP file
     * @return bool|string true if valid, string with error if invalid, false if checking unavailable
     */
    function lc_check_php_syntax( $filename ) {
        // Check if shell_exec is available
        if ( ! function_exists( 'shell_exec' ) ) {
            return false; // Checking unavailable
        }
        
        // Check if shell_exec is disabled
        $disabled = explode( ',', ini_get( 'disable_functions' ) );
        if ( in_array( 'shell_exec', array_map( 'trim', $disabled ) ) ) {
            return false; // Checking unavailable
        }
        
        // Try to check syntax
        $output = @shell_exec( 'php -l ' . escapeshellarg( $filename ) . ' 2>&1' );
        
        // If shell_exec returns null, it's disabled or failed
        if ( $output === null ) {
            return false; // Checking unavailable
        }
        
        // Parse output
        if ( strpos( $output, 'No syntax errors detected' ) !== false ) {
            return true; // Valid syntax
        }
        
        return $output; // Syntax error message
    }
}


// ============================================================================
// STUB FACTORY SYSTEM
// ============================================================================
class LC_Stub_Factory {
    private static $stubs_created = [];
    
    /**
     * Create a stub class
     */
    public static function create( $class_name, $config ) {
        if ( class_exists( $class_name ) ) {
            return false;
        }
        
        $stub_code = "class $class_name {\n";
        $stub_code .= "    private static \$is_stub = true;\n";
        $stub_code .= "    private static \$stub_info = " . var_export( $config['info'] ?? [], true ) . ";\n\n";
        
        // Add constants if defined
        if ( isset( $config['constants'] ) ) {
            foreach ( $config['constants'] as $name => $value ) {
                $stub_code .= "    const $name = " . var_export( $value, true ) . ";\n";
            }
            $stub_code .= "\n";
        }
        
        // Add static methods
        if ( isset( $config['static_methods'] ) ) {
            foreach ( $config['static_methods'] as $method => $implementation ) {
                $stub_code .= "    public static function $method" . $implementation . "\n\n";
            }
        }
        
        // Add instance methods
        if ( isset( $config['instance_methods'] ) ) {
            foreach ( $config['instance_methods'] as $method => $implementation ) {
                $stub_code .= "    public function $method" . $implementation . "\n\n";
            }
        }
        
        // Add helper methods
        $stub_code .= "    public static function is_stub() {\n";
        $stub_code .= "        return self::\$is_stub;\n";
        $stub_code .= "    }\n\n";
        
        $stub_code .= "    public static function get_stub_info() {\n";
        $stub_code .= "        return self::\$stub_info;\n";
        $stub_code .= "    }\n";
        
        $stub_code .= "}\n";
        
        // Evaluate the stub
        try {
            eval( $stub_code );
            
            self::$stubs_created[] = $class_name;
            LC_Logger::log_class_operation( 'Created stub', $class_name, 'stubs', [
                'methods' => array_merge(
                    array_keys( $config['static_methods'] ?? [] ),
                    array_keys( $config['instance_methods'] ?? [] )
                ),
                'info' => $config['info'] ?? []
            ] );
            
            return true;
        } catch ( ParseError $e ) {
            LC_Logger::log( 'error', "Failed to create stub for $class_name", [
                'error' => $e->getMessage(),
                'code' => $stub_code
            ] );
            return false;
        }
    }
    
    /**
     * Get all created stubs
     */
    public static function get_created_stubs() {
        return self::$stubs_created;
    }
}

// ============================================================================
// CORE STUB DEFINITIONS
// ============================================================================

// LC_Error (legacy compatibility - uses LC_Logger)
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

// LC_Version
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

// LC_DB (Critical - database operations)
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

// LC_Event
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

// LC_Storage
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

// LC_Schema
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

// LC_REST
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

// LC_Cron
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

// LC_CPT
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

// LC_Registry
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

// ============================================================================
// LOAD REAL FILES (override stubs if available)
// ============================================================================

LC_Logger::log( 'system', 'Starting file loading process', [
    'plugin_path' => LC_PATH,
    'includes_path' => LC_PATH . 'includes/'
], 'debug' );

$files_to_load = [
    // Core infrastructure
    'class-lc-error.php'     => ['priority' => 10, 'critical' => false],
    'class-lc-version.php'   => ['priority' => 10, 'critical' => true],
    'lc-utils.php'           => ['priority' => 20, 'critical' => false],
    'class-lc-schema.php'    => ['priority' => 20, 'critical' => false],
    'class-lc-db.php'        => ['priority' => 5, 'critical' => true],  // High priority - needed early
    'class-lc_registry.php'  => ['priority' => 30, 'critical' => false],
    
    // Data layer
    'class-lc-event.php'     => ['priority' => 40, 'critical' => false],
    'lc-cpt.php'             => ['priority' => 50, 'critical' => false],
    'class-lc-storage.php'   => ['priority' => 40, 'critical' => false],
    'lc-ingestor.php'        => ['priority' => 60, 'critical' => false],
    'lc-normalizer.php'      => ['priority' => 60, 'critical' => false],
    
    // API & Tasks
    'lc-rest.php'            => ['priority' => 70, 'critical' => false],
    'lc-cron.php'            => ['priority' => 70, 'critical' => false],
    
    // Admin & UI
    'lc-admin.php'           => ['priority' => 80, 'critical' => false],
    'lc-shortcode.php'       => ['priority' => 90, 'critical' => false]
];

// Sort by priority
uasort( $files_to_load, function( $a, $b ) {
    return $a['priority'] <=> $b['priority'];
} );

foreach ( $files_to_load as $file => $info ) {
    $loaded = lc_load_file( $file );
    
    if ( ! $loaded && $info['critical'] ) {
        LC_Logger::log( 'critical', "Critical file failed to load: $file", [
            'plugin_state' => 'Limited functionality',
            'action_required' => 'Check file permissions and syntax'
        ] );
    }
}

// ============================================================================
// PLUGIN STATUS REPORT
// ============================================================================
add_action( 'init', function() {
    global $lc_plugin_state, $lc_loaded_files;
    
    $loaded_count = count( $lc_plugin_state['files']['loaded'] );
    $stub_count = count( LC_Stub_Factory::get_created_stubs() );
    $missing_count = count( $lc_plugin_state['files']['missing'] );
    $error_count = count( $lc_plugin_state['files']['errors'] );
    
    $load_time = microtime( true ) - $lc_plugin_state['start_time'];
    $memory_used = memory_get_usage( true ) - $lc_plugin_state['memory_start'];
    
    LC_Logger::log( 'system', 'Plugin initialization complete', [
        'performance' => [
            'load_time_ms' => round( $load_time * 1000, 2 ),
            'memory_used_kb' => round( $memory_used / 1024, 2 ),
            'peak_memory_kb' => round( memory_get_peak_usage( true ) / 1024, 2 )
        ],
        'files' => [
            'loaded' => $loaded_count,
            'stubs' => $stub_count,
            'missing' => $missing_count,
            'errors' => $error_count
        ],
        'status' => $stub_count > 5 ? 'degraded' : 'healthy',
        'stub_classes' => LC_Stub_Factory::get_created_stubs()
    ], 'info' );
    
    // Admin warning if many stubs
    if ( $stub_count > 3 && is_admin() && current_user_can( 'manage_options' ) ) {
        add_action( 'admin_notices', function() use ( $stub_count, $missing_count ) {
            ?>
            <div class="notice notice-warning">
                <h3>Library Core: Running with Limited Functionality</h3>
                <p>The plugin is using <?php echo $stub_count; ?> stub classes because <?php echo $missing_count; ?> files could not be loaded.</p>
                <p>Core data operations may not work properly.</p>
                <p>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=library-core-status' ) ); ?>" class="button button-primary">
                        View Status Details
                    </a>
                    <a href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>" class="button">
                        Manage Plugins
                    </a>
                </p>
            </div>
            <?php
        } );
    }
}, 9999 ); // Run last

// ============================================================================
// ADMIN STATUS PAGE
// ============================================================================
if ( is_admin() ) {
    add_action( 'admin_menu', function() {
        add_menu_page(
            'Library Core',
            'Library Core',
            'manage_options',
            'library-core',
            function() {
                global $lc_plugin_state;
                $stubs = LC_Stub_Factory::get_created_stubs();
            },
            'dashicons-database',
            30
        );
        
        // Add status submenu
        add_submenu_page(
            'library-core',
            'Status',
            'Status',
            'manage_options',
            'library-core-status',
            function() {
                // Detailed status page
                include __FILE__; // This file handles it
            }
        );
    } );
}

// ============================================================================
// PLUGIN LIFECYCLE HOOKS (Always work)
// ============================================================================
register_activation_hook( __FILE__, 'lc_activate' );
register_deactivation_hook( __FILE__, 'lc_deactivate' );
register_uninstall_hook( __FILE__, 'lc_uninstall' );

function lc_activate() {
    LC_Logger::log( 'system', 'Plugin activation started', [
        'version' => LC_VERSION,
        'wp_version' => get_bloginfo( 'version' ),
        'php_version' => phpversion()
    ] );
    
    // Always update version options
    update_option( 'lc_data_version', LC_MIN_DATA_VERSION );
    update_option( 'lc_plugin_version', LC_VERSION );
    update_option( 'lc_activated_at', time() );
    
    // Try to create tables if DB class exists (real or stub)
    if ( class_exists( 'LC_DB' ) ) {
        try {
            $result = LC_DB::create_tables_safe();
            LC_Logger::log( 'system', 'Database table creation attempted', [
                'success' => $result,
                'class_type' => LC_DB::is_stub() ? 'stub' : 'real'
            ] );
        } catch ( Exception $e ) {
            LC_Logger::log( 'error', 'Database setup had issues', [
                'error' => $e->getMessage(),
                'plugin_state' => 'Active but database may need setup'
            ] );
        }
    }
    
    // Setup cron jobs
    if ( class_exists( 'LC_Cron' ) ) {
        LC_Cron::schedule_jobs();
    }
    
    // Register CPT if available
    if ( class_exists( 'LC_CPT' ) ) {
        LC_CPT::register();
    }
    
    flush_rewrite_rules();
    
    // Set transient for welcome notice
    set_transient( 'lc_show_welcome', true, 30 );
    
    LC_Logger::log( 'system', 'Plugin activation completed', [
        'status' => 'success',
        'next_action' => 'Configure plugin settings'
    ] );
}

function lc_deactivate() {
    LC_Logger::log( 'system', 'Plugin deactivation started' );
    
    if ( class_exists( 'LC_Cron' ) ) {
        LC_Cron::clear_jobs();
    }
    
    flush_rewrite_rules();
    
    LC_Logger::log( 'system', 'Plugin deactivated' );
}

function lc_uninstall() {
    LC_Logger::log( 'system', 'Plugin uninstall started' );
    
    // Remove options
    delete_option( 'lc_data_version' );
    delete_option( 'lc_plugin_version' );
    delete_option( 'lc_db_version' );
    delete_option( 'lc_activated_at' );
    
    // Clear transients
    global $wpdb;
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_lc_%'" );
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_lc_%'" );
    
    LC_Logger::log( 'system', 'Plugin uninstalled' );
}

// ============================================================================
// ADMIN STATUS PAGE
// ============================================================================
if ( is_admin() ) {
    add_action( 'admin_menu', function() {
        add_menu_page(
            'Library Core',
            'Library Core',
            'manage_options',
            'library-core',
            'lc_render_admin_status_page', // FIXED: Use function name instead of inline
            'dashicons-database',
            30
        );
        
        // Add status submenu
        add_submenu_page(
            'library-core',
            'Status',
            'Status',
            'manage_options',
            'library-core-status',
            'lc_render_admin_status_page' // FIXED: Use same function, not include __FILE__
        );
    } );
}

// FIXED: Separate rendering function that includes the status page
if ( ! function_exists( 'lc_render_admin_status_page' ) ) {
    function lc_render_admin_status_page() {
        $status_page = LC_PATH . 'includes/admin-status-page.php';
        
        // Safety check
        if ( ! file_exists( $status_page ) ) {
            echo '<div class="wrap"><h1>Library Core Status</h1>';
            echo '<div class="notice notice-error"><p>Status page file not found.</p></div>';
            echo '</div>';
            return;
        }
        
        // Include the status page (does not re-execute plugin)
        include $status_page;
    }
}

// ============================================================================
// UPGRADE NOTICE SYSTEM
// ============================================================================
add_action( 'plugins_loaded', function() {
    if ( class_exists( 'LC_Version' ) && LC_Version::needs_upgrade() ) {
        add_action( 'admin_notices', function() {
            ?>
            <div class="notice notice-info">
                <p><strong>Library Core:</strong> Database upgrade available. 
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=library-core' ) ); ?>">View Details</a></p>
            </div>
            <?php
        } );
    }
} );

// ============================================================================
// INITIALIZATION
// ============================================================================
add_action( 'init', function() {
    // Set up error handling
    if ( class_exists( 'LC_Error' ) ) {
        LC_Error::init();
    }
    
    // Check for upgrades
    if ( class_exists( 'LC_DB' ) ) {
        LC_DB::upgrade_if_needed();
    }
    
    // Initialize registry
    if ( class_exists( 'LC_Registry' ) ) {
        LC_Registry::init();
    }
    
    // Register CPT
    if ( class_exists( 'LC_CPT' ) ) {
        LC_CPT::register();
    }
    
    // Load translations
    load_plugin_textdomain( 'library-core', false, dirname( plugin_basename( __FILE__ ) ) . '/languages/' );
}, 5 );

// REST API
add_action( 'rest_api_init', function() {
    if ( class_exists( 'LC_REST' ) ) {
        LC_REST::register_routes();
    }
} );

// ============================================================================
// WELCOME NOTICE
// ============================================================================
add_action( 'admin_notices', function() {
    if ( get_transient( 'lc_show_welcome' ) ) {
        delete_transient( 'lc_show_welcome' );
        ?>
        <div class="notice notice-success is-dismissible">
            <p><strong>Welcome to Library Core v<?php echo LC_VERSION; ?>!</strong> The plugin infrastructure is now active.</p>
            <p><a href="<?php echo esc_url( admin_url( 'admin.php?page=library-core' ) ); ?>">Go to Dashboard</a> to check status and configure.</p>
        </div>
        <?php
    }
} );

// ============================================================================
// SITE HEALTH INTEGRATION
// ============================================================================
add_filter( 'site_status_tests', function( $tests ) {
    $tests['direct']['library_core_health'] = [
        'label' => __( 'Library Core Health', 'library-core' ),
        'test'  => function() {
            global $lc_plugin_state;
            $stubs = LC_Stub_Factory::get_created_stubs();
            
            if ( empty( $stubs ) ) {
                return [
                    'label'       => __( 'Library Core is fully loaded', 'library-core' ),
                    'status'      => 'good',
                    'badge'       => ['label' => __( 'Library Core', 'library-core' ), 'color' => 'blue'],
                    'description' => sprintf(
                        '<p>Version %s with all files loaded successfully.</p>',
                        LC_VERSION
                    ),
                    'actions'     => '',
                    'test'        => 'library_core_health'
                ];
            }
            
            $stub_count = count( $stubs );
            
            if ( $stub_count <= 2 ) {
                $status = 'good';
                $label = __( 'Library Core is mostly loaded', 'library-core' );
                $description = sprintf(
                    '<p>Version %s with %d optional components using fallback stubs.</p>',
                    LC_VERSION,
                    $stub_count
                );
            } elseif ( $stub_count <= 5 ) {
                $status = 'recommended';
                $label = __( 'Library Core has some missing components', 'library-core' );
                $description = sprintf(
                    '<p>Version %s with %d components using fallback stubs. Some features may be limited.</p>',
                    LC_VERSION,
                    $stub_count
                );
            } else {
                $status = 'critical';
                $label = __( 'Library Core has critical missing components', 'library-core' );
                $description = sprintf(
                    '<p>Version %s with %d components using fallback stubs. Core functionality is limited.</p>',
                    LC_VERSION,
                    $stub_count
                );
            }
            
            return [
                'label'       => $label,
                'status'      => $status,
                'badge'       => ['label' => __( 'Library Core', 'library-core' ), 'color' => 'blue'],
                'description' => $description . '<p>Stub classes: ' . implode( ', ', $stubs ) . '</p>',
                'actions'     => sprintf(
                    '<a href="%s">%s</a>',
                    admin_url( 'admin.php?page=library-core-status' ),
                    __( 'View detailed status', 'library-core' )
                ),
                'test'        => 'library_core_health'
            ];
        }
    ];
    
    return $tests;
} );

// ============================================================================
// FINAL READY MESSAGE
// ============================================================================
add_action( 'plugins_loaded', function() {
    LC_Logger::log( 'info', 'Library Core plugin infrastructure ready', [
        'version' => LC_VERSION,
        'status' => 'operational',
        'note' => 'Stubs provide fallback functionality for missing components'
    ] );
}, 999 );