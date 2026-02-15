<?php
/**
 * Legistar API Client
 *
 * Handles communication with Legistar API
 *
 * @package Legistar_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Communicates with Legistar API to fetch event data
 */
class Legistar_Sync_API {
    
    /**
     * API base URL
     *
     * @var string
     */
    private $base_url;
    
    /**
     * Request timeout in seconds
     *
     * @var int
     */
    private $timeout = 30;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->base_url = get_option( 
            'legistar_api_base_url', 
            'https://legistar.glassgovernment.org/events/' 
        );
    }
    
    /**
     * Fetch events from API
     *
     * @param string $jurisdiction Jurisdiction (madison or dane)
     * @param array  $params       Query parameters
     * @return array Result with success, events, count, error
     */
    public function fetch_events( $jurisdiction, $params = [] ) {
        // Build API URL
        $url = $this->build_url( $jurisdiction, $params );
        
        Legistar_Sync_Logger::info( 'Fetching from API', [
            'jurisdiction' => $jurisdiction,
            'url' => $url,
            'params' => $params,
        ] );
        
        // Make request
        $response = wp_remote_get( $url, [
            'timeout' => $this->timeout,
            'headers' => [
                'Accept' => 'application/json',
            ],
        ] );
        
        // Check for errors
        if ( is_wp_error( $response ) ) {
            $error = $response->get_error_message();
            
            Legistar_Sync_Logger::error( 'API request failed', [
                'jurisdiction' => $jurisdiction,
                'error' => $error,
            ] );
            
            return [
                'success' => false,
                'error' => $error,
                'events' => [],
                'count' => 0,
            ];
        }
        
        // Get response code
        $code = wp_remote_retrieve_response_code( $response );
        if ( $code !== 200 ) {
            Legistar_Sync_Logger::error( 'API returned non-200 status', [
                'jurisdiction' => $jurisdiction,
                'status_code' => $code,
            ] );
            
            return [
                'success' => false,
                'error' => sprintf( 'API returned status code %d', $code ),
                'events' => [],
                'count' => 0,
            ];
        }
        
        // Parse JSON
        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );
        
        if ( json_last_error() !== JSON_ERROR_NONE ) {
            Legistar_Sync_Logger::error( 'JSON parse error', [
                'jurisdiction' => $jurisdiction,
                'error' => json_last_error_msg(),
            ] );
            
            return [
                'success' => false,
                'error' => 'Failed to parse JSON response',
                'events' => [],
                'count' => 0,
            ];
        }
        
        // Transform to universal format
        $events = $this->transform_to_universal_format( $data, $jurisdiction );
        
        Legistar_Sync_Logger::success( 'API fetch successful', [
            'jurisdiction' => $jurisdiction,
            'count' => count( $events ),
        ] );
        
        return [
            'success' => true,
            'events' => $events,
            'count' => count( $events ),
            'error' => null,
        ];
    }
    
    /**
     * Build API URL with parameters
     *
     * @param string $jurisdiction Jurisdiction
     * @param array  $params       Query parameters
     * @return string Complete URL
     */
    private function build_url( $jurisdiction, $params ) {
        $url = trailingslashit( $this->base_url ) . $jurisdiction;
        
        // Default parameters
        $defaults = [
            'days' => 90,
            'past' => 'false',
            'future' => 'true',
            'limit' => 200,
            'detailed' => '0',
        ];
        
        $params = wp_parse_args( $params, $defaults );
        
        // Add query string
        $url = add_query_arg( $params, $url );
        
        return $url;
    }
    
    /**
     * Transform API response to universal format
     *
     * @param array  $data         Raw API data
     * @param string $jurisdiction Jurisdiction
     * @return array Array of events in universal format
     */
    private function transform_to_universal_format( $data, $jurisdiction ) {
        if ( ! is_array( $data ) ) {
            return [];
        }
        
        $events = [];
        
        foreach ( $data as $item ) {
            $event = $this->transform_single_event( $item, $jurisdiction );
            if ( $event ) {
                $events[] = $event;
            }
        }
        
        return $events;
    }
    
    /**
     * Transform single event to universal format
     *
     * @param array  $item         Raw event data
     * @param string $jurisdiction Jurisdiction
     * @return array|null Universal format event or null
     */
    private function transform_single_event( $item, $jurisdiction ) {
        // Required fields
        if ( empty( $item['id'] ) || empty( $item['title'] ) || empty( $item['datetime'] ) ) {
            return null;
        }
        
        // Build event ID
        $event_id = $jurisdiction . '-' . $item['id'];
        
        // Extract data with defaults
        return [
            'event_id' => $event_id,
            'title' => $item['title'] ?? '',
            'datetime' => $item['datetime'] ?? '',
            'location' => $item['location'] ?? '',
            'jurisdiction' => $jurisdiction,
            'source_url' => $item['source_url'] ?? '',
            'agenda_url' => $item['agenda_url'] ?? '',
            'minutes_url' => $item['minutes_url'] ?? '',
            'video_url' => $item['video_url'] ?? '',
            'virtual' => (bool) ( $item['virtual'] ?? false ),
            'hybrid' => (bool) ( $item['hybrid'] ?? false ),
            'canceled' => (bool) ( $item['canceled'] ?? false ),
            'meeting_type' => $item['meeting_type'] ?? '',
            'virtual_links' => $item['virtual_links'] ?? [],
            'version' => (int) ( $item['version'] ?? 1 ),
            'first_seen' => $item['first_seen'] ?? current_time( 'mysql' ),
            'last_updated' => $item['last_updated'] ?? current_time( 'mysql' ),
            'scraped_year' => (int) ( $item['scraped_year'] ?? date( 'Y' ) ),
        ];
    }
    
    /**
     * Test API connection
     *
     * @param string $jurisdiction Jurisdiction to test
     * @return array Test results
     */
    public function test_connection( $jurisdiction = 'madison' ) {
        $result = $this->fetch_events( $jurisdiction, [
            'days' => 7,
            'limit' => 5,
        ] );
        
        return [
            'success' => $result['success'],
            'count' => $result['count'],
            'error' => $result['error'],
            'reachable' => $result['success'],
        ];
    }
}