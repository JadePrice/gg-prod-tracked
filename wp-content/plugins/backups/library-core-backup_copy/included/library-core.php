<?php
/*
Plugin Name: Library Core
Description: ADHD-friendly MVP: unified event ingestion + REST for FullCalendar
Version: 1.1.0
Author: You
*/

if (!defined('ABSPATH')) exit;

define('LC_VERSION', '1.1.0');

require_once plugin_dir_path(__FILE__) . 'includes/lc-cpt.php';
require_once plugin_dir_path(__FILE__) . 'includes/lc-ingestor.php';
require_once plugin_dir_path(__FILE__) . 'includes/lc-cron.php';
require_once plugin_dir_path(__FILE__) . 'includes/lc-rest.php';
require_once plugin_dir_path(__FILE__) . 'includes/lc-admin.php';

// Initialize CPT
add_action('init', 'lc_register_event_cpt');

// Schedule cron
add_action('plugins_loaded', function () {
    LC_Cron::schedule();
});

// REST API
add_action('rest_api_init', function () {
    LC_REST::register();
});

// Admin menu
add_action('admin_menu', function () {
    add_menu_page(
        'Library Core',
        'Library Core',
        'manage_options',
        'lc_dashboard',
        'lc_dashboard_page',
        'dashicons-book',
        2
    );

    add_submenu_page('lc_dashboard','Ingestion','Ingestion','manage_options','lc_ingestion','lc_ingestion_page');
    add_submenu_page('lc_dashboard','Cron Jobs','Cron Jobs','manage_options','lc_cron','lc_cron_page');
    add_submenu_page('lc_dashboard','Logs','Logs','manage_options','lc_logs','lc_logs_page');
    add_submenu_page('lc_dashboard','REST API','REST API','manage_options','lc_rest','lc_rest_page');
    add_submenu_page('lc_dashboard','Settings','Settings','manage_options','lc_settings','lc_settings_page');
    add_submenu_page('lc_dashboard','Library Browser','Library','manage_options','lc_library','lc_library_page');
});

// --- LIBRARY STORAGE ---
$library = [];

// --- LEGISTAR INGESTION ---
$legistar_endpoints = [
    'madison' => 'https://legistar.glassgovernment.org/events/madison',
    'dane' => 'https://legistar.glassgovernment.org/events/dane',
];

// Fetch events from Legistar endpoints
function fetch_legistar_events($url) {
    $response = wp_remote_get($url);
    if (is_wp_error($response)) return [];
    $body = wp_remote_retrieve_body($response);
    $data = json_decode($body, true);
    return isset($data['events']) ? $data['events'] : [];
}

