<?php
/**
 * TEC Venue Manager Class
 *
 * Manages venue creation and retrieval for The Events Calendar
 *
 * @package Legistar_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handles venue creation and lookup
 */
class Legistar_Sync_TEC_Venue_Manager {
    
    /**
     * Venue cache to avoid repeated database queries
     *
     * @var array
     */
    private $venue_cache = [];
    
    /**
     * Get or create a venue
     *
     * @param string $location   Venue location string
     * @param bool   $is_virtual Whether this is a virtual venue
     * @return int|null Venue ID or null if failed
     */
    public function get_or_create_venue( $location, $is_virtual = false ) {
        // Normalize venue name
        $venue_name = $this->normalize_venue_name( $location, $is_virtual );
        
        // Check cache first
        if ( isset( $this->venue_cache[ $venue_name ] ) ) {
            return $this->venue_cache[ $venue_name ];
        }
        
        // Try to find existing venue
        $venue_id = $this->find_venue( $venue_name );
        
        if ( $venue_id ) {
            $this->venue_cache[ $venue_name ] = $venue_id;
            return $venue_id;
        }
        
        // Create new venue
        $venue_id = $this->create_venue( $venue_name, $location, $is_virtual );
        
        if ( $venue_id ) {
            $this->venue_cache[ $venue_name ] = $venue_id;
        }
        
        return $venue_id;
    }
    
    /**
     * Normalize venue name for consistency
     *
     * @param string $location   Raw location string
     * @param bool   $is_virtual Whether this is virtual
     * @return string Normalized venue name
     */
    private function normalize_venue_name( $location, $is_virtual ) {
        // Virtual meetings get a standard name
        if ( $is_virtual || empty( $location ) ) {
            return 'Virtual Meeting';
        }
        
        // Clean up the location string
        $venue_name = trim( $location );
        $venue_name = preg_replace( '/\s+/', ' ', $venue_name );
        
        // If still empty, use TBA
        if ( empty( $venue_name ) ) {
            return 'To Be Announced';
        }
        
        return $venue_name;
    }
    
