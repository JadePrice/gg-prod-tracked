<?php
if (!defined('ABSPATH')) {
    exit;
}

class GG_API_Adapter_DataGov extends GG_API_Adapter_Base {
    public function get_source() {
        return 'datagov';
    }

    public function build_url($endpoint, $params, $attrs, &$error) {
        $error = '';
        $endpoint = ltrim((string) $endpoint, '/');
        if ($endpoint === '') {
            $error = 'Data.gov endpoint is required.';
            return '';
        }

        if (preg_match('#^https?://#i', $endpoint)) {
            return $endpoint;
        }

        $use_gsa = !empty($this->settings['datagov_use_gsa_wrapper']);
        $base = $use_gsa ? $this->settings['datagov_gsa_base_url'] : $this->settings['datagov_base_url'];
        $base = gg_api_normalize_base_url($base);
        if ($base === '') {
            $error = 'Data.gov base URL is not configured.';
            return '';
        }

        $url = gg_api_join_url($base, $endpoint);

        if (!empty($params)) {
            $url = add_query_arg($params, $url);
        }

        return $url;
    }

    public function get_default_headers($attrs) {
        $headers = array();
        $use_gsa = !empty($this->settings['datagov_use_gsa_wrapper']);
        $api_key = trim((string) ($this->settings['datagov_api_key'] ?? ''));
        if ($use_gsa && $api_key !== '') {
            $headers['x-api-key'] = $api_key;
        }
        return $headers;
    }
}
