<?php
if (!defined('ABSPATH')) {
    exit;
}

class GG_API_Adapter_Generic extends GG_API_Adapter_Base {
    public function get_source() {
        return 'generic';
    }

    public function build_url($endpoint, $params, $attrs, &$error) {
        $error = '';
        $endpoint = trim((string) $endpoint);
        if ($endpoint === '') {
            $endpoint = 'health';
        }

        if (preg_match('#^https?://#i', $endpoint)) {
            $url = $endpoint;
        } else {
            $base = gg_api_normalize_base_url($this->settings['generic_base_url']);
            if ($base === '') {
                $error = 'Generic base URL is not configured.';
                return '';
            }
            if (!gg_api_generic_base_allowed($this->settings, $base, $error)) {
                return '';
            }
            $url = gg_api_join_url($base, $endpoint);
        }

        if (!empty($params)) {
            $url = add_query_arg($params, $url);
        }

        return $url;
    }

    public function get_default_headers($attrs) {
        $headers = array();
        $token = $this->settings['generic_bearer_token'] ?? '';
        if ($token !== '') {
            $headers['Authorization'] = 'Bearer ' . $token;
        }
        return $headers;
    }
}
