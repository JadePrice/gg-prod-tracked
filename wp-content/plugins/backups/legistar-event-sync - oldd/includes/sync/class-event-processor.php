<?php
/**
 * Event Processor Class
 *
 * Transforms universal format events into TEC-compatible data
 *
 * @package Legistar_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Processes and transforms event data from API to TEC format
 */
class Legistar_Sync_Event_Processor {
    
    /**
     * Default event duration in seconds (2 hours)
     */
    const DEFAULT_DURATION = 7200;
    
    /**
     * Timezone for events (America/Chicago for Madison/Dane)
     */
    const EVENT_TIMEZONE = 'America/Chicago';
    
    /**
     * Process a universal format event
     *
     * @param array  $universal_event Event in universal format
     * @param string $jurisdiction    Jurisdiction (madison or dane)
     * @return array|false Processed event data or false on failure
     */
    public function process( $universal_event, $jurisdiction ) {
        // Validate first
        $validator = new Legistar_Sync_Event_Validator();
        if ( ! $validator->validate( $universal_event ) ) {
            Legistar_Sync_Logger::error( 'Event validation failed', [
                'event_id' => $universal_event['event_id'] ?? 'unknown',
                'errors' => $validator->get_errors(),
            ] );
            return false;
        }
        
        // Skip canceled events
        if ( ! empty( $universal_event['canceled'] ) ) {
            Legistar_Sync_Logger::info( 'Skipping canceled event', [
                'event_id' => $universal_event['event_id'],
                'title' => $universal_event['title'],
            ] );
            return false;
        }
        
        try {
            // Process dates and times
            $date_data = $this->process_datetime( $universal_event['datetime'] );
            
            if ( ! $date_data ) {
                Legistar_Sync_Logger::error( 'Date processing failed', [
                    'event_id' => $universal_event['event_id'],
                    'datetime' => $universal_event['datetime'],
                ] );
                return false;
            }
            
            // Build processed event
            $processed = [
                'id' => sanitize_text_field( $universal_event['event_id'] ),
                'title' => sanitize_text_field( $universal_event['title'] ),
                'description' => $this->generate_description( $universal_event ),
                'datetime' => $universal_event['datetime'],
                'jurisdiction' => sanitize_key( $jurisdiction ),
                
                // Date/time data
                'start_date' => $date_data['start_date'],
                'start_time' => $date_data['start_time'],
                'end_date' => $date_data['end_date'],
                'end_time' => $date_data['end_time'],
                'start_date_utc' => $date_data['start_date_utc'],
                'end_date_utc' => $date_data['end_date_utc'],
                'duration' => $date_data['duration'],
                'timezone' => self::EVENT_TIMEZONE,
                'timezone_abbr' => $this->get_timezone_abbr( $date_data['start_datetime'] ),
                
                // Location data
                'location' => $this->sanitize_location( $universal_event['location'] ?? '' ),
                'virtual' => (bool) ( $universal_event['virtual'] ?? false ),
                'hybrid' => (bool) ( $universal_event['hybrid'] ?? false ),
                
                // URLs
                'source_url' => esc_url_raw( $universal_event['source_url'] ),
                'agenda_url' => ! empty( $universal_event['agenda_url'] ) ? esc_url_raw( $universal_event['agenda_url'] ) : '',
                'minutes_url' => ! empty( $universal_event['minutes_url'] ) ? esc_url_raw( $universal_event['minutes_url'] ) : '',
                'video_url' => ! empty( $universal_event['video_url'] ) ? esc_url_raw( $universal_event['video_url'] ) : '',
                
                // Virtual meeting links
                'virtual_links' => $this->process_virtual_links( $universal_event['virtual_links'] ?? [] ),
                
                // Metadata
                'meeting_type' => sanitize_text_field( $universal_event['meeting_type'] ?? '' ),
                'version' => absint( $universal_event['version'] ?? 1 ),
                'first_seen' => sanitize_text_field( $universal_event['first_seen'] ?? current_time( 'mysql' ) ),
                'last_updated' => sanitize_text_field( $universal_event['last_updated'] ?? current_time( 'mysql' ) ),
                'scraped_year' => absint( $universal_event['scraped_year'] ?? date( 'Y' ) ),
            ];
            
            Legistar_Sync_Logger::info( 'Event processed successfully', [
                'event_id' => $processed['id'],
                'title' => $processed['title'],
                'start_date' => $processed['start_date'] . ' ' . $processed['start_time'],
            ] );
            
            return $processed;
            
        } catch ( Exception $e ) {
            Legistar_Sync_Logger::error( 'Event processing exception', [
                'event_id' => $universal_event['event_id'] ?? 'unknown',
                'error' => $e->getMessage(),
            ] );
            return false;
        }
    }
    
