<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class GG_E2E_Runner {
    public static function run( array $overrides = [] ): array {
        $config = gg_e2e_get_config( $overrides );
        $run_id = gg_e2e_make_run_id();
        $started_at = gmdate( 'c' );

        $summary = [
            'run_id' => $run_id,
            'trigger' => $config['trigger'],
            'max_records' => $config['max_records'],
            'started_at_utc' => $started_at,
            'finished_at_utc' => null,
            'status' => 'ok',
            'sources' => [],
        ];

        self::ensure_dependencies( $summary );
        self::ensure_dashboard_page();

        $summary['sources']['muckrock'] = self::run_muckrock( $config, $run_id );
        $summary['sources']['datagov'] = self::run_datagov( $config, $run_id );

        $summary['finished_at_utc'] = gmdate( 'c' );
        $summary['status'] = self::derive_status( $summary['sources'] );

        update_option( 'gg_e2e_last_run_summary', $summary, false );
        self::update_last_success( $summary );

        return $summary;
    }

    public static function build_validation_report( array $summary ): array {
        $report_lines = [];
        $ok = true;

        $report_lines[] = 'Validation Report';
        $report_lines[] = 'Run ID: ' . ( $summary['run_id'] ?? 'unknown' );
        $report_lines[] = 'Started: ' . ( $summary['started_at_utc'] ?? 'unknown' );
        $report_lines[] = 'Finished: ' . ( $summary['finished_at_utc'] ?? 'unknown' );
        $report_lines[] = 'Overall Status: ' . ( $summary['status'] ?? 'unknown' );
        $report_lines[] = '';

        foreach ( $summary['sources'] ?? [] as $source => $data ) {
            $report_lines[] = strtoupper( $source );
            $report_lines[] = 'Status: ' . ( $data['status'] ?? 'unknown' );
            $report_lines[] = 'Fetched: ' . (int) gg_e2e_array_get( $data, 'counts.fetched', 0 );
            $report_lines[] = 'Normalized: ' . (int) gg_e2e_array_get( $data, 'counts.normalized', 0 );
            $report_lines[] = 'Stored: ' . (int) gg_e2e_array_get( $data, 'counts.stored', 0 );
            $report_lines[] = 'Rejected: ' . (int) gg_e2e_array_get( $data, 'counts.rejected', 0 );
            $report_lines[] = 'Reject Reasons: ' . wp_json_encode( gg_e2e_array_get( $data, 'reject_reasons', [] ) );
            $report_lines[] = 'Hashes Computed: ' . (int) gg_e2e_array_get( $data, 'hash.computed', 0 );
            $report_lines[] = 'Hashes Verified: ' . (int) gg_e2e_array_get( $data, 'hash.verified', 0 );
            $report_lines[] = 'Missing Hash Version: ' . (int) gg_e2e_array_get( $data, 'hash.missing_hash_version', 0 );
            if ( (int) gg_e2e_array_get( $data, 'hash.missing_hash_version', 0 ) > 0 ) {
                $ok = false;
            }
            if ( ! empty( $data['errors'] ) ) {
                $report_lines[] = 'Errors: ' . wp_json_encode( $data['errors'] );
                $ok = false;
            }
            $report_lines[] = '';
        }

        $wp_check = self::verify_wordpress_display();
        $report_lines[] = 'WordPress Verification';
        $report_lines[] = 'Dashboard URL: ' . ( $wp_check['dashboard_url'] ?? 'unknown' );
        $report_lines[] = 'REST Summary URL: ' . ( $wp_check['summary_url'] ?? 'unknown' );
        $report_lines[] = 'Dashboard HTTP: ' . ( $wp_check['dashboard_http'] ?? 'unknown' );
        $report_lines[] = 'Dashboard Marker Found: ' . ( $wp_check['dashboard_marker'] ? 'yes' : 'no' );
        $report_lines[] = 'Dashboard Fatal Errors: ' . ( $wp_check['dashboard_fatal'] ? 'yes' : 'no' );
        $report_lines[] = 'REST Summary HTTP: ' . ( $wp_check['summary_http'] ?? 'unknown' );
        $report_lines[] = 'Dashboard Values: ' . ( $wp_check['dashboard_values'] ? wp_json_encode( $wp_check['dashboard_values'] ) : 'unavailable' );

        if ( ! $wp_check['ok'] ) {
            $ok = false;
        }

        return [
            'ok' => $ok,
            'report' => implode( "\n", $report_lines ),
        ];
    }

    private static function ensure_dependencies( array &$summary ): void {
        if ( ! function_exists( 'is_plugin_active' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        if ( function_exists( 'is_plugin_active' ) && ! is_plugin_active( 'glass-government-e2e/glass-government-e2e.php' ) ) {
            $activation = activate_plugin( 'glass-government-e2e/glass-government-e2e.php', '', false, false );
            if ( is_wp_error( $activation ) ) {
                $summary['dependency_error'] = $activation->get_error_message();
            }
        }

        if ( function_exists( 'is_plugin_active' ) && ! is_plugin_active( 'library-core/library-core.php' ) ) {
            $activation = activate_plugin( 'library-core/library-core.php', '', false, false );
            if ( is_wp_error( $activation ) ) {
                $summary['dependency_error'] = $activation->get_error_message();
            }
        }

        if ( ! class_exists( 'LC_Storage' ) ) {
            $path = WP_PLUGIN_DIR . '/library-core/library-core.php';
            if ( file_exists( $path ) ) {
                require_once $path;
            }
        }

        if ( class_exists( 'LC_DB' ) && method_exists( 'LC_DB', 'upgrade_if_needed' ) ) {
            try {
                LC_DB::upgrade_if_needed();
            } catch ( Throwable $e ) {
                $summary['dependency_error'] = $e->getMessage();
            }
        }
    }

    private static function ensure_dashboard_page(): void {
        if ( ! function_exists( 'gg_e2e_ensure_dashboard_page' ) ) {
            return;
        }
        gg_e2e_ensure_dashboard_page();
    }

    private static function derive_status( array $sources ): string {
        $status = 'ok';
        foreach ( $sources as $data ) {
            if ( ( $data['status'] ?? '' ) === 'error' ) {
                return 'error';
            }
            if ( ( $data['status'] ?? '' ) === 'degraded' ) {
                $status = 'degraded';
            }
        }
        return $status;
    }

    private static function update_last_success( array $summary ): void {
        $last_success = get_option( 'gg_e2e_last_success_summary', [] );
        if ( ! is_array( $last_success ) ) {
            $last_success = [];
        }

        foreach ( $summary['sources'] ?? [] as $source => $data ) {
            if ( ( $data['status'] ?? '' ) === 'ok' ) {
                $last_success[ $source ] = [
                    'at_utc' => $data['finished_at_utc'] ?? gmdate( 'c' ),
                    'counts' => $data['counts'] ?? [],
                    'hash' => $data['hash'] ?? [],
                    'query' => $data['query'] ?? null,
                    'jurisdiction' => $data['jurisdiction'] ?? null,
                ];
            }
        }

        update_option( 'gg_e2e_last_success_summary', $last_success, false );
    }

    private static function run_muckrock( array $config, string $run_id ): array {
        $summary = self::base_source_summary( 'muckrock' );
        $summary['started_at_utc'] = gmdate( 'c' );

        $headers = [];
        if ( $config['muckrock_token'] !== '' ) {
            $headers['Authorization'] = 'Token ' . $config['muckrock_token'];
        }

        $jurisdiction = self::resolve_muckrock_jurisdiction( $config, $headers );
        $summary['jurisdiction'] = $jurisdiction;

        $query = $config['muckrock_query'];
        $summary['query'] = $query;

        $records = [];
        $page = 1;
        $remaining = $config['max_records'];
        $endpoint = 'requests';
        $param_mode = 'jurisdiction';

        while ( $remaining > 0 ) {
            $page_size = min( 50, $remaining );
            $params = [
                'page' => $page,
                'page_size' => $page_size,
            ];

            if ( ! empty( $jurisdiction['used_id'] ) ) {
                $params[ $param_mode ] = $jurisdiction['used_id'];
            }
            if ( $query !== '' ) {
                $params['q'] = $query;
            }

            $result = self::muckrock_get( $endpoint, $params, $config, $headers );

            if ( ! $result['ok'] && $param_mode === 'jurisdiction' && ! empty( $jurisdiction['used_id'] ) ) {
                $param_mode = 'jurisdiction_id';
                $params = [
                    'page' => $page,
                    'page_size' => $page_size,
                    'jurisdiction_id' => $jurisdiction['used_id'],
                ];
                if ( $query !== '' ) {
                    $params['q'] = $query;
                }
                $result = self::muckrock_get( $endpoint, $params, $config, $headers );
            }

            if ( ! $result['ok'] ) {
                $summary['errors'][] = $result['error'] ?? 'MuckRock fetch failed';
                $summary['status'] = 'error';
                break;
            }

            $data = $result['data'];
            $items = $data['results'] ?? $data['requests'] ?? $data['data'] ?? [];
            if ( empty( $items ) ) {
                break;
            }

            foreach ( $items as $item ) {
                if ( $remaining <= 0 ) {
                    break;
                }
                $records[] = $item;
                $summary['counts']['fetched']++;
                $remaining--;
            }

            $page++;
        }

        $fetched_at = gmdate( 'c' );

        foreach ( $records as $record ) {
            $normalized = self::normalize_muckrock_record( $record, $config, $run_id, $fetched_at );
            if ( ! $normalized['ok'] ) {
                self::reject_record( $summary, $normalized['reason'] ?? 'normalize_failed' );
                continue;
            }

            $summary['counts']['normalized']++;
            $summary['hash']['computed']++;

            if ( empty( $normalized['hash_version'] ) ) {
                $summary['hash']['missing_hash_version']++;
                self::reject_record( $summary, 'missing_hash_version' );
                continue;
            }

            if ( $normalized['hash_verified'] ) {
                $summary['hash']['verified']++;
            } else {
                $summary['hash']['mismatch']++;
                self::reject_record( $summary, 'hash_mismatch' );
                continue;
            }

            $stored = self::store_record(
                $normalized['record'],
                $record,
                'muckrock',
                'foia_request',
                $config,
                $run_id,
                $fetched_at,
                $summary
            );

            if ( ! $stored ) {
                continue;
            }
        }

        $summary['finished_at_utc'] = gmdate( 'c' );
        $summary['status'] = self::derive_source_status( $summary );

        return $summary;
    }

    private static function run_datagov( array $config, string $run_id ): array {
        $summary = self::base_source_summary( 'datagov' );
        $summary['started_at_utc'] = gmdate( 'c' );

        $records = [];
        $query_used = '';
        $datasets = self::datagov_package_search( $config['datagov_query_primary'], $config );

        if ( empty( $datasets['results'] ) ) {
            $datasets = self::datagov_package_search( $config['datagov_query_fallback'], $config );
            $query_used = $config['datagov_query_fallback'];
        } else {
            $query_used = $config['datagov_query_primary'];
        }

        $summary['query'] = $query_used;

        if ( ! empty( $datasets['error'] ) ) {
            $summary['errors'][] = $datasets['error'];
            $summary['status'] = 'error';
            $summary['finished_at_utc'] = gmdate( 'c' );
            return $summary;
        }

        $remaining = $config['max_records'];

        foreach ( $datasets['results'] as $dataset ) {
            if ( $remaining <= 0 ) {
                break;
            }
            $records[] = [ 'type' => 'dataset', 'data' => $dataset ];
            $summary['counts']['fetched']++;
            $remaining--;

            foreach ( $dataset['resources'] ?? [] as $resource ) {
                if ( $remaining <= 0 ) {
                    break;
                }
                $records[] = [ 'type' => 'resource', 'data' => $resource, 'dataset' => $dataset ];
                $summary['counts']['fetched']++;
                $remaining--;
            }
        }

        $fetched_at = gmdate( 'c' );

        foreach ( $records as $item ) {
            if ( $item['type'] === 'dataset' ) {
                $normalized = self::normalize_datagov_dataset( $item['data'], $config, $run_id, $fetched_at );
                $record_type = 'dataset';
                $raw = $item['data'];
            } else {
                $normalized = self::normalize_datagov_resource( $item['data'], $item['dataset'], $config, $run_id, $fetched_at );
                $record_type = 'resource';
                $raw = $item['data'];
            }

            if ( ! $normalized['ok'] ) {
                self::reject_record( $summary, $normalized['reason'] ?? 'normalize_failed' );
                continue;
            }

            $summary['counts']['normalized']++;
            $summary['hash']['computed']++;

            if ( empty( $normalized['hash_version'] ) ) {
                $summary['hash']['missing_hash_version']++;
                self::reject_record( $summary, 'missing_hash_version' );
                continue;
            }

            if ( $normalized['hash_verified'] ) {
                $summary['hash']['verified']++;
            } else {
                $summary['hash']['mismatch']++;
                self::reject_record( $summary, 'hash_mismatch' );
                continue;
            }

            $stored = self::store_record(
                $normalized['record'],
                $raw,
                'datagov',
                $record_type,
                $config,
                $run_id,
                $fetched_at,
                $summary
            );

            if ( ! $stored ) {
                continue;
            }

            if ( $record_type === 'resource' && $config['fetch_resource_content'] ) {
                self::maybe_fetch_resource_content( $item['data'], $config, $summary );
            }
        }

        $summary['finished_at_utc'] = gmdate( 'c' );
        $summary['status'] = self::derive_source_status( $summary );

        return $summary;
    }

    private static function base_source_summary( string $source ): array {
        return [
            'source' => $source,
            'status' => 'ok',
            'errors' => [],
            'query' => null,
            'jurisdiction' => null,
            'counts' => [
                'fetched' => 0,
                'normalized' => 0,
                'stored' => 0,
                'rejected' => 0,
            ],
            'reject_reasons' => [],
            'hash' => [
                'computed' => 0,
                'verified' => 0,
                'missing_hash_version' => 0,
                'mismatch' => 0,
            ],
            'started_at_utc' => null,
            'finished_at_utc' => null,
        ];
    }

    private static function derive_source_status( array $summary ): string {
        if ( ! empty( $summary['errors'] ) ) {
            return 'error';
        }
        if ( (int) gg_e2e_array_get( $summary, 'hash.missing_hash_version', 0 ) > 0 ) {
            return 'error';
        }
        if ( (int) gg_e2e_array_get( $summary, 'counts.stored', 0 ) === 0 && (int) gg_e2e_array_get( $summary, 'counts.fetched', 0 ) > 0 ) {
            return 'degraded';
        }
        return 'ok';
    }

    private static function reject_record( array &$summary, string $reason ): void {
        $summary['counts']['rejected']++;
        if ( empty( $summary['reject_reasons'][ $reason ] ) ) {
            $summary['reject_reasons'][ $reason ] = 0;
        }
        $summary['reject_reasons'][ $reason ]++;
    }

    private static function build_raw_hash_payload( array $raw, string $event_id ): array {
        if ( empty( $raw ) ) {
            return [
                'ok' => false,
                'reason' => 'raw_payload_empty',
            ];
        }

        $raw_data = self::encode_canonical_raw_payload( $raw );
        if ( $raw_data === '' ) {
            return [
                'ok' => false,
                'reason' => 'canonical_raw_encode_failed',
            ];
        }

        $hash = strtolower( hash( 'sha256', $raw_data ) );
        if ( preg_match( '/^[a-f0-9]{64}$/', $hash ) !== 1 ) {
            return [
                'ok' => false,
                'reason' => 'invalid_raw_data_hash',
                'event_id' => $event_id,
            ];
        }

        return [
            'ok' => true,
            'raw_data' => $raw_data,
            'raw_data_hash' => $hash,
            'raw_data_bytes' => strlen( $raw_data ),
        ];
    }

    private static function encode_canonical_raw_payload( array $raw ): string {
        $canonical = self::canonicalize_raw_for_hash( $raw );
        $json = wp_json_encode( $canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        if ( ! is_string( $json ) ) {
            return '';
        }

        return trim( $json );
    }

    private static function canonicalize_raw_for_hash( $value ) {
        if ( is_array( $value ) ) {
            if ( self::is_assoc_array( $value ) ) {
                ksort( $value );
            }

            foreach ( $value as $key => $item ) {
                $value[ $key ] = self::canonicalize_raw_for_hash( $item );
            }

            return $value;
        }

        if ( is_object( $value ) ) {
            return self::canonicalize_raw_for_hash( (array) $value );
        }

        return $value;
    }

    private static function is_assoc_array( array $value ): bool {
        if ( $value === [] ) {
            return false;
        }

        return array_keys( $value ) !== range( 0, count( $value ) - 1 );
    }

    private static function log_adapter_hash_event( string $level, string $message, array $context = [] ): void {
        if ( class_exists( 'LC_Logger' ) ) {
            LC_Logger::log( 'gg-e2e-runner', $message, $context, $level );
        }
    }

    private static function normalize_muckrock_record( array $record, array $config, string $run_id, string $fetched_at ): array {
        $source_id = (string) ( $record['id'] ?? $record['pk'] ?? '' );
        if ( $source_id === '' ) {
            return [ 'ok' => false, 'reason' => 'missing_source_id' ];
        }

        $title = $record['title'] ?? $record['subject'] ?? '';
        $status = $record['status'] ?? $record['status_name'] ?? '';

        $agency = $record['agency'] ?? $record['agency_name'] ?? '';
        if ( is_array( $agency ) ) {
            $agency = $agency['name'] ?? $agency['title'] ?? '';
        }

        $jurisdiction_name = $record['jurisdiction'] ?? $record['jurisdiction_name'] ?? '';
        if ( is_array( $jurisdiction_name ) ) {
            $jurisdiction_name = $jurisdiction_name['name'] ?? $jurisdiction_name['title'] ?? '';
        }

        $request_url = $record['url'] ?? $record['absolute_url'] ?? '';
        if ( $request_url !== '' && ! preg_match( '#^https?://#i', $request_url ) ) {
            $request_url = 'https://www.muckrock.com' . $request_url;
        }

        $submitted_at = gg_e2e_normalize_date( $record['date_submitted'] ?? $record['submitted_at'] ?? $record['created_at'] ?? '' );
        $updated_at = gg_e2e_normalize_date( $record['date_updated'] ?? $record['updated_at'] ?? $record['modified_at'] ?? '' );
        $created_at = gg_e2e_normalize_date( $record['created_at'] ?? '' );

        $meta = [
            'run_id' => $run_id,
            'source' => 'muckrock',
            'fetched_at_utc' => $fetched_at,
            'trigger' => $config['trigger'],
        ];

        $base = [
            'source' => 'muckrock',
            'record_type' => 'foia_request',
            'source_id' => 'request:' . $source_id,
            'title' => $title,
            'status' => $status,
            'agency' => $agency,
            'jurisdiction_name' => $jurisdiction_name,
            'source_url' => $request_url,
            'submitted_at' => $submitted_at,
            'updated_at' => $updated_at,
            'created_at' => $created_at,
        ];

        [ $canonical, $json ] = gg_e2e_encode_canonical( $base );
        if ( $json === false || $json === null ) {
            return [ 'ok' => false, 'reason' => 'canonical_encode_failed' ];
        }

        $hash = gg_e2e_hash( $json );
        $hash_version = $config['hash_version'];
        $hash_verified = $hash === gg_e2e_hash( $json );

        $record_out = $canonical;
        $record_out['hash'] = $hash;
        $record_out['hash_version'] = $hash_version;
        $record_out['meta'] = gg_e2e_canonicalize( $meta );
        $record_out = gg_e2e_canonicalize( $record_out );

        return [
            'ok' => true,
            'record' => $record_out,
            'hash_version' => $hash_version,
            'hash_verified' => $hash_verified,
        ];
    }

    private static function normalize_datagov_dataset( array $dataset, array $config, string $run_id, string $fetched_at ): array {
        $dataset_id = (string) ( $dataset['id'] ?? $dataset['name'] ?? '' );
        if ( $dataset_id === '' ) {
            return [ 'ok' => false, 'reason' => 'missing_source_id' ];
        }

        $title = $dataset['title'] ?? $dataset['name'] ?? '';
        $notes = $dataset['notes'] ?? '';
        $org = $dataset['organization']['title'] ?? $dataset['organization']['name'] ?? '';
        $url = $dataset['url'] ?? '';
        if ( $url === '' && ! empty( $dataset['name'] ) ) {
            $url = 'https://catalog.data.gov/dataset/' . $dataset['name'];
        }

        $created = gg_e2e_normalize_date( $dataset['metadata_created'] ?? '' );
        $modified = gg_e2e_normalize_date( $dataset['metadata_modified'] ?? '' );

        $tags = [];
        foreach ( $dataset['tags'] ?? [] as $tag ) {
            $tags[] = $tag['display_name'] ?? $tag['name'] ?? '';
        }

        $meta = [
            'run_id' => $run_id,
            'source' => 'datagov',
            'fetched_at_utc' => $fetched_at,
            'trigger' => $config['trigger'],
        ];

        $base = [
            'source' => 'datagov',
            'record_type' => 'dataset',
            'source_id' => 'dataset:' . $dataset_id,
            'title' => $title,
            'notes' => $notes,
            'organization' => $org,
            'tags' => $tags,
            'source_url' => $url,
            'metadata_created' => $created,
            'metadata_modified' => $modified,
            'resource_count' => isset( $dataset['resources'] ) ? count( (array) $dataset['resources'] ) : 0,
        ];

        [ $canonical, $json ] = gg_e2e_encode_canonical( $base );
        if ( $json === false || $json === null ) {
            return [ 'ok' => false, 'reason' => 'canonical_encode_failed' ];
        }

        $hash = gg_e2e_hash( $json );
        $hash_version = $config['hash_version'];
        $hash_verified = $hash === gg_e2e_hash( $json );

        $record_out = $canonical;
        $record_out['hash'] = $hash;
        $record_out['hash_version'] = $hash_version;
        $record_out['meta'] = gg_e2e_canonicalize( $meta );
        $record_out = gg_e2e_canonicalize( $record_out );

        return [
            'ok' => true,
            'record' => $record_out,
            'hash_version' => $hash_version,
            'hash_verified' => $hash_verified,
        ];
    }

    private static function normalize_datagov_resource( array $resource, array $dataset, array $config, string $run_id, string $fetched_at ): array {
        $resource_id = (string) ( $resource['id'] ?? '' );
        if ( $resource_id === '' ) {
            return [ 'ok' => false, 'reason' => 'missing_source_id' ];
        }

        $title = $resource['name'] ?? $resource['description'] ?? 'Resource';
        $format = $resource['format'] ?? '';
        $url = $resource['url'] ?? $resource['access_url'] ?? '';
        $size = $resource['size'] ?? $resource['filesize'] ?? null;

        $created = gg_e2e_normalize_date( $resource['created'] ?? '' );
        $modified = gg_e2e_normalize_date( $resource['last_modified'] ?? '' );

        $dataset_id = (string) ( $dataset['id'] ?? $dataset['name'] ?? '' );
        $dataset_title = $dataset['title'] ?? $dataset['name'] ?? '';

        if ( $url === '' && ! empty( $dataset['name'] ) ) {
            $url = 'https://catalog.data.gov/dataset/' . $dataset['name'];
        }

        $meta = [
            'run_id' => $run_id,
            'source' => 'datagov',
            'fetched_at_utc' => $fetched_at,
            'trigger' => $config['trigger'],
        ];

        $base = [
            'source' => 'datagov',
            'record_type' => 'resource',
            'source_id' => 'resource:' . $resource_id,
            'dataset_id' => $dataset_id,
            'dataset_title' => $dataset_title,
            'title' => $title,
            'format' => $format,
            'size_bytes' => $size !== null ? (int) $size : null,
            'source_url' => $url,
            'metadata_created' => $created,
            'metadata_modified' => $modified,
        ];

        [ $canonical, $json ] = gg_e2e_encode_canonical( $base );
        if ( $json === false || $json === null ) {
            return [ 'ok' => false, 'reason' => 'canonical_encode_failed' ];
        }

        $hash = gg_e2e_hash( $json );
        $hash_version = $config['hash_version'];
        $hash_verified = $hash === gg_e2e_hash( $json );

        $record_out = $canonical;
        $record_out['hash'] = $hash;
        $record_out['hash_version'] = $hash_version;
        $record_out['meta'] = gg_e2e_canonicalize( $meta );
        $record_out = gg_e2e_canonicalize( $record_out );

        return [
            'ok' => true,
            'record' => $record_out,
            'hash_version' => $hash_version,
            'hash_verified' => $hash_verified,
        ];
    }

    private static function store_record(
        array $record,
        array $raw,
        string $source_system,
        string $record_type,
        array $config,
        string $run_id,
        string $fetched_at,
        array &$summary
    ): bool {
        if ( ! class_exists( 'LC_Storage' ) || ! class_exists( 'LC_Event' ) ) {
            $summary['errors'][] = 'Library Core storage unavailable.';
            self::reject_record( $summary, 'storage_unavailable' );
            return false;
        }

        $event_id = (string) ( $record['source_id'] ?? '' );
        $title = (string) ( $record['title'] ?? '' );
        $source_url = (string) ( $record['source_url'] ?? '' );
        $datetime = $record['datetime'] ?? $record['submitted_at'] ?? $record['metadata_modified'] ?? $record['metadata_created'] ?? gmdate( 'c' );

        if ( $event_id === '' ) {
            self::reject_record( $summary, 'missing_event_id' );
            return false;
        }
        if ( $title === '' ) {
            self::reject_record( $summary, 'missing_title' );
            return false;
        }
        if ( $source_url === '' ) {
            self::reject_record( $summary, 'missing_source_url' );
            return false;
        }

        $raw_hash_payload = self::build_raw_hash_payload( $raw, $event_id );
        if ( ! $raw_hash_payload['ok'] ) {
            self::reject_record( $summary, 'raw_data_hash_generation_failed' );
            self::log_adapter_hash_event( 'warning', 'Adapter raw_data_hash generation failed', [
                'source_system' => $source_system,
                'event_id' => $event_id,
                'jurisdiction' => (string) $config['jurisdiction'],
                'reason' => $raw_hash_payload['reason'],
            ] );
            return false;
        }

        $event_payload = [
            'event_id' => $event_id,
            'title' => $title,
            'datetime' => $datetime,
            'location' => $record['jurisdiction_name'] ?? $config['jurisdiction'],
            'jurisdiction' => $config['jurisdiction'],
            'source_url' => $source_url,
            'raw_data_hash' => $raw_hash_payload['raw_data_hash'],
            'scraped_year' => (int) gmdate( 'Y' ),
            'timezone' => 'UTC',
            'version' => 1,
            'first_seen' => $fetched_at,
            'last_updated' => $fetched_at,
            'metadata' => [
                'source_system' => $source_system,
                'event_type' => $record_type,
                'raw_data_hash' => $raw_hash_payload['raw_data_hash'],
                'hash' => $record['hash'] ?? '',
                'hash_version' => $record['hash_version'] ?? null,
                'run_id' => $run_id,
                'fetched_at_utc' => $fetched_at,
                'trigger' => $config['trigger'],
            ],
            'record' => $record,
        ];

        $event = LC_Event::from_normalized( $event_payload );
        $event->raw_data = $raw_hash_payload['raw_data'];
        $event->raw_format = 'json';

        $errors = $event->validate();
        if ( ! empty( $errors ) ) {
            self::reject_record( $summary, 'invalid_event' );
            return false;
        }

        try {
            $storage = new LC_Storage();
            $stored_id = (int) $storage->store_event( $event, false );
            if ( $stored_id <= 0 ) {
                $store_result = method_exists( $storage, 'get_last_store_result' )
                    ? (array) $storage->get_last_store_result()
                    : [];
                $reason = (string) ( $store_result['reason_code'] ?? $store_result['code'] ?? 'store_failed' );
                if ( $reason === '' ) {
                    $reason = 'store_failed';
                }
                self::reject_record( $summary, $reason );
                self::log_adapter_hash_event( 'warning', 'Adapter store rejected event', [
                    'source_system' => $source_system,
                    'event_id' => $event_id,
                    'jurisdiction' => (string) $config['jurisdiction'],
                    'raw_data_hash' => $raw_hash_payload['raw_data_hash'],
                    'store_result' => $store_result,
                ] );
                return false;
            }

            self::log_adapter_hash_event( 'debug', 'Adapter raw_data_hash generated', [
                'source_system' => $source_system,
                'event_id' => $event_id,
                'jurisdiction' => (string) $config['jurisdiction'],
                'raw_data_hash' => $raw_hash_payload['raw_data_hash'],
                'raw_data_bytes' => $raw_hash_payload['raw_data_bytes'],
            ] );
            $summary['counts']['stored']++;
            return true;
        } catch ( Throwable $e ) {
            $summary['errors'][] = 'Store failed: ' . $e->getMessage();
            self::reject_record( $summary, 'store_failed' );
            return false;
        }
    }

    private static function resolve_muckrock_jurisdiction( array $config, array $headers ): array {
        $output = [
            'state_id' => null,
            'state_name' => null,
            'city_id' => null,
            'city_name' => null,
            'used_id' => null,
            'used_name' => null,
        ];

        if ( $config['muckrock_jurisdiction'] !== '' ) {
            $output['used_id'] = $config['muckrock_jurisdiction'];
            $output['used_name'] = 'override';
            return $output;
        }

        $state = self::muckrock_search_jurisdictions( 'Wisconsin', $config, $headers );
        if ( $state ) {
            $output['state_id'] = $state['id'] ?? null;
            $output['state_name'] = $state['name'] ?? null;
        }

        if ( ! empty( $output['state_id'] ) ) {
            $city = self::muckrock_search_jurisdictions( 'Madison', $config, $headers, $output['state_id'] );
            if ( $city ) {
                $output['city_id'] = $city['id'] ?? null;
                $output['city_name'] = $city['name'] ?? null;
            }
        }

        if ( ! empty( $output['city_id'] ) ) {
            $output['used_id'] = $output['city_id'];
            $output['used_name'] = $output['city_name'];
        } elseif ( ! empty( $output['state_id'] ) ) {
            $output['used_id'] = $output['state_id'];
            $output['used_name'] = $output['state_name'];
        }

        return $output;
    }

    private static function muckrock_search_jurisdictions( string $query, array $config, array $headers, $parent_id = null ): ?array {
        $params_list = [];
        $base = [ 'q' => $query ];
        if ( $parent_id !== null ) {
            $base['parent'] = $parent_id;
        }
        $params_list[] = $base;

        $alt = [ 'name' => $query ];
        if ( $parent_id !== null ) {
            $alt['parent'] = $parent_id;
        }
        $params_list[] = $alt;

        foreach ( $params_list as $params ) {
            $result = self::muckrock_get( 'jurisdictions', $params, $config, $headers );
            if ( ! $result['ok'] ) {
                continue;
            }
            $items = $result['data']['results'] ?? $result['data']['jurisdictions'] ?? $result['data']['data'] ?? [];
            if ( empty( $items ) ) {
                continue;
            }

            foreach ( $items as $item ) {
                $name = $item['name'] ?? $item['title'] ?? '';
                if ( $name !== '' && strtolower( $name ) === strtolower( $query ) ) {
                    return [
                        'id' => $item['id'] ?? $item['pk'] ?? null,
                        'name' => $name,
                    ];
                }
            }

            $first = $items[0];
            return [
                'id' => $first['id'] ?? $first['pk'] ?? null,
                'name' => $first['name'] ?? $first['title'] ?? null,
            ];
        }

        return null;
    }

    private static function muckrock_get( string $endpoint, array $params, array $config, array $headers ): array {
        $url = rtrim( $config['muckrock_base_url'], '/' ) . '/' . ltrim( $endpoint, '/' );
        if ( ! empty( $params ) ) {
            $url = add_query_arg( $params, $url );
        }
        return gg_e2e_http_get_json( $url, $headers );
    }

    private static function datagov_package_search( string $query, array $config ): array {
        $endpoint = 'action/package_search';
        $url = rtrim( $config['datagov_base_url'], '/' ) . '/' . ltrim( $endpoint, '/' );
        $params = [
            'q' => $query,
            'rows' => min( 50, $config['max_records'] ),
            'start' => 0,
        ];
        $url = add_query_arg( $params, $url );

        $result = gg_e2e_http_get_json( $url );
        if ( ! $result['ok'] ) {
            return [ 'error' => $result['error'] ?? 'Data.gov fetch failed' ];
        }

        $data = $result['data'];
        if ( empty( $data['success'] ) ) {
            return [ 'error' => 'Data.gov returned unsuccessful response' ];
        }

        return [
            'results' => $data['result']['results'] ?? [],
            'count' => $data['result']['count'] ?? 0,
        ];
    }

    private static function maybe_fetch_resource_content( array $resource, array $config, array &$summary ): void {
        $url = $resource['url'] ?? '';
        if ( $url === '' ) {
            return;
        }

        $size = $resource['size'] ?? $resource['filesize'] ?? null;
        if ( $size !== null && (int) $size > $config['max_resource_bytes'] ) {
            self::reject_record( $summary, 'resource_oversize' );
            return;
        }

        if ( $size === null ) {
            self::reject_record( $summary, 'resource_size_unknown' );
            return;
        }

        $result = gg_e2e_http_get_bytes( $url );
        if ( ! $result['ok'] ) {
            self::reject_record( $summary, 'resource_fetch_failed' );
            return;
        }

        if ( $result['bytes'] > $config['max_resource_bytes'] ) {
            self::reject_record( $summary, 'resource_oversize' );
        }
    }

    private static function verify_wordpress_display(): array {
        $dashboard_url = function_exists( 'gg_e2e_get_dashboard_url' ) ? gg_e2e_get_dashboard_url() : '';
        $summary_url = rest_url( 'glass-gov/v1/e2e-summary' );
        $result = [
            'ok' => true,
            'dashboard_url' => $dashboard_url,
            'summary_url' => $summary_url,
            'dashboard_http' => null,
            'summary_http' => null,
            'dashboard_marker' => false,
            'dashboard_fatal' => false,
            'dashboard_values' => null,
        ];

        if ( $dashboard_url ) {
            $response = wp_remote_get( $dashboard_url, [ 'timeout' => 15, 'sslverify' => false ] );
            if ( is_wp_error( $response ) ) {
                $result['ok'] = false;
            } else {
                $status = wp_remote_retrieve_response_code( $response );
                $body = (string) wp_remote_retrieve_body( $response );
                $result['dashboard_http'] = $status;
                $result['dashboard_marker'] = strpos( $body, 'gg-e2e-dashboard' ) !== false;
                $result['dashboard_fatal'] = stripos( $body, 'fatal error' ) !== false;

                if ( ! $result['dashboard_marker'] || $result['dashboard_fatal'] || $status < 200 || $status >= 300 ) {
                    $result['ok'] = false;
                }

                if ( preg_match( '/data-summary=\"([^\"]+)\"/', $body, $match ) ) {
                    $json = html_entity_decode( $match[1], ENT_QUOTES );
                    $decoded = json_decode( $json, true );
                    if ( json_last_error() === JSON_ERROR_NONE ) {
                        $result['dashboard_values'] = $decoded;
                    }
                }
            }
        } else {
            $result['ok'] = false;
        }

        $summary_response = wp_remote_get( $summary_url, [ 'timeout' => 15, 'sslverify' => false ] );
        if ( is_wp_error( $summary_response ) ) {
            $result['ok'] = false;
        } else {
            $result['summary_http'] = wp_remote_retrieve_response_code( $summary_response );
            if ( $result['summary_http'] < 200 || $result['summary_http'] >= 300 ) {
                $result['ok'] = false;
            }
        }

        return $result;
    }
}
