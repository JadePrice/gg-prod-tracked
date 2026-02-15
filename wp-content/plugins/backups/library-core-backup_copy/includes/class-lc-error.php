<?php
/**
 * Error handling and logging for Library Core
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class LC_Error {
    
    private static $log_file;
    private static $log_dir;
    private static $initialized = false;
    
    /**
     * Initialize error logging
     */
    public static function init() {
        if ( self::$initialized ) {
            return;
        }
        
        $upload_dir = wp_upload_dir();
        self::$log_dir = $upload_dir['basedir'] . '/library-core/logs/';
        
        // Create log directory if it doesn't exist
        if ( ! file_exists( self::$log_dir ) ) {
            wp_mkdir_p( self::$log_dir );
            
            // Add .htaccess to protect logs
            self::protect_log_directory();
        }
        
        self::$log_file = self::$log_dir . 'library-core-' . date( 'Y-m' ) . '.log';
        self::$initialized = true;
        
        // Set error handler if debugging
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            set_error_handler( [ __CLASS__, 'error_handler' ] );
            set_exception_handler( [ __CLASS__, 'exception_handler' ] );
        }
    }
    
    /**
     * Protect log directory with .htaccess
     */
    private static function protect_log_directory() {
        $htaccess_file = self::$log_dir . '.htaccess';
        
        if ( ! file_exists( $htaccess_file ) ) {
            $content = "Order deny,allow\nDeny from all\n";
            file_put_contents( $htaccess_file, $content );
        }
    }
    
    /**
     * Custom error handler
     */
    public static function error_handler( $errno, $errstr, $errfile, $errline ) {
        // Don't execute if error reporting is disabled
        if ( ! ( error_reporting() & $errno ) ) {
            return false;
        }
        
        $error_types = [
            E_ERROR             => 'ERROR',
            E_WARNING           => 'WARNING',
            E_PARSE             => 'PARSE',
            E_NOTICE            => 'NOTICE',
            E_CORE_ERROR        => 'CORE_ERROR',
            E_CORE_WARNING      => 'CORE_WARNING',
            E_COMPILE_ERROR     => 'COMPILE_ERROR',
            E_COMPILE_WARNING   => 'COMPILE_WARNING',
            E_USER_ERROR        => 'USER_ERROR',
            E_USER_WARNING      => 'USER_WARNING',
            E_USER_NOTICE       => 'USER_NOTICE',
            E_STRICT            => 'STRICT',
            E_RECOVERABLE_ERROR => 'RECOVERABLE_ERROR',
            E_DEPRECATED        => 'DEPRECATED',
            E_USER_DEPRECATED   => 'USER_DEPRECATED',
        ];
        
        $type = $error_types[ $errno ] ?? 'UNKNOWN';
        
        $message = sprintf(
            "[%s] %s: %s in %s on line %d",
            date( 'Y-m-d H:i:s' ),
            $type,
            $errstr,
            $errfile,
            $errline
        );
        
        self::write_log( $message, 'error' );
        
        // Let WordPress handle it normally
        return false;
    }
    
    /**
     * Custom exception handler
     */
    public static function exception_handler( $exception ) {
        self::log( 'exception', $exception->getMessage(), [
            'file'    => $exception->getFile(),
            'line'    => $exception->getLine(),
            'trace'   => $exception->getTraceAsString(),
            'code'    => $exception->getCode(),
        ] );
        
        // Re-throw to let WordPress handle it
        throw $exception;
    }
    
    /**
     * Log a message
     */
    public static function log( $category, $message, $data = null ) {
        // Initialize if not already done
        if ( ! self::$initialized ) {
            self::init();
        }
        
        $log_entry = [
            'timestamp'     => date( 'c' ),
            'category'      => sanitize_key( $category ),
            'message'       => wp_strip_all_tags( $message ),
            'data'          => $data,
            'memory'        => memory_get_usage( true ),
            'peak_memory'   => memory_get_peak_usage( true ),
            'wp_user'       => get_current_user_id(),
            'request_uri'   => isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '',
        ];
        
        $log_line = json_encode( $log_entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        
        // Write to file
        $file_result = self::write_log( $log_line, $category );
        
        // Also write to WordPress debug log if enabled
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
            error_log( sprintf( '[LC %s] %s', $category, $message ) );
        }
        
        return $file_result;
    }
    
    /**
     * Write to log file
     */
    private static function write_log( $message, $level = 'info' ) {
        $file = self::$log_file;
        
        // Check if we can write to the file
        if ( file_exists( $file ) && ! is_writable( $file ) ) {
            return false;
        }
        
        // Rotate log if it's too large (> 10MB)
        if ( file_exists( $file ) && filesize( $file ) > 10 * 1024 * 1024 ) {
            $backup_file = str_replace( '.log', '-' . date( 'Y-m-d-His' ) . '.log', $file );
            
            if ( rename( $file, $backup_file ) ) {
                // Compress the old log
                if ( function_exists( 'gzcompress' ) ) {
                    $compressed = gzcompress( file_get_contents( $backup_file ) );
                    file_put_contents( $backup_file . '.gz', $compressed );
                    unlink( $backup_file );
                }
            }
        }
        
        // Create file if it doesn't exist
        if ( ! file_exists( $file ) ) {
            if ( ! touch( $file ) ) {
                return false;
            }
            chmod( $file, 0666 );
        }
        
        // Add newline and write
        $message .= PHP_EOL;
        return file_put_contents( $file, $message, FILE_APPEND | LOCK_EX ) !== false;
    }
    
    /**
     * Get recent logs
     */
    public static function get_recent_logs( $limit = 100 ) {
        // Initialize if not already done
        if ( ! self::$initialized ) {
            self::init();
        }
        
        $logs = [];
        $file = self::$log_file;
        
        if ( ! file_exists( $file ) ) {
            return $logs;
        }
        
        // Use SPLFileObject for efficient large file reading
        try {
            $file_obj = new SplFileObject( $file, 'r' );
            $file_obj->seek( PHP_INT_MAX ); // Move to end
            $total_lines = $file_obj->key();
            
            // Calculate start position
            $start_line = max( 0, $total_lines - $limit );
            $file_obj->seek( $start_line );
            
            while ( ! $file_obj->eof() && count( $logs ) < $limit ) {
                $line = $file_obj->current();
                $file_obj->next();
                
                if ( empty( trim( $line ) ) ) {
                    continue;
                }
                
                $log = json_decode( $line, true );
                if ( $log ) {
                    $logs[] = $log;
                } else {
                    // Handle plain text logs (backward compatibility)
                    $logs[] = [
                        'timestamp' => date( 'c' ),
                        'category'  => 'legacy',
                        'message'   => $line,
                        'data'      => null,
                    ];
                }
            }
            
        } catch ( Exception $e ) {
            // Fallback to file() if SPL fails
            $lines = file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
            if ( $lines ) {
                $lines = array_slice( $lines, -$limit );
                foreach ( $lines as $line ) {
                    $log = json_decode( $line, true );
                    if ( $log ) {
                        $logs[] = $log;
                    }
                }
            }
        }
        
        return array_reverse( $logs ); // Newest first
    }
    
    /**
     * Clear logs
     */
    public static function clear_logs() {
        // Initialize if not already done
        if ( ! self::$initialized ) {
            self::init();
        }
        
        // Clear current month's log
        if ( file_exists( self::$log_file ) ) {
            unlink( self::$log_file );
        }
        
        // Clear old log files (> 30 days)
        $files = glob( self::$log_dir . '*.log*' );
        $cutoff = time() - ( 30 * 24 * 60 * 60 );
        
        foreach ( $files as $file ) {
            if ( filemtime( $file ) < $cutoff ) {
                unlink( $file );
            }
        }
        
        // Also clear compressed logs
        $gz_files = glob( self::$log_dir . '*.gz' );
        foreach ( $gz_files as $file ) {
            if ( filemtime( $file ) < $cutoff ) {
                unlink( $file );
            }
        }
        
        return true;
    }
    
    /**
     * Get log statistics
     */
    public static function get_log_stats() {
        // Initialize if not already done
        if ( ! self::$initialized ) {
            self::init();
        }
        
        $stats = [
            'current_size'    => 0,
            'total_files'     => 0,
            'oldest_log'      => null,
            'newest_log'      => null,
        ];
        
        if ( file_exists( self::$log_file ) ) {
            $stats['current_size'] = filesize( self::$log_file );
        }
        
        // Get all log files
        $files = glob( self::$log_dir . '*.log*' );
        $stats['total_files'] = count( $files );
        
        // Find oldest and newest
        $timestamps = [];
        foreach ( $files as $file ) {
            $timestamps[] = filemtime( $file );
        }
        
        if ( ! empty( $timestamps ) ) {
            $stats['oldest_log'] = date( 'Y-m-d', min( $timestamps ) );
            $stats['newest_log'] = date( 'Y-m-d', max( $timestamps ) );
        }
        
        return $stats;
    }
    
    /**
     * Test logging functionality
     */
    public static function test_logging() {
        // Initialize if not already done
        if ( ! self::$initialized ) {
            self::init();
        }
        
        $test_message = 'Test log message at ' . date( 'Y-m-d H:i:s' );
        $result = self::log( 'test', $test_message, [ 'test' => true ] );
        
        if ( ! $result ) {
            return [
                'success' => false,
                'message' => __( 'Failed to write to log file', 'library-core' ),
                'log_dir' => self::$log_dir,
                'log_file' => self::$log_file,
            ];
        }
        
        // Verify the log was written
        $logs = self::get_recent_logs( 1 );
        $last_log = ! empty( $logs ) ? $logs[0] : null;
        
        $success = $last_log && 
                   isset( $last_log['message'] ) && 
                   strpos( $last_log['message'], 'Test log message' ) !== false;
        
        return [
            'success'     => $success,
            'message'     => $success ? __( 'Logging is working correctly', 'library-core' ) : __( 'Log was written but cannot be verified', 'library-core' ),
            'log_dir'     => self::$log_dir,
            'log_file'    => self::$log_file,
            'writable'    => is_writable( self::$log_dir ),
            'last_log'    => $last_log,
        ];
    }
    
    /**
     * Get log file path for display
     */
    public static function get_log_file_path() {
        // Initialize if not already done
        if ( ! self::$initialized ) {
            self::init();
        }
        
        return self::$log_file;
    }
    
    /**
     * Get log directory path
     */
    public static function get_log_dir_path() {
        // Initialize if not already done
        if ( ! self::$initialized ) {
            self::init();
        }
        
        return self::$log_dir;
    }
    
    /**
     * Log database operation
     */
    public static function log_db_operation( $operation, $details ) {
        return self::log( 'database', $operation, $details );
    }
    
    /**
     * Log ingestion operation
     */
    public static function log_ingestion( $source, $operation, $details ) {
        return self::log( 'ingestion', "{$source}: {$operation}", $details );
    }
    
    /**
     * Log API request
     */
    public static function log_api( $endpoint, $method, $details ) {
        return self::log( 'api', "{$method} {$endpoint}", $details );
    }
}