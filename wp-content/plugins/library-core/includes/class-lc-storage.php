<?php
/**
 * Storage management for Library Core events
 */
class LC_Storage {
    
    private $wpdb;
    private $table_prefix;
    private $last_store_result = [];
    private const BOUNDARY_MODE_DRY_RUN = 'DRY_RUN';
    private const BOUNDARY_MODE_ENFORCE = 'ENFORCE';
    private const REASON_REGISTRY_UNAVAILABLE = 'registry_unavailable';
    private const REASON_MISSING_RAW_DATA_HASH = 'missing_raw_data_hash';
    private const REASON_INVALID_RAW_DATA_HASH = 'invalid_raw_data_hash';
    private const REASON_MISSING_JURISDICTION_FIELDS = 'missing_jurisdiction_fields';
    private const REASON_BOUNDARY_REJECTED = 'boundary_rejected';
    private const QUARANTINE_FALLBACK_MAX_BYTES = 1048576;
    private static $hash_warning_log_once = [];
    private static $missing_hash_source_allowlist = null;
    
    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->table_prefix = $wpdb->prefix . 'lc_';
    }
    
    /**
     * Store event with versioning
     */
    public function store_event( $event, $force_update = false ): int {
        [ $event, $force_update ] = $this->coerce_store_event_args( func_get_args(), $force_update );
        $this->record_store_result( [
            'ok' => false,
            'status' => 'invalid_payload',
            'code' => 'invalid_payload',
        ] );
        if ( ! ( $event instanceof LC_Event ) ) {
            return 0;
        }

        $this->wpdb->query( 'START TRANSACTION' );
        
        try {
            // Check for existing event
            $existing = $this->get_event_by_source(
                $event->source_system,
                $event->event_id
            );

            // WI boundary gate (canonical write boundary)
            $boundary_context = $this->build_boundary_context( $event );
            $boundary_mode = $this->resolve_boundary_mode();
            $boundary_validation = $this->validate_wi_boundary( $boundary_context );
            if ( is_wp_error( $boundary_validation ) ) {
                $allowlisted_missing_hash = $this->is_missing_hash_boundary_error( $boundary_validation )
                    && $this->is_source_allowlisted_for_missing_hash( (string) ( $boundary_context['source'] ?? '' ) );

                if ( $allowlisted_missing_hash ) {
                    $this->annotate_allowlisted_missing_hash( $event );
                    $this->log_hash_warning_once(
                        $event,
                        $boundary_context,
                        'allowlisted_store',
                        self::REASON_MISSING_RAW_DATA_HASH,
                        $boundary_mode
                    );
                } else {
                    $is_hash_boundary_error = $this->is_hash_boundary_error( $boundary_validation );
                    if ( ! ( $is_hash_boundary_error && $boundary_mode === self::BOUNDARY_MODE_DRY_RUN ) ) {
                        $this->record_boundary_decision( $event, $boundary_context, $boundary_validation, $boundary_mode );
                    }

                    if ( $is_hash_boundary_error ) {
                        $reason_code = $this->resolve_reason_code_from_error( $boundary_validation );
                        $outcome = ( $boundary_mode === self::BOUNDARY_MODE_DRY_RUN ) ? 'would_reject' : 'rejected';
                        $this->log_hash_warning_once( $event, $boundary_context, $outcome, $reason_code, $boundary_mode );
                    }
                }

                if ( ! $allowlisted_missing_hash && $boundary_mode === self::BOUNDARY_MODE_ENFORCE ) {
                    if ( $this->is_hash_boundary_error( $boundary_validation ) ) {
                        $this->record_store_result( $this->build_store_rejection_result( $event, $boundary_context, $boundary_validation, $boundary_mode ) );
                    } else {
                        $this->record_store_result( [
                            'ok' => false,
                            'status' => 'rejected',
                            'code' => 'boundary_rejected',
                            'reason_code' => $this->resolve_reason_code_from_error( $boundary_validation ),
                            'source_system' => (string) ( $boundary_context['source'] ?? '' ),
                            'event_id' => (string) $event->event_id,
                            'jurisdiction' => (string) $event->jurisdiction,
                        ] );
                    }
                    $this->wpdb->query( 'COMMIT' );
                    return 0;
                }
            }

            // Validate payload before any write
            $errors = [];
            if ( method_exists( $event, 'validate' ) ) {
                $errors = $event->validate();
            }
            if ( class_exists( 'LC_Schema' ) && method_exists( 'LC_Schema', 'validate_event' ) ) {
                $schema_errors = LC_Schema::validate_event( $event->to_array() );
                if ( ! empty( $schema_errors ) ) {
                    $errors = array_merge( $errors, $schema_errors );
                }
            }

            if ( ! empty( $errors ) ) {
                LC_Error::log( 'storage', 'Invalid event payload; skipping write', [
                    'source' => $event->source_system,
                    'event_id' => $event->event_id,
                    'errors' => $errors,
                ] );

                if ( $existing ) {
                    $this->update_last_checked( $existing['id'] );
                    $this->wpdb->query( 'COMMIT' );
                    $this->record_store_result( [
                        'ok' => true,
                        'status' => 'existing_unchanged_invalid_payload',
                        'event_id' => (int) $existing['id'],
                    ] );
                    return $existing['id'];
                }

                $this->wpdb->query( 'ROLLBACK' );
                $this->record_store_result( [
                    'ok' => false,
                    'status' => 'rejected',
                    'code' => 'invalid_event_payload',
                    'source_system' => (string) $event->source_system,
                    'event_id' => (string) $event->event_id,
                    'jurisdiction' => (string) $event->jurisdiction,
                    'errors' => array_values( $errors ),
                ] );
                return 0;
            }
            
            if ( $existing ) {
                // Check if content changed
                $new_hash = $this->normalize_raw_data_hash( (string) ( $boundary_context['raw_data_hash'] ?? '' ) );
                $existing_hash = $this->normalize_raw_data_hash( (string) ( $existing['raw_data_hash'] ?? '' ) );
                
                if ( $existing_hash !== '' && $existing_hash === $new_hash && ! $force_update ) {
                    // No changes, just update last_checked
                    $this->update_last_checked( $existing['id'] );
                    $this->record_store_result( [
                        'ok' => true,
                        'status' => 'unchanged',
                        'event_id' => (int) $existing['id'],
                    ] );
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
            $this->record_store_result( [
                'ok' => true,
                'status' => 'stored',
                'event_id' => (int) $event_id,
            ] );
            return $event_id;
            
        } catch ( Exception $e ) {
            $this->wpdb->query( 'ROLLBACK' );
            $this->record_store_result( [
                'ok' => false,
                'status' => 'exception',
                'code' => 'exception',
                'source_system' => (string) ( $event->source_system ?? '' ),
                'event_id' => (string) ( $event->event_id ?? '' ),
                'jurisdiction' => (string) ( $event->jurisdiction ?? '' ),
                'message' => $e->getMessage(),
            ] );
            LC_Error::log( 'storage', 'Failed to store event', [
                'source' => $event->source_system,
                'event_id' => $event->event_id,
                'error' => $e->getMessage(),
            ] );
            throw $e;
        }
    }

    public function get_last_store_result(): array {
        return is_array( $this->last_store_result ) ? $this->last_store_result : [];
    }

    private function record_store_result( array $result ): void {
        $this->last_store_result = $result;

        if ( function_exists( 'do_action' ) ) {
            do_action( 'lc_storage_store_result', $result );
        }
    }

    private function build_store_rejection_result(
        LC_Event $event,
        array $boundary_context,
        WP_Error $error,
        string $boundary_mode
    ): array {
        $reason_code = $this->resolve_reason_code_from_error( $error );
        $event_uuid = $this->extract_event_uuid( $event );

        return [
            'ok' => false,
            'status' => 'rejected',
            'code' => 'raw_data_hash_rejected',
            'reason_code' => $reason_code,
            'mode' => $boundary_mode,
            'source_system' => (string) ( $boundary_context['source'] ?? '' ),
            'event_id' => (string) $event->event_id,
            'event_uuid' => $event_uuid !== '' ? $event_uuid : null,
            'jurisdiction' => (string) $event->jurisdiction,
            'message' => $error->get_error_message(),
        ];
    }

    /**
     * Backward compatibility: tolerate legacy store_event(source, event_id, raw, date, force) callers.
     */
    private function coerce_store_event_args( array $args, $force_update ): array {
        $event = $args[0] ?? null;
        if ( $event instanceof LC_Event ) {
            return [ $event, (bool) $force_update ];
        }

        $legacy_event = $this->build_legacy_event_from_args( $args );
        if ( ! ( $legacy_event instanceof LC_Event ) ) {
            if ( class_exists( 'LC_Error' ) ) {
                LC_Error::log( 'storage', 'store_event received unsupported payload type', [
                    'arg0_type' => gettype( $event ),
                ] );
            }
            return [ null, false ];
        }

        $legacy_force = isset( $args[4] ) ? (bool) $args[4] : (bool) $force_update;
        return [ $legacy_event, $legacy_force ];
    }

    /**
     * Convert deprecated scalar/JSON ingest calls into LC_Event while preserving raw-data hash-at-entry.
     */
    private function build_legacy_event_from_args( array $args ): ?LC_Event {
        $source = isset( $args[0] ) ? strtolower( trim( (string) $args[0] ) ) : '';
        $event_id_raw = $args[1] ?? '';
        $raw_data = isset( $args[2] ) ? (string) $args[2] : '';
        $date_hint = isset( $args[3] ) ? trim( (string) $args[3] ) : '';

        if ( $source === '' || $event_id_raw === '' ) {
            return null;
        }

        $decoded = [];
        if ( $raw_data !== '' ) {
            $parsed = json_decode( $raw_data, true );
            if ( is_array( $parsed ) ) {
                $decoded = $parsed;
            }
        }

        $raw_material = $raw_data !== ''
            ? $raw_data
            : wp_json_encode( $decoded );
        $decoded_metadata = isset( $decoded['metadata'] ) && is_array( $decoded['metadata'] )
            ? $decoded['metadata']
            : [];
        $raw_hash = $this->resolve_raw_data_hash( $decoded, $decoded_metadata );

        $title = $this->first_non_empty( [
            $decoded['title'] ?? null,
            $decoded['EventBody'] ?? null,
            $decoded['Name'] ?? null,
            $decoded['MatterName'] ?? null,
            $decoded['dataset_title'] ?? null,
            $decoded['organization'] ?? null,
        ] );
        if ( $title === '' ) {
            $title = ucfirst( $source ) . ' Event ' . (string) $event_id_raw;
        }

        $datetime = $this->first_non_empty( [
            $decoded['datetime'] ?? null,
            $decoded['event_datetime'] ?? null,
            $decoded['EventDate'] ?? null,
            $decoded['event_date'] ?? null,
            $date_hint,
        ] );
        $parsed_ts = $datetime !== '' ? strtotime( $datetime ) : false;
        if ( $parsed_ts === false ) {
            $parsed_ts = current_time( 'timestamp', true );
        }
        $datetime = gmdate( 'Y-m-d H:i:s', (int) $parsed_ts );

        $jurisdiction_slug = sanitize_title( $this->first_non_empty( [
            $decoded['jurisdiction_slug'] ?? null,
            $decoded['metadata']['jurisdiction_slug'] ?? null,
            function_exists( 'get_option' ) ? get_option( 'glc_client_slug', '' ) : '',
            'madison',
        ] ) );
        if ( $jurisdiction_slug === '' ) {
            $jurisdiction_slug = 'madison';
        }

        $state_code = strtoupper( $this->first_non_empty( [
            $decoded['state'] ?? null,
            $decoded['metadata']['state'] ?? null,
            function_exists( 'get_option' ) ? get_option( 'lc_default_state', '' ) : '',
            'WI',
        ] ) );

        $jurisdiction = $this->first_non_empty( [
            $decoded['jurisdiction'] ?? null,
            $decoded['metadata']['jurisdiction'] ?? null,
            'us:' . strtolower( $state_code ) . ':dane:' . $jurisdiction_slug,
        ] );

        $source_url = $this->first_non_empty( [
            $decoded['source_url'] ?? null,
            $decoded['url'] ?? null,
            $decoded['EventInSiteURL'] ?? null,
            $decoded['EventAgendaFile'] ?? null,
            function_exists( 'home_url' ) ? home_url( '/' ) : '',
        ] );

        $event_type = $this->first_non_empty( [
            $decoded['event_type'] ?? null,
            $decoded['record_type'] ?? null,
            $decoded['metadata']['event_type'] ?? null,
        ] );
        if ( $event_type === '' ) {
            if ( $source === 'muckrock' ) {
                $event_type = 'foia_request';
            } elseif ( $source === 'data_gov' || $source === 'datagov' ) {
                $event_type = 'dataset';
            } else {
                $event_type = 'meeting';
            }
        }

        $normalized = [
            'event_id' => (string) $event_id_raw,
            'title' => $title,
            'datetime' => $datetime,
            'location' => $this->first_non_empty( [ $decoded['location'] ?? null, $decoded['EventLocation'] ?? null ] ),
            'jurisdiction' => $jurisdiction,
            'source_url' => $source_url,
            'state' => $state_code,
            'jurisdiction_type' => 'city',
            'jurisdiction_slug' => $jurisdiction_slug,
            'raw_data_hash' => $raw_hash,
            'metadata' => [
                'source_system' => $source,
                'event_type' => $event_type,
                'state' => $state_code,
                'jurisdiction_type' => 'city',
                'jurisdiction_slug' => $jurisdiction_slug,
                'raw_data_hash' => $raw_hash,
            ],
            'record' => $decoded,
        ];

        $event = LC_Event::from_normalized( $normalized );
        $event->source_system = $source;
        $event->event_type = $event_type;
        $event->raw_data = (string) $raw_material;
        $event->raw_format = 'json';
        $event->normalized_data = $normalized;

        return $event;
    }
    
    /**
     * Insert new event
     */
    private function insert_event( LC_Event $event ): int {
        $data = $event->to_array();
        $normalized = isset( $data['normalized_data'] ) && is_array( $data['normalized_data'] )
            ? $data['normalized_data']
            : [];
        $metadata = isset( $normalized['metadata'] ) && is_array( $normalized['metadata'] )
            ? $normalized['metadata']
            : [];
        $raw_hash = $this->normalize_raw_data_hash( $this->resolve_raw_data_hash( $normalized, $metadata ) );
        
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
            'raw_data_hash' => $raw_hash !== '' ? $raw_hash : null,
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
            'event_id' => null,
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

        if ( $args['event_id'] ) {
            $where[] = "e.event_id = %s";
            $values[] = $args['event_id'];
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
     * Find event by source system + event id
     */
    private function get_event_by_source( string $source_system, string $event_id ): ?array {
        $row = $this->wpdb->get_row( $this->wpdb->prepare(
            "SELECT * FROM {$this->table_prefix}events WHERE source_system = %s AND event_id = %s LIMIT 1",
            $source_system,
            $event_id
        ), ARRAY_A );

        if ( ! $row ) {
            return null;
        }

        $row['metadata'] = [
            'raw_hash' => $this->normalize_raw_data_hash( (string) ( $row['raw_data_hash'] ?? '' ) ),
        ];

        return $row;
    }

    /**
     * Update last checked timestamp
     */
    private function update_last_checked( int $event_id ): void {
        $this->wpdb->update(
            $this->table_prefix . 'events',
            [
                'last_checked' => current_time( 'mysql', true ),
            ],
            [ 'id' => $event_id ],
            [ '%s' ],
            [ '%d' ]
        );
    }

    /**
     * Update existing event
     */
    private function update_event( int $event_id, LC_Event $event ): int {
        $data = $event->to_array();
        $normalized = isset( $data['normalized_data'] ) && is_array( $data['normalized_data'] )
            ? $data['normalized_data']
            : [];
        $metadata = isset( $normalized['metadata'] ) && is_array( $normalized['metadata'] )
            ? $normalized['metadata']
            : [];
        $raw_hash = $this->normalize_raw_data_hash( $this->resolve_raw_data_hash( $normalized, $metadata ) );

        $db_data = [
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
            'source_system' => $event->source_system,
            'event_type' => $event->event_type,
            'normalized_data' => json_encode( $data['normalized_data'] ),
            'raw_data_hash' => $raw_hash !== '' ? $raw_hash : null,
            'raw_data' => $event->raw_data ? gzcompress( $event->raw_data ) : null,
            'raw_format' => $event->raw_format,
            'ingestion_date' => current_time( 'mysql', true ),
            'last_checked' => current_time( 'mysql', true ),
            'next_check' => $this->calculate_next_check( $event->source_system ),
            'status' => 'active',
        ];

        $this->wpdb->update(
            $this->table_prefix . 'events',
            $db_data,
            [ 'id' => $event_id ],
            $this->get_column_formats( $db_data ),
            [ '%d' ]
        );

        return $event_id;
    }

    /**
     * Get relationships for an event
     */
    private function get_event_relationships( int $event_id ): array {
        return $this->wpdb->get_results( $this->wpdb->prepare(
            "SELECT * FROM {$this->table_prefix}event_relationships WHERE source_event_id = %d",
            $event_id
        ), ARRAY_A );
    }

    /**
     * Get version history for an event
     */
    private function get_event_versions( int $event_id ): array {
        return $this->wpdb->get_results( $this->wpdb->prepare(
            "SELECT * FROM {$this->table_prefix}event_versions WHERE event_id = %d ORDER BY version DESC",
            $event_id
        ), ARRAY_A );
    }

    /**
     * Generate change summary for versions
     */
    private function generate_change_summary( int $event_id, LC_Event $event ): string {
        return 'Updated via Library Core storage';
    }

    /**
     * Validate scope boundary requirements by source policy.
     *
     * @return true|WP_Error
     */
    private function validate_wi_boundary( array $boundary_context ) {
        if ( ! class_exists( 'GG_Jurisdiction_Registry' ) ) {
            return new WP_Error(
                'lc_boundary_registry_unavailable',
                'Boundary registry unavailable; rejecting canonical write.',
                [ 'reason_code' => self::REASON_REGISTRY_UNAVAILABLE ]
            );
        }

        if ( $boundary_context['raw_data_hash'] === '' ) {
            return new WP_Error(
                'lc_boundary_missing_raw_data_hash',
                'raw_data_hash is required at canonical write boundary.',
                [ 'reason_code' => self::REASON_MISSING_RAW_DATA_HASH ]
            );
        }

        if ( ! $this->is_valid_raw_data_hash( (string) $boundary_context['raw_data_hash'] ) ) {
            return new WP_Error(
                'lc_boundary_invalid_raw_data_hash',
                'raw_data_hash must be a 64-character SHA-256 hex string.',
                [ 'reason_code' => self::REASON_INVALID_RAW_DATA_HASH ]
            );
        }

        if (
            $boundary_context['jurisdiction_type'] === ''
            || $boundary_context['jurisdiction_slug_raw'] === ''
            || $boundary_context['state_raw'] === ''
        ) {
            return new WP_Error(
                'lc_boundary_missing_jurisdiction_fields',
                'state, jurisdiction_type, and jurisdiction_slug are required for boundary validation.',
                [ 'reason_code' => self::REASON_MISSING_JURISDICTION_FIELDS ]
            );
        }

        return GG_Jurisdiction_Registry::validate(
            $boundary_context['source'],
            [
                'state' => $boundary_context['state_raw'],
                'jurisdiction_type' => $boundary_context['jurisdiction_type'],
                'jurisdiction_slug' => $boundary_context['jurisdiction_slug_raw'],
                'metadata_text' => $boundary_context['metadata_text'],
            ]
        );
    }

    /**
     * Extract boundary fields from event payload and canonical jurisdiction.
     */
    private function build_boundary_context( LC_Event $event ): array {
        $normalized = is_array( $event->normalized_data ) ? $event->normalized_data : [];
        $metadata = isset( $normalized['metadata'] ) && is_array( $normalized['metadata'] )
            ? $normalized['metadata']
            : [];

        $normalized_jurisdiction = isset( $normalized['jurisdiction'] ) && is_array( $normalized['jurisdiction'] )
            ? $normalized['jurisdiction']
            : [];
        $metadata_jurisdiction = isset( $metadata['jurisdiction'] ) && is_array( $metadata['jurisdiction'] )
            ? $metadata['jurisdiction']
            : [];

        $parsed = $this->parse_jurisdiction_components( (string) $event->jurisdiction );
        $derived_type = '';
        $derived_slug = '';

        if ( $parsed['city'] !== '' ) {
            $derived_type = 'city';
            $derived_slug = $parsed['city'];
        } elseif ( $parsed['county'] !== '' ) {
            $derived_type = 'county';
            $derived_slug = $parsed['county'];
        } elseif ( $parsed['state'] !== '' ) {
            $derived_type = 'state';
            $derived_slug = $parsed['state'];
        }

        $jurisdiction_type_raw = $this->first_non_empty( [
            $normalized['jurisdiction_type'] ?? null,
            $metadata['jurisdiction_type'] ?? null,
            $normalized_jurisdiction['type'] ?? null,
            $metadata_jurisdiction['type'] ?? null,
            $derived_type,
        ] );

        $jurisdiction_slug_raw = $this->first_non_empty( [
            $normalized['jurisdiction_slug'] ?? null,
            $metadata['jurisdiction_slug'] ?? null,
            $normalized_jurisdiction['slug'] ?? null,
            $metadata_jurisdiction['slug'] ?? null,
            $derived_slug,
        ] );

        $state_raw = $this->first_non_empty( [
            $normalized['state'] ?? null,
            $metadata['state'] ?? null,
            $normalized['jurisdiction_state'] ?? null,
            $metadata['jurisdiction_state'] ?? null,
            $normalized_jurisdiction['state'] ?? null,
            $metadata_jurisdiction['state'] ?? null,
            $parsed['state'],
        ] );

        $normalized_slug = class_exists( 'GG_Jurisdiction_Registry' )
            ? GG_Jurisdiction_Registry::normalize_jurisdiction_slug( $jurisdiction_slug_raw )
            : strtolower( trim( $jurisdiction_slug_raw ) );

        $state_normalized = class_exists( 'GG_Jurisdiction_Registry' )
            ? GG_Jurisdiction_Registry::normalize_jurisdiction_slug( $state_raw )
            : strtolower( trim( $state_raw ) );
        if ( $state_normalized === 'wi' ) {
            $state_normalized = 'wisconsin';
        }

        $source_raw = $this->sanitize_scalar_string( $event->source_system );
        $source = $this->normalize_source_for_quarantine( (string) $event->source_system );
        $policy = class_exists( 'GG_Jurisdiction_Registry' ) && method_exists( 'GG_Jurisdiction_Registry', 'resolve_policy' )
            ? GG_Jurisdiction_Registry::resolve_policy( $source )
            : 'STRICT_WI';

        return [
            'source_raw' => $source_raw,
            'source' => $source,
            'policy' => $policy,
            'jurisdiction_type' => strtolower( trim( $jurisdiction_type_raw ) ),
            'jurisdiction_type_raw' => $jurisdiction_type_raw,
            'jurisdiction_slug_raw' => $jurisdiction_slug_raw,
            'jurisdiction_slug_normalized' => $normalized_slug,
            'state_raw' => $state_raw,
            'state_normalized' => $state_normalized,
            'raw_data_hash' => $this->resolve_raw_data_hash( $normalized, $metadata ),
            'metadata_text' => $this->extract_metadata_text( $event, $normalized, $metadata ),
        ];
    }

    private function parse_jurisdiction_components( string $jurisdiction ): array {
        if ( function_exists( 'lc_parse_jurisdiction' ) ) {
            $parsed = lc_parse_jurisdiction( $jurisdiction );
            if ( is_array( $parsed ) ) {
                return [
                    'country' => $this->sanitize_scalar_string( $parsed['country'] ?? '' ),
                    'state' => $this->sanitize_scalar_string( $parsed['state'] ?? '' ),
                    'county' => $this->sanitize_scalar_string( $parsed['county'] ?? '' ),
                    'city' => $this->sanitize_scalar_string( $parsed['city'] ?? '' ),
                ];
            }
        }

        $parts = explode( ':', strtolower( trim( $jurisdiction ) ) );
        return [
            'country' => $this->sanitize_scalar_string( $parts[0] ?? '' ),
            'state' => $this->sanitize_scalar_string( $parts[1] ?? '' ),
            'county' => $this->sanitize_scalar_string( $parts[2] ?? '' ),
            'city' => $this->sanitize_scalar_string( $parts[3] ?? '' ),
        ];
    }

    private function normalize_source_for_quarantine( string $source ): string {
        $source = strtolower( trim( $source ) );
        if ( $source === 'datagov' ) {
            return 'data_gov';
        }

        if ( in_array( $source, [ 'legistar', 'muckrock', 'data_gov' ], true ) ) {
            return $source;
        }

        return 'other';
    }

    private function resolve_raw_data_hash( array $normalized, array $metadata ): string {
        $candidates = [
            $normalized['raw_data_hash'] ?? '',
            $metadata['raw_data_hash'] ?? '',
            $normalized['raw_hash'] ?? '',
            $metadata['raw_hash'] ?? '',
            $normalized['hash'] ?? '',
            $metadata['hash'] ?? '',
        ];

        foreach ( $candidates as $candidate ) {
            $value = $this->sanitize_scalar_string( $candidate );
            if ( $value === '' ) {
                continue;
            }

            if ( strtolower( $value ) === 'hash_missing' ) {
                return '';
            }

            if ( $value !== '' ) {
                return strtolower( $value );
            }
        }

        return '';
    }

    private function normalize_raw_data_hash( string $hash ): string {
        $hash = strtolower( $this->sanitize_scalar_string( $hash ) );
        if ( $hash === '' || $hash === 'hash_missing' ) {
            return '';
        }

        if ( preg_match( '/^[a-f0-9]{64}$/', $hash ) !== 1 ) {
            return '';
        }

        return $hash;
    }

    private function is_valid_raw_data_hash( string $hash ): bool {
        return $this->normalize_raw_data_hash( $hash ) !== '';
    }

    private function sanitize_scalar_string( $value ): string {
        if ( ! is_scalar( $value ) ) {
            return '';
        }
        return trim( (string) $value );
    }

    private function first_non_empty( array $candidates ): string {
        foreach ( $candidates as $candidate ) {
            $value = $this->sanitize_scalar_string( $candidate );
            if ( $value !== '' ) {
                return $value;
            }
        }

        return '';
    }

    private function extract_metadata_text( LC_Event $event, array $normalized, array $metadata ): string {
        $fragments = [];

        $fragments[] = $this->sanitize_scalar_string( $event->title ?? '' );
        $fragments[] = $this->sanitize_scalar_string( $event->location ?? '' );
        $fragments[] = $this->sanitize_scalar_string( $event->jurisdiction ?? '' );

        $direct_keys = [
            'title',
            'description',
            'summary',
            'notes',
            'dataset_title',
            'organization',
            'jurisdiction_name',
            'record_type',
            'source',
        ];

        foreach ( $direct_keys as $key ) {
            if ( isset( $normalized[ $key ] ) ) {
                $fragments[] = $this->sanitize_scalar_string( $normalized[ $key ] );
            }
            if ( isset( $metadata[ $key ] ) ) {
                $fragments[] = $this->sanitize_scalar_string( $metadata[ $key ] );
            }
        }

        foreach ( [ $normalized['tags'] ?? null, $normalized['keywords'] ?? null, $normalized['record'] ?? null ] as $value ) {
            $this->collect_text_fragments( $value, $fragments, 0 );
        }

        $clean = [];
        foreach ( $fragments as $fragment ) {
            $fragment = $this->sanitize_scalar_string( $fragment );
            if ( $fragment === '' ) {
                continue;
            }
            $clean[] = substr( $fragment, 0, 180 );
            if ( count( $clean ) >= 50 ) {
                break;
            }
        }

        return substr( implode( ' | ', array_values( array_unique( $clean ) ) ), 0, 4000 );
    }

    private function collect_text_fragments( $value, array &$fragments, int $depth ): void {
        if ( $depth > 4 || count( $fragments ) >= 80 ) {
            return;
        }

        if ( is_scalar( $value ) ) {
            $fragments[] = $this->sanitize_scalar_string( $value );
            return;
        }

        if ( ! is_array( $value ) ) {
            return;
        }

        foreach ( $value as $item ) {
            $this->collect_text_fragments( $item, $fragments, $depth + 1 );
            if ( count( $fragments ) >= 80 ) {
                break;
            }
        }
    }

    private function record_boundary_decision(
        LC_Event $event,
        array $boundary_context,
        WP_Error $error,
        string $boundary_mode
    ): void {
        $error_code = (string) $error->get_error_code();
        $error_data = $error->get_error_data( $error_code );
        if ( ! is_array( $error_data ) ) {
            $error_data = [];
        }

        $reason_code = $this->resolve_reason_code( $error_code, $error_data );
        $is_dry_run = ( $boundary_mode === self::BOUNDARY_MODE_DRY_RUN );
        $operation = $is_dry_run ? 'boundary_dry_run' : 'boundary_quarantine';
        $status = $is_dry_run ? 'dry_run' : 'quarantined';

        $timestamp = current_time( 'mysql', true );
        $log_data = [
            'source' => $boundary_context['source'],
            'source_raw' => $boundary_context['source_raw'],
            'policy' => $boundary_context['policy'],
            'mode' => $boundary_mode,
            'hash' => $boundary_context['raw_data_hash'],
            'raw_data_hash' => $boundary_context['raw_data_hash'],
            'reason_code' => $reason_code,
            'jurisdiction_type' => $boundary_context['jurisdiction_type'],
            'jurisdiction_slug_raw' => $boundary_context['jurisdiction_slug_raw'],
            'jurisdiction_slug_normalized' => $boundary_context['jurisdiction_slug_normalized'],
            'state_raw' => $boundary_context['state_raw'],
            'state_normalized' => $boundary_context['state_normalized'],
            'timestamp' => $timestamp,
            'payload_excerpt' => $this->build_quarantine_payload_excerpt(
                $event,
                $boundary_context['jurisdiction_slug_raw'],
                $boundary_context['jurisdiction_slug_normalized']
            ),
        ];

        $queue_result = $this->wpdb->insert(
            $this->table_prefix . 'ingestion_queue',
            [
                'source_system' => $boundary_context['source'],
                'operation' => $operation,
                'parameters' => $this->encode_json( $log_data ),
                'status' => $status,
                'priority' => $is_dry_run ? 3 : 1,
                'attempts' => 1,
                'last_attempt' => $timestamp,
                'result' => $this->encode_json( [
                    'error_code' => $error_code,
                    'reason_code' => $reason_code,
                    'message' => $error->get_error_message( $error_code ),
                ] ),
                'created_at' => $timestamp,
            ],
            [ '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s' ]
        );

        if ( ! $queue_result ) {
            $this->append_quarantine_file_fallback( $log_data );
        }

        $this->record_boundary_counts( $boundary_mode, $boundary_context, $reason_code );
    }

    private function is_hash_boundary_error( WP_Error $error ): bool {
        $error_code = (string) $error->get_error_code();
        return in_array( $error_code, [ 'lc_boundary_missing_raw_data_hash', 'lc_boundary_invalid_raw_data_hash' ], true );
    }

    private function is_missing_hash_boundary_error( WP_Error $error ): bool {
        $error_code = (string) $error->get_error_code();
        return $error_code === 'lc_boundary_missing_raw_data_hash';
    }

    private function resolve_reason_code_from_error( WP_Error $error ): string {
        $error_code = (string) $error->get_error_code();
        $error_data = $error->get_error_data( $error_code );
        if ( ! is_array( $error_data ) ) {
            $error_data = [];
        }

        return $this->resolve_reason_code( $error_code, $error_data );
    }

    private function extract_event_uuid( LC_Event $event ): string {
        $normalized = is_array( $event->normalized_data ) ? $event->normalized_data : [];
        $metadata = isset( $normalized['metadata'] ) && is_array( $normalized['metadata'] )
            ? $normalized['metadata']
            : [];

        return $this->first_non_empty( [
            $event->event_guid ?? null,
            $normalized['event_uuid'] ?? null,
            $metadata['event_uuid'] ?? null,
        ] );
    }

    private function log_hash_warning_once(
        LC_Event $event,
        array $boundary_context,
        string $outcome,
        string $reason_code,
        string $boundary_mode
    ): void {
        $event_uuid = $this->extract_event_uuid( $event );
        $key = implode( '|', [
            $boundary_context['source'] ?? '',
            (string) $event->event_id,
            $event_uuid,
            (string) $event->jurisdiction,
            $reason_code,
            $outcome,
            $boundary_mode,
        ] );
        if ( isset( self::$hash_warning_log_once[ $key ] ) ) {
            return;
        }
        self::$hash_warning_log_once[ $key ] = true;

        $prefix = defined( 'LC_LOG_PREFIX' ) ? LC_LOG_PREFIX : '[Library Core]';
        error_log( sprintf(
            '%s WARN raw_data_hash %s: source_system=%s event_id=%s event_uuid=%s jurisdiction=%s reason=%s mode=%s',
            $prefix,
            $outcome,
            $boundary_context['source'] ?? '',
            (string) $event->event_id,
            $event_uuid !== '' ? $event_uuid : 'n/a',
            (string) $event->jurisdiction,
            $reason_code,
            $boundary_mode
        ) );
    }

    private function annotate_allowlisted_missing_hash( LC_Event $event ): void {
        $normalized = is_array( $event->normalized_data ) ? $event->normalized_data : [];
        if ( ! isset( $normalized['metadata'] ) || ! is_array( $normalized['metadata'] ) ) {
            $normalized['metadata'] = [];
        }

        $normalized['hash_status'] = 'hash_missing';
        $normalized['hash_reason'] = 'upstream_missing';
        $normalized['metadata']['hash_status'] = 'hash_missing';
        $normalized['metadata']['hash_reason'] = 'upstream_missing';

        $event->normalized_data = $normalized;
    }

    private function is_source_allowlisted_for_missing_hash( string $source ): bool {
        $source = $this->normalize_source_for_quarantine( $source );
        return in_array( $source, $this->missing_hash_source_allowlist(), true );
    }

    private function missing_hash_source_allowlist(): array {
        if ( is_array( self::$missing_hash_source_allowlist ) ) {
            return self::$missing_hash_source_allowlist;
        }

        $allowlist = [];
        if ( defined( 'LC_MISSING_HASH_SOURCE_ALLOWLIST' ) && is_array( LC_MISSING_HASH_SOURCE_ALLOWLIST ) ) {
            $allowlist = LC_MISSING_HASH_SOURCE_ALLOWLIST;
        }

        if ( function_exists( 'apply_filters' ) ) {
            $allowlist = apply_filters( 'lc_missing_hash_source_allowlist', $allowlist );
        }

        if ( ! is_array( $allowlist ) ) {
            $allowlist = [];
        }

        $normalized = [];
        foreach ( $allowlist as $item ) {
            if ( ! is_scalar( $item ) ) {
                continue;
            }
            $normalized_source = $this->normalize_source_for_quarantine( (string) $item );
            if ( $normalized_source === '' ) {
                continue;
            }
            $normalized[ $normalized_source ] = true;
        }

        self::$missing_hash_source_allowlist = array_keys( $normalized );
        return self::$missing_hash_source_allowlist;
    }

    private function build_quarantine_payload_excerpt(
        LC_Event $event,
        string $jurisdiction_slug_raw,
        string $jurisdiction_slug_normalized
    ): array {
        $excerpt = [
            'event_id' => $event->event_id,
            'title' => $event->title,
            'jurisdiction' => $event->jurisdiction,
            'jurisdiction_slug_raw' => $jurisdiction_slug_raw,
            'jurisdiction_slug_normalized' => $jurisdiction_slug_normalized,
            'source_url' => $event->source_url,
        ];

        if ( is_array( $event->normalized_data ) ) {
            $excerpt['normalized_keys'] = array_slice( array_keys( $event->normalized_data ), 0, 12 );
        }

        return $excerpt;
    }

    private function append_quarantine_file_fallback( array $log_data ): void {
        $base_dir = defined( 'WP_CONTENT_DIR' )
            ? rtrim( WP_CONTENT_DIR, '/' ) . '/uploads'
            : sys_get_temp_dir();

        if ( ! is_dir( $base_dir ) || ! is_writable( $base_dir ) ) {
            return;
        }

        $file = $base_dir . '/library-core-boundary-quarantine.log';

        if ( file_exists( $file ) ) {
            if ( ! is_writable( $file ) ) {
                return;
            }
            $size = @filesize( $file );
            if ( $size !== false && (int) $size >= self::QUARANTINE_FALLBACK_MAX_BYTES ) {
                return;
            }
        }

        $line = $this->encode_json( $log_data ) . PHP_EOL;

        @file_put_contents( $file, $line, FILE_APPEND | LOCK_EX );
    }

    private function resolve_boundary_mode(): string {
        $constant_mode = defined( 'LC_SCOPE_BOUNDARY_MODE' )
            ? strtoupper( trim( (string) LC_SCOPE_BOUNDARY_MODE ) )
            : '';
        if ( $this->is_valid_boundary_mode( $constant_mode ) ) {
            return $constant_mode;
        }

        $option_mode = function_exists( 'get_option' )
            ? strtoupper( trim( (string) get_option( 'lc_scope_boundary_mode', '' ) ) )
            : '';
        if ( $this->is_valid_boundary_mode( $option_mode ) ) {
            return $option_mode;
        }

        $env = function_exists( 'wp_get_environment_type' )
            ? strtolower( (string) wp_get_environment_type() )
            : '';
        if ( in_array( $env, [ 'staging', 'development', 'local' ], true ) ) {
            return self::BOUNDARY_MODE_DRY_RUN;
        }

        $home = function_exists( 'home_url' ) ? (string) home_url() : '';
        if ( stripos( $home, 'stage.glassgovernment.org' ) !== false ) {
            return self::BOUNDARY_MODE_DRY_RUN;
        }

        return self::BOUNDARY_MODE_ENFORCE;
    }

    private function is_valid_boundary_mode( string $mode ): bool {
        return in_array( $mode, [ self::BOUNDARY_MODE_DRY_RUN, self::BOUNDARY_MODE_ENFORCE ], true );
    }

    private function record_boundary_counts( string $boundary_mode, array $boundary_context, string $reason_code ): void {
        if ( ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
            return;
        }

        $counts = get_option( 'lc_scope_boundary_counts', [] );
        if ( ! is_array( $counts ) ) {
            $counts = [];
        }

        if ( ! isset( $counts['modes'] ) || ! is_array( $counts['modes'] ) ) {
            $counts['modes'] = [];
        }

        if ( ! isset( $counts['modes'][ $boundary_mode ] ) || ! is_array( $counts['modes'][ $boundary_mode ] ) ) {
            $counts['modes'][ $boundary_mode ] = [
                'total' => 0,
                'reasons' => [],
                'sources' => [],
            ];
        }

        $counts['modes'][ $boundary_mode ]['total']++;
        if ( ! isset( $counts['modes'][ $boundary_mode ]['reasons'][ $reason_code ] ) ) {
            $counts['modes'][ $boundary_mode ]['reasons'][ $reason_code ] = 0;
        }
        $counts['modes'][ $boundary_mode ]['reasons'][ $reason_code ]++;

        $source = $boundary_context['source'] ?? 'other';
        $policy = $boundary_context['policy'] ?? 'UNKNOWN';
        if ( ! isset( $counts['modes'][ $boundary_mode ]['sources'][ $source ] ) ) {
            $counts['modes'][ $boundary_mode ]['sources'][ $source ] = [
                'total' => 0,
                'policies' => [],
                'reasons' => [],
            ];
        }

        $counts['modes'][ $boundary_mode ]['sources'][ $source ]['total']++;
        if ( ! isset( $counts['modes'][ $boundary_mode ]['sources'][ $source ]['policies'][ $policy ] ) ) {
            $counts['modes'][ $boundary_mode ]['sources'][ $source ]['policies'][ $policy ] = 0;
        }
        $counts['modes'][ $boundary_mode ]['sources'][ $source ]['policies'][ $policy ]++;
        if ( ! isset( $counts['modes'][ $boundary_mode ]['sources'][ $source ]['reasons'][ $reason_code ] ) ) {
            $counts['modes'][ $boundary_mode ]['sources'][ $source ]['reasons'][ $reason_code ] = 0;
        }
        $counts['modes'][ $boundary_mode ]['sources'][ $source ]['reasons'][ $reason_code ]++;

        $counts['updated_at'] = current_time( 'mysql', true );
        update_option( 'lc_scope_boundary_counts', $counts, false );
    }

    private function resolve_reason_code( string $error_code, array $error_data ): string {
        $candidate = sanitize_key( (string) ( $error_data['reason_code'] ?? '' ) );
        if ( $candidate !== '' && in_array( $candidate, $this->allowed_reason_codes(), true ) ) {
            return $candidate;
        }

        $error_to_reason = [
            'lc_boundary_registry_unavailable' => self::REASON_REGISTRY_UNAVAILABLE,
            'lc_boundary_missing_raw_data_hash' => self::REASON_MISSING_RAW_DATA_HASH,
            'lc_boundary_invalid_raw_data_hash' => self::REASON_INVALID_RAW_DATA_HASH,
            'lc_boundary_missing_jurisdiction_fields' => self::REASON_MISSING_JURISDICTION_FIELDS,
            'lc_boundary_out_of_scope_strict_wi' => class_exists( 'GG_Jurisdiction_Registry' )
                ? GG_Jurisdiction_Registry::REASON_OUT_OF_SCOPE_STRICT_WI
                : 'out_of_scope_strict_wi',
            'lc_boundary_out_of_scope_midwest' => class_exists( 'GG_Jurisdiction_Registry' )
                ? GG_Jurisdiction_Registry::REASON_OUT_OF_SCOPE_MIDWEST
                : 'out_of_scope_midwest',
            'lc_boundary_out_of_scope_federal_unrelated' => class_exists( 'GG_Jurisdiction_Registry' )
                ? GG_Jurisdiction_Registry::REASON_OUT_OF_SCOPE_FEDERAL_UNRELATED
                : 'out_of_scope_federal_unrelated',
        ];

        if ( isset( $error_to_reason[ $error_code ] ) ) {
            return $error_to_reason[ $error_code ];
        }

        return self::REASON_BOUNDARY_REJECTED;
    }

    private function allowed_reason_codes(): array {
        $codes = [
            self::REASON_REGISTRY_UNAVAILABLE,
            self::REASON_MISSING_RAW_DATA_HASH,
            self::REASON_INVALID_RAW_DATA_HASH,
            self::REASON_MISSING_JURISDICTION_FIELDS,
            self::REASON_BOUNDARY_REJECTED,
            'out_of_scope_strict_wi',
            'out_of_scope_midwest',
            'out_of_scope_federal_unrelated',
        ];

        if ( class_exists( 'GG_Jurisdiction_Registry' ) && method_exists( 'GG_Jurisdiction_Registry', 'reason_codes' ) ) {
            $codes = array_merge( $codes, GG_Jurisdiction_Registry::reason_codes() );
        }

        return array_values( array_unique( $codes ) );
    }

    private function encode_json( $value ): string {
        if ( function_exists( 'wp_json_encode' ) ) {
            $json = wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
            if ( is_string( $json ) ) {
                return $json;
            }
        }

        $json = json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        return is_string( $json ) ? $json : '{}';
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
