<?php
/**
 * TEC Event Creator Class
 *
 * Creates and updates events in The Events Calendar
 *
 * @package Legistar_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handles creating/updating TEC events from processed data
 */
class Legistar_Sync_TEC_Event_Creator {
    
    /**
     * Venue manager
     *
     * @var Legistar_Sync_TEC_Venue_Manager
     */
    private $venue_manager;
    
    /**
     * Constructor
     */
    public function __construct() {
        require_once LEGISTAR_SYNC_INCLUDES_DIR . 'tec/class-tec-venue-manager.php';
        $this->venue_manager = new Legistar_Sync_TEC_Venue_Manager();
    }
    
    /**
     * Create new event
     *
     * @param array $processed_event Processed event data
     * @return int|false Event post ID or false on failure
     */
    public function create( $processed_event ) {
        // Validate event data
        $processor = new Legistar_Sync_Event_Processor();
        if ( ! $processor->validate_processed_event( $processed_event ) ) {
            Legistar_Sync_Logger::error( 'Cannot create event - validation failed', [
                'event_id' => $processed_event['id'] ?? 'unknown',
            ] );
            return false;
        }
        
        try {
            // Try TEC API first
            if ( function_exists( 'tribe_create_event' ) ) {
                $event_id = $this->create_via_tec_api( $processed_event );
                if ( $event_id ) {
                    return $event_id;
                }
            }
            
            // Fallback to WordPress functions
            return $this->create_via_wp_functions( $processed_event );
            
        } catch ( Exception $e ) {
            Legistar_Sync_Logger::error( 'Exception creating event', [
                'event_id' => $processed_event['id'],
                'error' => $e->getMessage(),
            ] );
            return false;
        }
    }
    
    /**
     * Update existing event
     *
     * @param int   $post_id         WordPress post ID
     * @param array $processed_event Processed event data
     * @return int|false Post ID or false on failure
     */
    public function update( $post_id, $processed_event ) {
        if ( ! $post_id || ! get_post( $post_id ) ) {
            Legistar_Sync_Logger::error( 'Invalid post ID for update', [
                'post_id' => $post_id,
                'event_id' => $processed_event['id'] ?? 'unknown',
            ] );
            return false;
        }
        
        try {
            // Try TEC API first
            if ( function_exists( 'tribe_update_event' ) ) {
                $result = $this->update_via_tec_api( $post_id, $processed_event );
                if ( $result ) {
                    return $post_id;
                }
            }
            
            // Fallback to WordPress functions
            return $this->update_via_wp_functions( $post_id, $processed_event );
            
        } catch ( Exception $e ) {
            Legistar_Sync_Logger::error( 'Exception updating event', [
                'post_id' => $post_id,
                'event_id' => $processed_event['id'],
                'error' => $e->getMessage(),
            ] );
            return false;
        }
    }
    
    /**
     * Create event via TEC API
     *
     * @param array $event Processed event data
     * @return int|false Event ID or false
     */
    private function create_via_tec_api( $event ) {
        // Handle venue
        $venue_id = null;
        if ( ! empty( $event['location'] ) ) {
            $venue_id = $this->venue_manager->get_or_create_venue(
                $event['location'],
                $event['virtual']
            );
        }
        
        // Build TEC event data
        $tec_data = [
            'post_title'   => $event['title'],
            'post_content' => $event['description'],
            'post_status'  => 'publish',
            'EventStartDate' => $event['start_date'] . ' ' . $event['start_time'],
            'EventEndDate'   => $event['end_date'] . ' ' . $event['end_time'],
            'EventTimezone'  => $event['timezone'],
            'EventShowMapLink' => true,
            'EventShowMap'     => true,
        ];
        
        if ( $venue_id ) {
            $tec_data['Venue'] = [ 'VenueID' => $venue_id ];
        }
        
        // Create event
        $event_id = tribe_create_event( $tec_data );
        
        if ( is_wp_error( $event_id ) ) {
            Legistar_Sync_Logger::error( 'TEC API create failed', [
                'error' => $event_id->get_error_message(),
                'legistar_id' => $event['id'],
            ] );
            return false;
        }
        
        if ( ! $event_id ) {
            return false;
        }
        
        // Add Legistar metadata
        $this->add_legistar_metadata( $event_id, $event );
        
        // Add taxonomies
        $this->add_taxonomies( $event_id, $event );
        
        // Add tags
        $this->add_tags( $event_id, $event );
        
        // Update TEC custom table
        $this->update_tec_table( $event_id, $event );
        
        Legistar_Sync_Logger::success( 'Event created via TEC API', [
            'post_id' => $event_id,
            'legistar_id' => $event['id'],
            'title' => $event['title'],
        ] );
        
        return $event_id;
    }
    
