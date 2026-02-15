<?php
/**
 * Universal Event model for Library Core
 * 
 * This is our Rosetta Stone - all civic data is mapped to this format
 * Different event types use the same fields with different meanings:
 * 
 * Meeting: literal meeting
 * Legislation: "event" is the bill's progress (introduction, vote, etc.)
 * Budget: "event" is budget proposal, hearing, adoption
 * Public Record: "event" is record creation, release, FOIA response
 */
class LC_Event {
    
    // Core Universal Event fields (required)
    public $event_id;
    public $title;
    public $datetime;
    public $location;
    public $jurisdiction;
    public $source_url;
    
    // Date fields
    public $date_original;
    public $time_original;
    
    // Virtual meeting fields
    public $virtual_links = [];
    public $virtual = false;
    public $hybrid = false;
    
    // Status fields
    public $canceled = false;
    
    // Document links (Rosetta Stone fields - meanings vary by event_type)
    public $agenda_url;
    public $accessible_agenda_url;
    public $minutes_url;
    public $video_url;
    public $ical_url;
    public $details_url;
    
    // Metadata
    public $scraped_year;
    public $timezone = 'UTC';
    public $timezone_offset;
    public $version = 1;
    public $first_seen;
    public $last_updated;
    
    // Additional API fields (for source compatibility)
    public $body_id;
    public $event_guid;
    public $last_modified;
    
    // Library Core metadata
    public $source_system;
    public $event_type; // meeting, hearing, vote, session, introduction, adoption, release, etc.
    public $normalized_data = [];
    public $raw_data;
    public $raw_format;
    
    // Relationships
    private $relationships = [];
    
    /**
     * Factory method from normalized data
     */
    public static function from_normalized( array $data ): self {
        $event = new self();
        
        // Map Universal Event fields
        $event->event_id = $data['event_id'] ?? '';
        $event->title = $data['title'] ?? '';
        $event->datetime = $data['datetime'] ?? '';
        $event->location = $data['location'] ?? '';
        $event->jurisdiction = $data['jurisdiction'] ?? '';
        $event->source_url = $data['source_url'] ?? '';
        
        $event->date_original = $data['date_original'] ?? null;
        $event->time_original = $data['time_original'] ?? null;
        
        $event->virtual_links = $data['virtual_links'] ?? [];
        $event->virtual = $data['virtual'] ?? false;
        $event->hybrid = $data['hybrid'] ?? false;
        
        $event->canceled = $data['canceled'] ?? false;
        
        $event->agenda_url = $data['agenda_url'] ?? null;
        $event->accessible_agenda_url = $data['accessible_agenda_url'] ?? null;
        $event->minutes_url = $data['minutes_url'] ?? null;
        $event->video_url = $data['video_url'] ?? null;
        $event->ical_url = $data['ical_url'] ?? null;
        $event->details_url = $data['details_url'] ?? null;
        
        $event->scraped_year = $data['scraped_year'] ?? (int) date( 'Y' );
        $event->timezone = $data['timezone'] ?? 'UTC';
        $event->timezone_offset = $data['timezone_offset'] ?? null;
        $event->version = $data['version'] ?? 1;
        $event->first_seen = $data['first_seen'] ?? current_time( 'mysql', true );
        $event->last_updated = $data['last_updated'] ?? current_time( 'mysql', true );
        
        $event->body_id = $data['body_id'] ?? null;
        $event->event_guid = $data['event_guid'] ?? null;
        $event->last_modified = $data['last_modified'] ?? null;
        
        // Library Core metadata
        $event->source_system = $data['metadata']['source_system'] ?? '';
        $event->event_type = $data['metadata']['event_type'] ?? '';
        
        // Store full normalized data
        $event->normalized_data = $data;
        
        return $event;
    }
    
    /**
     * Validate event data
     */
    public function validate(): array {
        $errors = [];
        
        // Required fields
        $required = [
            'event_id',
            'title',
            'datetime',
            'jurisdiction',
            'source_url',
            'source_system',
            'event_type',
        ];
        
        foreach ( $required as $field ) {
            if ( empty( $this->$field ) ) {
                $errors[] = "Missing required field: $field";
            }
        }
        
        // Validate datetime format
        if ( ! strtotime( $this->datetime ) ) {
            $errors[] = "Invalid datetime format: {$this->datetime}";
        }
        
        // Validate URLs
        $url_fields = [
            'source_url',
            'agenda_url',
            'accessible_agenda_url',
            'minutes_url',
            'video_url',
            'ical_url',
            'details_url',
        ];
        
        foreach ( $url_fields as $field ) {
            if ( ! empty( $this->$field ) && ! filter_var( $this->$field, FILTER_VALIDATE_URL ) ) {
                $errors[] = "Invalid URL in $field: {$this->$field}";
            }
        }
        
        // Validate virtual_links array
        if ( ! empty( $this->virtual_links ) ) {
            foreach ( $this->virtual_links as $link ) {
                if ( ! filter_var( $link, FILTER_VALIDATE_URL ) ) {
                    $errors[] = "Invalid virtual link: $link";
                }
            }
        }
        
        return $errors;
    }
    
    /**
     * Get event as array for storage
     */
    public function to_array(): array {
        return [
            // Universal Event fields
            'event_id' => $this->event_id,
            'title' => $this->title,
            'datetime' => $this->datetime,
            'location' => $this->location,
            'jurisdiction' => $this->jurisdiction,
            'source_url' => $this->source_url,
            
            'date_original' => $this->date_original,
            'time_original' => $this->time_original,
            
            'virtual_links' => $this->virtual_links,
            'virtual' => (bool) $this->virtual,
            'hybrid' => (bool) $this->hybrid,
            
            'canceled' => (bool) $this->canceled,
            
            'agenda_url' => $this->agenda_url,
            'accessible_agenda_url' => $this->accessible_agenda_url,
            'minutes_url' => $this->minutes_url,
            'video_url' => $this->video_url,
            'ical_url' => $this->ical_url,
            'details_url' => $this->details_url,
            
            'scraped_year' => (int) $this->scraped_year,
            'timezone' => $this->timezone,
            'timezone_offset' => $this->timezone_offset,
            'version' => (int) $this->version,
            'first_seen' => $this->first_seen,
            'last_updated' => $this->last_updated,
            
            'body_id' => $this->body_id,
            'event_guid' => $this->event_guid,
            'last_modified' => $this->last_modified,
            
            // Library Core metadata
            'metadata' => [
                'source_system' => $this->source_system,
                'event_type' => $this->event_type,
                'ingestion_date' => current_time( 'mysql', true ),
            ],
            
            // Full normalized data
            'normalized_data' => $this->normalized_data,
        ];
    }
    
    /**
     * Add relationship to another event
     */
    public function add_relationship( string $type, self $target_event, float $confidence = 1.0 ): void {
        $this->relationships[] = [
            'type' => $type,
            'target_event_id' => $target_event->event_id,
            'confidence' => $confidence,
        ];
    }
    
    /**
     * Get Rosetta Stone interpretation based on event_type
     */
    public function get_interpretation(): array {
        $interpretations = [
            'meeting' => [
                'title' => 'Meeting title',
                'location' => 'Physical location',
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
        
        return $interpretations[ $this->event_type ] ?? [
            'title' => 'Event title',
            'location' => 'Event location',
            'agenda_url' => 'Primary document',
            'minutes_url' => 'Outcome document',
            'video_url' => 'Recording/documentation',
        ];
    }
}