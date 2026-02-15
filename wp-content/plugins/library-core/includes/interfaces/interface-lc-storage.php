<?php
/**
 * Storage interface for Library Core
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

interface LC_Storage_Interface {
    public function store_event( $event, $force_update = false );
    public function get_event( $event_id );
    public function query_events( $args = [] );
    public function delete_event( $event_id );
    public function count_events( $conditions = [] );
}