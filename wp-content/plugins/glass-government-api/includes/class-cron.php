<?php
if (!defined('ABSPATH')) {
    exit;
}

if (class_exists('LC_GG_Cron')) {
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
            $start = microtime(true);
            try {
                LC_GG_Cron::refresh_endpoints($this->plugin->get_adapters());
                if (class_exists('LC_Jobs')) {
                    $duration = (int) round((microtime(true) - $start) * 1000);
                    LC_Jobs::record_run('gg_api_refresh', 'success', [
                        'context' => 'cron',
                        'duration_ms' => $duration,
                    ]);
                }
            } catch (Throwable $e) {
                if (class_exists('LC_Jobs')) {
                    $duration = (int) round((microtime(true) - $start) * 1000);
                    LC_Jobs::record_run('gg_api_refresh', 'error', [
                        'context' => 'cron',
                        'duration_ms' => $duration,
                        'error' => $e->getMessage(),
                    ]);
                }
                throw $e;
            }
        }
    }
} else {
    require_once __DIR__ . '/class-cron-legacy.php';
}
