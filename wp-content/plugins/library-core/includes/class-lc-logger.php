<?php
/**
 * Logger class for Library Core
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/*
|--------------------------------------------------------------------------
| FATAL-SAFETY CONSTANT FALLBACKS
|--------------------------------------------------------------------------
| These MUST exist before the class is parsed.
| Do not assume Library Core bootstrap succeeded.
*/
if ( ! defined( 'LC_LOG_DEBUG' ) )    define( 'LC_LOG_DEBUG', 'debug' );
if ( ! defined( 'LC_LOG_INFO' ) )     define( 'LC_LOG_INFO', 'info' );
if ( ! defined( 'LC_LOG_WARNING' ) )  define( 'LC_LOG_WARNING', 'warning' );
if ( ! defined( 'LC_LOG_ERROR' ) )    define( 'LC_LOG_ERROR', 'error' );
if ( ! defined( 'LC_LOG_CRITICAL' ) ) define( 'LC_LOG_CRITICAL', 'critical' );
if ( ! defined( 'LC_LOG_PREFIX' ) )   define( 'LC_LOG_PREFIX', '[Library Core]' );

if ( ! defined( 'LC_STATUS_ERROR' ) ) define( 'LC_STATUS_ERROR', 'errors' );

if ( ! class_exists( 'LC_Logger' ) ) {

class LC_Logger {

    private static bool $initialized = false;
    private static ?string $log_dir = null;
    private static ?string $log_file = null;

    private static array $log_levels = [
        'debug',
        'info',
        'warning',
        'error',
        'critical',
    ];

    private static string $current_level = 'info';
    private static array $log_cache = [];
    private static int $cache_size = 100;

    /**
     * Initialize logging system
     */
    public static function init(): void {
        if ( self::$initialized ) {
            return;
        }

        // Set log level from constant if valid
        if ( defined( 'LC_LOG_LEVEL' ) && in_array( LC_LOG_LEVEL, self::$log_levels, true ) ) {
            self::$current_level = LC_LOG_LEVEL;
        }

        // Setup log directory
        $upload_dir = wp_upload_dir();
        self::$log_dir = trailingslashit( $upload_dir['basedir'] ) . 'library-core/logs/';

        if ( ! file_exists( self::$log_dir ) ) {
            if ( ! wp_mkdir_p( self::$log_dir ) ) {
                error_log( LC_LOG_PREFIX . ' Failed to create log directory: ' . self::$log_dir );
                self::$log_dir = null;
                self::$initialized = true;
                return;
            }
        }

        // Protect directory
        global $wp_filesystem;
        if ( ! $wp_filesystem ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }

        if ( $wp_filesystem && self::$log_dir ) {
            $htaccess = self::$log_dir . '.htaccess';
            if ( ! $wp_filesystem->exists( $htaccess ) ) {
                $wp_filesystem->put_contents( $htaccess, "Order deny,allow\nDeny from all\n" );
            }

            $index = self::$log_dir . 'index.html';
            if ( ! $wp_filesystem->exists( $index ) ) {
                $wp_filesystem->put_contents(
                    $index,
                    '<!DOCTYPE html><html><head><title>403</title></head><body>Forbidden</body></html>'
                );
            }
        }

        self::$log_file = self::$log_dir
            ? self::$log_dir . 'library-core-' . date( 'Y-m' ) . '.log'
            : null;

        self::$initialized = true;

        self::log(
            'system',
            'Logger initialized',
            [
                'level'      => self::$current_level,
                'log_file'  => self::$log_file,
                'php'       => PHP_VERSION,
                'wordpress' => get_bloginfo( 'version' ),
            ],
            LC_LOG_DEBUG
        );
    }

    /**
     * Log a message
     */
    public static function log(
        string $category,
        string $message,
        mixed $data = null,
        string $level = LC_LOG_INFO
    ): bool {

        self::init();

        $level_index   = array_search( $level, self::$log_levels, true );
        $current_index = array_search( self::$current_level, self::$log_levels, true );

        if ( $level_index === false || $level_index < $current_index ) {
            return true;
        }

        $entry = [
            'timestamp'   => date( 'c' ),
            'category'    => sanitize_key( $category ),
            'level'       => $level,
            'message'     => wp_strip_all_tags( $message ),
            'data'        => $data,
            'memory'      => memory_get_usage( true ),
            'peak_memory' => memory_get_peak_usage( true ),
            'user'        => get_current_user_id(),
            'uri'         => $_SERVER['REQUEST_URI'] ?? '',
            'pid'         => getmypid(),
        ];

        self::$log_cache[] = $entry;
        if ( count( self::$log_cache ) > self::$cache_size ) {
            array_shift( self::$log_cache );
        }

        $line = wp_json_encode( $entry, JSON_UNESCAPED_SLASHES ) . PHP_EOL;
        $written = true;

        if ( self::$log_file ) {
            if ( is_writable( dirname( self::$log_file ) ) ) {
                $written = @file_put_contents(
                    self::$log_file,
                    $line,
                    FILE_APPEND | LOCK_EX
                ) !== false;
            }
        }

        if ( in_array( $level, [ LC_LOG_ERROR, LC_LOG_CRITICAL ], true ) ) {
            error_log( LC_LOG_PREFIX . " [$level] $category: $message" );
        }

        return $written;
    }

    /**
     * File operation logging (safe)
     */
    public static function log_file_operation(
        string $operation,
        string $file,
        string $status,
        mixed $details = null
    ): bool {
        global $lc_plugin_state;

        if ( isset( $lc_plugin_state['files'][ $status ] ) ) {
            $lc_plugin_state['files'][ $status ][] = $file;
        }

        return self::log(
            'filesystem',
            "$operation $file",
            compact( 'status', 'details' ),
            $status === LC_STATUS_ERROR ? LC_LOG_WARNING : LC_LOG_DEBUG
        );
    }

    /**
     * Get cached logs
     */
    public static function get_cached_logs(): array {
        return self::$log_cache;
    }
}

}
