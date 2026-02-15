<?php
/**
 * Event interface for Library Core
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

interface LC_Event_Interface {
    public function validate();
    public function to_array();
    public function get_id();
    public function get_type();
    public function get_timestamp();
}