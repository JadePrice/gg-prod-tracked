<?php
if (!defined('ABSPATH')) {
    exit;
}

class GG_API_Settings {
    private $plugin;

    public function __construct($plugin) {
        $this->plugin = $plugin;
        add_action('admin_init', array($this, 'register_settings'));
    }

    public function register_settings() {
        register_setting('gg_api_settings_group', 'gg_api_settings', array($this, 'sanitize_settings'));
        register_setting('gg_api_settings_group', 'gg_api_enable_cron', array('sanitize_callback' => array($this, 'sanitize_checkbox')));
        register_setting('gg_api_settings_group', 'gg_api_endpoints', array('sanitize_callback' => array($this, 'sanitize_endpoints')));

        add_settings_section('gg_api_defaults', 'Defaults', '__return_false', 'glass-government-api');
        add_settings_field('generic_base_url', 'Generic Base URL', array($this, 'render_text_field'), 'glass-government-api', 'gg_api_defaults', array('key' => 'generic_base_url'));
        add_settings_field('generic_bearer_token', 'Generic Bearer Token (optional)', array($this, 'render_text_field'), 'glass-government-api', 'gg_api_defaults', array('key' => 'generic_bearer_token'));
        add_settings_field('default_refresh', 'Default Refresh (seconds)', array($this, 'render_number_field'), 'glass-government-api', 'gg_api_defaults', array('key' => 'default_refresh'));
        add_settings_field('default_ttl', 'Default TTL (seconds)', array($this, 'render_number_field'), 'glass-government-api', 'gg_api_defaults', array('key' => 'default_ttl'));
        add_settings_field('max_cache_bytes', 'Max Cache Bytes', array($this, 'render_number_field'), 'glass-government-api', 'gg_api_defaults', array('key' => 'max_cache_bytes'));

        add_settings_section('gg_api_legistar', 'Legistar', '__return_false', 'glass-government-api');
        add_settings_field('legistar_base_url', 'Legistar Base URL', array($this, 'render_text_field'), 'glass-government-api', 'gg_api_legistar', array('key' => 'legistar_base_url'));
        add_settings_field('legistar_client_slug', 'Legistar Client Slug', array($this, 'render_text_field'), 'glass-government-api', 'gg_api_legistar', array('key' => 'legistar_client_slug'));
        add_settings_field('legistar_token', 'Legistar Token (optional)', array($this, 'render_text_field'), 'glass-government-api', 'gg_api_legistar', array('key' => 'legistar_token'));

        add_settings_section('gg_api_datagov', 'Data.gov (CKAN)', array($this, 'render_datagov_section'), 'glass-government-api');
        add_settings_field('datagov_base_url', 'Data.gov Base URL', array($this, 'render_text_field'), 'glass-government-api', 'gg_api_datagov', array('key' => 'datagov_base_url'));
        add_settings_field('datagov_use_gsa_wrapper', 'Use api.data.gov wrapper', array($this, 'render_checkbox_field'), 'glass-government-api', 'gg_api_datagov', array('key' => 'datagov_use_gsa_wrapper'));
        add_settings_field('datagov_gsa_base_url', 'api.data.gov Base URL', array($this, 'render_text_field'), 'glass-government-api', 'gg_api_datagov', array('key' => 'datagov_gsa_base_url'));
        add_settings_field('datagov_api_key', 'Data.gov API Key (optional)', array($this, 'render_text_field'), 'glass-government-api', 'gg_api_datagov', array('key' => 'datagov_api_key'));

        add_settings_section('gg_api_muckrock', 'MuckRock', array($this, 'render_muckrock_section'), 'glass-government-api');
        add_settings_field('muckrock_base_url', 'MuckRock Base URL', array($this, 'render_text_field'), 'glass-government-api', 'gg_api_muckrock', array('key' => 'muckrock_base_url'));
        add_settings_field('muckrock_token', 'MuckRock Token (optional)', array($this, 'render_text_field'), 'glass-government-api', 'gg_api_muckrock', array('key' => 'muckrock_token'));

        add_settings_section('gg_api_cron', 'Cron', '__return_false', 'glass-government-api');
        add_settings_field('gg_api_enable_cron', 'Enable Cron Refresh', array($this, 'render_cron_checkbox'), 'glass-government-api', 'gg_api_cron');
        add_settings_field('gg_api_endpoints', 'Cron Endpoints (JSON)', array($this, 'render_endpoints_field'), 'glass-government-api', 'gg_api_cron');
    }

