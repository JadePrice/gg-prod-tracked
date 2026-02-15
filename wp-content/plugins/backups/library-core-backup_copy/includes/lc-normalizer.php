<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Normalize Legistar events into Library items
 */
function normalize_legistar_events( $events, $jurisdiction, $version, &$library ) {

	if ( ! is_array( $events ) ) {
		return [];
	}

	$normalized = [];

	foreach ( $events as $event ) {

		if ( empty( $event['id'] ) || empty( $event['title'] ) ) {
			continue;
		}

		$external_id = $jurisdiction . ':' . $event['id'];

		$post_id = wp_insert_post( [
			'post_type'   => 'library_item',
			'post_status' => 'publish',
			'post_title'  => wp_strip_all_tags( $event['title'] ),
			'post_content'=> $event['description'] ?? '',
			'meta_input'  => [
				'lc_external_id' => $external_id,
				'lc_source'      => 'legistar',
				'lc_jurisdiction'=> $jurisdiction,
				'lc_version'     => $version,
				'lc_event_date'  => $event['date'] ?? '',
			],
		] );

		if ( is_wp_error( $post_id ) ) {
			continue;
		}

		$library[]   = $post_id;
		$normalized[] = $post_id;
	}
	$rawEvents = fetch_legistar_events($url);
    library_core_log_event('debug', "Raw events", $rawEvents);

    $normalized = normalize_legistar_events($rawEvents, $jurisdiction, $version, $library);
    library_core_log_event('debug', "Normalized events", $normalized);


	return $normalized;
}
