<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Normalize Legistar events into Library items
 *
 * @param array  $events       Array of raw Legistar events.
 * @param string $jurisdiction Jurisdiction slug.
 * @param string $version      Version string.
 * @param array  $library      Reference to array collecting inserted post IDs.
 *
 * @return array Inserted post IDs.
 */
function normalize_legistar_events( $events, $jurisdiction, $version, &$library ) {

    if ( ! is_array( $events ) ) {
        return [];
    }

    $normalized = [];

    foreach ( $events as $event ) {

        // Skip events missing essential info
        if ( empty( $event['id'] ) || empty( $event['title'] ) ) {
            continue;
        }

        $external_id = $jurisdiction . ':' . $event['id'];

        // Ensure scalar strings for WordPress functions
        $title       = is_array( $event['title'] ) ? implode( ', ', $event['title'] ) : $event['title'];
        $description = is_array( $event['description'] ?? '' ) ? implode( "\n", $event['description'] ) : ( $event['description'] ?? '' );
        $event_date  = is_array( $event['date'] ?? '' ) ? implode( ', ', $event['date'] ) : ( $event['date'] ?? '' );

        $post_id = wp_insert_post( [
            'post_type'    => 'library_item',
            'post_status'  => 'publish',
            'post_title'   => wp_strip_all_tags( $title ),
            'post_content' => $description,
            'meta_input'   => [
                'lc_external_id' => $external_id,
                'lc_source'      => 'legistar',
                'lc_jurisdiction'=> $jurisdiction,
                'lc_version'     => $version,
                'lc_event_date'  => $event_date,
            ],
        ] );

        if ( is_wp_error( $post_id ) ) {
            continue;
        }

        $library[]    = $post_id;
        $normalized[] = $post_id;
    }

    return $normalized;
}

/**
 * Wrapper to safely fetch and normalize Legistar events.
 *
 * @param string $url          Legistar API URL.
 * @param string $jurisdiction Jurisdiction slug.
 * @param string $version      Version string.
 *
 * @return array Normalized post IDs.
 */
function fetch_and_normalize_legistar_events( $url, $jurisdiction, $version ) {
    $rawEvents = fetch_legistar_events( $url ); // Your existing fetch function

    if ( ! is_array( $rawEvents ) ) {
        $rawEvents = [];
    }

    $library = [];
    $normalized = normalize_legistar_events( $rawEvents, $jurisdiction, $version, $library );

    library_core_log_event( 'debug', 'Raw events', $rawEvents );
    library_core_log_event( 'debug', 'Normalized events', $normalized );

    return $normalized;
}
