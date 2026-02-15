<?php
/**
 * Security functions for Library Core
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Safely check PHP syntax without shell_exec
 */
if ( ! function_exists( 'lc_check_php_syntax' ) ) {
    function lc_check_php_syntax( $filename ) {
        // Check if file exists and is readable
        if ( ! file_exists( $filename ) || ! is_readable( $filename ) ) {
            return false;
        }

        // Use tokenizer to check syntax
        $content = @file_get_contents( $filename );
        if ( $content === false ) {
            return false;
        }

        try {
            // token_get_all will throw ParseError on syntax errors
            @token_get_all( $content, TOKEN_PARSE );
            return true;
        } catch ( ParseError $e ) {
            return $e->getMessage();
        }
    }
}

/**
 * Validate file path to prevent directory traversal
 */
if ( ! function_exists( 'lc_validate_file_path' ) ) {
    function lc_validate_file_path( $file, $base_dir ) {
        $real_path = realpath( $base_dir . $file );
        $real_base = realpath( $base_dir );
        
        if ( $real_path === false || $real_base === false ) {
            return false;
        }
        
        // Ensure the file is within the base directory
        if ( strpos( $real_path, $real_base ) !== 0 ) {
            LC_Logger::log( 'security', 'Path traversal attempt blocked', [
                'requested' => $file,
                'base_dir' => $base_dir
            ], LC_LOG_WARNING );
            return false;
        }
        
        return $real_path;
    }
}

/**
 * Verify nonce for admin actions
 */
if ( ! function_exists( 'lc_verify_nonce' ) ) {
    function lc_verify_nonce( $action, $nonce_field = '_lc_nonce' ) {
        if ( ! isset( $_REQUEST[ $nonce_field ] ) ) {
            return false;
        }
        
        $nonce = sanitize_text_field( $_REQUEST[ $nonce_field ] );
        return wp_verify_nonce( $nonce, $action );
    }
}

/**
 * Sanitize file path components
 */
if ( ! function_exists( 'lc_sanitize_path_component' ) ) {
    function lc_sanitize_path_component( $component ) {
        // Remove directory traversal attempts
        $component = str_replace( array( '../', '..\\', './', '.\\' ), '', $component );
        // Remove null bytes
        $component = str_replace( "\0", '', $component );
        // Remove dangerous characters
        $component = preg_replace( '/[<>:"|?*]/', '', $component );
        return trim( $component );
    }
}