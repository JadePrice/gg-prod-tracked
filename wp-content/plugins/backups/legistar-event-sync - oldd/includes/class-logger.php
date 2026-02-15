<?php
/**
 * Logger Class
 *
 * Centralized logging system for the plugin
 *
 * @package Legistar_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handles all plugin logging
 */
class Legistar_Sync_Logger {
    
    /**
     * Log levels
     */
    const LEVEL_INFO = 'info';
    const LEVEL_SUCCESS = 'success';
    const LEVEL_WARNING = 'warning';
    const LEVEL_ERROR = 'error';
    
    /**
     * Maximum number of log entries to keep
     */
    const MAX_LOG_ENTRIES = 1000;
    
    /**
     * Option name for storing logs
     */
    const LOG_OPTION = 'legistar_debug_log';
    
    /**
     * Log a message
     *
     * @param mixed  $message Message to log (string or array)
     * @param string $level   Log level
     * @param array  $context Additional context data
     */
    public static function log( $message, $level = self::LEVEL_INFO, $context = [] ) {
        // Only log if WP_DEBUG is enabled
        if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
            return;
        }
        
        // Check if debug logging is enabled in settings
        $debug_enabled = get_option( 'legistar_enable_debug_logging', true );
        if ( ! $debug_enabled ) {
            return;
        }
        
        // Prepare log entry
        $entry = [
            'timestamp' => current_time( 'mysql' ),
            'level' => sanitize_key( $level ),
            'message' => self::format_message( $message ),
            'context' => self::sanitize_context( $context ),
        ];
        
        // Get existing logs
        $logs = get_option( self::LOG_OPTION, [] );
        if ( ! is_array( $logs ) ) {
            $logs = [];
        }
        
        // Add new entry
        $logs[] = $entry;
        
        // Trim if too many entries (keep most recent)
        if ( count( $logs ) > self::MAX_LOG_ENTRIES ) {
            $logs = array_slice( $logs, -self::MAX_LOG_ENTRIES );
        }
        
        // Save logs
        update_option( self::LOG_OPTION, $logs, false ); // Don't autoload
        
