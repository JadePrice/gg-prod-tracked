<?php
if (!defined('ABSPATH')) {
    exit;
}

function gg_api_warning_option_key() {
    return 'gg_api_warning_timestamps';
}

function gg_api_add_warning($endpoint_key, $warning_code, $message) {
    $endpoint_key = $endpoint_key === '' ? 'global' : $endpoint_key;
    $warning_code = sanitize_key($warning_code);
    if ($warning_code === '') {
        return;
    }

    $store = get_option(gg_api_warning_option_key(), array());
    if (!is_array($store)) {
        $store = array();
    }

    $key = $endpoint_key . '|' . $warning_code;
    $now = time();
    $last = $store[$key] ?? 0;
    $window = 6 * HOUR_IN_SECONDS;
    if ($last && ($now - $last) < $window) {
        return;
    }

    $store[$key] = $now;
    update_option(gg_api_warning_option_key(), $store, false);

    $queue = get_option('gg_api_warning_queue', array());
    if (!is_array($queue)) {
        $queue = array();
    }

    $queue[] = array(
        'endpoint_key' => $endpoint_key,
        'code' => $warning_code,
        'message' => $message,
    );

    update_option('gg_api_warning_queue', $queue, false);
}

function gg_api_render_admin_notices() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $queue = get_option('gg_api_warning_queue', array());
    if (!is_array($queue) || empty($queue)) {
        return;
    }

    $seen = array();
    $status_url = admin_url('options-general.php?page=glass-government-api&tab=status');
    foreach ($queue as $item) {
        $code = $item['code'] ?? '';
        $message = $item['message'] ?? '';
        if ($code === '' || $message === '') {
            continue;
        }
        if (isset($seen[$code])) {
            continue;
        }
        $seen[$code] = true;
        echo '<div class="notice notice-warning"><p>' . esc_html($message) . ' <a href="' . esc_url($status_url) . '">View Status</a></p></div>';
    }

    update_option('gg_api_warning_queue', array(), false);
}

add_action('admin_notices', 'gg_api_render_admin_notices');

function gg_api_deprecation_notice() {
    $enabled = defined('GG_API_SHOW_DEPRECATION_NOTICE')
        ? (bool) GG_API_SHOW_DEPRECATION_NOTICE
        : false;

    if (!$enabled) {
        return;
    }

    if (!current_user_can('manage_options')) {
        return;
    }
    echo '<div class="notice notice-info"><p><strong>Glass Government API:</strong> Core is now the canonical data + caching layer. This plugin is UI/adapters only. Legacy routes will sunset on 2026-06-30.</p></div>';
}

add_action('admin_notices', 'gg_api_deprecation_notice');
