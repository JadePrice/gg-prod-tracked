<?php
/**
 * Schema definitions for Library Core Universal Events
 * 
 * Defines the API contracts and validation schemas
 * This is our Rosetta Stone - all civic data maps to this schema
 */
class LC_Schema {
    
    /**
     * Get Universal Event schema definition
     */
    public static function get_event_schema(): array {
        return [
            'type' => 'object',
            'required' => [
                'event_id',
                'title',
                'datetime',
                'location',
                'jurisdiction',
                'source_url',
                'scraped_year',
                'timezone',
                'version',
                'first_seen',
                'last_updated',
            ],
            'properties' => [
                // Core fields (required)
                'event_id' => [
                    'type' => 'string',
                    'description' => 'Original event ID from source system',
                ],
                'title' => [
                    'type' => 'string',
                    'description' => 'Event title',
                ],
                'datetime' => [
                    'type' => 'string',
                    'format' => 'date-time',
                    'description' => 'Event date and time in ISO 8601 format',
                ],
                'location' => [
                    'type' => 'string',
                    'description' => 'Physical or virtual location description',
                ],
                'jurisdiction' => [
                    'type' => 'string',
                    'description' => 'Jurisdiction in format: country:state:county:city',
                    'pattern' => '^[a-z]{2}(:[a-z0-9_]+)*$',
                ],
                'source_url' => [
                    'type' => 'string',
                    'format' => 'uri',
                    'description' => 'URL to original source',
                ],
                
                // Date fields
                'date_original' => [
                    'type' => 'string',
                    'format' => 'date',
                    'description' => 'Original date string from source',
                ],
                'time_original' => [
                    'type' => 'string',
                    'description' => 'Original time string from source',
                ],
                
                // Virtual meeting fields
                'virtual_links' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'string',
                        'format' => 'uri',
                    ],
                    'description' => 'Array of virtual meeting URLs',
                ],
                'virtual' => [
                    'type' => 'boolean',
                    'description' => 'True if event is fully virtual',
                ],
                'hybrid' => [
                    'type' => 'boolean',
                    'description' => 'True if event is hybrid (both in-person and virtual)',
                ],
                
                // Status fields
                'canceled' => [
                    'type' => 'boolean',
                    'description' => 'True if event was canceled',
                ],
                
                // Document links (Rosetta Stone fields)
                'agenda_url' => [
                    'type' => 'string',
                    'format' => 'uri',
                    'description' => 'URL to agenda or primary document',
                ],
                'accessible_agenda_url' => [
                    'type' => 'string',
                    'format' => 'uri',
                    'description' => 'URL to accessible version of agenda/document',
                ],
                'minutes_url' => [
                    'type' => 'string',
                    'format' => 'uri',
                    'description' => 'URL to minutes or outcome document',
                ],
                'video_url' => [
                    'type' => 'string',
                    'format' => 'uri',
                    'description' => 'URL to video recording or documentation',
                ],
                'ical_url' => [
                    'type' => 'string',
                    'format' => 'uri',
                    'description' => 'URL to iCal feed',
                ],
                'details_url' => [
                    'type' => 'string',
                    'format' => 'uri',
                    'description' => 'URL to details page',
                ],
                
                // Metadata
                'scraped_year' => [
                    'type' => 'integer',
                    'minimum' => 2000,
                    'maximum' => 2100,
                    'description' => 'Year event was scraped',
                ],
                'timezone' => [
                    'type' => 'string',
                    'description' => 'Timezone of event (e.g., America/Chicago)',
                ],
                'timezone_offset' => [
                    'type' => 'string',
                    'pattern' => '^[+-]\d{2}:\d{2}$',
                    'description' => 'Timezone offset (e.g., -05:00)',
                ],
                'version' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'description' => 'Source system version number',
                ],
                'first_seen' => [
                    'type' => 'string',
                    'format' => 'date-time',
                    'description' => 'When event was first scraped',
                ],
                'last_updated' => [
                    'type' => 'string',
                    'format' => 'date-time',
                    'description' => 'When event was last updated in source',
                ],
                
                // Additional API fields
                'body_id' => [
                    'type' => 'integer',
                    'description' => 'Legistar body_id or equivalent',
                ],
                'event_guid' => [
                    'type' => 'string',
                    'description' => 'Source system GUID',
                ],
                'last_modified' => [
                    'type' => 'string',
                    'format' => 'date-time',
                    'description' => 'Source system last modified timestamp',
                ],
                
