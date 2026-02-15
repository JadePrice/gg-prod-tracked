<?php
// Hook admin menu
add_action('admin_menu', function() {
    add_menu_page(
        'Library Core',       // Page title
        'Library Core',       // Menu title
        'manage_options',     // Capability
        'lc_dashboard',       // Menu slug
        'lc_dashboard_page',  // Callback
        'dashicons-book',     // Icon
        2                     // Position
    );

    add_submenu_page('lc_dashboard','Ingestion','Ingestion','manage_options','lc_ingestion','lc_ingestion_page');
    add_submenu_page('lc_dashboard','Cron Jobs','Cron Jobs','manage_options','lc_cron','lc_cron_page');
    add_submenu_page('lc_dashboard','Logs','Logs','manage_options','lc_logs','lc_logs_page');
    add_submenu_page('lc_dashboard','REST API','REST API','manage_options','lc_rest','lc_rest_page');
    add_submenu_page('lc_dashboard','Settings','Settings','manage_options','lc_settings','lc_settings_page');
});

// ----------------------------
// Dashboard Page
function lc_dashboard_page() {
    echo '<div class="wrap"><h1>Library Core Dashboard</h1>';
    $count = wp_count_posts('wp_events')->publish ?? 0;
    echo "<p>Total Events: <strong>{$count}</strong></p>";
    $last_ingest = get_option('lc_last_ingest', 'Never');
    echo "<p>Last Ingestion: <strong>{$last_ingest}</strong></p>";
    echo '<p><a href="'.admin_url('admin.php?page=lc_ingestion').'" class="button button-primary">Run Manual Ingestion</a></p>';
    echo '</div>';
}

// ----------------------------
// Ingestion Page
function lc_ingestion_page() {
    if(isset($_POST['lc_run_ingest'])){
        LC_Ingestor::ingest_all();
        update_option('lc_last_ingest', date('c'));
        echo '<div class="notice notice-success"><p>Ingestion Complete!</p></div>';
    }
    echo '<div class="wrap"><h1>Ingestion</h1>';
    echo '<form method="post">';
    echo '<input type="submit" name="lc_run_ingest" class="button button-primary" value="Run Ingestion Now">';
    echo '</form>';
    echo '</div>';
}

// ----------------------------
// Cron Page
function lc_cron_page() {
    echo '<div class="wrap"><h1>Cron Jobs</h1>';
    $timestamp = wp_next_scheduled('lc_ingest_cron');
    if($timestamp) echo '<p>Next scheduled ingestion: '.date('Y-m-d H:i:s',$timestamp).'</p>';
    else echo '<p>No ingestion cron scheduled.</p>';

    if(isset($_POST['lc_trigger_cron'])){
        LC_Cron::run();
        echo '<div class="notice notice-success"><p>Cron triggered manually.</p></div>';
    }
    echo '<form method="post">';
    echo '<input type="submit" name="lc_trigger_cron" class="button button-primary" value="Trigger Cron Now">';
    echo '</form>';
    echo '</div>';
}

// ----------------------------
// Logs Page
function lc_logs_page() {
    echo '<div class="wrap"><h1>Library Logs</h1>';
    $log_file = WP_CONTENT_DIR . '/debug.log';
    if(file_exists($log_file)){
        $lines = array_reverse(file($log_file));
        echo '<pre style="height:400px;overflow:auto;">';
        foreach(array_slice($lines,0,50) as $line) echo esc_html($line);
        echo '</pre>';
    } else {
        echo '<p>No log file found.</p>';
    }
    echo '</div>';
}

// ----------------------------
// REST API Page
function lc_rest_page() {
    $url = get_site_url(null, '/wp-json/library-core/v1/events');
    echo '<div class="wrap"><h1>REST API</h1>';
    echo "<p>JSON endpoint: <a href='{$url}' target='_blank'>{$url}</a></p>";
    echo '<iframe src="'.$url.'" style="width:100%;height:400px;"></iframe>';
    echo '</div>';
}

// ----------------------------
// Settings Page
function lc_settings_page() {
    echo '<div class="wrap"><h1>Settings</h1>';
    echo '<p>Configure API keys, catalog sources, or ingestion options here.</p>';
    echo '</div>';
}

echo '<h2>Recent Debug Logs</h2>';
$log_file = WP_CONTENT_DIR . '/debug.log';
if(file_exists($log_file)){
    $lines = array_reverse(file($log_file));
    $recent = array_filter(array_slice($lines,0,50), function($line){
        // Filter out PHP warnings/notices
        return strpos($line,'PHP') === false;
    });
    echo '<pre style="height:300px;overflow:auto;border:1px solid #ccc;padding:10px;background:#f9f9f9;">';
    foreach($recent as $line) echo esc_html($line);
    echo '</pre>';
} else {
    echo '<p>No debug log found.</p>';
}
