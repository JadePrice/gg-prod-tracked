<?php
if (!defined('ABSPATH')) {
    exit;
}

class GG_API_Cron {
    private $plugin;

    public function __construct($plugin) {
        $this->plugin = $plugin;
        add_filter('cron_schedules', array($this, 'register_interval'));
        add_action('gg_api_refresh', array($this, 'refresh'));
        add_action('update_option_gg_api_enable_cron', array($this, 'handle_toggle'), 10, 2);
    }

    public static function activate() {
        $settings = gg_api_default_settings();
        if (!get_option('gg_api_settings')) {
            add_option('gg_api_settings', $settings);
        }
        if (get_option('gg_api_enable_cron', 0)) {
            self::schedule();
        }
    }

    public static function deactivate() {
        self::unschedule();
    }

    public function register_interval($schedules) {
        $schedules['five_minutes'] = array(
            'interval' => 300,
            'display' => __('Every 5 minutes', 'glass-government-api'),
        );
        return $schedules;
    }

    public function handle_toggle($old_value, $value) {
        if ($value) {
            self::schedule();
        } else {
            self::unschedule();
        }
    }

    public static function schedule() {
        if (!wp_next_scheduled('gg_api_refresh')) {
            wp_schedule_event(time() + 60, 'five_minutes', 'gg_api_refresh');
        }
    }

    public static function unschedule() {
        $timestamp = wp_next_scheduled('gg_api_refresh');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'gg_api_refresh');
        }
    }

    public function refresh() {
        $endpoints = get_option('gg_api_endpoints', array());
        if (!is_array($endpoints)) {
            $endpoints = array();
        }

        if (empty($endpoints)) {
            gg_api_log('Cron refresh skipped: no endpoints configured.');
            return;
        }

        foreach ($endpoints as $index => $item) {
            $error_reason = '';
            $request = gg_api_sanitize_request($item, 'cron', 'cron', $error_reason);
            if ($error_reason !== '') {
                gg_api_log('Cron endpoint ' . $index . ' invalid: ' . $error_reason);
                continue;
            }
            $error = '';
            $url = $this->plugin->get_adapters()->build_url(
                $request['source'],
                $request['endpoint'],
                $request['params'],
                $request,
                $error
            );

            if ($url === '') {
                gg_api_log('Cron endpoint ' . $index . ' error: ' . $error);
                continue;
            }

            $headers = $this->plugin->get_adapters()->get_headers($request['source'], $request);

            $result = $this->plugin->get_fetcher()->fetch(
                $request,
                $url,
                $headers
            );

            GG_API_Meta::record_observed_endpoint($request, $result['meta'] ?? array());

            if ($result['ok']) {
                gg_api_log('Cron refreshed ' . $request['source'] . ' ' . $url);
            } else {
                $msg = $result['error'] ?? 'unknown error';
                gg_api_log('Cron fetch failed for ' . $request['source'] . ' ' . $url . ': ' . $msg);
            }
        }
    }
}
