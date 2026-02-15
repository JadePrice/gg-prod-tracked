<?php
/**
 * Event Validator Class
 *
 * Validates universal format events before processing
 *
 * @package Legistar_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Validates event data from the API
 */
class Legistar_Sync_Event_Validator {
    
    /**
     * Validation errors
     *
     * @var array
     */
    private $errors = [];
    
    /**
     * Validate an event in universal format
     *
     * @param array $event Event data to validate
     * @return bool True if valid, false otherwise
     */
    public function validate( $event ) {
        $this->errors = [];
        
        // Check for required fields
        $this->validate_required_fields( $event );
        
        // Validate field formats
        if ( empty( $this->errors ) ) {
            $this->validate_event_id( $event );
            $this->validate_datetime( $event );
            $this->validate_jurisdiction( $event );
            $this->validate_urls( $event );
            $this->validate_booleans( $event );
            $this->validate_version( $event );
        }
        
        return empty( $this->errors );
    }
    
    /**
     * Validate required fields are present
     *
     * @param array $event Event data
     */
    private function validate_required_fields( $event ) {
        $required_fields = [
            'event_id' => __( 'Event ID', 'legistar-sync' ),
            'title' => __( 'Title', 'legistar-sync' ),
            'datetime' => __( 'Date/Time', 'legistar-sync' ),
            'jurisdiction' => __( 'Jurisdiction', 'legistar-sync' ),
            'source_url' => __( 'Source URL', 'legistar-sync' ),
        ];
        
        foreach ( $required_fields as $field => $label ) {
            if ( ! isset( $event[ $field ] ) || '' === trim( $event[ $field ] ) ) {
                $this->errors[] = sprintf(
                    /* translators: %s: Field label */
                    __( 'Missing required field: %s', 'legistar-sync' ),
                    $label
                );
            }
        }
    }
    
    /**
     * Validate event ID format
     *
     * @param array $event Event data
     */
    private function validate_event_id( $event ) {
        if ( ! isset( $event['event_id'] ) ) {
            return;
        }
        
        $event_id = $event['event_id'];
        
        // Format: jurisdiction-number (e.g., madison-12345 or dane-67890)
        if ( ! preg_match( '/^(madison|dane)-\d+$/', $event_id ) ) {
            $this->errors[] = sprintf(
                /* translators: %s: Event ID */
                __( 'Invalid event_id format: %s. Expected format: jurisdiction-number (e.g., madison-12345)', 'legistar-sync' ),
                $event_id
            );
        }
    }
    
    /**
     * Validate datetime format
     *
     * @param array $event Event data
     */
    private function validate_datetime( $event ) {
        if ( ! isset( $event['datetime'] ) ) {
            return;
        }
        
        $datetime = $event['datetime'];
        
        // Must be ISO 8601 format: YYYY-MM-DDTHH:MM:SS with optional timezone
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', $datetime ) ) {
            $this->errors[] = sprintf(
                /* translators: %s: Datetime value */
                __( 'Invalid datetime format: %s. Expected ISO 8601 format (YYYY-MM-DDTHH:MM:SS)', 'legistar-sync' ),
                $datetime
            );
            return;
        }
        
