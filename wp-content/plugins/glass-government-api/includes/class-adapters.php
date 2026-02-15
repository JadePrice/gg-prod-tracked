<?php
if (!defined('ABSPATH')) {
    exit;
}

require_once GG_API_PATH . 'includes/adapters/adapter-base.php';
require_once GG_API_PATH . 'includes/adapters/adapter-generic.php';
require_once GG_API_PATH . 'includes/adapters/adapter-legistar.php';
require_once GG_API_PATH . 'includes/adapters/adapter-datagov.php';
require_once GG_API_PATH . 'includes/adapters/adapter-muckrock.php';

class GG_API_Adapters {
    private $adapters = array();
    private $settings;

    public function __construct() {
        $this->settings = gg_api_get_settings();
        $this->register_defaults();
    }

    private function register_defaults() {
        $this->register(new GG_API_Adapter_Generic($this->settings));
        if (gg_api_upstream_enabled()) {
            $this->register(new GG_API_Adapter_Legistar($this->settings));
            $this->register(new GG_API_Adapter_DataGov($this->settings));
            $this->register(new GG_API_Adapter_MuckRock($this->settings));
        }
    }

    public function register(GG_API_Adapter_Base $adapter) {
        $this->adapters[$adapter->get_source()] = $adapter;
    }

    public function get($source) {
        return $this->adapters[$source] ?? null;
    }

    public function build_url($source, $endpoint, $params, $attrs, &$error) {
        $adapter = $this->get($source);
        if (!$adapter) {
            $error = 'Unknown data source.';
            return '';
        }
        return $adapter->build_url($endpoint, $params, $attrs, $error);
    }

    public function get_headers($source, $attrs) {
        $adapter = $this->get($source);
        if (!$adapter) {
            return array();
        }
        return $adapter->get_default_headers($attrs);
    }
}