    public function sanitize_settings($input) {
        $defaults = gg_api_default_settings();
        $output = $defaults;
        $input = is_array($input) ? $input : array();

        $output['generic_base_url'] = gg_api_normalize_base_url($input['generic_base_url'] ?? $defaults['generic_base_url']);
        $output['generic_bearer_token'] = sanitize_text_field($input['generic_bearer_token'] ?? $defaults['generic_bearer_token'] ?? '');
        $output['default_refresh'] = absint($input['default_refresh'] ?? $defaults['default_refresh']);
        if ($output['default_refresh'] <= 0) {
            $output['default_refresh'] = $defaults['default_refresh'];
        }
        $output['default_ttl'] = absint($input['default_ttl'] ?? $defaults['default_ttl']);
        if ($output['default_ttl'] <= 0) {
            $output['default_ttl'] = $defaults['default_ttl'];
        }
        $output['max_cache_bytes'] = absint($input['max_cache_bytes'] ?? $defaults['max_cache_bytes']);
        if ($output['max_cache_bytes'] <= 0) {
            $output['max_cache_bytes'] = $defaults['max_cache_bytes'];
        }

        $output['legistar_base_url'] = gg_api_normalize_base_url($input['legistar_base_url'] ?? $defaults['legistar_base_url']);
        $output['legistar_client_slug'] = sanitize_text_field($input['legistar_client_slug'] ?? '');
        $output['legistar_token'] = sanitize_text_field($input['legistar_token'] ?? '');

        $output['datagov_base_url'] = gg_api_normalize_base_url($input['datagov_base_url'] ?? $defaults['datagov_base_url']);
        $output['datagov_use_gsa_wrapper'] = !empty($input['datagov_use_gsa_wrapper']) ? 1 : 0;
        $output['datagov_gsa_base_url'] = gg_api_normalize_base_url($input['datagov_gsa_base_url'] ?? $defaults['datagov_gsa_base_url']);
        $output['datagov_api_key'] = sanitize_text_field($input['datagov_api_key'] ?? '');

        $output['muckrock_base_url'] = gg_api_normalize_base_url($input['muckrock_base_url'] ?? $defaults['muckrock_base_url']);
        $output['muckrock_token'] = sanitize_text_field($input['muckrock_token'] ?? '');

        return $output;
    }

    public function sanitize_checkbox($value) {
        return !empty($value) ? 1 : 0;
    }

    public function sanitize_endpoints($value) {
        $decoded = $value;
        if (is_string($value)) {
            $decoded = json_decode($value, true);
        }
        if (!is_array($decoded)) {
            return array();
        }

        $clean = array();
        foreach ($decoded as $item) {
            if (!is_array($item)) {
                continue;
            }
            $error = '';
            $request = gg_api_sanitize_request($item, 'cron', 'cron', $error);
            $clean[] = array(
                'source' => $request['source'],
                'endpoint' => $request['endpoint'],
                'params' => $request['params'],
                'ttl' => $request['ttl'],
                'display' => $request['display'],
            );
        }
        return $clean;
    }

    public function render_text_field($args) {
        $settings = gg_api_get_settings();
        $key = $args['key'];
        $value = $settings[$key] ?? '';
        echo '<input type="text" class="regular-text" name="gg_api_settings[' . esc_attr($key) . ']" value="' . esc_attr($value) . '" />';
    }

    public function render_number_field($args) {
        $settings = gg_api_get_settings();
        $key = $args['key'];
        $value = $settings[$key] ?? 0;
        echo '<input type="number" class="small-text" name="gg_api_settings[' . esc_attr($key) . ']" value="' . esc_attr($value) . '" min="1" />';
    }

    public function render_checkbox_field($args) {
        $settings = gg_api_get_settings();
        $key = $args['key'];
        $checked = !empty($settings[$key]);
        echo '<label><input type="checkbox" name="gg_api_settings[' . esc_attr($key) . ']" value="1" ' . checked($checked, true, false) . ' /> Enable</label>';
    }

    public function render_cron_checkbox() {
        $enabled = get_option('gg_api_enable_cron', 0);
        echo '<input type="hidden" name="gg_api_enable_cron" value="0" />';
        echo '<label><input type="checkbox" name="gg_api_enable_cron" value="1" ' . checked($enabled, 1, false) . ' /> Enable 5-minute refresh</label>';
    }

    public function render_datagov_section() {
        echo '<p class="description">Use CKAN endpoints like <code>action/package_search</code> against a base URL ending in <code>/api/3/</code>.</p>';
        echo '<p class="description"><a href="https://docs.ckan.org/en/latest/api/index.html" target="_blank" rel="noopener">Data.gov / CKAN API docs</a></p>';
    }

    public function render_muckrock_section() {
        echo '<p class="description">Use API v2 endpoints like <code>requests</code> with base URL ending in <code>/api_v2/</code>.</p>';
        echo '<p class="description"><a href="https://www.muckrock.com/api/" target="_blank" rel="noopener">MuckRock API docs</a></p>';
    }

    public function render_endpoints_field() {
        $endpoints = get_option('gg_api_endpoints', array());
        if (!is_array($endpoints)) {
            $endpoints = array();
        }
        $json = wp_json_encode($endpoints, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        echo '<textarea name="gg_api_endpoints" rows="6" class="large-text code">' . esc_textarea($json) . '</textarea>';
        echo '<p class="description">JSON array of endpoint objects: {"source","endpoint","params","ttl","display"}.</p>';
    }
}
