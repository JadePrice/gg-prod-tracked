<?php
if (!defined('ABSPATH')) {
    exit;
}

class GG_API_Admin {
    private $plugin;
    private $status_page;

    public function __construct($plugin) {
        $this->plugin = $plugin;
        $this->status_page = new GG_API_Status_Page($plugin);
        add_action('admin_menu', array($this, 'register_menu'));
    }

    public function register_menu() {
        add_options_page(
            'Glass Government API',
            'Glass Government API',
            'manage_options',
            'glass-government-api',
            array($this, 'render_page')
        );
    }

    public function render_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $tab = sanitize_key($_GET['tab'] ?? 'settings');
        if (!in_array($tab, array('settings', 'status'), true)) {
            $tab = 'settings';
        }

        echo '<div class="wrap">';
        echo '<h1>Glass Government API</h1>';
        echo '<nav class="nav-tab-wrapper">';
        $settings_url = admin_url('options-general.php?page=glass-government-api&tab=settings');
        $status_url = admin_url('options-general.php?page=glass-government-api&tab=status');
        echo '<a href="' . esc_url($settings_url) . '" class="nav-tab ' . ($tab === 'settings' ? 'nav-tab-active' : '') . '">Settings</a>';
        echo '<a href="' . esc_url($status_url) . '" class="nav-tab ' . ($tab === 'status' ? 'nav-tab-active' : '') . '">Status / Debug</a>';
        echo '</nav>';

        if ($tab === 'status') {
            $this->status_page->render();
        } else {
            $this->render_settings();
        }

        echo '</div>';
    }

    private function render_settings() {
        $test_result = null;
        if (!empty($_POST['gg_api_test_submit'])) {
            check_admin_referer('gg_api_test_fetch');
            $error_reason = '';
            $request = gg_api_sanitize_request($_POST, 'admin_test', 'admin_test', $error_reason);
            if ($error_reason !== '') {
                $meta = GG_API_Meta::build_base($request, '');
                $meta['store']['decision'] = 'none';
                $meta['store']['reason'] = $error_reason;
                $meta['error']['summary'] = 'Invalid endpoint: ' . $error_reason;
                GG_API_Meta::record_observed_endpoint($request, $meta);
                $test_result = $this->plugin->get_renderer()->render_error($meta['error']['summary'], $meta);
            } else {
                $error = '';
                $url = $this->plugin->get_adapters()->build_url(
                    $request['source'],
                    $request['endpoint'],
                    $request['params'],
                    $request,
                    $error
                );
                if ($url === '') {
                    $test_result = $this->plugin->get_renderer()->render_error($error);
                } else {
                    $headers = $this->plugin->get_adapters()->get_headers($request['source'], $request);
                    $result = $this->plugin->get_fetcher()->fetch(
                        $request,
                        $url,
                        $headers,
                        array('force' => true)
                    );

                    GG_API_Meta::record_observed_endpoint($request, $result['meta'] ?? array());

                    if ($result['ok']) {
                        $test_result = $this->plugin->get_renderer()->render($request['display'], $result['data'], $result['meta']);
                    } else {
                        $meta = $result['meta'] ?? array();
                        $test_result = $this->plugin->get_renderer()->render_error($result['error'] ?? 'Unknown error', $meta);
                    }
                }
            }
        }

        echo '<form method="post" action="options.php">';
        settings_fields('gg_api_settings_group');
        do_settings_sections('glass-government-api');
        submit_button();
        echo '</form>';

        echo '<h2>Test Fetch</h2>';
        echo '<p>Run a one-off fetch to validate adapter configuration.</p>';
        echo '<form method="post">';
        wp_nonce_field('gg_api_test_fetch');
        echo '<table class="form-table"><tbody>';
        echo '<tr><th scope="row"><label for="gg_api_test_source">Source</label></th><td>';
        echo '<select name="source" id="gg_api_test_source">';
        foreach (gg_api_allowed_sources() as $source) {
            echo '<option value="' . esc_attr($source) . '">' . esc_html($source) . '</option>';
        }
        echo '</select></td></tr>';
        echo '<tr><th scope="row"><label for="gg_api_test_endpoint">Endpoint</label></th><td>';
        echo '<input type="text" class="regular-text" name="endpoint" id="gg_api_test_endpoint" value="" />';
        echo '</td></tr>';
        echo '<tr><th scope="row"><label for="gg_api_test_params">Params</label></th><td>';
        echo '<input type="text" class="regular-text" name="params" id="gg_api_test_params" value="" placeholder="key=value&key2=value2" />';
        echo '</td></tr>';
        echo '<tr><th scope="row"><label for="gg_api_test_hash">SHA256 (optional)</label></th><td>';
        echo '<input type="text" class="regular-text" name="hash" id="gg_api_test_hash" value="" />';
        echo '</td></tr>';
        echo '<tr><th scope="row"><label for="gg_api_test_display">Display</label></th><td>';
        echo '<select name="display" id="gg_api_test_display">';
        foreach (gg_api_allowed_displays() as $display) {
            echo '<option value="' . esc_attr($display) . '">' . esc_html($display) . '</option>';
        }
        echo '</select></td></tr>';
        echo '<tr><th scope="row"><label for="gg_api_test_client">Legistar Client (optional)</label></th><td>';
        echo '<input type="text" class="regular-text" name="client" id="gg_api_test_client" value="" />';
        echo '</td></tr>';
        echo '</tbody></table>';
        echo '<p><input type="submit" name="gg_api_test_submit" class="button button-secondary" value="Run Test Fetch" /></p>';
        echo '</form>';

        if ($test_result) {
            echo '<h3>Test Result</h3>';
            echo '<div class="gg-api-test-result">' . $test_result . '</div>';
        }

        echo '<h2>Data.gov Note</h2>';
        echo '<p><strong>Note:</strong> action/package_list is disabled on Data.gov. Use action/package_search for tests.</p>';
    }
}
