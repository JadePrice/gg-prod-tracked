<?php
if (!defined('ABSPATH')) {
    exit;
}

class GG_API_Plugin {
    private static $instance;
    private $settings;
    private $adapters;
    private $fetcher;
    private $renderer;
    private $cron;
    private $admin;
    private $assets_enqueued = false;

    public static function get_instance() {
        if (!self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->settings = new GG_API_Settings($this);
        $this->adapters = new GG_API_Adapters();
        $this->fetcher = new GG_API_Fetcher();
        $this->renderer = new GG_API_Renderer();
        $this->cron = new GG_API_Cron($this);
        $this->admin = new GG_API_Admin($this);

        if (class_exists('LC_Jobs')) {
            \LC_Jobs::register('gg_api_refresh', [
                'label' => 'GG API Refresh',
                'callback' => [ $this->cron, 'refresh' ],
                'schedule' => 'five_minutes',
                'enabled' => false, // keep legacy cron hook in place
            ]);
        }

        add_shortcode('glass_api', array($this, 'render_shortcode'));
        add_action('wp_enqueue_scripts', array($this, 'register_assets'));
        add_action('wp_ajax_gg_api_fetch', array($this, 'handle_ajax'));
        add_action('wp_ajax_nopriv_gg_api_fetch', array($this, 'handle_ajax'));
    }

    public function get_adapters() {
        return $this->adapters;
    }

    public function get_fetcher() {
        return $this->fetcher;
    }

    public function get_renderer() {
        return $this->renderer;
    }

    public function register_assets() {
        if (!wp_script_is('gg-api', 'registered')) {
            wp_register_script(
                'gg-api',
                GG_API_URL . 'assets/glass-api.js',
                array(),
                GG_API_VERSION,
                true
            );
        }
    }

    private function enqueue_assets() {
        if ($this->assets_enqueued) {
            return;
        }
        $this->register_assets();
        wp_enqueue_script('gg-api');
        wp_localize_script('gg-api', 'ggApi', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('gg_api_fetch'),
        ));
        $this->assets_enqueued = true;
    }

    public function render_shortcode($atts) {
        $atts = shortcode_atts(array(
            'source' => 'generic',
            'endpoint' => 'health',
            'display' => 'json',
            'refresh' => '',
            'hash' => '',
            'ttl' => '',
            'params' => '',
            'client' => '',
        ), $atts, 'glass_api');

        $error_reason = '';
        $request = gg_api_sanitize_request($atts, 'render', 'render', $error_reason);
        if ($error_reason !== '') {
            $meta = GG_API_Meta::build_base($request, '');
            $meta['store']['decision'] = 'none';
            $meta['store']['reason'] = $error_reason;
            $meta['error']['summary'] = 'Invalid endpoint: ' . $error_reason;
            GG_API_Meta::record_observed_endpoint($request, $meta);
            return $this->renderer->render_error($meta['error']['summary'], $meta);
        }
        $this->enqueue_assets();

        $attributes = array(
            'class' => 'gg-api-wrapper',
            'data-source' => $request['source'],
            'data-endpoint' => $request['endpoint'],
            'data-display' => $request['display'],
            'data-refresh' => $request['refresh'],
            'data-ttl' => $request['ttl'],
            'data-params' => $request['params_query'],
            'data-client' => $request['client'],
            'data-hash' => $request['hash'],
            'data-nonce' => wp_create_nonce('gg_api_fetch'),
        );

        $attr_string = '';
        foreach ($attributes as $key => $value) {
            $attr_string .= ' ' . esc_attr($key) . '="' . esc_attr((string) $value) . '"';
        }

        return '<div' . $attr_string . '><div class="gg-api-loading">Loading data...</div></div>';
    }

    public function handle_ajax() {
        check_ajax_referer('gg_api_fetch', 'nonce');

        $error_reason = '';
        $request = gg_api_sanitize_request($_POST, 'ajax', 'ajax', $error_reason);
        if ($error_reason !== '') {
            $meta = GG_API_Meta::build_base($request, '');
            $meta['store']['decision'] = 'none';
            $meta['store']['reason'] = $error_reason;
            $meta['error']['summary'] = 'Invalid endpoint: ' . $error_reason;
            GG_API_Meta::record_observed_endpoint($request, $meta);
            wp_send_json(array(
                'success' => false,
                'html' => $this->renderer->render_error($meta['error']['summary'], $meta),
                'meta' => $meta,
            ));
        }
        $error = '';
        $url = $this->adapters->build_url(
            $request['source'],
            $request['endpoint'],
            $request['params'],
            $request,
            $error
        );

        if ($url === '') {
            wp_send_json(array(
                'success' => false,
                'html' => $this->renderer->render_error($error),
                'meta' => array(),
            ));
        }

        $headers = $this->adapters->get_headers($request['source'], $request);

        $result = $this->fetcher->fetch(
            $request,
            $url,
            $headers
        );

        GG_API_Meta::record_observed_endpoint($request, $result['meta'] ?? array());

        if (!$result['ok']) {
            $meta = $result['meta'] ?? array();
            wp_send_json(array(
                'success' => false,
                'html' => $this->renderer->render_error($result['error'] ?? 'Unknown error', $meta),
                'meta' => $meta,
            ));
        }

        $html = $this->renderer->render($request['display'], $result['data'], $result['meta']);
        wp_send_json(array(
            'success' => true,
            'html' => $html,
            'meta' => $result['meta'],
        ));
    }
}