                // Library Core metadata
                'metadata' => [
                    'type' => 'object',
                    'required' => ['source_system', 'event_type'],
                    'properties' => [
                        'source_system' => [
                            'type' => 'string',
                        'enum' => ['generic', 'congress_gov', 'legiscan', 'legistar', 'data_gov', 'datagov', 'muckrock'],
                            'description' => 'Source system identifier',
                        ],
                        'event_type' => [
                            'type' => 'string',
                            'enum' => [
                                'meeting', 'hearing', 'vote', 'session',
                                'legislation_introduction', 'legislation_amendment', 'legislation_passage',
                                'budget_proposal', 'budget_hearing', 'budget_adoption',
                                'public_record_request', 'public_record_release',
                            ],
                            'description' => 'Type of event',
                        ],
                        'ingestion_date' => [
                            'type' => 'string',
                            'format' => 'date-time',
                            'description' => 'When event was ingested into Library Core',
                        ],
                    ],
                ],
            ],
        ];
    }
    
    /**
     * Get event type interpretations (Rosetta Stone mappings)
     */
    public static function get_event_type_interpretations(): array {
        return [
            'meeting' => [
                'title' => 'Meeting title',
                'location' => 'Meeting location',
                'agenda_url' => 'Meeting agenda',
                'minutes_url' => 'Meeting minutes',
                'video_url' => 'Meeting recording',
            ],
            'legislation_introduction' => [
                'title' => 'Bill title',
                'location' => 'Introducing chamber',
                'agenda_url' => 'Bill text',
                'minutes_url' => 'Legislative history',
                'video_url' => 'Floor debate recording',
            ],
            'vote' => [
                'title' => 'Vote description',
                'location' => 'Voting body',
                'agenda_url' => 'Vote details',
                'minutes_url' => 'Vote results',
                'video_url' => 'Vote recording',
            ],
            'budget_hearing' => [
                'title' => 'Budget hearing title',
                'location' => 'Hearing location',
                'agenda_url' => 'Budget documents',
                'minutes_url' => 'Hearing summary',
                'video_url' => 'Hearing recording',
            ],
            'public_record_release' => [
                'title' => 'Record description',
                'location' => 'Releasing agency',
                'agenda_url' => 'Record document',
                'minutes_url' => 'Release documentation',
                'video_url' => 'Related media',
            ],
        ];
    }
    
    /**
     * Validate event data against schema
     */
    public static function validate_event( array $event ): array {
        $errors = [];
        $schema = self::get_event_schema();
        
        // Check required fields
        foreach ( $schema['required'] as $field ) {
            if ( ! isset( $event[ $field ] ) || $event[ $field ] === '' ) {
                $errors[] = "Missing required field: $field";
            }
        }
        
        // Check field types and formats
        foreach ( $schema['properties'] as $field => $definition ) {
            if ( ! isset( $event[ $field ] ) ) {
                continue;
            }
            
            $value = $event[ $field ];
            
            // Type checking
            if ( isset( $definition['type'] ) ) {
                $valid = false;
                $expected = $definition['type'];
                
                if ( $expected === 'string' && is_string( $value ) ) {
                    $valid = true;
                } elseif ( $expected === 'integer' && is_int( $value ) ) {
                    $valid = true;
                } elseif ( $expected === 'boolean' && is_bool( $value ) ) {
                    $valid = true;
                } elseif ( $expected === 'array' && is_array( $value ) ) {
                    $valid = true;
                } elseif ( $expected === 'object' && is_array( $value ) ) {
                    $valid = true;
                }
                
                if ( ! $valid ) {
                    $errors[] = "Field '$field' must be $expected, got " . gettype( $value );
                }
            }
            
            // Format validation for strings
            if ( isset( $definition['format'] ) && is_string( $value ) ) {
                switch ( $definition['format'] ) {
                    case 'date-time':
                        if ( ! strtotime( $value ) ) {
                            $errors[] = "Field '$field' must be valid date-time, got: $value";
                        }
                        break;
                    case 'date':
                        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
                            $errors[] = "Field '$field' must be YYYY-MM-DD, got: $value";
                        }
                        break;
                    case 'uri':
                        if ( ! filter_var( $value, FILTER_VALIDATE_URL ) ) {
                            $errors[] = "Field '$field' must be valid URL, got: $value";
                        }
                        break;
                }
            }
            
            // Pattern validation
            if ( isset( $definition['pattern'] ) && is_string( $value ) ) {
                if ( ! preg_match( '/' . $definition['pattern'] . '/', $value ) ) {
                    $errors[] = "Field '$field' must match pattern {$definition['pattern']}, got: $value";
                }
            }
            
            // Enum validation
            if ( isset( $definition['enum'] ) && is_string( $value ) ) {
                if ( ! in_array( $value, $definition['enum'] ) ) {
                    $errors[] = "Field '$field' must be one of: " . implode( ', ', $definition['enum'] );
                }
            }
        }
        
        return $errors;
    }
    
    /**
     * Get REST API response schema
     */
    public static function get_rest_schema(): array {
        $schema = self::get_event_schema();
        
        // Add REST-specific fields
        $schema['properties']['_links'] = [
            'type' => 'object',
            'properties' => [
                'self' => [
                    'type' => 'string',
                    'format' => 'uri',
                ],
                'collection' => [
                    'type' => 'string',
                    'format' => 'uri',
                ],
                'source' => [
                    'type' => 'string',
                    'format' => 'uri',
                ],
            ],
        ];
        
        return $schema;
    }
}