    /**
     * Process datetime string into TEC-compatible format
     *
     * @param string $datetime_iso ISO 8601 datetime string
     * @return array|false Date/time data or false on failure
     */
    private function process_datetime( $datetime_iso ) {
        try {
            $chicago_tz = new DateTimeZone( self::EVENT_TIMEZONE );
            $utc_tz = new DateTimeZone( 'UTC' );
            
            // Parse the datetime (could be with or without timezone)
            // Assume America/Chicago if no timezone specified
            if ( strpos( $datetime_iso, '+' ) === false && strpos( $datetime_iso, 'Z' ) === false ) {
                $datetime_iso .= '-06:00'; // CST offset
            }
            
            $start_datetime = new DateTime( $datetime_iso, $chicago_tz );
            
            // Extract date and time components
            $start_date = $start_datetime->format( 'Y-m-d' );
            $start_time = $start_datetime->format( 'H:i:s' );
            
            // Calculate end time (2 hours later)
            $end_datetime = clone $start_datetime;
            $end_datetime->modify( '+2 hours' );
            
            $end_date = $end_datetime->format( 'Y-m-d' );
            $end_time = $end_datetime->format( 'H:i:s' );
            
            // If event crosses midnight, cap at 23:59:59
            if ( $end_date !== $start_date ) {
                $end_datetime = new DateTime( $start_date . ' 23:59:59', $chicago_tz );
                $end_date = $start_date;
                $end_time = '23:59:59';
            }
            
            // Convert to UTC for TEC database
            $start_utc = clone $start_datetime;
            $start_utc->setTimezone( $utc_tz );
            $start_date_utc = $start_utc->format( 'Y-m-d H:i:s' );
            
            $end_utc = clone $end_datetime;
            $end_utc->setTimezone( $utc_tz );
            $end_date_utc = $end_utc->format( 'Y-m-d H:i:s' );
            
            // Calculate duration in seconds
            $duration = $end_datetime->getTimestamp() - $start_datetime->getTimestamp();
            
            return [
                'start_date' => $start_date,
                'start_time' => $start_time,
                'end_date' => $end_date,
                'end_time' => $end_time,
                'start_date_utc' => $start_date_utc,
                'end_date_utc' => $end_date_utc,
                'duration' => $duration,
                'start_datetime' => $start_datetime,
                'end_datetime' => $end_datetime,
            ];
            
        } catch ( Exception $e ) {
            Legistar_Sync_Logger::error( 'DateTime processing failed', [
                'datetime' => $datetime_iso,
                'error' => $e->getMessage(),
            ] );
            return false;
        }
    }
    
    /**
     * Get timezone abbreviation for a datetime
     *
     * @param DateTime $datetime DateTime object
     * @return string Timezone abbreviation (CST or CDT)
     */
    private function get_timezone_abbr( $datetime ) {
        return $datetime->format( 'T' );
    }
    
    /**
     * Sanitize location string
     *
     * @param string $location Raw location string
     * @return string Sanitized location
     */
    private function sanitize_location( $location ) {
        if ( empty( $location ) ) {
            return '';
        }
        
        // Clean up whitespace
        $location = trim( $location );
        $location = preg_replace( '/\s+/', ' ', $location );
        
        return sanitize_text_field( $location );
    }
    
    /**
     * Process virtual meeting links
     *
     * @param array $links Array of URLs
     * @return array Sanitized URLs
     */
    private function process_virtual_links( $links ) {
        if ( ! is_array( $links ) ) {
            return [];
        }
        
        $sanitized = [];
        foreach ( $links as $link ) {
            $url = esc_url_raw( $link );
            if ( ! empty( $url ) ) {
                $sanitized[] = $url;
            }
        }
        
        return $sanitized;
    }
    
