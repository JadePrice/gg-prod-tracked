<?php
/**
 * Library Core – Legistar Ingestor
 *
 * Fetches Legistar events and stores them as library_item posts
 * with attached documents. Safe for cron or manual execution.
 *
 * @deprecated 3.0.0 Use LC_Storage and the Universal Event model instead.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class LC_Ingestor {

    /**
     * Cron/manual entry
     */
    public static function run(): void {
        _doing_it_wrong( __METHOD__, 'LC_Ingestor is deprecated. Use LC_Storage::store_event() via adapters.', '3.0.0' );

        if ( function_exists( 'lc_gg_upstream_enabled' ) && ! lc_gg_upstream_enabled() ) {
            self::log( 'warning', 'Legacy Legistar ingestor disabled in production (read-only mode).' );
            return;
        }
        self::ingest_legistar_events();
    }

    /**
     * Manual trigger (admin button)
     */
    public static function run_manual(): void {
        self::run();
    }

    /**
     * Fetch and ingest Legistar events
     */
    private static function ingest_legistar_events(): void {
        $base_url = 'https://webapi.legistar.com/v1/madison/events';
        $filter   = "EventDate ge datetime'2025-12-27'";
        $orderby  = 'EventDate desc';

        $url = add_query_arg([
            '$filter'  => $filter,
            '$orderby' => $orderby,
        ], $base_url);

        $response = wp_remote_get($url, ['timeout' => 20]);

        if (is_wp_error($response)) {
            self::log('error', 'Failed to fetch Legistar events', $response->get_error_message());
            return;
        }

        $body = wp_remote_retrieve_body($response);

        if (empty($body)) {
            self::log('error', 'Legistar response empty');
            return;
        }

        $data = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            self::log('error', 'JSON decode error', json_last_error_msg());
            return;
        }

        $events = $data['events'] ?? $data;

        if (!is_array($events) || empty($events)) {
            self::log('info', 'No events found in Legistar response');
            return;
        }

        $processed = 0;

        foreach ($events as $event) {
            if (self::process_event($event)) {
                $processed++;
            }
        }

        self::log('info', 'Legistar ingest completed', sprintf('%d events processed', $processed));
    }

    /**
     * Process a single event
     *
     * @param array $event Raw Legistar event data
     * @return bool True if created/processed
     */
    private static function process_event(array $event): bool {
        $title       = is_array($event['title'] ?? null) ? implode(', ', $event['title']) : ($event['title'] ?? 'Untitled Event');
        $date        = is_array($event['event_date'] ?? null) ? implode(', ', $event['event_date']) : ($event['event_date'] ?? null);
        $description = is_array($event['description'] ?? null) ? implode("\n", $event['description']) : ($event['description'] ?? '');
        $location    = is_array($event['location'] ?? null) ? implode(', ', $event['location']) : ($event['location'] ?? '');

        if (empty($date)) {
            self::log('warning', 'Skipped event with no date', $title);
            return false;
        }

        $external_id = 'madison:' . ($event['id'] ?? uniqid());

        // Duplicate check
        $existing = get_posts([
            'post_type'   => 'library_item',
            'post_status' => 'any',
            'meta_query'  => [
                [
                    'key'   => 'lc_external_id',
                    'value' => $external_id,
                ],
            ],
            'numberposts' => 1,
            'fields'      => 'ids',
        ]);

        if (!empty($existing)) {
            self::log('info', 'Event already exists', $title);
            return false;
        }

        $content = '';
        if ($description) {
            $content .= wp_kses_post(wpautop($description));
        }

        if ($location) {
            $content .= '<p><strong>Location:</strong> ' . esc_html($location) . '</p>';
        }

        $post_id = wp_insert_post([
            'post_title'   => wp_strip_all_tags($title),
            'post_content' => $content,
            'post_status'  => 'publish',
            'post_type'    => 'library_item',
        ], true);

        if (is_wp_error($post_id)) {
            self::log('error', 'Failed to create event', $post_id->get_error_message());
            return false;
        }

        update_post_meta($post_id, 'lc_external_id', $external_id);
        update_post_meta($post_id, 'lc_event_date', $date);
        update_post_meta($post_id, 'lc_event_location', $location);

        self::attach_documents($post_id, $event['documents'] ?? []);

        self::log('info', 'Created event', $title);
        return true;
    }

    /**
     * Attach documents to a post
     *
     * @param int   $post_id Post ID
     * @param array $documents Array of documents
     */
    private static function attach_documents(int $post_id, array $documents): void {
        if (empty($documents)) {
            return;
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $content = get_post_field('post_content', $post_id);

        foreach ($documents as $doc) {
            $doc_url   = $doc['url'] ?? '';
            $doc_title = $doc['name'] ?? 'Document';

            if (empty($doc_url)) {
                continue;
            }

            $tmp = download_url(esc_url_raw($doc_url));

            if (is_wp_error($tmp)) {
                self::log('error', 'Failed to download document', $doc_title);
                continue;
            }

            $file_array = [
                'name'     => basename(parse_url($doc_url, PHP_URL_PATH)),
                'tmp_name' => $tmp,
            ];

            $attachment_id = media_handle_sideload($file_array, $post_id);

            if (is_wp_error($attachment_id)) {
                @unlink($tmp);
                self::log('error', 'Failed to attach document', $doc_title);
                continue;
            }

            $url = wp_get_attachment_url($attachment_id);

            if ($url) {
                $content .= sprintf(
                    '<p><a href="%s" target="_blank" rel="noopener">%s</a></p>',
                    esc_url($url),
                    esc_html($doc_title)
                );
            }
        }

        wp_update_post([
            'ID'           => $post_id,
            'post_content' => $content,
        ]);
    }

    /**
     * Logging wrapper
     */
    private static function log(string $level, string $message, $context = null): void {
        if (function_exists('library_core_log_event')) {
            library_core_log_event($level, $message, $context);
            return;
        }

        error_log(sprintf(
            '[Library Core][%s] %s %s',
            strtoupper($level),
            $message,
            $context ? wp_json_encode($context) : ''
        ));
    }
}
