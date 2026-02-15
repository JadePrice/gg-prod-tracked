<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Core GG REST endpoints (/wp-json/gg/v1).
 */
class LC_GG_REST {
    public static function register_routes(): void {
        register_rest_route('gg/v1', '/events', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_events'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route('gg/v1', '/events/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_event'],
            'permission_callback' => '__return_true',
            'args' => [
                'id' => [
                    'required' => true,
                    'validate_callback' => fn($param) => is_numeric($param),
                ],
            ],
        ]);

        register_rest_route('gg/v1', '/agencies', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_agencies'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route('gg/v1', '/status', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_status'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route('gg/v1', '/health', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_health'],
            'permission_callback' => '__return_true',
        ]);
    }

    public static function get_events($request) {
        if (!class_exists('LC_Storage')) {
            return new WP_REST_Response([
                'error' => 'Storage unavailable',
            ], 503);
        }

        $storage = new LC_Storage();

        $orderby = $request->get_param('orderby') ?: 'datetime';
        $allowed_orderby = [ 'datetime', 'title', 'id' ];
        if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
            $orderby = 'datetime';
        }
        $order = strtoupper( (string) ( $request->get_param('order') ?: 'DESC' ) );
        if ( ! in_array( $order, [ 'ASC', 'DESC' ], true ) ) {
            $order = 'DESC';
        }

        $args = [
            'jurisdiction' => $request->get_param('jurisdiction'),
            'event_type'   => $request->get_param('event_type'),
            'source_system'=> $request->get_param('source_system'),
            'event_id'     => $request->get_param('event_id'),
            'date_from'    => $request->get_param('date_from'),
            'date_to'      => $request->get_param('date_to'),
            'virtual'      => $request->get_param('virtual'),
            'canceled'     => $request->get_param('canceled'),
            'search'       => $request->get_param('search'),
            'per_page'     => $request->get_param('per_page') ?: 50,
            'page'         => $request->get_param('page') ?: 1,
            'orderby'      => $orderby,
            'order'        => $order,
        ];

        $result = $storage->query_events($args);
        $result = self::attach_hash_fields_to_events( $result );
        return rest_ensure_response( self::unwrap_events_payload( $result ) );
    }

    public static function get_event($request) {
        if (!class_exists('LC_Storage')) {
            return new WP_REST_Response([
                'error' => 'Storage unavailable',
            ], 503);
        }

        $id = (int) $request->get_param('id');
        $storage = new LC_Storage();
        $event = $storage->get_event($id);

        if (!$event) {
            return new WP_REST_Response([
                'error' => 'Not found',
            ], 404);
        }

        return rest_ensure_response($event);
    }

    public static function get_agencies($request) {
        $agencies = apply_filters('lc_gg_agencies', []);
        if (!is_array($agencies)) {
            $agencies = [];
        }

        return rest_ensure_response([
            'agencies' => array_values($agencies),
            'count' => count($agencies),
        ]);
    }

    public static function get_status($request) {
        $storage_available = class_exists('LC_Storage');
        $db_ok = class_exists('LC_DB') ? LC_DB::test_connection() : false;
        $events_total = null;

        if ($storage_available) {
            try {
                $storage = new LC_Storage();
                $query = $storage->query_events([ 'per_page' => 1 ]);
                $events_total = $query['total'] ?? null;
            } catch (Throwable $e) {
                $storage_available = false;
            }
        }

        $jobs = class_exists('LC_Jobs') ? LC_Jobs::get_statuses() : [];

        $status = [
            'status' => $db_ok ? 'ok' : 'degraded',
            'timestamp' => gmdate('c'),
            'storage' => [
                'available' => $storage_available,
                'events_total' => $events_total,
            ],
            'jobs' => $jobs,
            'last_sync' => [
                'legistar' => get_option('glc_last_sync_time', null),
            ],
            'observed_endpoints' => count((array) get_option('gg_api_observed_endpoints', [])),
        ];

        return rest_ensure_response($status);
    }

    public static function get_health($request) {
        $status = self::get_status($request);
        return $status;
    }

    /**
     * Enrich /gg/v1/events list payload with stored hash fields.
     * No hash recomputation is performed here.
     */
    private static function attach_hash_fields_to_events( $result ) {
        if ( ! is_array( $result ) || empty( $result['events'] ) || ! is_array( $result['events'] ) ) {
            return $result;
        }

        global $wpdb;
        if ( ! $wpdb instanceof wpdb ) {
            return $result;
        }

        $event_ids = [];
        foreach ( $result['events'] as $event ) {
            $id = isset( $event['id'] ) ? (int) $event['id'] : 0;
            if ( $id > 0 ) {
                $event_ids[] = $id;
            }
        }

        if ( empty( $event_ids ) ) {
            return $result;
        }

        $event_ids = array_values( array_unique( $event_ids ) );
        $table = $wpdb->prefix . 'lc_events';
        $has_raw_hash_col = self::table_has_column( $table, 'raw_data_hash' );
        $placeholders = implode( ',', array_fill( 0, count( $event_ids ), '%d' ) );

        $select = $has_raw_hash_col
            ? 'id, raw_data_hash, normalized_data'
            : 'id, normalized_data';
        $sql = "SELECT {$select} FROM {$table} WHERE id IN ({$placeholders})";
        $rows = $wpdb->get_results( $wpdb->prepare( $sql, $event_ids ), ARRAY_A );

        $hash_by_id = [];
        foreach ( (array) $rows as $row ) {
            $id = isset( $row['id'] ) ? (int) $row['id'] : 0;
            if ( $id <= 0 ) {
                continue;
            }
            $hash_by_id[ $id ] = self::extract_stored_raw_hash(
                $has_raw_hash_col ? (string) ( $row['raw_data_hash'] ?? '' ) : '',
                $row['normalized_data'] ?? ''
            );
        }

        foreach ( $result['events'] as &$event ) {
            $id = isset( $event['id'] ) ? (int) $event['id'] : 0;
            $hash = $id > 0 ? (string) ( $hash_by_id[ $id ] ?? '' ) : '';
            $existing_hash = '';
            if ( array_key_exists( 'raw_data_hash', $event ) && is_scalar( $event['raw_data_hash'] ) ) {
                $existing_hash = trim( (string) $event['raw_data_hash'] );
            }

            if ( '' === $existing_hash ) {
                $event['raw_data_hash'] = $hash;
                $existing_hash = $hash;
            }

            if ( ! array_key_exists( 'hash_status', $event ) || ! is_scalar( $event['hash_status'] ) || '' === trim( (string) $event['hash_status'] ) ) {
                $event['hash_status'] = $existing_hash !== '' ? 'verified' : 'missing';
            }
        }
        unset( $event );

        return $result;
    }

    /**
     * Canonical /gg/v1/events response is a bare JSON array.
     */
    private static function unwrap_events_payload( $result ): array {
        if ( ! is_array( $result ) ) {
            return [];
        }

        if ( self::is_list_array( $result ) ) {
            return $result;
        }

        if ( isset( $result['events'] ) && is_array( $result['events'] ) ) {
            return array_values( $result['events'] );
        }

        return [];
    }

    private static function is_list_array( array $value ): bool {
        $expected_index = 0;
        foreach ( array_keys( $value ) as $key ) {
            if ( $key !== $expected_index ) {
                return false;
            }
            $expected_index++;
        }

        return true;
    }

    private static function table_has_column( string $table, string $column ): bool {
        global $wpdb;
        static $cache = [];

        $key = $table . '::' . $column;
        if ( isset( $cache[ $key ] ) ) {
            return $cache[ $key ];
        }

        $exists = (bool) $wpdb->get_var(
            $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", $column )
        );
        $cache[ $key ] = $exists;
        return $exists;
    }

    private static function extract_stored_raw_hash( string $raw_data_hash, $normalized_data ): string {
        $column_hash = trim( $raw_data_hash );
        if ( $column_hash !== '' && strtolower( $column_hash ) !== 'hash_missing' ) {
            return $column_hash;
        }

        $normalized = [];
        if ( is_string( $normalized_data ) && $normalized_data !== '' ) {
            $decoded = json_decode( $normalized_data, true );
            if ( is_array( $decoded ) ) {
                $normalized = $decoded;
            }
        } elseif ( is_array( $normalized_data ) ) {
            $normalized = $normalized_data;
        }

        $candidates = [
            $normalized['raw_data_hash'] ?? '',
            $normalized['raw_hash'] ?? '',
            $normalized['hash'] ?? '',
            $normalized['metadata']['raw_data_hash'] ?? '',
            $normalized['metadata']['raw_hash'] ?? '',
            $normalized['metadata']['hash'] ?? '',
            $normalized['record']['raw_data_hash'] ?? '',
            $normalized['record']['raw_hash'] ?? '',
            $normalized['record']['hash'] ?? '',
        ];

        foreach ( $candidates as $candidate ) {
            if ( ! is_scalar( $candidate ) ) {
                continue;
            }
            $hash = trim( (string) $candidate );
            if ( $hash !== '' && strtolower( $hash ) !== 'hash_missing' ) {
                return $hash;
            }
        }

        return '';
    }
}