    /**
     * Generate event description HTML
     *
     * @param array $event Universal format event
     * @return string HTML description
     */
    private function generate_description( $event ) {
        $description = '';
        
        // Meeting type
        if ( ! empty( $event['meeting_type'] ) ) {
            $description .= '<p><strong>' . esc_html__( 'Meeting Type:', 'legistar-sync' ) . '</strong> ' . 
                          esc_html( $event['meeting_type'] ) . '</p>';
        }
        
        // Location information
        if ( ! empty( $event['location'] ) ) {
            $description .= '<p><strong>' . esc_html__( 'Location:', 'legistar-sync' ) . '</strong> ' . 
                          esc_html( $event['location'] ) . '</p>';
        }
        
        // Virtual/Hybrid indicators
        if ( ! empty( $event['virtual'] ) && empty( $event['hybrid'] ) ) {
            $description .= '<p><em>' . esc_html__( 'This is a virtual meeting.', 'legistar-sync' ) . '</em></p>';
        } elseif ( ! empty( $event['hybrid'] ) ) {
            $description .= '<p><em>' . esc_html__( 'This is a hybrid meeting (in-person and virtual).', 'legistar-sync' ) . '</em></p>';
        }
        
        // Virtual meeting links
        if ( ! empty( $event['virtual_links'] ) && is_array( $event['virtual_links'] ) ) {
            $description .= '<p><strong>' . esc_html__( 'Virtual Meeting Links:', 'legistar-sync' ) . '</strong></p><ul>';
            foreach ( $event['virtual_links'] as $link ) {
                $description .= '<li><a href="' . esc_url( $link ) . '" target="_blank" rel="noopener noreferrer">' . 
                              esc_html__( 'Join Virtual Meeting', 'legistar-sync' ) . '</a></li>';
            }
            $description .= '</ul>';
        }
        
        // Agenda link
        if ( ! empty( $event['agenda_url'] ) ) {
            $description .= '<p><a href="' . esc_url( $event['agenda_url'] ) . '" target="_blank" rel="noopener noreferrer" class="legistar-agenda-link">' . 
                          esc_html__( '📄 View Agenda', 'legistar-sync' ) . '</a></p>';
        }
        
        // Minutes link
        if ( ! empty( $event['minutes_url'] ) ) {
            $description .= '<p><a href="' . esc_url( $event['minutes_url'] ) . '" target="_blank" rel="noopener noreferrer" class="legistar-minutes-link">' . 
                          esc_html__( '📝 View Minutes', 'legistar-sync' ) . '</a></p>';
        }
        
        // Video link
        if ( ! empty( $event['video_url'] ) ) {
            $description .= '<p><a href="' . esc_url( $event['video_url'] ) . '" target="_blank" rel="noopener noreferrer" class="legistar-video-link">' . 
                          esc_html__( '🎥 Watch Video', 'legistar-sync' ) . '</a></p>';
        }
        
        // Source link
        if ( ! empty( $event['source_url'] ) ) {
            $description .= '<p><a href="' . esc_url( $event['source_url'] ) . '" target="_blank" rel="noopener noreferrer" class="legistar-source-link">' . 
                          esc_html__( '🔗 View on Legistar', 'legistar-sync' ) . '</a></p>';
        }
        
        // Allow filtering
        return apply_filters( 'legistar_sync_event_description', $description, $event );
    }
    
    /**
     * Process multiple events
     *
     * @param array  $events       Array of universal format events
     * @param string $jurisdiction Jurisdiction
     * @return array Array of processed events
     */
    public function process_batch( $events, $jurisdiction ) {
        if ( ! is_array( $events ) ) {
            return [];
        }
        
        $processed = [];
        $skipped = 0;
        
        foreach ( $events as $event ) {
            $result = $this->process( $event, $jurisdiction );
            
            if ( $result !== false ) {
                $processed[] = $result;
            } else {
                $skipped++;
            }
        }
        
        Legistar_Sync_Logger::info( 'Batch processing completed', [
            'jurisdiction' => $jurisdiction,
            'total' => count( $events ),
            'processed' => count( $processed ),
            'skipped' => $skipped,
        ] );
        
        return $processed;
    }
    
