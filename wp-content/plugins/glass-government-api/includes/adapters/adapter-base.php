<?php
if (!defined('ABSPATH')) {
    exit;
}

abstract class GG_API_Adapter_Base {
    protected $settings;

    public function __construct($settings) {
        $this->settings = $settings;
    }

    abstract public function get_source();

    abstract public function build_url($endpoint, $params, $attrs, &$error);

    public function get_default_headers($attrs) {
        return array();
    }
}