// Normalize a single Legistar event with versioning
function normalize_legistar_event($raw, $jurisdiction, $version, &$library) {
    $event_id = 'legistar-' . $raw['EventId'];
    $date_original = isset($raw['EventDate']) ? $raw['EventDate'] : '';
    $time_original = isset($raw['EventTime']) ? $raw['EventTime'] : '';
    $datetime = $time_original ? "$date_original $time_original" : $date_original;

    try {
        $dt = new DateTime($datetime);
    } catch (Exception $e) {
        $dt = new DateTime(); // fallback
    }

    $iso_datetime = $dt->format(DateTime::ATOM);
    $timezone = $dt->getTimezone()->getName();
    $offset_hours = $dt->getOffset() / 3600;

    // Virtual / hybrid detection
    $virtual_links = [];
    $virtual = null;
    $hybrid = null;
    if ((isset($raw['EventInSiteURL']) && stripos($raw['EventInSiteURL'], 'zoom') !== false) ||
        (isset($raw['EventLocation']) && stripos($raw['EventLocation'], 'online') !== false)) {
        $virtual = true;
        $virtual_links[] = isset($raw['EventInSiteURL']) ? $raw['EventInSiteURL'] : '';
    }

    $universal = [
        'event_id' => $event_id,
        'title' => isset($raw['EventBodyName']) ? $raw['EventBodyName'] : 'Untitled Event',
        'datetime' => $iso_datetime,
        'location' => isset($raw['EventLocation']) ? $raw['EventLocation'] : 'Unknown',
        'jurisdiction' => $jurisdiction,
        'source_url' => isset($raw['EventInSiteURL']) ? $raw['EventInSiteURL'] : '',

        'date_original' => $date_original,
        'time_original' => $time_original,

        'virtual_links' => $virtual_links,
        'virtual' => $virtual,
        'hybrid' => $hybrid,

        'canceled' => false,

        'agenda_url' => isset($raw['EventAgendaFile']) ? $raw['EventAgendaFile'] : (isset($raw['EventAgendaPacket']) ? $raw['EventAgendaPacket'] : null),
        'accessible_agenda_url' => null,
        'minutes_url' => isset($raw['EventMinutesFile']) ? $raw['EventMinutesFile'] : (isset($raw['EventMinutesFileLink']) ? $raw['EventMinutesFileLink'] : null),
        'video_url' => (isset($raw['EventVideoStatus']) && $raw['EventVideoStatus'] === 'Available') ? $raw['EventInSiteURL'] : null,
        'ical_url' => null,
        'details_url' => null,

        'scraped_year' => (int)date('Y'),
        'timezone' => $timezone,
        'timezone_offset' => (string)$offset_hours,
        'version' => $version,
        'first_seen' => date('c'),
        'last_updated' => date('c'),

        'body_id' => isset($raw['EventBodyId']) ? $raw['EventBodyId'] : null,
        'event_guid' => isset($raw['EventGuid']) ? $raw['EventGuid'] : null,
        'last_modified' => isset($raw['EventLastModifiedUtc']) ? $raw['EventLastModifiedUtc'] : null,
    ];

    // Versioning / update logic
    if (isset($library[$event_id])) {
        $existing = $library[$event_id];
        $existing_modified = isset($existing['last_modified']) ? $existing['last_modified'] : null;
        $raw_modified = isset($raw['EventLastModifiedUtc']) ? $raw['EventLastModifiedUtc'] : null;

        if (($existing['version'] ?? 0) < $version || ($raw_modified !== null && $raw_modified !== $existing_modified)) {
            $universal['first_seen'] = $existing['first_seen'];
            $library[$event_id] = array_merge($existing, $universal);
        } else {
            $universal = $existing;
        }
    } else {
        $library[$event_id] = $universal;
    }

    return $universal;
}

// Normalize multiple events
function normalize_legistar_events($events, $jurisdiction, $version, &$library) {
    $result = [];
    foreach ($events as $raw) {
        $result[] = normalize_legistar_event($raw, $jurisdiction, $version, $library);
    }
    return $result;
}

// Fetch and normalize all endpoints
foreach ($legistar_endpoints as $jurisdiction => $url) {
    $rawEvents = fetch_legistar_events($url);
    normalize_legistar_events($rawEvents, $jurisdiction, LC_VERSION, $library);
}

// --- ADMIN PAGE: Library Browser ---
function lc_library_page() {
    global $library;

    echo '<h2>Library Events</h2>';
    if (empty($library)) {
        echo '<p>No events in library yet.</p>';
        return;
    }

    echo '<table class="widefat fixed striped">';
    echo '<thead><tr>
        <th>Event ID</th>
        <th>Title</th>
        <th>Jurisdiction</th>
        <th>Date/Time</th>
        <th>Version</th>
        <th>Last Updated</th>
    </tr></thead><tbody>';

    foreach ($library as $event) {
        echo '<tr>';
        echo '<td>' . esc_html($event['event_id']) . '</td>';
        echo '<td>' . esc_html($event['title']) . '</td>';
        echo '<td>' . esc_html($event['jurisdiction']) . '</td>';
        echo '<td>' . esc_html($event['datetime']) . '</td>';
        echo '<td>' . esc_html($event['version']) . '</td>';
        echo '<td>' . esc_html($event['last_updated']) . '</td>';
        echo '</tr>';
    }

    echo '</tbody></table>';
}