    /**
     * Find existing venue by name
     *
     * @param string $venue_name Venue name to search for
     * @return int|null Venue ID or null if not found
     */
    private function find_venue( $venue_name ) {
        global $wpdb;
        
        // Case-insensitive search for venue
        $venue_id = $wpdb->get_var( $wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} 
             WHERE post_type = 'tribe_venue' 
             AND post_status = 'publish' 
             AND LOWER(post_title) = LOWER(%s)
             LIMIT 1",
            $venue_name
        ) );
        
        if ( $venue_id ) {
            Legistar_Sync_Logger::info( 'Found existing venue', [
                'venue_name' => $venue_name,
                'venue_id' => $venue_id,
            ] );
        }
        
        return $venue_id ? (int) $venue_id : null;
    }
    
    /**
     * Create a new venue
     *
     * @param string $venue_name Normalized venue name
     * @param string $location   Original location string
     * @param bool   $is_virtual Whether this is virtual
     * @return int|null Venue ID or null if failed
     */
    private function create_venue( $venue_name, $location, $is_virtual ) {
        // Try TEC API first
        if ( function_exists( 'tribe_create_venue' ) ) {
            $venue_id = $this->create_venue_via_tec_api( $venue_name, $location, $is_virtual );
            if ( $venue_id ) {
                return $venue_id;
            }
        }
        
        // Fallback to WordPress functions
        return $this->create_venue_via_wp_functions( $venue_name, $location, $is_virtual );
    }
    
    /**
     * Create venue using TEC API
     *
     * @param string $venue_name Normalized venue name
     * @param string $location   Original location string
     * @param bool   $is_virtual Whether this is virtual
     * @return int|null Venue ID or null if failed
     */
    private function create_venue_via_tec_api( $venue_name, $location, $is_virtual ) {
        try {
            $venue_data = [
                'Venue' => $venue_name,
            ];
            
            if ( ! $is_virtual ) {
                // For physical venues, use the location as address
                $venue_data['Address'] = $location;
                $venue_data['ShowMap'] = true;
                $venue_data['ShowMapLink'] = true;
            } else {
                // Virtual venues have no address
                $venue_data['Address'] = '';
                $venue_data['City'] = '';
                $venue_data['State'] = '';
                $venue_data['Country'] = '';
                $venue_data['Zip'] = '';
                $venue_data['ShowMap'] = false;
                $venue_data['ShowMapLink'] = false;
            }
            
            $venue_id = tribe_create_venue( $venue_data );
            
            if ( is_wp_error( $venue_id ) ) {
                Legistar_Sync_Logger::error( 'TEC API venue creation failed', [
                    'error' => $venue_id->get_error_message(),
                    'venue_name' => $venue_name,
                ] );
                return null;
            }
            
            if ( ! $venue_id ) {
                Legistar_Sync_Logger::error( 'TEC API venue creation returned false', [
                    'venue_name' => $venue_name,
                ] );
                return null;
            }
            
            Legistar_Sync_Logger::success( 'Venue created via TEC API', [
                'venue_name' => $venue_name,
                'venue_id' => $venue_id,
                'is_virtual' => $is_virtual,
            ] );
            
            return (int) $venue_id;
            
        } catch ( Exception $e ) {
            Legistar_Sync_Logger::error( 'Exception in TEC API venue creation', [
                'error' => $e->getMessage(),
                'venue_name' => $venue_name,
            ] );
            return null;
        }
    }
    
    /**
     * Create venue using WordPress functions
     *
     * @param string $venue_name Normalized venue name
     * @param string $location   Original location string
     * @param bool   $is_virtual Whether this is virtual
     * @return int|null Venue ID or null if failed
     */
    private function create_venue_via_wp_functions( $venue_name, $location, $is_virtual ) {
        try {
            $post_data = [
                'post_title'   => $venue_name,
                'post_type'    => 'tribe_venue',
                'post_status'  => 'publish',
                'post_content' => '',
            ];
            
            $venue_id = wp_insert_post( $post_data, true );
            
            if ( is_wp_error( $venue_id ) ) {
                Legistar_Sync_Logger::error( 'wp_insert_post venue creation failed', [
                    'error' => $venue_id->get_error_message(),
                    'venue_name' => $venue_name,
                ] );
                return null;
            }
            
            if ( ! $venue_id ) {
                Legistar_Sync_Logger::error( 'wp_insert_post venue creation returned 0', [
                    'venue_name' => $venue_name,
                ] );
                return null;
            }
            
            // Add venue metadata
            if ( ! $is_virtual ) {
                update_post_meta( $venue_id, '_VenueAddress', $location );
                update_post_meta( $venue_id, '_VenueShowMap', 'true' );
                update_post_meta( $venue_id, '_VenueShowMapLink', 'true' );
            } else {
                update_post_meta( $venue_id, '_VenueAddress', '' );
                update_post_meta( $venue_id, '_VenueCity', '' );
                update_post_meta( $venue_id, '_VenueState', '' );
                update_post_meta( $venue_id, '_VenueCountry', '' );
                update_post_meta( $venue_id, '_VenueZip', '' );
                update_post_meta( $venue_id, '_VenueShowMap', 'false' );
                update_post_meta( $venue_id, '_VenueShowMapLink', 'false' );
            }
            
            // Mark as Legistar-created
            update_post_meta( $venue_id, '_legistar_created', '1' );
            
            Legistar_Sync_Logger::success( 'Venue created via WordPress functions', [
                'venue_name' => $venue_name,
                'venue_id' => $venue_id,
                'is_virtual' => $is_virtual,
            ] );
            
            return (int) $venue_id;
            
        } catch ( Exception $e ) {
            Legistar_Sync_Logger::error( 'Exception in wp_insert_post venue creation', [
                'error' => $e->getMessage(),
                'venue_name' => $venue_name,
            ] );
            return null;
        }
    }
    
    /**
     * Get all Legistar-created venues
     *
     * @return array Array of venue IDs
     */
    public function get_legistar_venues() {
        global $wpdb;
        
        $venue_ids = $wpdb->get_col(
            "SELECT post_id FROM {$wpdb->postmeta} 
             WHERE meta_key = '_legistar_created' 
             AND meta_value = '1'"
        );
        
        return array_map( 'intval', $venue_ids );
    }
    
    /**
     * Clean up unused venues
     *
     * Removes Legistar-created venues that are not associated with any events
     *
     * @return int Number of venues deleted
     */
    public function cleanup_unused_venues() {
        global $wpdb;
        
        $deleted = 0;
        $legistar_venues = $this->get_legistar_venues();
        
        foreach ( $legistar_venues as $venue_id ) {
            // Check if venue is used by any events
            $used_by = $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->postmeta} 
                 WHERE meta_key = '_EventVenueID' 
                 AND meta_value = %d",
                $venue_id
            ) );
            
            // Delete if not used
            if ( $used_by == 0 ) {
                if ( wp_delete_post( $venue_id, true ) ) {
                    $deleted++;
                    Legistar_Sync_Logger::info( 'Deleted unused venue', [
                        'venue_id' => $venue_id,
                    ] );
                }
            }
        }
        
        return $deleted;
    }
    
    /**
     * Get venue ID by name (cached)
     *
     * @param string $venue_name Venue name
     * @return int|null Venue ID or null
     */
    public function get_venue_id( $venue_name ) {
        $normalized = $this->normalize_venue_name( $venue_name, false );
        
        if ( isset( $this->venue_cache[ $normalized ] ) ) {
            return $this->venue_cache[ $normalized ];
        }
        
        $venue_id = $this->find_venue( $normalized );
        
        if ( $venue_id ) {
            $this->venue_cache[ $normalized ] = $venue_id;
        }
        
        return $venue_id;
    }
    
    /**
     * Clear venue cache
     */
    public function clear_cache() {
        $this->venue_cache = [];
    }
    
    /**
     * Get venue statistics
     *
     * @return array Venue statistics
     */
    public function get_stats() {
        global $wpdb;
        
        $total_venues = wp_count_posts( 'tribe_venue' )->publish ?? 0;
        
        $legistar_venues = count( $this->get_legistar_venues() );
        
        $virtual_venue_id = $this->find_venue( 'Virtual Meeting' );
        $virtual_events = 0;
        if ( $virtual_venue_id ) {
            $virtual_events = $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->postmeta} 
                 WHERE meta_key = '_EventVenueID' 
                 AND meta_value = %d",
                $virtual_venue_id
            ) );
        }
        
        return [
            'total_venues' => $total_venues,
            'legistar_venues' => $legistar_venues,
            'virtual_venue_id' => $virtual_venue_id,
            'virtual_events' => $virtual_events,
            'cache_size' => count( $this->venue_cache ),
        ];
    }
}