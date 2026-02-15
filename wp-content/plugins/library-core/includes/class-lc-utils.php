<?php
/**
 * Utility functions for Library Core
 */

if ( ! function_exists( 'lc_parse_jurisdiction' ) ) {
    /**
     * Parse jurisdiction string into components
     */
    function lc_parse_jurisdiction( $jurisdiction ) {
        $parts = explode( ':', $jurisdiction );
        
        $parsed = [
            'full' => $jurisdiction,
            'country' => $parts[0] ?? '',
            'state' => $parts[1] ?? '',
            'county' => $parts[2] ?? '',
            'city' => $parts[3] ?? '',
            'level' => count( $parts ),
        ];
        
        // Add human-readable labels
        if ( $parsed['city'] ) {
            $parsed['label'] = ucfirst( $parsed['city'] ) . ', ' . strtoupper( $parsed['state'] );
        } elseif ( $parsed['county'] ) {
            $parsed['label'] = ucfirst( $parsed['county'] ) . ' County, ' . strtoupper( $parsed['state'] );
        } elseif ( $parsed['state'] ) {
            $parsed['label'] = strtoupper( $parsed['state'] );
        } else {
            $parsed['label'] = strtoupper( $parsed['country'] );
        }
        
        return $parsed;
    }
}

if ( ! function_exists( 'lc_format_date' ) ) {
    /**
     * Format date for display
     */
    function lc_format_date( $date_string, $format = 'human' ) {
        if ( empty( $date_string ) ) {
            return '';
        }
        
        $timestamp = strtotime( $date_string );
        
        if ( ! $timestamp ) {
            return $date_string;
        }
        
        switch ( $format ) {
            case 'human':
                $now = current_time( 'timestamp' );
                $diff = $now - $timestamp;
                
                if ( $diff < 60 ) {
                    return 'just now';
                } elseif ( $diff < 3600 ) {
                    $minutes = floor( $diff / 60 );
                    return $minutes . ' minute' . ( $minutes > 1 ? 's' : '' ) . ' ago';
                } elseif ( $diff < 86400 ) {
                    $hours = floor( $diff / 3600 );
                    return $hours . ' hour' . ( $hours > 1 ? 's' : '' ) . ' ago';
                } elseif ( $diff < 604800 ) {
                    $days = floor( $diff / 86400 );
                    return $days . ' day' . ( $days > 1 ? 's' : '' ) . ' ago';
                } else {
                    return date( 'F j, Y', $timestamp );
                }
                
            case 'short':
                return date( 'M j, Y', $timestamp );
                
            case 'time':
                return date( 'g:i A', $timestamp );
                
            case 'datetime':
                return date( 'M j, Y g:i A', $timestamp );
                
            case 'iso':
                return date( 'c', $timestamp );
                
            default:
                return date( $format, $timestamp );
        }
    }
}

if ( ! function_exists( 'lc_extract_url_filename' ) ) {
    /**
     * Extract filename from URL
     */
    function lc_extract_url_filename( $url ) {
        if ( empty( $url ) ) {
            return '';
        }
        
        $path = parse_url( $url, PHP_URL_PATH );
        $filename = basename( $path );
        
        // Remove query string if present
        $filename = strtok( $filename, '?' );
        
        return $filename;
    }
}

if ( ! function_exists( 'lc_is_url' ) ) {
    /**
     * Check if string is a valid URL
     */
    function lc_is_url( $string ) {
        return filter_var( $string, FILTER_VALIDATE_URL ) !== false;
    }
}

if ( ! function_exists( 'lc_safe_json_encode' ) ) {
    /**
     * Safely encode data to JSON
     */
    function lc_safe_json_encode( $data, $options = 0, $depth = 512 ) {
        $json = json_encode( $data, $options, $depth );
        
        if ( $json === false ) {
            // Try to clean the data
            array_walk_recursive( $data, function( &$value ) {
                if ( is_string( $value ) ) {
                    $value = mb_convert_encoding( $value, 'UTF-8', 'UTF-8' );
                }
            } );
            
            $json = json_encode( $data, $options, $depth );
        }
        
        return $json;
    }
}

if ( ! function_exists( 'lc_safe_json_decode' ) ) {
    /**
     * Safely decode JSON
     */
    function lc_safe_json_decode( $json, $assoc = true, $depth = 512, $options = 0 ) {
        $data = json_decode( $json, $assoc, $depth, $options );
        
        if ( json_last_error() !== JSON_ERROR_NONE ) {
            // Try to clean the JSON
            $json = preg_replace( '/[^\x20-\x7E\x0A\x0D]/', '', $json );
            $data = json_decode( $json, $assoc, $depth, $options );
        }
        
        return $data;
    }
}