        // Also log to PHP error log for critical issues
        if ( $level === self::LEVEL_ERROR ) {
            error_log( sprintf(
                '[Legistar Sync] %s: %s %s',
                strtoupper( $level ),
                $entry['message'],
                ! empty( $context ) ? wp_json_encode( $context ) : ''
            ) );
        }
    }
    
    /**
     * Log info message
     *
     * @param mixed $message Message to log
     * @param array $context Additional context
     */
    public static function info( $message, $context = [] ) {
        self::log( $message, self::LEVEL_INFO, $context );
    }
    
    /**
     * Log success message
     *
     * @param mixed $message Message to log
     * @param array $context Additional context
     */
    public static function success( $message, $context = [] ) {
        self::log( $message, self::LEVEL_SUCCESS, $context );
    }
    
    /**
     * Log warning message
     *
     * @param mixed $message Message to log
     * @param array $context Additional context
     */
    public static function warning( $message, $context = [] ) {
        self::log( $message, self::LEVEL_WARNING, $context );
    }
    
    /**
     * Log error message
     *
     * @param mixed $message Message to log
     * @param array $context Additional context
     */
    public static function error( $message, $context = [] ) {
        self::log( $message, self::LEVEL_ERROR, $context );
    }
    
    /**
     * Format message for logging
     *
     * @param mixed $message Message to format
     * @return string Formatted message
     */
    private static function format_message( $message ) {
        if ( is_string( $message ) ) {
            return sanitize_text_field( $message );
        }
        
        if ( is_array( $message ) || is_object( $message ) ) {
            return wp_json_encode( $message );
        }
        
        return (string) $message;
    }
    
    /**
     * Sanitize context data
     *
     * @param array $context Context data
     * @return array Sanitized context
     */
    private static function sanitize_context( $context ) {
        if ( ! is_array( $context ) ) {
            return [];
        }
        
        $sanitized = [];
        foreach ( $context as $key => $value ) {
            $key = sanitize_key( $key );
            
            if ( is_string( $value ) ) {
                $sanitized[ $key ] = sanitize_text_field( $value );
            } elseif ( is_numeric( $value ) ) {
                $sanitized[ $key ] = $value;
            } elseif ( is_bool( $value ) ) {
                $sanitized[ $key ] = $value;
            } elseif ( is_array( $value ) || is_object( $value ) ) {
                $sanitized[ $key ] = self::sanitize_context( (array) $value );
            } else {
                $sanitized[ $key ] = (string) $value;
            }
        }
        
        return $sanitized;
    }
    
    /**
     * Get recent log entries
     *
     * @param int    $limit Number of entries to retrieve
     * @param string $level Filter by log level (optional)
     * @return array Log entries
     */
    public function get_recent_logs( $limit = 100, $level = '' ) {
        $logs = get_option( self::LOG_OPTION, [] );
        
        if ( ! is_array( $logs ) ) {
            return [];
        }
        
        // Filter by level if specified
        if ( ! empty( $level ) ) {
            $logs = array_filter( $logs, function( $entry ) use ( $level ) {
                return isset( $entry['level'] ) && $entry['level'] === $level;
            } );
        }
        
        // Get most recent entries
        $logs = array_slice( array_reverse( $logs ), 0, $limit );
        
        return $logs;
    }
    
    /**
     * Get all logs
     *
     * @return array All log entries
     */
    public function get_all_logs() {
        $logs = get_option( self::LOG_OPTION, [] );
        return is_array( $logs ) ? array_reverse( $logs ) : [];
    }
    
    /**
     * Get logs by level
     *
     * @param string $level Log level to filter by
     * @return array Filtered log entries
     */
    public function get_logs_by_level( $level ) {
        return $this->get_recent_logs( self::MAX_LOG_ENTRIES, $level );
    }
    
    /**
     * Clear all logs
     *
     * @return bool True on success
     */
    public static function clear_logs() {
        self::info( 'Debug logs cleared' );
        return delete_option( self::LOG_OPTION );
    }
    
    /**
     * Get log statistics
     *
     * @return array Statistics about logs
     */
    public function get_statistics() {
        $logs = get_option( self::LOG_OPTION, [] );
        
        if ( ! is_array( $logs ) ) {
            return [
                'total' => 0,
                'by_level' => [],
                'oldest' => null,
                'newest' => null,
            ];
        }
        
        $stats = [
            'total' => count( $logs ),
            'by_level' => [
                self::LEVEL_INFO => 0,
                self::LEVEL_SUCCESS => 0,
                self::LEVEL_WARNING => 0,
                self::LEVEL_ERROR => 0,
            ],
            'oldest' => null,
            'newest' => null,
        ];
        
        foreach ( $logs as $entry ) {
            if ( isset( $entry['level'] ) && isset( $stats['by_level'][ $entry['level'] ] ) ) {
                $stats['by_level'][ $entry['level'] ]++;
            }
        }
        
        if ( ! empty( $logs ) ) {
            $stats['oldest'] = $logs[0]['timestamp'] ?? null;
            $stats['newest'] = end( $logs )['timestamp'] ?? null;
        }
        
        return $stats;
    }
    
    /**
     * Export logs as text file
     *
     * @return string Log content formatted for export
     */
    public function export_logs() {
        $logs = $this->get_all_logs();
        
        if ( empty( $logs ) ) {
            return "No logs available.\n";
        }
        
        $output = "Legistar Sync Debug Log Export\n";
        $output .= "Generated: " . current_time( 'mysql' ) . "\n";
        $output .= str_repeat( '=', 80 ) . "\n\n";
        
        foreach ( $logs as $entry ) {
            $output .= sprintf(
                "[%s] [%s] %s\n",
                $entry['timestamp'] ?? 'Unknown',
                strtoupper( $entry['level'] ?? 'INFO' ),
                $entry['message'] ?? ''
            );
            
            if ( ! empty( $entry['context'] ) ) {
                $output .= "Context: " . wp_json_encode( $entry['context'], JSON_PRETTY_PRINT ) . "\n";
            }
            
            $output .= str_repeat( '-', 80 ) . "\n";
        }
        
        return $output;
    }
    
    /**
     * Format log entry for display
     *
     * @param array $entry Log entry
     * @return string Formatted log entry HTML
     */
    public function format_log_entry( $entry ) {
        if ( ! is_array( $entry ) ) {
            return '';
        }
        
        $level = $entry['level'] ?? 'info';
        $timestamp = $entry['timestamp'] ?? 'Unknown';
        $message = $entry['message'] ?? '';
        $context = $entry['context'] ?? [];
        
        // Icon for level
        $icons = [
            self::LEVEL_INFO => 'ℹ️',
            self::LEVEL_SUCCESS => '✅',
            self::LEVEL_WARNING => '⚠️',
            self::LEVEL_ERROR => '❌',
        ];
        
        $icon = $icons[ $level ] ?? 'ℹ️';
        
        // Build output
        $output = sprintf(
            '<div class="log-entry log-level-%s">',
            esc_attr( $level )
        );
        
        $output .= sprintf(
            '<span class="log-icon">%s</span>',
            $icon
        );
        
        $output .= sprintf(
            '<span class="log-timestamp">%s</span>',
            esc_html( $timestamp )
        );
        
        $output .= sprintf(
            '<span class="log-level">%s</span>',
            esc_html( strtoupper( $level ) )
        );
        
        $output .= sprintf(
            '<span class="log-message">%s</span>',
            esc_html( $message )
        );
        
        if ( ! empty( $context ) ) {
            $output .= sprintf(
                '<pre class="log-context">%s</pre>',
                esc_html( wp_json_encode( $context, JSON_PRETTY_PRINT ) )
            );
        }
        
        $output .= '</div>';
        
        return $output;
    }
    
    /**
     * Search logs
     *
     * @param string $query Search query
     * @return array Matching log entries
     */
    public function search_logs( $query ) {
        $logs = $this->get_all_logs();
        $query = strtolower( $query );
        
        return array_filter( $logs, function( $entry ) use ( $query ) {
            $message = strtolower( $entry['message'] ?? '' );
            $context = strtolower( wp_json_encode( $entry['context'] ?? [] ) );
            
            return strpos( $message, $query ) !== false || strpos( $context, $query ) !== false;
        } );
    }
    
    /**
     * Get logs between dates
     *
     * @param string $start_date Start date (Y-m-d H:i:s)
     * @param string $end_date   End date (Y-m-d H:i:s)
     * @return array Filtered log entries
     */
    public function get_logs_by_date_range( $start_date, $end_date ) {
        $logs = $this->get_all_logs();
        
        return array_filter( $logs, function( $entry ) use ( $start_date, $end_date ) {
            $timestamp = $entry['timestamp'] ?? '';
            return $timestamp >= $start_date && $timestamp <= $end_date;
        } );
    }
}