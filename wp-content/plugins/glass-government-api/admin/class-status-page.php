<?php
if (!defined('ABSPATH')) {
    exit;
}

class GG_API_Status_Page {
    private $plugin;

    public function __construct($plugin) {
        $this->plugin = $plugin;
        add_action('admin_post_gg_api_force_refresh', array($this, 'handle_force_refresh'));
    }

    public function render() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $rows = $this->build_rows();

        echo '<h2>Status / Debug</h2>';
        echo '<p>Read-only status overview for configured and observed endpoints.</p>';

        echo '<table class="widefat striped">';
        echo '<thead><tr>';
        echo '<th>Adapter</th>';
        echo '<th>Endpoint</th>';
        echo '<th>Last Fetch</th>';
        echo '<th>HTTP status</th>';
        echo '<th>Cache: HIT/MISS</th>';
        echo '<th>Store decision</th>';
        echo '<th>Integrity</th>';
        echo '<th>Error</th>';
        echo '<th>Actions</th>';
        echo '</tr></thead><tbody>';

        if (empty($rows)) {
            echo '<tr><td colspan="9">No endpoints found.</td></tr>';
        }

        foreach ($rows as $row) {
            $meta = $row['meta'] ?? array();
            $fetched_at = $meta['fetch']['fetched_at_utc'] ?? '';
            $timestamp = $fetched_at ? date_i18n('Y-m-d H:i:s', strtotime($fetched_at)) : 'n/a';
            $http_status = $meta['http_status'] ?? 'n/a';
            $cache_hit = !empty($meta['cache']['hit']) ? 'HIT' : 'MISS';
            $store_decision = $meta['store']['decision'] ?? 'n/a';
            $store_reason = $meta['store']['reason'] ?? '';
            $store_label = $store_decision . ($store_reason ? ' (' . $store_reason . ')' : '');
            $integrity = $meta['integrity']['state'] ?? 'n/a';
            $error = $meta['error']['summary'] ?? '';

            echo '<tr>';
            echo '<td>' . esc_html($row['source_label'] ?? '') . '</td>';
            echo '<td><code>' . esc_html($row['endpoint_label'] ?? '') . '</code></td>';
            echo '<td>' . esc_html($timestamp) . '</td>';
            echo '<td>' . esc_html($http_status) . '</td>';
            echo '<td>' . esc_html($cache_hit) . '</td>';
            echo '<td>' . esc_html($store_label) . '</td>';
            echo '<td>' . esc_html($integrity) . '</td>';
            echo '<td>' . esc_html($error) . '</td>';
            echo '<td>' . $this->render_force_refresh_form($row) . '</td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
    }

    private function build_rows() {
        $rows = array();
        $cron_items = get_option('gg_api_endpoints', array());
        if (!is_array($cron_items)) {
            $cron_items = array();
        }

        foreach ($cron_items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $error = '';
            $request = gg_api_sanitize_request($item, 'cron', 'cron', $error);
            if ($error !== '') {
                continue;
            }
            $meta = GG_API_Meta::build_base($request, '');
            $rows[$meta['endpoint_key']] = array(
                'endpoint_key' => $meta['endpoint_key'],
                'source' => $request['source'],
                'source_label' => $meta['source']['label'],
                'endpoint' => $request['endpoint'],
                'params' => $request['params'],
                'endpoint_label' => $meta['source']['endpoint_label'],
                'meta' => $meta,
            );
        }

        $observed = get_option('gg_api_observed_endpoints', array());
        if (!is_array($observed)) {
            $observed = array();
        }

        foreach ($observed as $key => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $existing = $rows[$key] ?? array();
            $meta = $entry['last_meta'] ?? array();
            $rows[$key] = array(
                'endpoint_key' => $key,
                'source' => $entry['source'] ?? ($existing['source'] ?? ''),
                'source_label' => $existing['source_label'] ?? (GG_API_Meta::source_label($entry['source'] ?? '')),
                'endpoint' => $entry['endpoint'] ?? ($existing['endpoint'] ?? ''),
                'params' => $entry['params'] ?? ($existing['params'] ?? array()),
                'endpoint_label' => $entry['endpoint_label'] ?? ($existing['endpoint_label'] ?? ''),
                'meta' => !empty($meta) ? $meta : ($existing['meta'] ?? array()),
            );
        }

        return $rows;
    }

    private function render_force_refresh_form($row) {
        if (empty($row['endpoint'])) {
            return '';
        }

        $action = esc_url(admin_url('admin-post.php'));
        $params = '';
        if (!empty($row['params']) && is_array($row['params'])) {
            $params = gg_api_params_to_query($row['params']);
        }

        $html = '';
        $html .= '<form method="post" action="' . $action . '">';
        $html .= '<input type="hidden" name="action" value="gg_api_force_refresh" />';
        $html .= '<input type="hidden" name="source" value="' . esc_attr($row['source']) . '" />';
        $html .= '<input type="hidden" name="endpoint" value="' . esc_attr($row['endpoint']) . '" />';
        $html .= '<input type="hidden" name="params" value="' . esc_attr($params) . '" />';
        $html .= wp_nonce_field('gg_api_force_refresh', '_wpnonce', true, false);
        $html .= '<input type="submit" class="button" value="Force refresh" />';
        $html .= '</form>';
        return $html;
    }

    public function handle_force_refresh() {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        check_admin_referer('gg_api_force_refresh');

        $source = sanitize_key($_POST['source'] ?? '');
        $endpoint = sanitize_text_field($_POST['endpoint'] ?? '');
        $params = sanitize_text_field($_POST['params'] ?? '');

        $error_reason = '';
        $request = gg_api_sanitize_request(array(
            'source' => $source,
            'endpoint' => $endpoint,
            'params' => $params,
        ), 'manual', 'manual', $error_reason);

        if ($error_reason !== '') {
            gg_api_add_warning('manual', 'force_refresh_invalid', 'Force refresh blocked: ' . $error_reason);
            wp_safe_redirect(admin_url('options-general.php?page=glass-government-api&tab=status'));
            exit;
        }

        $meta_base = GG_API_Meta::build_base($request, '');
        $endpoint_key = $meta_base['endpoint_key'];
        $lock_key = 'gg_api_force_lock_' . $endpoint_key;
        if (get_transient($lock_key)) {
            gg_api_add_warning($endpoint_key, 'force_refresh_rate_limited', 'Force refresh rate-limited for this endpoint.');
            wp_safe_redirect(admin_url('options-general.php?page=glass-government-api&tab=status'));
            exit;
        }
        set_transient($lock_key, 1, 60);

        $error = '';
        $url = $this->plugin->get_adapters()->build_url(
            $request['source'],
            $request['endpoint'],
            $request['params'],
            $request,
            $error
        );

        if ($url === '') {
            gg_api_add_warning($endpoint_key, 'force_refresh_failed', 'Force refresh failed: ' . $error);
            wp_safe_redirect(admin_url('options-general.php?page=glass-government-api&tab=status'));
            exit;
        }

        $headers = $this->plugin->get_adapters()->get_headers($request['source'], $request);
        $result = $this->plugin->get_fetcher()->fetch(
            $request,
            $url,
            $headers,
            array('force' => true)
        );

        GG_API_Meta::record_observed_endpoint($request, $result['meta'] ?? array());

        if (!$result['ok']) {
            gg_api_add_warning($endpoint_key, 'force_refresh_failed', 'Force refresh failed: ' . ($result['error'] ?? 'Unknown error'));
        }

        wp_safe_redirect(admin_url('options-general.php?page=glass-government-api&tab=status'));
        exit;
    }
}
