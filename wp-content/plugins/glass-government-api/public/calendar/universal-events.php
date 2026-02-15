<?php
/*
Plugin Name: Universal Events
Description: Lightweight UniversalEvent calendar and JSON feed.
Version: 1.0
Author: You
*/

if (!defined('ABSPATH')) exit;

/**
 * Feature flag for raw events endpoint (disabled by default).
 * Enable by defining UE_ENABLE_RAW=1 in wp-content/glass-government-api-config.php
 * and ensuring the requester is an authenticated admin.
 */
function ue_raw_enabled() {
    if (defined('UE_ENABLE_RAW')) {
        return UE_ENABLE_RAW === true || UE_ENABLE_RAW === '1' || UE_ENABLE_RAW === 1;
    }
    $env = getenv('UE_ENABLE_RAW');
    return ($env === '1' || $env === 'true');
}

// Shortcode: [universal_events]
add_shortcode('universal_events', function($atts) {
    return '<div id="ue-calendar" class="ue-calendar" role="region" aria-label="Universal events calendar"></div>';
});

/// REST API: /wp-json/ue/v1/events
add_action('rest_api_init', function() {
    register_rest_route('ue/v1', '/events', [
        'methods' => 'GET',
        'callback' => function() {
            if ( ! function_exists( 'tribe_get_events' ) ) {
                return new WP_REST_Response(
                    [ 'error' => 'The Events Calendar is not active.' ],
                    503
                );
            }

            $jurisdiction = get_option( 'ue_jurisdiction', 'Madison WI' );
            $jurisdiction = apply_filters( 'ue_jurisdiction', $jurisdiction );

            $events = tribe_get_events( [
                'posts_per_page' => -1,
            ] );

            $result = [];
            foreach ( $events as $event ) {
                $start = function_exists( 'tribe_get_start_date' )
                    ? tribe_get_start_date( $event, false, 'Y-m-d H:i:s' )
                    : get_post_meta( $event->ID, '_EventStartDate', true );
                $end = function_exists( 'tribe_get_end_date' )
                    ? tribe_get_end_date( $event, false, 'Y-m-d H:i:s' )
                    : get_post_meta( $event->ID, '_EventEndDate', true );

                $location = function_exists( 'tribe_get_venue' ) ? tribe_get_venue( $event ) : '';
                $source_url = function_exists( 'tribe_get_event_link' ) ? tribe_get_event_link( $event ) : get_permalink( $event );
                $ical_url = function_exists( 'tribe_get_ical_link' ) ? tribe_get_ical_link( $event ) : null;
                $timezone = function_exists( 'tribe_get_timezone_string' )
                    ? tribe_get_timezone_string( $event )
                    : ( get_post_meta( $event->ID, '_EventTimezone', true ) ?: 'UTC' );
                $timezone_offset = function_exists( 'tribe_get_utc_offset' ) ? tribe_get_utc_offset( $event ) : null;

                $result[] = [
                    "event_id" => strval( $event->ID ),
                    "title" => get_the_title( $event ),
                    "datetime" => $start,
                    "end_datetime" => $end,
                    "location" => $location ?: "",
                    "jurisdiction" => $jurisdiction,
                    "source_url" => $source_url ?: "",
                    "date_original" => $start ? substr( $start, 0, 10 ) : null,
                    "time_original" => $start ? substr( $start, 11, 8 ) : null,
                    "virtual_links" => [],
                    "virtual" => false,
                    "hybrid" => false,
                    "canceled" => false,
                    "agenda_url" => null,
                    "accessible_agenda_url" => null,
                    "minutes_url" => null,
                    "video_url" => null,
                    "ical_url" => $ical_url,
                    "details_url" => $source_url ?: null,
                    "scraped_year" => $start ? intval( substr( $start, 0, 4 ) ) : null,
                    "timezone" => $timezone ?: "UTC",
                    "timezone_offset" => $timezone_offset ?: "+00:00",
                    "version" => 1,
                    "first_seen" => $event->post_date_gmt ?? gmdate( 'c' ),
                    "last_updated" => $event->post_modified_gmt ?? gmdate( 'c' ),
                    "body_id" => null,
                    "event_guid" => $event->guid ?? null,
                    "last_modified" => $event->post_modified_gmt ?? null,
                ];
            }

            return $result;
        },
        'permission_callback' => '__return_true'
    ]);
});

