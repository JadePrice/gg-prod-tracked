<?php
/**
 * Interface for source adapters
 */
interface LC_Adapter {
    
    /**
     * Fetch events from the source
     */
    public function fetch( $params );
    
    /**
     * Normalize raw event data to Universal Event format
     */
    public function normalize( $raw_data );
    
    /**
     * Get the source system identifier
     */
    public function get_source_system();
    
    /**
     * Get default parameters for fetching
     */
    public function get_default_params();
}