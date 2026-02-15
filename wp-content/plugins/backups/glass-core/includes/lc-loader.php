<?php
/**
 * File loader system for Library Core
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Load a file with comprehensive checks
 */
function lc_load_file( $file ) {
    $base_dir = LC_PATH . 'includes/';
    
    // Validate file path
    $real_path = lc_validate_file_path( $file, $base_dir );
    if ( $real_path === false ) {
        LC_Logger::log_file_operation( 'Invalid path', $file, LC_STATUS_ERROR, 'Path validation failed' );
        return false;
    }
    
    // Check file exists
    if ( ! file_exists( $real_path ) ) {
        LC_Logger::log_file_operation( 'Missing', $file, LC_STATUS_MISSING, 'File not found' );
        return false;
    }
    
    // Check readability
    if ( ! is_readable( $real_path ) ) {
        LC_Logger::log_file_operation( 'Unreadable', $file, LC_STATUS_ERROR, 'Permission denied' );
        return false;
    }
    
    // Check file size
    $size = filesize( $real_path );
    if ( $size === 0 ) {
        LC_Logger::log_file_operation( 'Empty', $file, LC_STATUS_ERROR, 'File is 0 bytes' );
        return false;
    }
    
    // Check for PHP syntax errors
    $syntax_check = lc_check_php_syntax( $real_path );
    if ( $syntax_check !== true ) {
        LC_Logger::log_file_operation( 'Syntax error', $file, LC_STATUS_ERROR, $syntax_check );
        return false;
    }
    
    // Cache syntax check result for performance
    $file_hash = md5_file( $real_path );
    $cache_key = 'lc_syntax_' . $file_hash;
    $cached = get_transient( $cache_key );
    
    if ( $cached === false ) {
        // First time checking or cache expired
        set_transient( $cache_key, $syntax_check === true ? 'valid' : 'invalid', DAY_IN_SECONDS );
    }
    
    // Try to load the file
    try {
        require_once $real_path;
        LC_Logger::log_file_operation( 'Loaded', $file, LC_STATUS_LOADED, [
            'size' => $size,
            'md5' => $file_hash,
            'path' => $real_path
        ] );
        return true;
    } catch ( Exception $e ) {
        LC_Logger::log_file_operation( 'Load failed', $file, LC_STATUS_ERROR, [
            'exception' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ] );
        return false;
    }
}

/**
 * Load stub definitions
 */
require_once LC_PATH . 'includes/lc-stubs.php';

// Load real files in order
$files_to_load = [
    // Core infrastructure
    'class-lc-error.php'     => ['priority' => 10, 'critical' => false],
    'class-lc-version.php'   => ['priority' => 10, 'critical' => true],
    'lc-utils.php'           => ['priority' => 20, 'critical' => false],
    'class-lc-schema.php'    => ['priority' => 20, 'critical' => false],
    'class-lc-db.php'        => ['priority' => 5, 'critical' => true],
    'class-lc-registry.php'  => ['priority' => 30, 'critical' => false],
    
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
        LC_Logger::log( LC_LOG_CRITICAL, "Critical file failed to load: $file", [
            'plugin_state' => 'Limited functionality',
            'action_required' => 'Check file permissions and syntax'
        ] );
    }
}

// Create stubs for any missing classes
lc_create_stubs();

// Plugin status report
add_action( 'init', 'lc_plugin_status_report', 9999 );
function lc_plugin_status_report() {
    global $lc_plugin_state;
    
    $loaded_count = count( $lc_plugin_state['files'][LC_STATUS_LOADED] );
    $stub_count = count( LC_Stub_Factory::get_created_stubs() );
    $missing_count = count( $lc_plugin_state['files'][LC_STATUS_MISSING] );
    $error_count = count( $lc_plugin_state['files'][LC_STATUS_ERROR] );
    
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
    ], LC_LOG_INFO );
    
    // Admin warning if many stubs
    if ( $stub_count > 3 && is_admin() && current_user_can( 'manage_options' ) ) {
        add_action( 'admin_notices', 'lc_admin_stub_warning' );
    }
}

function lc_admin_stub_warning() {
    global $lc_plugin_state;
    $stub_count = count( LC_Stub_Factory::get_created_stubs() );
    $missing_count = count( $lc_plugin_state['files'][LC_STATUS_MISSING] );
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
}