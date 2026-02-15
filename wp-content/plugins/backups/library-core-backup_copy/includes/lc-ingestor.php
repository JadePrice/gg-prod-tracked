<?php
if (!defined('ABSPATH')) exit;
function lc_ingest_legistar() {
    $base_url = "https://webapi.legistar.com/v1/madison/events";
    $filter = "EventDate ge datetime'2025-12-27'";
    $orderby = "EventDate desc";
    $url = $base_url . "?\$filter=$filter&\$orderby=$orderby";

    $response = wp_remote_get($url);
    if (is_wp_error($response)) {
        library_core_log_event('error', 'Failed to fetch Legistar events', $response->get_error_message());
        return;
    }

    $body = wp_remote_retrieve_body($response);
    if (!$body) {
        library_core_log_event('error', 'Legistar response empty');
        return;
    }

    $data = json_decode($body, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        library_core_log_event('error', 'JSON decode error', json_last_error_msg());
        return;
    }

    if (!isset($data['events']) || !is_array($data['events'])) {
        library_core_log_event('error', 'No events found in Legistar response');
        return;
    }

    foreach ($data['events'] as $event) {
        $title = $event['title'] ?? 'Untitled Event';
        $date = $event['event_date'] ?? null;
        $description = $event['description'] ?? '';
        $location = $event['location'] ?? '';

        if (!$date) {
            library_core_log_event('warning', 'Skipped event with no date', $title);
            continue;
        }

        // Skip duplicates
        $existing = get_posts([
            'post_type' => 'library_item',
            'title' => $title,
            'meta_key' => 'event_date',
            'meta_value' => $date,
            'post_status' => 'any',
        ]);
        if ($existing) {
            library_core_log_event('info', 'Event already exists', $title);
            continue;
        }

        // Start content
        $content = "<p>$description</p>";
        if ($location) $content .= "<p><strong>Location:</strong> $location</p>";

        // Insert the event post
        $post_id = wp_insert_post([
            'post_title' => $title,
            'post_content' => $content,
            'post_status' => 'publish',
            'post_type' => 'library_item',
        ]);

        if (is_wp_error($post_id)) {
            library_core_log_event('error', 'Failed to create event', $title);
            continue;
        }

        update_post_meta($post_id, 'event_date', $date);
        update_post_meta($post_id, 'event_location', $location);

        // Fetch related documents
        if (!empty($event['documents']) && is_array($event['documents'])) {
            foreach ($event['documents'] as $doc) {
                $doc_url = $doc['url'] ?? '';
                $doc_title = $doc['name'] ?? 'Document';

                if (!$doc_url) continue;

                // Download file temporarily
                $tmp = download_url($doc_url);
                if (is_wp_error($tmp)) {
                    library_core_log_event('error', 'Failed to download document', $doc_title);
                    continue;
                }

                $file_array = [
                    'name' => basename($doc_url),
                    'tmp_name' => $tmp,
                ];

                // Attach media to post
                $attachment_id = media_handle_sideload($file_array, $post_id);
                if (is_wp_error($attachment_id)) {
                    @unlink($tmp);
                    library_core_log_event('error', 'Failed to attach document', $doc_title);
                    continue;
                }

                // Add a link to content
                $content .= "<p><a href='" . wp_get_attachment_url($attachment_id) . "' target='_blank'>$doc_title</a></p>";
            }

            // Update post with links
            wp_update_post([
                'ID' => $post_id,
                'post_content' => $content,
            ]);
        }

        library_core_log_event('info', 'Created event with documents', $title);
    }

    library_core_log_event('info', 'Legistar ingest completed', count($data['events']) . ' events processed');
}