    /**
     * Create event via WordPress functions
     *
     * @param array $event Processed event data
     * @return int|false Event ID or false
     */
    private function create_via_wp_functions( $event ) {
        // Handle venue
        $venue_id = null;
        if ( ! empty( $event['location'] ) ) {
            $venue_id = $this->venue_manager->get_or_create_venue(
                $event['location'],
                $event['virtual']
            );
        }
        
        // Create post
        $post_data = [
            'post_title'   => $event['title'],
            'post_content' => $event['description'],
            'post_type'    => 'tribe_events',
            'post_status'  => 'publish',
            'meta_input'   => $this->get_all_metadata( $event, $venue_id ),
        ];
        
        $event_id = wp_insert_post( $post_data, true );
        
        if ( is_wp_error( $event_id ) ) {
            Legistar_Sync_Logger::error( 'wp_insert_post failed', [
                'error' => $event_id->get_error_message(),
                'legistar_id' => $event['id'],
            ] );
            return false;
        }
        
        if ( ! $event_id ) {
            return false;
        }
        
        // Add taxonomies
        $this->add_taxonomies( $event_id, $event );
        
        // Add tags
        $this->add_tags( $event_id, $event );
        
        // Update TEC custom table
        $this->update_tec_table( $event_id, $event );
        
        Legistar_Sync_Logger::success( 'Event created via WordPress', [
            'post_id' => $event_id,
            'legistar_id' => $event['id'],
            'title' => $event['title'],
        ] );
        
        return $event_id;
    }
    
    /**
     * Update event via TEC API
     *
     * @param int   $post_id Post ID
     * @param array $event   Processed event data
     * @return bool Success
     */
    private function update_via_tec_api( $post_id, $event ) {
        // Handle venue
        $venue_id = null;
        if ( ! empty( $event['location'] ) ) {
            $venue_id = $this->venue_manager->get_or_create_venue(
                $event['location'],
                $event['virtual']
            );
        }
        
        // Build update data
        $tec_data = [
            'ID' => $post_id,
            'post_title'   => $event['title'],
            'post_content' => $event['description'],
            'EventStartDate' => $event['start_date'] . ' ' . $event['start_time'],
            'EventEndDate'   => $event['end_date'] . ' ' . $event['end_time'],
            'EventTimezone'  => $event['timezone'],
        ];
        
        if ( $venue_id ) {
            $tec_data['Venue'] = [ 'VenueID' => $venue_id ];
        }
        
        // Update event
        $result = tribe_update_event( $post_id, $tec_data );
        
        if ( is_wp_error( $result ) ) {
            Legistar_Sync_Logger::error( 'TEC API update failed', [
                'error' => $result->get_error_message(),
                'post_id' => $post_id,
            ] );
            return false;
        }
        
        // Update Legistar metadata
        $this->update_legistar_metadata( $post_id, $event );
        
        // Update taxonomies
        $this->add_taxonomies( $post_id, $event );
        
        // Update tags
        $this->add_tags( $post_id, $event );
        
        // Update TEC table
        $this->update_tec_table( $post_id, $event );
        
        Legistar_Sync_Logger::info( 'Event updated via TEC API', [
            'post_id' => $post_id,
            'legistar_id' => $event['id'],
        ] );
        
        return true;
    }
    
    /**
     * Update event via WordPress functions
     *
     * @param int   $post_id Post ID
     * @param array $event   Processed event data
     * @return int|false Post ID or false
     */
    private function update_via_wp_functions( $post_id, $event ) {
        // Handle venue
        $venue_id = null;
        if ( ! empty( $event['location'] ) ) {
            $venue_id = $this->venue_manager->get_or_create_venue(
                $event['location'],
                $event['virtual']
            );
        }
        
        // Update post
        $post_data = [
            'ID' => $post_id,
            'post_title'   => $event['title'],
            'post_content' => $event['description'],
        ];
        
        $result = wp_update_post( $post_data, true );
        
        if ( is_wp_error( $result ) ) {
            Legistar_Sync_Logger::error( 'wp_update_post failed', [
                'error' => $result->get_error_message(),
                'post_id' => $post_id,
            ] );
            return false;
        }
        
        // Update all metadata
        $metadata = $this->get_all_metadata( $event, $venue_id );
        foreach ( $metadata as $key => $value ) {
            update_post_meta( $post_id, $key, $value );
        }
        
        // Update taxonomies
        $this->add_taxonomies( $post_id, $event );
        
        // Update tags
        $this->add_tags( $post_id, $event );
        
        // Update TEC table
        $this->update_tec_table( $post_id, $event );
        
        Legistar_Sync_Logger::info( 'Event updated via WordPress', [
            'post_id' => $post_id,
            'legistar_id' => $event['id'],
        ] );
        
        return $post_id;
    }
    
