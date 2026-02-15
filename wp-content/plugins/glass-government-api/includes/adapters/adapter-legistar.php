<?php
if (!defined('ABSPATH')) {
    exit;
}

class GG_API_Adapter_Legistar extends GG_API_Adapter_Base {
    public function get_source() {
        return 'legistar';
    }

    public function build_url($endpoint, $params, $attrs, &$error) {
        $error = '';
        $endpoint = ltrim((string) $endpoint, '/');
        if ($endpoint === '') {
            $error = 'Legistar endpoint is required.';
            return '';
        }

        if (preg_match('#^https?://#i', $endpoint)) {
            return $endpoint;
        }

        $client = trim((string) ($attrs['client'] ?? ''));
        if ($client === '') {
            $client = trim((string) $this->settings['legistar_client_slug']);
        }
        if ($client === '') {
            $error = 'Legistar client slug is required.';
            return '';
        }

        $base = gg_api_normalize_base_url($this->settings['legistar_base_url']);
        if ($base === '') {
            $base = 'https://webapi.legistar.com/v1/';
        }

        $url = gg_api_join_url($base, $client . '/' . $endpoint);

        if (!empty($params)) {
            $url = add_query_arg($params, $url);
        }

        return $url;
    }

    public function get_default_headers($attrs) {
        $headers = array();
        $token = trim((string) ($this->settings['legistar_token'] ?? ''));
        if ($token !== '') {
            $headers['Authorization'] = 'Bearer ' . $token;
        }
        return $headers;
    }
}
