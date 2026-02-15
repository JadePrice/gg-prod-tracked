<?php
/**
 * Storage management for Library Core events
 */
class LC_Storage {
    
    private $wpdb;
    private $table_prefix;
    
    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->table_prefix = $wpdb->prefix . 'lc_';
    }
    
    /**
     * Store event with versioning
     */
    public function store_event( LC_Event $event, bool $force_update = false ): int {
        $this->wpdb->query( 'START TRANSACTION' );
        
        try {
            // Check for existing event
            $existing = $this->get_event_by_source(
                $event->source_system,
                $event->event_id
            );
            
            if ( $existing ) {
                // Check if content changed
                $new_hash = $this->calculate_hash( $event->raw_data );
                $existing_hash = $existing['metadata']['raw_hash'] ?? '';
                
                if ( $existing_hash === $new_hash && ! $force_update ) {
                    // No changes, just update last_checked
                    $this->update_last_checked( $existing['id'] );
                    return $existing['id'];
                }
                
                // Create new version if version changed
                if ( $event->version > $existing['version'] ) {
                    $this->create_version( $existing['id'], $event );
                }
                
                // Update main event
                $event_id = $this->update_event( $existing['id'], $event );
            } else {
                // Insert new event
                $event_id = $this->insert_event( $event );
                
                // Create initial version
                $this->create_version( $event_id, $event );
            }
            
            // Store search index
            $this->update_search_index( $event_id, $event );
            
            $this->wpdb->query( 'COMMIT' );
            return $event_id;
            
        } catch ( Exception $e ) {
            $this->wpdb->query( 'ROLLBACK' );
            LC_Error::log( 'storage', 'Failed to store event', [
                'source' => $event->source_system,
                'event_id' => $event->event_id,
                'error' => $e->getMessage(),
            ] );
            throw $e;
        }
    }
    
    /**
     * Insert new event
     */
    private function insert_event( LC_Event $event ): int {
        $data = $event->to_array();
        
        // Prepare database fields
        $db_data = [
            'event_uuid' => wp_generate_uuid4(),
            
            // Universal Event fields
            'event_id' => $event->event_id,
            'title' => $event->title,
            'datetime' => $event->datetime,
            'location' => $event->location,
            'jurisdiction' => $event->jurisdiction,
            'source_url' => $event->source_url,
            
            'date_original' => $event->date_original,
            'time_original' => $event->time_original,
            
            'virtual_links' => $event->virtual_links ? json_encode( $event->virtual_links ) : null,
            'virtual' => $event->virtual ? 1 : 0,
            'hybrid' => $event->hybrid ? 1 : 0,
            
            'canceled' => $event->canceled ? 1 : 0,
            
            'agenda_url' => $event->agenda_url,
            'accessible_agenda_url' => $event->accessible_agenda_url,
            'minutes_url' => $event->minutes_url,
            'video_url' => $event->video_url,
            'ical_url' => $event->ical_url,
            'details_url' => $event->details_url,
            
            'scraped_year' => $event->scraped_year,
            'timezone' => $event->timezone,
            'timezone_offset' => $event->timezone_offset,
            'version' => $event->version,
            'first_seen' => $event->first_seen,
            'last_updated' => $event->last_updated,
            
            'body_id' => $event->body_id,
            'event_guid' => $event->event_guid,
            'last_modified' => $event->last_modified,
            
            // Library Core metadata
            'source_system' => $event->source_system,
            'event_type' => $event->event_type,
            'normalized_data' => json_encode( $data['normalized_data'] ),
            'raw_data' => $event->raw_data ? gzcompress( $event->raw_data ) : null,
            'raw_format' => $event->raw_format,
            'ingestion_date' => current_time( 'mysql', true ),
            'last_checked' => current_time( 'mysql', true ),
            'next_check' => $this->calculate_next_check( $event->source_system ),
            'status' => 'active',
        ];
        
        $result = $this->wpdb->insert(
            $this->table_prefix . 'events',
            $db_data,
            $this->get_column_formats( $db_data )
        );
        
        if ( ! $result ) {
            throw new Exception( 'Failed to insert event: ' . $this->wpdb->last_error );
        }
        
        return $this->wpdb->insert_id;
    }
    
    /**
     * Create version snapshot
     */
    private function create_version( int $event_id, LC_Event $event ): void {
        $version_data = [
            'event_id' => $event_id,
            'version' => $event->version,
            'normalized_data' => json_encode( $event->normalized_data ),
            'change_summary' => $this->generate_change_summary( $event_id, $event ),
            'created_at' => current_time( 'mysql', true ),
        ];
        
        $this->wpdb->insert(
            $this->table_prefix . 'event_versions',
            $version_data,
            $this->get_column_formats( $version_data )
        );
    }
    
    /**
     * Get event by ID
     */
    public function get_event( int $event_id, bool $include_relationships = true ): ?array {
        $query = $this->wpdb->prepare( "
            SELECT e.*,
                   IF(e.raw_data IS NOT NULL, LENGTH(e.raw_data), 0) as compressed_size
            FROM {$this->table_prefix}events e
            WHERE e.id = %d AND e.status = 'active'
        ", $event_id );
        
        $event = $this->wpdb->get_row( $query, ARRAY_A );
        
        if ( ! $event ) {
            return null;
        }
        
        // Decompress raw data if needed
        if ( $event['raw_data'] ) {
            $event['raw_data'] = gzuncompress( $event['raw_data'] );
        }
        
        // Decode JSON fields
        $event['virtual_links'] = $event['virtual_links'] ? json_decode( $event['virtual_links'], true ) : [];
        $event['normalized_data'] = json_decode( $event['normalized_data'], true );
        
        // Get relationships
        if ( $include_relationships ) {
            $event['relationships'] = $this->get_event_relationships( $event_id );
        }
        
        // Get version history
        $event['versions'] = $this->get_event_versions( $event_id );
        
        return $event;
    }
    
    /**
     * Query events with filters
     */
    public function query_events( array $args = [] ): array {
        $defaults = [
            'jurisdiction' => null,
            'event_type' => null,
            'source_system' => null,
            'date_from' => null,
            'date_to' => null,
            'virtual' => null,
            'canceled' => null,
            'search' => null,
            'per_page' => 50,
            'page' => 1,
            'orderby' => 'datetime',
            'order' => 'DESC',
        ];
        
        $args = wp_parse_args( $args, $defaults );
        
        $where = [ "e.status = 'active'" ];
        $values = [];
        
        if ( $args['jurisdiction'] ) {
            $where[] = "e.jurisdiction = %s";
            $values[] = $args['jurisdiction'];
        }
        
        if ( $args['event_type'] ) {
            $where[] = "e.event_type = %s";
            $values[] = $args['event_type'];
        }
        
        if ( $args['source_system'] ) {
            $where[] = "e.source_system = %s";
            $values[] = $args['source_system'];
        }
        
        if ( $args['date_from'] ) {
            $where[] = "e.datetime >= %s";
            $values[] = $args['date_from'];
        }
        
        if ( $args['date_to'] ) {
            $where[] = "e.datetime <= %s";
            $values[] = $args['date_to'];
        }
        
        if ( $args['virtual'] !== null ) {
            $where[] = "e.virtual = %d";
            $values[] = $args['virtual'] ? 1 : 0;
        }
        
        if ( $args['canceled'] !== null ) {
            $where[] = "e.canceled = %d";
            $values[] = $args['canceled'] ? 1 : 0;
        }
        
        // Text search
        if ( $args['search'] ) {
            $search_where = [];
            
            // Search in main table
            $search_where[] = "(e.title LIKE %s OR e.location LIKE %s)";
            $search_value = '%' . $this->wpdb->esc_like( $args['search'] ) . '%';
            $values[] = $search_value;
            $values[] = $search_value;
            
            // Search in search table
            $search_where[] = "EXISTS (
                SELECT 1 FROM {$this->table_prefix}event_search s 
                WHERE s.event_id = e.id 
                AND MATCH(s.title, s.content, s.metadata) AGAINST (%s IN BOOLEAN MODE)
            )";
            $values[] = $args['search'];
            
            $where[] = '(' . implode( ' OR ', $search_where ) . ')';
        }
        
        $where_clause = implode( ' AND ', $where );
        
        // Build query
        $query = $this->wpdb->prepare( "
            SELECT SQL_CALC_FOUND_ROWS e.id, e.event_id, e.title, e.datetime, 
                   e.location, e.jurisdiction, e.event_type, e.source_system,
                   e.virtual, e.hybrid, e.canceled,
                   e.agenda_url, e.video_url,
                   COUNT(r.relationship_id) as related_count
            FROM {$this->table_prefix}events e
            LEFT JOIN {$this->table_prefix}event_relationships r ON e.id = r.source_event_id
            WHERE {$where_clause}
            GROUP BY e.id
            ORDER BY e.{$args['orderby']} {$args['order']}
            LIMIT %d, %d
        ", ...array_merge(
            $values,
            [ ( $args['page'] - 1 ) * $args['per_page'], $args['per_page'] ]
        ) );
        
        $events = $this->wpdb->get_results( $query, ARRAY_A );
        $total = $this->wpdb->get_var( "SELECT FOUND_ROWS()" );
        
        return [
            'events' => $events,
            'total' => (int) $total,
            'pages' => ceil( $total / $args['per_page'] ),
            'page' => $args['page'],
        ];
    }
    
    /**
     * Helper methods
     */
    private function calculate_hash( $data ): string {
        return hash( 'sha256', $data ?? '' );
    }
    
    private function calculate_next_check( string $source_system ): string {
        $intervals = [
            'congress_gov' => '+1 hour',
            'legiscan' => '+12 hours',
            'legistar' => '+6 hours',
            'data_gov' => '+1 day',
        ];
        
        $interval = $intervals[ $source_system ] ?? '+1 day';
        return date( 'Y-m-d H:i:s', strtotime( $interval ) );
    }
    
    private function get_column_formats( array $data ): array {
        $formats = [];
        foreach ( $data as $value ) {
            if ( is_int( $value ) ) {
                $formats[] = '%d';
            } elseif ( is_float( $value ) ) {
                $formats[] = '%f';
            } else {
                $formats[] = '%s';
            }
        }
        return $formats;
    }
    
    private function update_search_index( int $event_id, LC_Event $event ): void {
        // Extract searchable content from event
        $content = $event->title . ' ' . $event->location . ' ' . $event->jurisdiction;
        
        if ( $event->normalized_data && isset( $event->normalized_data['description'] ) ) {
            $content .= ' ' . $event->normalized_data['description'];
        }
        
        $search_data = [
            'event_id' => $event_id,
            'title' => $event->title,
            'content' => $content,
            'metadata' => implode( ' ', [
                $event->event_type,
                $event->jurisdiction,
                $event->source_system,
            ] ),
        ];
        
        // Update or insert search index
        $existing = $this->wpdb->get_var( $this->wpdb->prepare(
            "SELECT event_id FROM {$this->table_prefix}event_search WHERE event_id = %d",
            $event_id
        ) );
        
        if ( $existing ) {
            $this->wpdb->update(
                $this->table_prefix . 'event_search',
                $search_data,
                [ 'event_id' => $event_id ],
                $this->get_column_formats( $search_data ),
                [ '%d' ]
            );
        } else {
            $this->wpdb->insert(
                $this->table_prefix . 'event_search',
                $search_data,
                $this->get_column_formats( $search_data )
            );
        }
    }
}