    /**
     * Get all metadata for event
     *
     * @param array    $event    Processed event
     * @param int|null $venue_id Venue ID
     * @return array Metadata array
     */
    private function get_all_metadata( $event, $venue_id = null ) {
        $processor = new Legistar_Sync_Event_Processor();
        $meta = $processor->get_event_meta( $event );
        
        if ( $venue_id ) {
            $meta['_EventVenueID'] = $venue_id;
        }
        
        return $meta;
    }
    
    /**
     * Add Legistar metadata to event
     *
     * @param int   $post_id Post ID
     * @param array $event   Processed event
     */
    private function add_legistar_metadata( $post_id, $event ) {
        $processor = new Legistar_Sync_Event_Processor();
        $meta = $processor->get_event_meta( $event );
        
        foreach ( $meta as $key => $value ) {
            if ( strpos( $key, '_legistar' ) === 0 ) {
                update_post_meta( $post_id, $key, $value );
            }
        }
    }
    
    /**
     * Update Legistar metadata
     *
     * @param int   $post_id Post ID
     * @param array $event   Processed event
     */
    private function update_legistar_metadata( $post_id, $event ) {
        // Update version and timestamps
        update_post_meta( $post_id, '_legistar_version', $event['version'] );
        update_post_meta( $post_id, '_legistar_last_updated', $event['last_updated'] );
        
        // Update URLs (they might change)
        update_post_meta( $post_id, '_legistar_source_url', $event['source_url'] );
        update_post_meta( $post_id, '_legistar_agenda_url', $event['agenda_url'] );
        update_post_meta( $post_id, '_legistar_minutes_url', $event['minutes_url'] );
        update_post_meta( $post_id, '_legistar_video_url', $event['video_url'] );
        
        // Update virtual links
        if ( ! empty( $event['virtual_links'] ) ) {
            update_post_meta( $post_id, '_legistar_virtual_links', maybe_serialize( $event['virtual_links'] ) );
        }
    }
    
    /**
     * Add taxonomies to event
     *
     * @param int   $post_id Post ID
     * @param array $event   Processed event
     */
    private function add_taxonomies( $post_id, $event ) {
        // Jurisdiction taxonomy
        if ( ! empty( $event['jurisdiction'] ) && taxonomy_exists( 'legistar_jurisdiction' ) ) {
            wp_set_object_terms( $post_id, $event['jurisdiction'], 'legistar_jurisdiction', false );
        }
        
        // Meeting type taxonomy
        if ( ! empty( $event['meeting_type'] ) && taxonomy_exists( 'legistar_meeting_type' ) ) {
            wp_set_object_terms( $post_id, $event['meeting_type'], 'legistar_meeting_type', false );
        }
    }
    
    /**
     * Add tags to event
     *
     * @param int   $post_id Post ID
     * @param array $event   Processed event
     */
    private function add_tags( $post_id, $event ) {
        $tags = [];
        
        if ( ! empty( $event['virtual'] ) ) {
            $tags[] = 'Virtual';
        }
        
        if ( ! empty( $event['hybrid'] ) ) {
            $tags[] = 'Hybrid';
        }
        
        if ( ! empty( $tags ) ) {
            wp_set_post_tags( $post_id, $tags, false );
        }
    }
    
    /**
     * Update TEC custom table
     *
     * @param int   $post_id Post ID
     * @param array $event   Processed event
     */
    private function update_tec_table( $post_id, $event ) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'tribe_events';
        
        // Check if table exists
        if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_name'" ) !== $table_name ) {
            return;
        }
        
        // Prepare data
        $start_date = $event['start_date'] . ' ' . $event['start_time'];
        $end_date = $event['end_date'] . ' ' . $event['end_time'];
        
        // Insert or update
        $wpdb->replace(
            $table_name,
            [
                'post_id' => $post_id,
                'start_date' => $start_date,
                'end_date' => $end_date,
                'duration' => $event['duration'],
                'timezone' => $event['timezone'],
                'hide_from_upcoming' => 'no',
            ],
            [ '%d', '%s', '%s', '%d', '%s', '%s' ]
        );
    }
}