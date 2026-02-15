<?php
/**
 * Logger class for Library Core
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'LC_Logger' ) ) {
    class LC_Logger {
        private static $initialized = false;
        private static $log_dir;
        private static $log_file;
        private static $log_levels = [
            LC_LOG_DEBUG,
            LC_LOG_INFO, 
            LC_LOG_WARNING,
            LC_LOG_ERROR,
            LC_LOG_CRITICAL
        ];
        private static $current_level = LC_LOG_INFO;
        private static $log_cache = [];
        private static $cache_size = 100;
        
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
                
                // Add protection using WP Filesystem API
                global $wp_filesystem;
                if ( ! $wp_filesystem ) {
                    require_once ABSPATH . 'wp-admin/includes/file.php';
                    WP_Filesystem();
                }
                
                if ( $wp_filesystem ) {
                    $htaccess = self::$log_dir . '.htaccess';
                    if ( ! $wp_filesystem->exists( $htaccess ) ) {
                        $wp_filesystem->put_contents( $htaccess, "Order deny,allow\nDeny from all\n" );
                    }
                    
                    $index = self::$log_dir . 'index.html';
                    if ( ! $wp_filesystem->exists( $index ) ) {
                        $wp_filesystem->put_contents( $index, '<!DOCTYPE html><html><head><title>403 Forbidden</title></head><body><p>Directory access is forbidden.</p></body></html>' );
                    }
                }
            }
            
            self::$log_file = self::$log_dir . 'library-core-' . date( 'Y-m' ) . '.log';
            self::$initialized = true;
            
            self::log( 'system', 'Logger initialized', [
                'log_level' => self::$current_level,
                'log_file' => self::$log_file,
                'php_version' => phpversion(),
                'wp_version' => get_bloginfo( 'version' )
            ], LC_LOG_DEBUG );
        }
        
        /**
         * Log a message
         */
        public static function log( $category, $message, $data = null, $level = LC_LOG_INFO ) {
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
            
            // Cache the log entry
            self::$log_cache[] = $log_entry;
            if ( count( self::$log_cache ) > self::$cache_size ) {
                array_shift( self::$log_cache );
            }
            
            // Write to file using WP Filesystem
            $file_result = true;
            if ( self::$log_file ) {
                global $wp_filesystem;
                if ( ! $wp_filesystem ) {
                    require_once ABSPATH . 'wp-admin/includes/file.php';
                    WP_Filesystem();
                }
                
                if ( $wp_filesystem && $wp_filesystem->is_writable( dirname( self::$log_file ) ) ) {
                    $existing = $wp_filesystem->exists( self::$log_file ) ? $wp_filesystem->get_contents( self::$log_file ) : '';
                    $file_result = $wp_filesystem->put_contents( self::$log_file, $existing . $log_line );
                } elseif ( is_writable( dirname( self::$log_file ) ) ) {
                    $file_result = @file_put_contents( self::$log_file, $log_line, FILE_APPEND | LOCK_EX ) !== false;
                }
            }
            
            // Always log to PHP error log for critical/error levels
            if ( in_array( $level, [LC_LOG_ERROR, LC_LOG_CRITICAL] ) ) {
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
            
            // First check cache
            $cached = array_slice( self::$log_cache, -$limit );
            $logs = [];
            
            foreach ( $cached as $log ) {
                if ( ! $level || $log['level'] === $level ) {
                    $logs[] = $log;
                }
            }
            
            // If we need more logs, check file
            if ( count( $logs ) < $limit && self::$log_file && file_exists( self::$log_file ) ) {
                global $wp_filesystem;
                if ( ! $wp_filesystem ) {
                    require_once ABSPATH . 'wp-admin/includes/file.php';
                    WP_Filesystem();
                }
                
                if ( $wp_filesystem && $wp_filesystem->exists( self::$log_file ) ) {
                    $content = $wp_filesystem->get_contents( self::$log_file );
                    $lines = explode( PHP_EOL, $content );
                    $lines = array_filter( $lines );
                    $lines = array_slice( $lines, -$limit * 2 ); // Get extra lines
                    
                    foreach ( $lines as $line ) {
                        $log = json_decode( $line, true );
                        if ( $log && ( ! $level || $log['level'] === $level ) ) {
                            $logs[] = $log;
                        }
                        if ( count( $logs ) >= $limit ) {
                            break;
                        }
                    }
                }
            }
            
            return array_reverse( $logs );
        }
        
        /**
         * Clear logs
         */
        public static function clear_logs() {
            self::init();
            
            global $wp_filesystem;
            if ( ! $wp_filesystem ) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
                WP_Filesystem();
            }
            
            if ( $wp_filesystem && $wp_filesystem->exists( self::$log_file ) ) {
                $wp_filesystem->delete( self::$log_file );
            } elseif ( self::$log_file && file_exists( self::$log_file ) ) {
                @unlink( self::$log_file );
            }
            
            // Clear cache
            self::$log_cache = [];
            
            // Clear old logs (> 30 days)
            $files = glob( self::$log_dir . '*.log' );
            $cutoff = time() - ( 30 * 24 * 60 * 60 );
            
            foreach ( $files as $file ) {
                if ( filemtime( $file ) < $cutoff ) {
                    if ( $wp_filesystem ) {
                        $wp_filesystem->delete( $file );
                    } else {
                        @unlink( $file );
                    }
                }
            }
            
            return true;
        }
        
        /**
         * Get log statistics
         */
        public static function get_stats() {
            self::init();
            
            $size = 0;
            if ( self::$log_file && file_exists( self::$log_file ) ) {
                $size = filesize( self::$log_file );
            }
            
            return [
                'log_file'      => self::$log_file,
                'exists'        => file_exists( self::$log_file ),
                'size'          => $size,
                'writable'      => is_writable( self::$log_dir ),
                'log_level'     => self::$current_level,
                'initialized'   => self::$initialized,
                'cache_size'    => count( self::$log_cache )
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
            ], $status === LC_STATUS_ERROR ? LC_LOG_WARNING : LC_LOG_DEBUG );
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
            ], LC_LOG_DEBUG );
        }
        
        /**
         * Get cached logs
         */
        public static function get_cached_logs() {
            return self::$log_cache;
        }
    }
}