        // Try to parse the date
        try {
            $dt = new DateTime( $datetime );
            
            // Check if date is reasonable (not too far in past or future)
            $now = new DateTime();
            $diff = $now->diff( $dt );
            
            // Warn if more than 5 years old or 2 years in future
            if ( $diff->y > 5 && $dt < $now ) {
                Legistar_Sync_Logger::warning( 'Event date is more than 5 years old', [
                    'event_id' => $event['event_id'] ?? 'unknown',
                    'datetime' => $datetime,
                ] );
            }
            
            if ( $diff->y > 2 && $dt > $now ) {
                Legistar_Sync_Logger::warning( 'Event date is more than 2 years in future', [
                    'event_id' => $event['event_id'] ?? 'unknown',
                    'datetime' => $datetime,
                ] );
            }
            
        } catch ( Exception $e ) {
            $this->errors[] = sprintf(
                /* translators: %s: Datetime value */
                __( 'Unable to parse datetime: %s', 'legistar-sync' ),
                $datetime
            );
        }
    }
    
    /**
     * Validate jurisdiction
     *
     * @param array $event Event data
     */
    private function validate_jurisdiction( $event ) {
        if ( ! isset( $event['jurisdiction'] ) ) {
            return;
        }
        
        $jurisdiction = $event['jurisdiction'];
        $valid_jurisdictions = [ 'madison', 'dane' ];
        
        if ( ! in_array( $jurisdiction, $valid_jurisdictions, true ) ) {
            $this->errors[] = sprintf(
                /* translators: 1: Jurisdiction value, 2: Valid jurisdictions */
                __( 'Invalid jurisdiction: %1$s. Must be one of: %2$s', 'legistar-sync' ),
                $jurisdiction,
                implode( ', ', $valid_jurisdictions )
            );
        }
    }
    
    /**
     * Validate URLs
     *
     * @param array $event Event data
     */
    private function validate_urls( $event ) {
        $url_fields = [
            'source_url' => true, // required
            'agenda_url' => false,
            'minutes_url' => false,
            'video_url' => false,
        ];
        
        foreach ( $url_fields as $field => $required ) {
            if ( ! isset( $event[ $field ] ) || empty( $event[ $field ] ) ) {
                if ( $required ) {
                    // Already caught by required fields check
                }
                continue;
            }
            
            $url = $event[ $field ];
            
            if ( ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
                $this->errors[] = sprintf(
                    /* translators: 1: Field name, 2: URL value */
                    __( 'Invalid URL for %1$s: %2$s', 'legistar-sync' ),
                    $field,
                    $url
                );
            }
        }
        
        // Validate virtual_links array
        if ( isset( $event['virtual_links'] ) && is_array( $event['virtual_links'] ) ) {
            foreach ( $event['virtual_links'] as $index => $link ) {
                if ( ! filter_var( $link, FILTER_VALIDATE_URL ) ) {
                    $this->errors[] = sprintf(
                        /* translators: 1: Index, 2: URL value */
                        __( 'Invalid URL in virtual_links[%1$d]: %2$s', 'legistar-sync' ),
                        $index,
                        $link
                    );
                }
            }
        }
    }
    
    /**
     * Validate boolean fields
     *
     * @param array $event Event data
     */
    private function validate_booleans( $event ) {
        $bool_fields = [ 'virtual', 'hybrid', 'canceled' ];
        
        foreach ( $bool_fields as $field ) {
            if ( isset( $event[ $field ] ) && ! is_bool( $event[ $field ] ) ) {
                // Try to convert
                if ( in_array( $event[ $field ], [ 0, 1, '0', '1', 'true', 'false' ], true ) ) {
                    continue; // Can be converted
                }
                
                Legistar_Sync_Logger::warning( 'Invalid boolean value', [
                    'field' => $field,
                    'value' => $event[ $field ],
                    'event_id' => $event['event_id'] ?? 'unknown',
                ] );
            }
        }
    }
    
    /**
     * Validate version number
     *
     * @param array $event Event data
     */
    private function validate_version( $event ) {
        if ( ! isset( $event['version'] ) ) {
            return; // Optional field
        }
        
        $version = $event['version'];
        
        if ( ! is_numeric( $version ) || $version < 1 ) {
            $this->errors[] = sprintf(
                /* translators: %s: Version value */
                __( 'Invalid version number: %s. Must be a positive integer.', 'legistar-sync' ),
                $version
            );
        }
    }
    
    /**
     * Get validation errors
     *
     * @return array Array of error messages
     */
    public function get_errors() {
        return $this->errors;
    }
    
    /**
     * Get first error message
     *
     * @return string|null First error or null if no errors
     */
    public function get_first_error() {
        return ! empty( $this->errors ) ? $this->errors[0] : null;
    }
    
    /**
     * Check if a specific field is valid
     *
     * @param array  $event Event data
     * @param string $field Field name to check
     * @return bool True if field is valid
     */
    public function is_field_valid( $event, $field ) {
        $temp_errors = $this->errors;
        $this->errors = [];
        
        switch ( $field ) {
            case 'event_id':
                $this->validate_event_id( $event );
                break;
            case 'datetime':
                $this->validate_datetime( $event );
                break;
            case 'jurisdiction':
                $this->validate_jurisdiction( $event );
                break;
            default:
                $this->errors = $temp_errors;
                return true;
        }
        
        $is_valid = empty( $this->errors );
        $this->errors = $temp_errors;
        
        return $is_valid;
    }
    
    /**
     * Sanitize event data (light cleanup, not full validation)
     *
     * @param array $event Event data
     * @return array Sanitized event data
     */
    public function sanitize_event( $event ) {
        $sanitized = [];
        
        // Sanitize strings
        $string_fields = [ 'event_id', 'title', 'location', 'jurisdiction', 'meeting_type' ];
        foreach ( $string_fields as $field ) {
            if ( isset( $event[ $field ] ) ) {
                $sanitized[ $field ] = sanitize_text_field( $event[ $field ] );
            }
        }
        
        // Sanitize URLs
        $url_fields = [ 'source_url', 'agenda_url', 'minutes_url', 'video_url' ];
        foreach ( $url_fields as $field ) {
            if ( isset( $event[ $field ] ) ) {
                $sanitized[ $field ] = esc_url_raw( $event[ $field ] );
            }
        }
        
        // Sanitize datetime
        if ( isset( $event['datetime'] ) ) {
            $sanitized['datetime'] = sanitize_text_field( $event['datetime'] );
        }
        
        // Sanitize booleans
        $bool_fields = [ 'virtual', 'hybrid', 'canceled' ];
        foreach ( $bool_fields as $field ) {
            if ( isset( $event[ $field ] ) ) {
                $sanitized[ $field ] = (bool) $event[ $field ];
            }
        }
        
        // Sanitize numbers
        if ( isset( $event['version'] ) ) {
            $sanitized['version'] = absint( $event['version'] );
        }
        if ( isset( $event['scraped_year'] ) ) {
            $sanitized['scraped_year'] = absint( $event['scraped_year'] );
        }
        
        // Sanitize arrays
        if ( isset( $event['virtual_links'] ) && is_array( $event['virtual_links'] ) ) {
            $sanitized['virtual_links'] = array_map( 'esc_url_raw', $event['virtual_links'] );
        }
        
        return $sanitized;
    }
}