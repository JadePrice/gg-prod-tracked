<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Core job registry + run logs (canonical).
 */
final class LC_Jobs {
    private static array $jobs = [];
    private static int $log_limit = 100;

    public static function init(): void {
        add_action('lc_job_runner', [self::class, 'run_scheduled'], 10, 1);
    }

    public static function register(string $key, array $args = []): void {
        $defaults = [
            'label'      => $key,
            'callback'   => null,
            'schedule'   => null,
            'capability' => null,
            'enabled'    => true,
        ];

        $job = wp_parse_args($args, $defaults);
        self::$jobs[$key] = $job;
    }

    public static function get(string $key): ?array {
        return self::$jobs[$key] ?? null;
    }

    public static function all(): array {
        return self::$jobs;
    }

    public static function schedule(string $key): void {
        $job = self::get($key);
        if (!$job || empty($job['schedule'])) {
            return;
        }

        if (wp_next_scheduled('lc_job_runner', [$key])) {
            return;
        }

        wp_schedule_event(time() + 60, $job['schedule'], 'lc_job_runner', [$key]);
    }

    public static function unschedule(string $key): void {
        $timestamp = wp_next_scheduled('lc_job_runner', [$key]);
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'lc_job_runner', [$key]);
        }
    }

    public static function schedule_all(): void {
        foreach (self::$jobs as $key => $job) {
            if (!empty($job['enabled'])) {
                self::schedule($key);
            }
        }
    }

    public static function run_scheduled(string $job_key): void {
        self::run($job_key, 'cron');
    }

    public static function run(string $job_key, string $context = 'manual') {
        $job = self::get($job_key);
        if (!$job || empty($job['callback']) || !is_callable($job['callback'])) {
            self::record_run($job_key, 'error', [
                'context' => $context,
                'error' => 'Job not registered or callback missing',
            ]);
            return false;
        }

        $start = microtime(true);
        try {
            $result = call_user_func($job['callback'], $context);
            $duration = (int) round((microtime(true) - $start) * 1000);
            self::record_run($job_key, 'success', [
                'context' => $context,
                'duration_ms' => $duration,
            ]);
            return $result;
        } catch (Throwable $e) {
            $duration = (int) round((microtime(true) - $start) * 1000);
            self::record_run($job_key, 'error', [
                'context' => $context,
                'duration_ms' => $duration,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    public static function record_run(string $job_key, string $status, array $meta = []): void {
        $timestamp = time();
        $entry = array_merge([
            'job' => $job_key,
            'status' => $status,
            'timestamp' => $timestamp,
        ], $meta);

        $logs = get_option('lc_job_run_logs', []);
        if (!is_array($logs)) {
            $logs = [];
        }

        array_unshift($logs, $entry);
        if (count($logs) > self::$log_limit) {
            $logs = array_slice($logs, 0, self::$log_limit);
        }

        update_option('lc_job_run_logs', $logs, false);

        $status_map = get_option('lc_job_status', []);
        if (!is_array($status_map)) {
            $status_map = [];
        }

        $status_entry = $status_map[$job_key] ?? [
            'last_run' => null,
            'last_success' => null,
            'last_error' => null,
            'last_error_message' => null,
        ];

        $status_entry['last_run'] = $timestamp;
        if ($status === 'success') {
            $status_entry['last_success'] = $timestamp;
            $status_entry['last_error_message'] = null;
        } else {
            $status_entry['last_error'] = $timestamp;
            if (!empty($meta['error'])) {
                $status_entry['last_error_message'] = $meta['error'];
            }
        }

        $status_map[$job_key] = $status_entry;
        update_option('lc_job_status', $status_map, false);
    }

    public static function get_status(string $job_key): array {
        $status_map = get_option('lc_job_status', []);
        if (!is_array($status_map)) {
            $status_map = [];
        }
        return $status_map[$job_key] ?? [
            'last_run' => null,
            'last_success' => null,
            'last_error' => null,
            'last_error_message' => null,
        ];
    }

    public static function get_statuses(): array {
        $status_map = get_option('lc_job_status', []);
        if (!is_array($status_map)) {
            $status_map = [];
        }
        return $status_map;
    }
}

add_action('init', ['LC_Jobs', 'init'], 5);
