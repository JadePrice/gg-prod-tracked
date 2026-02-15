<?php
if (!defined('ABSPATH')) {
    exit;
}

class GG_API_Adapter_MuckRock extends GG_API_Adapter_Base {
    public function get_source() {
        return 'muckrock';
    }

    public function build_url($endpoint, $params, $attrs, &$error) {
        $error = '';
        $endpoint = ltrim((string) $endpoint, '/');

        if (preg_match('#^https?://#i', $endpoint)) {
            return $endpoint;
        }

        $base = gg_api_normalize_base_url($this->settings['muckrock_base_url']);
        if ($base === '') {
            $error = 'MuckRock base URL is not configured.';
            return '';
        }

        $url = $endpoint === '' ? rtrim($base, '/') . '/' : gg_api_join_url($base, $endpoint);

        if (!empty($params)) {
            $url = add_query_arg($params, $url);
        }

        return $url;
    }

    public function get_default_headers($attrs) {
        $headers = array();
        $token = trim((string) ($this->settings['muckrock_token'] ?? ''));
        if ($token !== '') {
            $headers['Authorization'] = 'Token ' . $token;
        }
        return $headers;
    }
}