if ( ! function_exists( 'lc_generate_uuid' ) ) {
    /**
     * Generate UUID v4
     */
    function lc_generate_uuid() {
        try {
            if ( function_exists( 'wp_generate_uuid4' ) ) {
                return wp_generate_uuid4();
            }
            
            // Fallback implementation
            $data = random_bytes( 16 );
            $data[6] = chr( ord( $data[6] ) & 0x0f | 0x40 ); // Set version to 0100
            $data[8] = chr( ord( $data[8] ) & 0x3f | 0x80 ); // Set bits 6-7 to 10
            
            return vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $data ), 4 ) );
        } catch ( Exception $e ) {
            // Fallback to uniqid if random_bytes fails
            return sprintf( '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
                mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ),
                mt_rand( 0, 0xffff ),
                mt_rand( 0, 0x0fff ) | 0x4000,
                mt_rand( 0, 0x3fff ) | 0x8000,
                mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff )
            );
        }
    }
}

if ( ! function_exists( 'lc_array_get' ) ) {
    /**
     * Safely get array value with dot notation
     */
    function lc_array_get( $array, $key, $default = null ) {
        if ( ! is_array( $array ) ) {
            return $default;
        }
        
        if ( is_null( $key ) ) {
            return $array;
        }
        
        if ( array_key_exists( $key, $array ) ) {
            return $array[ $key ];
        }
        
        foreach ( explode( '.', $key ) as $segment ) {
            if ( is_array( $array ) && array_key_exists( $segment, $array ) ) {
                $array = $array[ $segment ];
            } else {
                return $default;
            }
        }
        
        return $array;
    }
}

if ( ! function_exists( 'lc_array_set' ) ) {
    /**
     * Set array value with dot notation
     */
    function lc_array_set( &$array, $key, $value ) {
        if ( is_null( $key ) ) {
            return $array = $value;
        }
        
        $keys = explode( '.', $key );
        
        while ( count( $keys ) > 1 ) {
            $key = array_shift( $keys );
            
            if ( ! isset( $array[ $key ] ) || ! is_array( $array[ $key ] ) ) {
                $array[ $key ] = [];
            }
            
            $array = &$array[ $key ];
        }
        
        $array[ array_shift( $keys ) ] = $value;
        
        return $array;
    }
}

if ( ! function_exists( 'lc_clean_string' ) ) {
    /**
     * Clean and normalize string
     */
    function lc_clean_string( $string ) {
        if ( ! is_string( $string ) ) {
            return $string;
        }
        
        // Remove non-printable characters except newlines
        $string = preg_replace( '/[^\x20-\x7E\x0A\x0D]/', '', $string );
        
        // Normalize whitespace
        $string = preg_replace( '/\s+/', ' ', $string );
        
        // Trim
        $string = trim( $string );
        
        return $string;
    }
}

if ( ! function_exists( 'lc_memory_usage' ) ) {
    /**
     * Get memory usage in human-readable format
     */
    function lc_memory_usage() {
        $bytes = memory_get_usage( true );
        $units = [ 'B', 'KB', 'MB', 'GB', 'TB' ];
        
        $bytes = max( $bytes, 0 );
        $pow = floor( ( $bytes ? log( $bytes ) : 0 ) / log( 1024 ) );
        $pow = min( $pow, count( $units ) - 1 );
        
        $bytes /= pow( 1024, $pow );
        
        return round( $bytes, 2 ) . ' ' . $units[ $pow ];
    }
}

if ( ! function_exists( 'lc_validate_timezone' ) ) {
    /**
     * Validate and normalize timezone
     */
    function lc_validate_timezone( $timezone ) {
        if ( empty( $timezone ) ) {
            return 'UTC';
        }
        
        // Check if it's a valid timezone identifier
        if ( in_array( $timezone, timezone_identifiers_list() ) ) {
            return $timezone;
        }
        
        // Try to parse as offset
        if ( preg_match( '/^([+-])(\d{1,2}):?(\d{2})$/', $timezone, $matches ) ) {
            $sign = $matches[1];
            $hours = intval( $matches[2] );
            $minutes = intval( $matches[3] );
            
            $offset = $hours * 3600 + $minutes * 60;
            if ( $sign === '-' ) {
                $offset = -$offset;
            }
            
            // Try to find a matching timezone
            foreach ( timezone_identifiers_list() as $tz ) {
                $tz_obj = new DateTimeZone( $tz );
                $transitions = $tz_obj->getTransitions( time(), time() );
                
                if ( ! empty( $transitions ) && $transitions[0]['offset'] == $offset ) {
                    return $tz;
                }
            }
        }
        
        // Default to UTC
        return 'UTC';
    }
}

if ( ! function_exists( 'lc_build_jurisdiction' ) ) {
    /**
     * Build jurisdiction string from components
     */
    function lc_build_jurisdiction( $country, $state = '', $county = '', $city = '' ) {
        $parts = array_filter( [ $country, $state, $county, $city ] );
        return implode( ':', $parts );
    }
}

if ( ! function_exists( 'lc_get_source_system_label' ) ) {
    /**
     * Get human-readable label for source system
     */
    function lc_get_source_system_label( $source_system ) {
        $labels = [
            'congress_gov' => 'Congress.gov',
            'legiscan' => 'LegiScan',
            'legistar' => 'Legistar',
            'data_gov' => 'Data.gov',
            'muckrock' => 'MuckRock',
        ];
        
        return $labels[ $source_system ] ?? ucfirst( str_replace( '_', ' ', $source_system ) );
    }
}