// ================== RAW FEED (DISABLED BY DEFAULT) ==================
add_action('rest_api_init', function() {
    if ( ! ue_raw_enabled() ) {
        return;
    }
    register_rest_route('ue/v1', '/events/raw', [
        'methods' => 'GET',
        'callback' => function() {
            global $wpdb;
            // Directly return everything from the tec_events table
            $events = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}tec_events ORDER BY start_date ASC", ARRAY_A);
            return $events;
        },
        'permission_callback' => function() {
            return current_user_can('manage_options');
        }
    ]);
});


// Enqueue FullCalendar 6.1.20 + UE JS
add_action('wp_enqueue_scripts', function() {
    global $post;
    if ( ! is_a( $post, 'WP_Post' ) || ! has_shortcode( $post->post_content, 'universal_events' ) ) {
        return;
    }

    // Deregister old versions
    wp_dequeue_script('fullcalendar');
    wp_deregister_script('fullcalendar');
    wp_dequeue_style('fullcalendar');
    wp_deregister_style('fullcalendar');

    $fullcalendar_version = '6.1.20';
    $fullcalendar_base = plugin_dir_path(__FILE__) . 'assets/vendor/fullcalendar/' . $fullcalendar_version;
    $fullcalendar_url = plugin_dir_url(__FILE__) . 'assets/vendor/fullcalendar/' . $fullcalendar_version;

    // FullCalendar Standard Bundle (local-first)
    if ( function_exists( 'gg_enqueue_script_local_first' ) ) {
        gg_enqueue_script_local_first(
            'fullcalendar-global',
            $fullcalendar_base . '/index.global.min.js',
            $fullcalendar_url . '/index.global.min.js',
            'https://cdn.jsdelivr.net/npm/fullcalendar@6.1.20/index.global.min.js',
            [],
            $fullcalendar_version,
            true
        );
        // FullCalendar CSS (this build is JS-only; load CSS only if provided locally or CDN fallback is enabled)
        $fullcalendar_css_local = $fullcalendar_base . '/main.min.css';
        if ( file_exists( $fullcalendar_css_local ) || ( function_exists( 'gg_use_cdn_assets' ) && gg_use_cdn_assets() ) ) {
            gg_enqueue_style_local_first(
                'fullcalendar-css',
                $fullcalendar_css_local,
                $fullcalendar_url . '/main.min.css',
                'https://cdn.jsdelivr.net/npm/fullcalendar@6.1.20/main.min.css',
                array(),
                $fullcalendar_version
            );
        }
    } else {
        wp_enqueue_script(
            'fullcalendar-global',
            $fullcalendar_url . '/index.global.min.js',
            [],
            $fullcalendar_version,
            true
        );
        if ( file_exists( $fullcalendar_base . '/main.min.css' ) ) {
            wp_enqueue_style(
                'fullcalendar-css',
                $fullcalendar_url . '/main.min.css',
                array(),
                $fullcalendar_version
            );
        }
    }


    // Your events JS
    wp_enqueue_script(
        'ue-calendar',
        plugin_dir_url(__FILE__) . 'js/events.js', // <-- updated path
        array('fullcalendar-global', 'jquery'),
        '1.0',
        true
    );


    //* Your UE calendar JS
    // wp_enqueue_script(
    //    'ue-calendar',
    //     plugin_dir_url(__FILE__) . 'ue-calendar.js',
    //    ['fullcalendar-global', 'jquery'],
    //    '1.0',
    //    true
    // ); **//
});