    /**
     * Check if event has been updated
     *
     * @param array $processed_event Processed event data
     * @return array Contains 'post_id', 'exists', 'version', 'needs_update'
     */
    public function check_event_status( $processed_event ) {
        global $wpdb;
        
        $legistar_event_id = $processed_event['id'];
        
        // Find existing event
        $existing_post_id = $wpdb->get_var( $wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} 
             WHERE meta_key = '_legistar_event_id' 
             AND meta_value = %s 
             LIMIT 1",
            $legistar_event_id
        ) );
        
        if ( ! $existing_post_id ) {
            return [
                'post_id' => null,
                'exists' => false,
                'version' => 0,
                'needs_update' => true,
                'action' => 'create',
            ];
        }
        
        // Get existing version
        $existing_version = (int) get_post_meta( $existing_post_id, '_legistar_version', true );
        $new_version = $processed_event['version'];
        
        $needs_update = $new_version > $existing_version;
        
        return [
            'post_id' => (int) $existing_post_id,
            'exists' => true,
            'version' => $existing_version,
            'needs_update' => $needs_update,
            'action' => $needs_update ? 'update' : 'unchanged',
        ];
    }
    
    /**
     * Get event metadata for WordPress
     *
     * @param array $processed_event Processed event data
     * @return array WordPress post meta array
     */
    public function get_event_meta( $processed_event ) {
        return [
            // TEC required meta
            '_EventStartDate' => $processed_event['start_date'] . ' ' . $processed_event['start_time'],
            '_EventEndDate' => $processed_event['end_date'] . ' ' . $processed_event['end_time'],
            '_EventStartDateUTC' => $processed_event['start_date_utc'],
            '_EventEndDateUTC' => $processed_event['end_date_utc'],
            '_EventDuration' => $processed_event['duration'],
            '_EventTimezone' => $processed_event['timezone'],
            '_EventTimezoneAbbr' => $processed_event['timezone_abbr'],
            '_EventHideFromUpcoming' => 'no',
            '_EventOrigin' => 'legistar-sync',
            
            // Legistar metadata
            '_legistar_event_id' => $processed_event['id'],
            '_legistar_jurisdiction' => $processed_event['jurisdiction'],
            '_legistar_source_url' => $processed_event['source_url'],
            '_legistar_agenda_url' => $processed_event['agenda_url'],
            '_legistar_minutes_url' => $processed_event['minutes_url'],
            '_legistar_video_url' => $processed_event['video_url'],
            '_legistar_version' => $processed_event['version'],
            '_legistar_first_seen' => $processed_event['first_seen'],
            '_legistar_last_updated' => $processed_event['last_updated'],
            '_legistar_scraped_year' => $processed_event['scraped_year'],
            '_legistar_virtual_links' => ! empty( $processed_event['virtual_links'] ) ? maybe_serialize( $processed_event['virtual_links'] ) : '',
        ];
    }
    
    /**
     * Get formatted date range for display
     *
     * @param array $processed_event Processed event data
     * @return string Formatted date range
     */
    public function get_date_range_display( $processed_event ) {
        $start = $processed_event['start_date'] . ' ' . $processed_event['start_time'];
        $end = $processed_event['end_date'] . ' ' . $processed_event['end_time'];
        
        $start_datetime = date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $start ) );
        
        // If same day, just show end time
        if ( $processed_event['start_date'] === $processed_event['end_date'] ) {
            $end_time = date_i18n( get_option( 'time_format' ), strtotime( $end ) );
            return sprintf( '%s - %s', $start_datetime, $end_time );
        } else {
            $end_datetime = date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $end ) );
            return sprintf( '%s - %s', $start_datetime, $end_datetime );
        }
    }
    
    /**
     * Validate processed event has all required fields
     *
     * @param array $processed_event Processed event data
     * @return bool True if valid
     */
    public function validate_processed_event( $processed_event ) {
        $required_fields = [
            'id',
            'title',
            'start_date',
            'start_time',
            'end_date',
            'end_time',
            'start_date_utc',
            'end_date_utc',
            'duration',
            'timezone',
            'jurisdiction',
            'source_url',
        ];
        
        foreach ( $required_fields as $field ) {
            if ( ! isset( $processed_event[ $field ] ) || empty( $processed_event[ $field ] ) ) {
                Legistar_Sync_Logger::error( 'Processed event missing required field', [
                    'event_id' => $processed_event['id'] ?? 'unknown',
                    'missing_field' => $field,
                ] );
                return false;
            }
        }
        
        return true;
    }
}