<?php
/**
 * Interface for source adapters
 */
interface LC_Adapter {
    
    /**
     * Fetch events from the source
     */
    public function fetch( array $params = [] );
    
    /**
     * Normalize raw event data to Universal Event format
     */
    public function normalize( $raw_data );
    
    /**
     * Get the source system identifier
     */
    public function get_source_system();

    /**
     * Human-readable label for admin/UI
     */
    public function get_label();
    
    /**
     * Get default parameters for fetching
     */
    public function get_default_params();
}
