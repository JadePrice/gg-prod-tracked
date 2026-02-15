<?php

namespace GG_Dashboards;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Read-only data access for dashboard shortcodes.
 */
class Data {

    private static ?self $instance = null;
    private $wpdb;
    private string $events_table = '';
    private ?bool $events_table_exists = null;
    private ?array $table_columns = null;
    private ?array $column_map = null;

    public static function get_instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->events_table = is_object( $wpdb ) ? $wpdb->prefix . 'lc_events' : '';
    }

    public function get_legistar_upcoming_meetings( array $args = [] ): array {
        $limit = min( max( 1, (int) ( $args['limit'] ?? 10 ) ), 100 );
        $cache_ttl = max( 0, (int) ( $args['cache_ttl'] ?? 300 ) );
        $state = $this->sanitize_state( $args['state'] ?? 'WI' );
        $jurisdiction_filter = trim( (string) ( $args['jurisdiction'] ?? '' ) );
        $details_mode = in_array( (string) ( $args['details_mode'] ?? 'calendar' ), [ 'calendar', 'none' ], true )
            ? (string) $args['details_mode']
            : 'calendar';
        $show_fields = in_array( (string) ( $args['show_fields'] ?? 'basic' ), [ 'basic', 'expanded' ], true )
            ? (string) $args['show_fields']
            : 'basic';

        return $this->with_cache(
            'legistar_upcoming',
            [
                'limit' => $limit,
                'state' => $state,
                'jurisdiction' => strtolower( $jurisdiction_filter ),
                'details_mode' => $details_mode,
                'show_fields' => $show_fields,
            ],
            $cache_ttl,
            function () use ( $limit, $state, $jurisdiction_filter, $details_mode, $show_fields ): array {
                if ( ! $this->has_events_table() ) {
                    return $this->missing_table_result();
                }

                $column_map = $this->get_column_map();
                $select = $this->build_select_clause(
                    [
                        'id',
                        'event_id',
                        'event_uuid',
                        'title',
                        'datetime',
                        'location',
                        'jurisdiction',
                        'source_system',
                        'event_type',
                        'body_id',
                        'canceled',
                        'source_url',
                        'agenda_url',
                        'minutes_url',
                        'video_url',
                        'details_url',
                        'normalized_data',
                        'raw_data',
                    ],
                    $column_map
                );

                $where = [];
                $values = [];
                if ( null !== $column_map['status'] ) {
                    $where[] = '`' . $column_map['status'] . '` = %s';
                    $values[] = 'active';
                }
                if ( null !== $column_map['source_system'] ) {
                    $where[] = '`' . $column_map['source_system'] . '` = %s';
                    $values[] = 'legistar';
                }
                if ( null !== $column_map['event_type'] ) {
                    $where[] = '`' . $column_map['event_type'] . '` = %s';
                    $values[] = 'meeting';
                }
                if ( null !== $column_map['canceled'] ) {
                    $where[] = '`' . $column_map['canceled'] . '` = %d';
                    $values[] = 0;
                }
                if ( null !== $column_map['datetime'] ) {
                    $where[] = '`' . $column_map['datetime'] . '` >= %s';
                    $values[] = gmdate( 'Y-m-d H:i:s' );
                }

                [ $scope_sql, $scope_values ] = $this->build_scope_sql( $column_map['jurisdiction'], $state, $jurisdiction_filter );
                $scope_applied = ( '' !== $scope_sql );
                if ( '' !== $scope_sql ) {
                    $where[] = $scope_sql;
                    $values = array_merge( $values, $scope_values );
                }

                $where_sql = empty( $where ) ? '1=1' : implode( ' AND ', $where );
                $order_by = null !== $column_map['datetime']
                    ? '`' . $column_map['datetime'] . '` ASC'
                    : ( null !== $column_map['id'] ? '`' . $column_map['id'] . '` DESC' : '1' );
                $sql = "SELECT {$select} FROM {$this->events_table} WHERE {$where_sql} ORDER BY {$order_by} LIMIT %d";
                $values[] = $limit * 3;
                $query = $this->prepare_sql( $sql, $values );

                $rows = $this->wpdb->get_results( $query, ARRAY_A );
                $output = [];

                foreach ( $rows as $row ) {
                    $normalized = $this->decode_json_object( $row['normalized_data'] ?? '' );
                    if ( ! $this->is_row_from_source( $row, $normalized, 'legistar' ) ) {
                        continue;
                    }
                    if ( ! $this->is_row_of_event_type( $row, $normalized, 'meeting' ) ) {
                        continue;
                    }
                    if ( $this->is_canceled( $row ) ) {
                        continue;
                    }

                    $timestamp = strtotime( (string) ( $row['datetime'] ?? '' ) );
                    if ( ! $timestamp || $timestamp < time() ) {
                        continue;
                    }

                    if ( ! $this->passes_scope_filter( $row, $normalized, $state, $jurisdiction_filter ) ) {
                        continue;
                    }

                    $output[] = $this->map_legistar_row( $row, $normalized, $details_mode );
                    if ( count( $output ) >= $limit ) {
                        break;
                    }
                }

                if ( empty( $output ) ) {
                    $fallback_rows = $this->fetch_relaxed_rows(
                        [
                            'id',
                            'event_id',
                            'event_uuid',
                            'title',
                            'datetime',
                            'location',
                            'jurisdiction',
                            'source_system',
                            'event_type',
                            'body_id',
                            'canceled',
                            'source_url',
                            'agenda_url',
                            'minutes_url',
                            'video_url',
                            'details_url',
                            'normalized_data',
                            'raw_data',
                        ],
                        $column_map,
                        [ 'legistar' ],
                        $limit * 4,
                        [ 'meeting' ]
                    );

                    foreach ( $fallback_rows as $row ) {
                        $normalized = $this->decode_json_object( $row['normalized_data'] ?? '' );
                        if ( ! $this->is_row_from_source( $row, $normalized, 'legistar' ) ) {
                            continue;
                        }
                        $output[] = $this->map_legistar_row( $row, $normalized, $details_mode );
                        if ( count( $output ) >= $limit ) {
                            break;
                        }
                    }

                    if ( ! empty( $output ) ) {
                        $scope_applied = false;
                    }
                }

                $schema = $this->get_schema_legistar( $show_fields );

                return [
                    'rows' => $output,
                    'table' => $this->build_schema_table( $output, $schema ),
                    'source_attribution' => 'Source: Legistar records stored in Library Core (lc_events).',
                    'generated_at_utc' => gmdate( 'c' ),
                    'error' => '',
                    'scope' => $this->build_scope_meta( $state, $jurisdiction_filter, $scope_applied ),
                ];
            }
        );
    }

    public function get_muckrock_requests_older_than( array $args = [] ): array {
        $limit = min( max( 1, (int) ( $args['limit'] ?? 25 ) ), 200 );
        $older_than_days = min( max( 1, (int) ( $args['older_than_days'] ?? 20 ) ), 3650 );
        $cache_ttl = max( 0, (int) ( $args['cache_ttl'] ?? 300 ) );
        $state = $this->sanitize_state( $args['state'] ?? 'WI' );
        $jurisdiction_filter = trim( (string) ( $args['jurisdiction'] ?? '' ) );
        $query_limit = min( max( $limit * 4, 120 ), 1200 );

        return $this->with_cache(
            'muckrock_older_than',
            [
                'limit' => $limit,
                'older_than_days' => $older_than_days,
                'state' => $state,
                'jurisdiction' => strtolower( $jurisdiction_filter ),
                'query_limit' => $query_limit,
            ],
            $cache_ttl,
            function () use ( $limit, $older_than_days, $state, $jurisdiction_filter, $query_limit ): array {
                if ( ! $this->has_events_table() ) {
                    return $this->missing_table_result();
                }

                $column_map = $this->get_column_map();

                $select = $this->build_select_clause(
                    [
                        'id',
                        'event_id',
                        'title',
                        'datetime',
                        'jurisdiction',
                        'source_system',
                        'event_type',
                        'source_url',
                        'last_updated',
                        'ingestion_date',
                        'normalized_data',
                        'raw_data',
                    ],
                    $column_map
                );

                $where = [];
                $values = [];

                if ( null !== $column_map['status'] ) {
                    $where[] = '`' . $column_map['status'] . '` = %s';
                    $values[] = 'active';
                }

                if ( null !== $column_map['source_system'] ) {
                    $where[] = '`' . $column_map['source_system'] . '` = %s';
                    $values[] = 'muckrock';
                }

                if ( null !== $column_map['event_type'] ) {
                    $where[] = '`' . $column_map['event_type'] . '` IN (%s,%s)';
                    $values[] = 'foia_request';
                    $values[] = 'public_record_release';
                }

                [ $scope_sql, $scope_values ] = $this->build_scope_sql( $column_map['jurisdiction'], $state, $jurisdiction_filter );
                $scope_applied = ( '' !== $scope_sql );
                if ( '' !== $scope_sql ) {
                    $where[] = $scope_sql;
                    $values = array_merge( $values, $scope_values );
                }

                $where_sql = empty( $where ) ? '1=1' : implode( ' AND ', $where );
                $order_by = null !== $column_map['datetime']
                    ? '`' . $column_map['datetime'] . '` ASC'
                    : ( null !== $column_map['id'] ? '`' . $column_map['id'] . '` DESC' : '1' );

                $sql = "SELECT {$select} FROM {$this->events_table} WHERE {$where_sql} ORDER BY {$order_by} LIMIT %d";
                $values[] = $query_limit;
                $query = $this->prepare_sql( $sql, $values );

                $rows = $this->wpdb->get_results( $query, ARRAY_A );
                $output = [];

                foreach ( $rows as $row ) {
                    $normalized = $this->decode_json_object( $row['normalized_data'] ?? '' );
                    $record = $this->extract_record( $normalized );

                    if ( ! $this->is_row_from_source( $row, $normalized, 'muckrock' ) ) {
                        continue;
                    }

                    if ( ! $this->is_row_of_event_types( $row, $normalized, [ 'foia_request', 'public_record_release' ] ) ) {
                        continue;
                    }

                    if ( ! $this->passes_scope_filter( $row, $normalized, $state, $jurisdiction_filter ) ) {
                        continue;
                    }

                    $status_raw = $this->first_non_empty(
                        [
                            $record['status'] ?? '',
                            $record['status_name'] ?? '',
                        ]
                    );

                    if ( $this->is_closed_status( $status_raw ) ) {
                        continue;
                    }

                    $submitted_at = $this->first_non_empty(
                        [
                            $record['submitted_at'] ?? '',
                            $record['date_submitted'] ?? '',
                            (string) ( $row['datetime'] ?? '' ),
                        ]
                    );
                    $updated_at = $this->first_non_empty(
                        [
                            $record['updated_at'] ?? '',
                            $record['date_updated'] ?? '',
                            (string) ( $row['last_updated'] ?? '' ),
                            (string) ( $row['ingestion_date'] ?? '' ),
                        ]
                    );

                    $due_date = $this->extract_due_date( $record );
                    $age_days = $this->calculate_age_days( $submitted_at );
                    if ( null === $age_days || $age_days <= $older_than_days ) {
                        continue;
                    }

                    $output[] = $this->map_muckrock_row(
                        $row,
                        $normalized,
                        $record,
                        $status_raw,
                        $submitted_at,
                        $updated_at,
                        $due_date,
                        $age_days,
                        $older_than_days
                    );

                    if ( count( $output ) >= $limit ) {
                        break;
                    }
                }

                if ( empty( $output ) ) {
                    $fallback_rows = $this->fetch_relaxed_rows(
                        [
                            'id',
                            'event_id',
                            'title',
                            'datetime',
                            'jurisdiction',
                            'source_system',
                            'event_type',
                            'source_url',
                            'last_updated',
                            'ingestion_date',
                            'normalized_data',
                            'raw_data',
                        ],
                        $column_map,
                        [ 'muckrock' ],
                        $query_limit,
                        [ 'foia_request', 'public_record_release' ]
                    );

                    foreach ( $fallback_rows as $row ) {
                        $normalized = $this->decode_json_object( $row['normalized_data'] ?? '' );
                        $record = $this->extract_record( $normalized );
                        if ( ! $this->is_row_from_source( $row, $normalized, 'muckrock' ) ) {
                            continue;
                        }

                        $status_raw = $this->first_non_empty(
                            [
                                $record['status'] ?? '',
                                $record['status_name'] ?? '',
                            ]
                        );
                        $submitted_at = $this->first_non_empty(
                            [
                                $record['submitted_at'] ?? '',
                                $record['date_submitted'] ?? '',
                                (string) ( $row['datetime'] ?? '' ),
                            ]
                        );
                        $updated_at = $this->first_non_empty(
                            [
                                $record['updated_at'] ?? '',
                                $record['date_updated'] ?? '',
                                (string) ( $row['last_updated'] ?? '' ),
                                (string) ( $row['ingestion_date'] ?? '' ),
                            ]
                        );
                        $due_date = $this->extract_due_date( $record );
                        $age_days = $this->calculate_age_days( $submitted_at );
                        if ( null === $age_days || $age_days <= $older_than_days ) {
                            continue;
                        }

                        $output[] = $this->map_muckrock_row(
                            $row,
                            $normalized,
                            $record,
                            $status_raw,
                            $submitted_at,
                            $updated_at,
                            $due_date,
                            $age_days,
                            $older_than_days
                        );

                        if ( count( $output ) >= $limit ) {
                            break;
                        }
                    }

                    if ( ! empty( $output ) ) {
                        $scope_applied = false;
                    }
                }

                return [
                    'rows' => $output,
                    'table' => $this->build_schema_table( $output, $this->get_schema_muckrock() ),
                    'source_attribution' => 'Source: MuckRock FOIA records stored in Library Core (lc_events).',
                    'generated_at_utc' => gmdate( 'c' ),
                    'error' => '',
                    'scope' => $this->build_scope_meta( $state, $jurisdiction_filter, $scope_applied ),
                ];
            }
        );
    }

    public function get_datagov_dataset_freshness( array $args = [] ): array {
        $limit = min( max( 1, (int) ( $args['limit'] ?? 25 ) ), 200 );
        $fresh_days = min( max( 1, (int) ( $args['fresh_days'] ?? 30 ) ), 3650 );
        $stale_days = min( max( $fresh_days + 1, (int) ( $args['stale_days'] ?? 180 ) ), 36500 );
        $cache_ttl = max( 0, (int) ( $args['cache_ttl'] ?? 600 ) );
        $state = $this->sanitize_state( $args['state'] ?? 'WI' );
        $jurisdiction_filter = trim( (string) ( $args['jurisdiction'] ?? '' ) );
        $curated = $this->to_bool( $args['curated'] ?? 0 );
        $require_resources = array_key_exists( 'require_resources', $args )
            ? $this->to_bool( $args['require_resources'] )
            : true;
        $max_rows = min( max( 1, (int) ( $args['max_rows'] ?? $limit ) ), 500 );
        $curated_ids = $curated ? $this->get_datagov_curated_ids() : [];

        return $this->with_cache(
            'datagov_freshness',
            [
                'limit' => $max_rows,
                'fresh_days' => $fresh_days,
                'stale_days' => $stale_days,
                'state' => $state,
                'jurisdiction' => strtolower( $jurisdiction_filter ),
                'curated' => $curated ? 1 : 0,
                'require_resources' => $require_resources ? 1 : 0,
                'curated_ids' => $curated ? implode( '|', $curated_ids ) : '',
            ],
            $cache_ttl,
            function () use ( $limit, $fresh_days, $stale_days, $state, $jurisdiction_filter, $curated, $require_resources, $max_rows, $curated_ids ): array {
                if ( ! $this->has_events_table() ) {
                    return $this->missing_table_result();
                }

                $column_map = $this->get_column_map();

                $select = $this->build_select_clause(
                    [
                        'id',
                        'event_id',
                        'title',
                        'datetime',
                        'jurisdiction',
                        'source_system',
                        'event_type',
                        'source_url',
                        'normalized_data',
                        'raw_data',
                    ],
                    $column_map
                );

                $where = [];
                $values = [];

                if ( null !== $column_map['status'] ) {
                    $where[] = '`' . $column_map['status'] . '` = %s';
                    $values[] = 'active';
                }

                if ( null !== $column_map['source_system'] ) {
                    $where[] = '`' . $column_map['source_system'] . '` IN (%s,%s)';
                    $values[] = 'datagov';
                    $values[] = 'data_gov';
                }

                if ( null !== $column_map['event_type'] ) {
                    $where[] = '`' . $column_map['event_type'] . '` IN (%s,%s)';
                    $values[] = 'dataset';
                    $values[] = 'public_record_release';
                }

                [ $scope_sql, $scope_values ] = $this->build_scope_sql( $column_map['jurisdiction'], $state, $jurisdiction_filter );
                $scope_applied = ( '' !== $scope_sql );
                if ( '' !== $scope_sql ) {
                    $where[] = $scope_sql;
                    $values = array_merge( $values, $scope_values );
                }

                $where_sql = empty( $where ) ? '1=1' : implode( ' AND ', $where );
                $order_by = null !== $column_map['datetime']
                    ? '`' . $column_map['datetime'] . '` DESC'
                    : ( null !== $column_map['id'] ? '`' . $column_map['id'] . '` DESC' : '1' );

                $sql = "SELECT {$select} FROM {$this->events_table} WHERE {$where_sql} ORDER BY {$order_by} LIMIT %d";
                $values[] = max( $limit, $max_rows ) * 3;
                $query = $this->prepare_sql( $sql, $values );

                $rows = $this->wpdb->get_results( $query, ARRAY_A );
                $output = [];

                foreach ( $rows as $row ) {
                    $normalized = $this->decode_json_object( $row['normalized_data'] ?? '' );
                    $record = $this->extract_record( $normalized );

                    if ( ! $this->is_row_from_source( $row, $normalized, [ 'datagov', 'data_gov' ] ) ) {
                        continue;
                    }

                    if ( ! $this->is_row_of_event_types( $row, $normalized, [ 'dataset', 'public_record_release' ] ) ) {
                        continue;
                    }

                    if ( ! $this->passes_scope_filter( $row, $normalized, $state, $jurisdiction_filter ) ) {
                        continue;
                    }

                    $modified_at = $this->first_non_empty(
                        [
                            $record['metadata_modified'] ?? '',
                            $record['metadata_created'] ?? '',
                            (string) ( $row['datetime'] ?? '' ),
                        ]
                    );

                    $prepared = $this->map_datagov_row( $row, $normalized, $record, $modified_at, $fresh_days, $stale_days );
                    if ( $require_resources && (int) ( $prepared['resource_count_int'] ?? 0 ) <= 0 ) {
                        continue;
                    }
                    if ( $curated && ! $this->matches_curated_ids( $prepared, $record, $curated_ids ) ) {
                        continue;
                    }

                    $output[] = $prepared;
                    if ( count( $output ) >= $max_rows ) {
                        break;
                    }
                }

                if ( empty( $output ) ) {
                    $fallback_rows = $this->fetch_relaxed_rows(
                        [
                            'id',
                            'event_id',
                            'title',
                            'datetime',
                            'jurisdiction',
                            'source_system',
                            'event_type',
                            'source_url',
                            'normalized_data',
                            'raw_data',
                        ],
                        $column_map,
                        [ 'datagov', 'data_gov' ],
                        max( $limit, $max_rows ) * 4,
                        [ 'dataset', 'public_record_release' ]
                    );

                    foreach ( $fallback_rows as $row ) {
                        $normalized = $this->decode_json_object( $row['normalized_data'] ?? '' );
                        $record = $this->extract_record( $normalized );
                        if ( ! $this->is_row_from_source( $row, $normalized, [ 'datagov', 'data_gov' ] ) ) {
                            continue;
                        }

                        $modified_at = $this->first_non_empty(
                            [
                                $record['metadata_modified'] ?? '',
                                $record['metadata_created'] ?? '',
                                (string) ( $row['datetime'] ?? '' ),
                            ]
                        );
                        $prepared = $this->map_datagov_row( $row, $normalized, $record, $modified_at, $fresh_days, $stale_days );
                        if ( $require_resources && (int) ( $prepared['resource_count_int'] ?? 0 ) <= 0 ) {
                            continue;
                        }
                        if ( $curated && ! $this->matches_curated_ids( $prepared, $record, $curated_ids ) ) {
                            continue;
                        }

                        $output[] = $prepared;
                        if ( count( $output ) >= $max_rows ) {
                            break;
                        }
                    }

                    if ( ! empty( $output ) ) {
                        $scope_applied = false;
                    }
                }

                return [
                    'rows' => $output,
                    'table' => $this->build_schema_table( $output, $this->get_schema_datagov() ),
                    'fresh_days' => $fresh_days,
                    'stale_days' => $stale_days,
                    'source_attribution' => 'Source: Data.gov dataset records stored in Library Core (lc_events).',
                    'generated_at_utc' => gmdate( 'c' ),
                    'error' => '',
                    'data_note' => $curated
                        ? 'Curated list of datasets chosen for clarity and usefulness.'
                        : 'This is a sample of available datasets. Some entries may be incomplete.',
                    'scope' => $this->build_scope_meta( $state, $jurisdiction_filter, $scope_applied ),
                ];
            }
        );
    }

    private function with_cache( string $module, array $cache_args, int $cache_ttl, callable $loader ): array {
        if ( $cache_ttl <= 0 ) {
            return $loader();
        }

        $cache_key = 'ggd_' . md5( $module . '|' . wp_json_encode( $cache_args ) );
        $cached = get_transient( $cache_key );
        if ( is_array( $cached ) ) {
            return $cached;
        }

        $loaded = $loader();
        if ( is_array( $loaded ) ) {
            set_transient( $cache_key, $loaded, $cache_ttl );
        }

        return is_array( $loaded ) ? $loaded : [];
    }

    public function get_schema_legistar( string $show_fields = 'basic' ): array {
        $columns = [
            [
                'key' => 'meeting',
                'label' => 'Meeting',
                'renderer' => 'render_legistar_meeting_cell',
                'hide_if_mostly_empty' => false,
            ],
            [
                'key' => 'datetime_display',
                'label' => 'Date and Time',
                'renderer' => 'render_text_cell',
                'hide_if_mostly_empty' => false,
            ],
            [
                'key' => 'location',
                'label' => 'Location',
                'renderer' => 'render_text_cell',
                'hide_if_mostly_empty' => false,
            ],
            [
                'key' => 'jurisdiction',
                'label' => 'Jurisdiction',
                'renderer' => 'render_text_cell',
                'hide_if_mostly_empty' => false,
            ],
        ];

        if ( 'expanded' === $show_fields ) {
            $columns[] = [
                'key' => 'body_id',
                'label' => 'Body ID',
                'renderer' => 'render_text_cell',
                'hide_if_mostly_empty' => true,
            ];
            $columns[] = [
                'key' => 'event_type',
                'label' => 'Event Type',
                'renderer' => 'render_text_cell',
                'hide_if_mostly_empty' => true,
            ];
            $columns[] = [
                'key' => 'canceled',
                'label' => 'Canceled',
                'renderer' => 'render_text_cell',
                'hide_if_mostly_empty' => true,
            ];
        }

        $columns[] = [
            'key' => 'source_label',
            'label' => 'Source',
            'renderer' => 'render_text_cell',
            'hide_if_mostly_empty' => true,
        ];
        $columns[] = [
            'key' => 'docs_links',
            'label' => 'Docs',
            'renderer' => 'render_docs_cell',
            'hide_if_mostly_empty' => true,
        ];
        $columns[] = [
            'key' => 'details_link',
            'label' => 'Details',
            'renderer' => 'render_details_cell',
            'hide_if_mostly_empty' => true,
        ];
        $columns[] = [
            'key' => 'raw_data_hash',
            'label' => 'Raw Data Hash',
            'renderer' => 'render_raw_hash_cell',
            'hide_if_mostly_empty' => false,
        ];

        return [
            'columns' => $columns,
            'options' => [
                'empty_hide_threshold' => 0.8,
                'default_limit' => 10,
            ],
        ];
    }

    public function get_schema_muckrock(): array {
        return [
            'columns' => [
                [
                    'key' => 'request',
                    'label' => 'Request',
                    'renderer' => 'render_muckrock_request_cell',
                    'hide_if_mostly_empty' => false,
                ],
                [
                    'key' => 'status',
                    'label' => 'Status',
                    'renderer' => 'render_text_cell',
                    'hide_if_mostly_empty' => true,
                ],
                [
                    'key' => 'agency',
                    'label' => 'Agency',
                    'renderer' => 'render_text_cell',
                    'hide_if_mostly_empty' => true,
                ],
                [
                    'key' => 'last_updated',
                    'label' => 'Last Updated',
                    'renderer' => 'render_text_cell',
                    'hide_if_mostly_empty' => false,
                ],
                [
                    'key' => 'age_days',
                    'label' => 'Age (Days)',
                    'renderer' => 'render_text_cell',
                    'hide_if_mostly_empty' => false,
                ],
                [
                    'key' => 'overdue',
                    'label' => 'Overdue',
                    'renderer' => 'render_overdue_cell',
                    'hide_if_mostly_empty' => true,
                ],
                [
                    'key' => 'source_label',
                    'label' => 'Source',
                    'renderer' => 'render_text_cell',
                    'hide_if_mostly_empty' => true,
                ],
                [
                    'key' => 'raw_data_hash',
                    'label' => 'Raw Data Hash',
                    'renderer' => 'render_raw_hash_cell',
                    'hide_if_mostly_empty' => false,
                ],
            ],
            'options' => [
                'empty_hide_threshold' => 0.8,
                'default_limit' => 25,
            ],
        ];
    }

    public function get_schema_datagov(): array {
        return [
            'columns' => [
                [
                    'key' => 'dataset',
                    'label' => 'Dataset',
                    'renderer' => 'render_datagov_dataset_cell',
                    'hide_if_mostly_empty' => false,
                ],
                [
                    'key' => 'organization',
                    'label' => 'Organization',
                    'renderer' => 'render_text_cell',
                    'hide_if_mostly_empty' => true,
                ],
                [
                    'key' => 'modified_display',
                    'label' => 'Last Modified',
                    'renderer' => 'render_text_cell',
                    'hide_if_mostly_empty' => false,
                ],
                [
                    'key' => 'age_days_display',
                    'label' => 'Age (Days)',
                    'renderer' => 'render_text_cell',
                    'hide_if_mostly_empty' => false,
                ],
                [
                    'key' => 'bucket',
                    'label' => 'Freshness',
                    'renderer' => 'render_bucket_cell',
                    'hide_if_mostly_empty' => false,
                ],
                [
                    'key' => 'resource_count',
                    'label' => 'Resources',
                    'renderer' => 'render_text_cell',
                    'hide_if_mostly_empty' => false,
                ],
                [
                    'key' => 'source_label',
                    'label' => 'Source',
                    'renderer' => 'render_text_cell',
                    'hide_if_mostly_empty' => true,
                ],
                [
                    'key' => 'raw_data_hash',
                    'label' => 'Raw Data Hash',
                    'renderer' => 'render_raw_hash_cell',
                    'hide_if_mostly_empty' => false,
                ],
            ],
            'options' => [
                'empty_hide_threshold' => 0.8,
                'default_limit' => 25,
            ],
        ];
    }

    private function build_schema_table( array $rows, array $schema ): array {
        $columns = is_array( $schema['columns'] ?? null ) ? $schema['columns'] : [];
        $threshold = (float) ( $schema['options']['empty_hide_threshold'] ?? 0.8 );
        $threshold = min( max( $threshold, 0.0 ), 1.0 );

        $total_rows = count( $rows );
        $visible_columns = [];

        foreach ( $columns as $column ) {
            $key = (string) ( $column['key'] ?? '' );
            if ( '' === $key ) {
                continue;
            }

            $hide_if_mostly_empty = ! empty( $column['hide_if_mostly_empty'] );
            if ( $hide_if_mostly_empty && $total_rows > 0 ) {
                $non_empty = 0;
                foreach ( $rows as $row ) {
                    if ( $this->column_has_content( $row, $key ) ) {
                        $non_empty++;
                    }
                }
                $empty_ratio = 1 - ( $non_empty / $total_rows );
                if ( $empty_ratio >= $threshold ) {
                    continue;
                }
            }

            $visible_columns[] = $column;
        }

        if ( empty( $visible_columns ) && ! empty( $columns ) ) {
            $visible_columns[] = $columns[0];
        }

        $rendered_rows = [];
        foreach ( $rows as $row ) {
            $rendered = [];
            foreach ( $visible_columns as $column ) {
                $key = (string) ( $column['key'] ?? '' );
                if ( '' === $key ) {
                    continue;
                }
                $rendered[ $key ] = $this->render_schema_cell( $row, $column );
            }
            $rendered_rows[] = $rendered;
        }

        return [
            'columns' => $visible_columns,
            'rows' => $rendered_rows,
            'options' => $schema['options'] ?? [],
        ];
    }

    private function column_has_content( array $row, string $key ): bool {
        if ( ! array_key_exists( $key, $row ) ) {
            return false;
        }

        $value = $row[ $key ];
        if ( is_array( $value ) ) {
            return ! empty( $value );
        }
        if ( is_bool( $value ) ) {
            return true;
        }
        if ( is_int( $value ) || is_float( $value ) ) {
            return true;
        }
        if ( null === $value ) {
            return false;
        }

        $text = trim( (string) $value );
        if ( '' === $text ) {
            return false;
        }

        return ! in_array( strtolower( $text ), [ 'unknown', 'n/a', 'na' ], true );
    }

    private function render_schema_cell( array $row, array $column ): string {
        $renderer = (string) ( $column['renderer'] ?? '' );
        if ( '' !== $renderer && method_exists( $this, $renderer ) ) {
            return (string) $this->{$renderer}( $row, $column );
        }

        return (string) ( $row[ $column['key'] ] ?? '' );
    }

    private function render_legistar_meeting_cell( array $row, array $column = [] ): string {
        unset( $column );
        return $this->render_title_cell(
            (string) ( $row['title'] ?? '' ),
            (string) ( $row['source_url'] ?? '' ),
            (string) ( $row['event_id'] ?? '' )
        );
    }

    private function render_muckrock_request_cell( array $row, array $column = [] ): string {
        unset( $column );
        return $this->render_title_cell(
            (string) ( $row['title'] ?? '' ),
            (string) ( $row['source_url'] ?? '' ),
            (string) ( $row['event_id'] ?? '' )
        );
    }

    private function render_datagov_dataset_cell( array $row, array $column = [] ): string {
        unset( $column );
        return $this->render_title_cell(
            (string) ( $row['title'] ?? '' ),
            (string) ( $row['source_url'] ?? '' ),
            (string) ( $row['event_id'] ?? '' )
        );
    }

    private function render_title_cell( string $title, string $url, string $event_id ): string {
        $title = '' !== trim( $title ) ? $title : 'Unknown';
        $html = '';
        if ( '' !== trim( $url ) ) {
            $html .= '<a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a>';
        } else {
            $html .= esc_html( $title );
        }

        if ( '' !== trim( $event_id ) ) {
            $html .= '<div class="ggd-subtext">ID: ' . esc_html( $event_id ) . '</div>';
        }

        return $html;
    }

    private function render_text_cell( array $row, array $column ): string {
        $key = (string) ( $column['key'] ?? '' );
        $value = $row[ $key ] ?? '';

        if ( is_bool( $value ) ) {
            return $value ? 'Yes' : 'No';
        }
        if ( is_int( $value ) || is_float( $value ) ) {
            return (string) $value;
        }
        if ( is_array( $value ) ) {
            return implode( ', ', array_map( 'strval', $value ) );
        }

        $text = trim( (string) $value );
        if ( '' === $text ) {
            return 'Unknown';
        }

        return esc_html( $text );
    }

    private function render_docs_cell( array $row, array $column = [] ): string {
        unset( $column );
        $links = $row['docs_links'] ?? [];
        if ( ! is_array( $links ) || empty( $links ) ) {
            return '<span class="ggd-muted">Not available</span>';
        }

        $out = [];
        foreach ( $links as $link ) {
            if ( ! is_array( $link ) ) {
                continue;
            }
            $url = trim( (string) ( $link['url'] ?? '' ) );
            $label = trim( (string) ( $link['label'] ?? '' ) );
            if ( '' === $url || '' === $label ) {
                continue;
            }
            $out[] = '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
        }

        if ( empty( $out ) ) {
            return '<span class="ggd-muted">Not available</span>';
        }

        return implode( '<span aria-hidden="true"> | </span>', $out );
    }

    private function render_details_cell( array $row, array $column = [] ): string {
        unset( $column );
        $url = trim( (string) ( $row['details_link'] ?? '' ) );
        if ( '' === $url ) {
            return '';
        }

        return '<a href="' . esc_url( $url ) . '">View details</a>';
    }

    private function render_raw_hash_cell( array $row, array $column = [] ): string {
        unset( $column );
        $hash = trim( (string) ( $row['raw_data_hash'] ?? 'hash_missing' ) );
        if ( '' === $hash ) {
            $hash = 'hash_missing';
        }

        return '<code>' . esc_html( $hash ) . '</code>';
    }

    private function render_bucket_cell( array $row, array $column = [] ): string {
        unset( $column );
        $bucket = sanitize_html_class( (string) ( $row['bucket'] ?? 'unknown' ) );
        $label = trim( (string) ( $row['bucket_label'] ?? ucfirst( (string) $bucket ) ) );
        if ( '' === $label ) {
            $label = 'Unknown';
        }

        return '<span class="ggd-bucket ggd-bucket-' . esc_attr( $bucket ) . '">' . esc_html( $label ) . '</span>';
    }

    private function render_overdue_cell( array $row, array $column = [] ): string {
        unset( $column );
        $value = trim( (string) ( $row['overdue'] ?? '' ) );
        if ( '' === $value ) {
            return '';
        }

        return esc_html( $value );
    }

    private function map_legistar_row( array $row, array $normalized, string $details_mode ): array {
        $record = $this->extract_record( $normalized );
        $event_id = $this->first_non_empty(
            [
                (string) ( $row['event_id'] ?? '' ),
                (string) ( $normalized['event_id'] ?? '' ),
                (string) ( $record['source_id'] ?? '' ),
            ]
        );
        $event_uuid = $this->first_non_empty(
            [
                (string) ( $row['event_uuid'] ?? '' ),
                (string) ( $normalized['event_uuid'] ?? '' ),
                (string) ( $record['event_uuid'] ?? '' ),
            ]
        );

        $agenda_url = $this->first_non_empty(
            [
                (string) ( $row['agenda_url'] ?? '' ),
                (string) ( $normalized['agenda_url'] ?? '' ),
                (string) ( $record['agenda_url'] ?? '' ),
            ]
        );
        $minutes_url = $this->first_non_empty(
            [
                (string) ( $row['minutes_url'] ?? '' ),
                (string) ( $normalized['minutes_url'] ?? '' ),
                (string) ( $record['minutes_url'] ?? '' ),
            ]
        );
        $video_url = $this->first_non_empty(
            [
                (string) ( $row['video_url'] ?? '' ),
                (string) ( $normalized['video_url'] ?? '' ),
                (string) ( $record['video_url'] ?? '' ),
            ]
        );

        $docs_links = [];
        if ( '' !== $agenda_url ) {
            $docs_links[] = [ 'label' => 'Agenda', 'url' => $agenda_url ];
        }
        if ( '' !== $minutes_url ) {
            $docs_links[] = [ 'label' => 'Minutes', 'url' => $minutes_url ];
        }
        if ( '' !== $video_url ) {
            $docs_links[] = [ 'label' => 'Video', 'url' => $video_url ];
        }

        $details_link = '';
        if ( 'calendar' === $details_mode ) {
            $details_id = '' !== $event_id ? $event_id : $event_uuid;
            if ( '' !== $details_id ) {
                $details_link = add_query_arg(
                    [ 'event_id' => $details_id ],
                    home_url( '/calendar/' )
                );
            }
        }

        $canceled = $this->is_canceled( $row ) || ! empty( $record['canceled'] );

        return [
            'event_id' => $event_id,
            'title' => (string) ( $row['title'] ?? '' ),
            'meeting' => '',
            'datetime_display' => $this->format_datetime( (string) ( $row['datetime'] ?? '' ) ),
            'location' => (string) ( $row['location'] ?? '' ),
            'jurisdiction' => (string) ( $row['jurisdiction'] ?? '' ),
            'body_id' => $this->first_non_empty(
                [
                    (string) ( $row['body_id'] ?? '' ),
                    (string) ( $normalized['body_id'] ?? '' ),
                ]
            ),
            'event_type' => $this->first_non_empty(
                [
                    (string) ( $row['event_type'] ?? '' ),
                    (string) ( $normalized['metadata']['event_type'] ?? '' ),
                    (string) ( $record['record_type'] ?? '' ),
                ]
            ),
            'canceled' => $canceled ? 'Yes' : 'No',
            'source_url' => (string) ( $row['source_url'] ?? '' ),
            'source_label' => 'Legistar',
            'docs_links' => $docs_links,
            'details_link' => $details_link,
            'raw_data_hash' => $this->extract_raw_data_hash( $normalized, $row['raw_data'] ?? null ),
        ];
    }

    private function map_muckrock_row(
        array $row,
        array $normalized,
        array $record,
        string $status_raw,
        string $submitted_at,
        string $updated_at,
        string $due_date,
        int $age_days,
        int $older_than_days
    ): array {
        $due_ts = strtotime( $due_date );
        $overdue = '';
        if ( $due_ts && time() > $due_ts ) {
            $overdue = 'Yes';
        }

        return [
            'event_id' => (string) ( $row['event_id'] ?? '' ),
            'title' => (string) ( $row['title'] ?? '' ),
            'request' => '',
            'status' => $this->normalize_status_label( $status_raw ),
            'agency' => (string) $this->first_non_empty(
                [
                    $record['agency'] ?? '',
                    $record['agency_name'] ?? '',
                ]
            ),
            'submitted_display' => $this->format_date( $submitted_at ),
            'last_updated' => $this->format_date( $updated_at ),
            'age_days' => (string) $age_days,
            'overdue' => $overdue,
            'age_basis' => sprintf( 'Older than %d days', $older_than_days ),
            'source_url' => (string) ( $row['source_url'] ?? '' ),
            'source_label' => 'MuckRock',
            'raw_data_hash' => $this->extract_raw_data_hash( $normalized, $row['raw_data'] ?? null ),
        ];
    }

    private function map_datagov_row(
        array $row,
        array $normalized,
        array $record,
        string $modified_at,
        int $fresh_days,
        int $stale_days
    ): array {
        $age_days = $this->calculate_age_days( $modified_at );
        $bucket = $this->freshness_bucket( $age_days, $fresh_days, $stale_days );
        $resource_count = 0;
        if ( isset( $record['resource_count'] ) ) {
            $resource_count = (int) $record['resource_count'];
        } elseif ( isset( $record['num_resources'] ) ) {
            $resource_count = (int) $record['num_resources'];
        } elseif ( isset( $record['resources'] ) && is_array( $record['resources'] ) ) {
            $resource_count = count( $record['resources'] );
        }

        return [
            'event_id' => (string) ( $row['event_id'] ?? '' ),
            'title' => (string) ( $row['title'] ?? '' ),
            'dataset' => '',
            'organization' => (string) ( $record['organization'] ?? '' ),
            'modified_display' => $this->format_date( $modified_at ),
            'age_days' => $age_days,
            'age_days_display' => null === $age_days ? 'Unknown' : (string) $age_days,
            'bucket' => $bucket,
            'bucket_label' => ucfirst( $bucket ),
            'resource_count' => (string) $resource_count,
            'resource_count_int' => $resource_count,
            'source_url' => (string) ( $row['source_url'] ?? '' ),
            'source_label' => 'Data.gov',
            'raw_data_hash' => $this->extract_raw_data_hash( $normalized, $row['raw_data'] ?? null ),
            'source_id' => (string) ( $record['source_id'] ?? '' ),
            'dataset_id' => (string) ( $record['dataset_id'] ?? '' ),
        ];
    }

    private function get_datagov_curated_ids(): array {
        $raw = get_option( 'ggd_datagov_curated_ids', '' );
        if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
            return [];
        }

        $lines = preg_split( '/\R+/', $raw );
        if ( ! is_array( $lines ) ) {
            return [];
        }

        $ids = [];
        foreach ( $lines as $line ) {
            $id = strtolower( trim( (string) $line ) );
            if ( '' === $id ) {
                continue;
            }
            $ids[] = $id;
        }

        return array_values( array_unique( $ids ) );
    }

    private function matches_curated_ids( array $prepared, array $record, array $curated_ids ): bool {
        if ( empty( $curated_ids ) ) {
            return false;
        }

        $candidates = [
            strtolower( trim( (string) ( $prepared['event_id'] ?? '' ) ) ),
            strtolower( trim( (string) ( $prepared['source_id'] ?? '' ) ) ),
            strtolower( trim( (string) ( $prepared['dataset_id'] ?? '' ) ) ),
            strtolower( trim( (string) ( $record['id'] ?? '' ) ) ),
            strtolower( trim( (string) ( $record['name'] ?? '' ) ) ),
        ];

        foreach ( $candidates as $candidate ) {
            if ( '' === $candidate ) {
                continue;
            }
            $candidate_plain = preg_replace( '/^(dataset:|resource:)/', '', $candidate );
            if ( in_array( $candidate, $curated_ids, true ) || in_array( (string) $candidate_plain, $curated_ids, true ) ) {
                return true;
            }
        }

        return false;
    }

    private function to_bool( $value ): bool {
        if ( is_bool( $value ) ) {
            return $value;
        }
        if ( is_int( $value ) || is_float( $value ) ) {
            return (int) $value !== 0;
        }

        $text = strtolower( trim( (string) $value ) );
        return in_array( $text, [ '1', 'true', 'yes', 'on' ], true );
    }

    private function fetch_relaxed_rows(
        array $fields,
        array $column_map,
        array $sources,
        int $limit,
        array $event_types = []
    ): array {
        if ( ! $this->has_events_table() || empty( $sources ) || $limit <= 0 ) {
            return [];
        }

        $select = $this->build_select_clause( $fields, $column_map );
        $where = [];
        $values = [];

        if ( null !== $column_map['status'] ) {
            $where[] = '`' . $column_map['status'] . '` = %s';
            $values[] = 'active';
        }

        if ( null !== $column_map['source_system'] ) {
            $source_placeholders = implode( ',', array_fill( 0, count( $sources ), '%s' ) );
            $where[] = '`' . $column_map['source_system'] . '` IN (' . $source_placeholders . ')';
            foreach ( $sources as $source ) {
                $values[] = (string) $source;
            }
        }

        if ( ! empty( $event_types ) && null !== $column_map['event_type'] ) {
            $event_placeholders = implode( ',', array_fill( 0, count( $event_types ), '%s' ) );
            $where[] = '`' . $column_map['event_type'] . '` IN (' . $event_placeholders . ')';
            foreach ( $event_types as $event_type ) {
                $values[] = (string) $event_type;
            }
        }

        $where_sql = empty( $where ) ? '1=1' : implode( ' AND ', $where );
        $order_by = null !== $column_map['datetime']
            ? '`' . $column_map['datetime'] . '` DESC'
            : ( null !== $column_map['id'] ? '`' . $column_map['id'] . '` DESC' : '1' );

        $sql = "SELECT {$select} FROM {$this->events_table} WHERE {$where_sql} ORDER BY {$order_by} LIMIT %d";
        $values[] = $limit;
        $query = $this->prepare_sql( $sql, $values );

        return $this->wpdb->get_results( $query, ARRAY_A );
    }

    private function has_events_table(): bool {
        if ( null !== $this->events_table_exists ) {
            return $this->events_table_exists;
        }

        if ( ! is_object( $this->wpdb ) || '' === $this->events_table ) {
            $this->events_table_exists = false;
            return $this->events_table_exists;
        }

        $exists = $this->wpdb->get_var(
            $this->wpdb->prepare(
                'SHOW TABLES LIKE %s',
                $this->events_table
            )
        );
        $this->events_table_exists = ( $exists === $this->events_table );

        return $this->events_table_exists;
    }

    private function get_table_columns(): array {
        if ( null !== $this->table_columns ) {
            return $this->table_columns;
        }

        $this->table_columns = [];

        if ( ! $this->has_events_table() ) {
            return $this->table_columns;
        }

        $results = $this->wpdb->get_results( 'SHOW COLUMNS FROM `' . $this->events_table . '`', ARRAY_A );
        if ( ! is_array( $results ) ) {
            return $this->table_columns;
        }

        foreach ( $results as $row ) {
            if ( empty( $row['Field'] ) || ! is_string( $row['Field'] ) ) {
                continue;
            }
            $field = strtolower( $row['Field'] );
            $this->table_columns[ $field ] = $row['Field'];
        }

        return $this->table_columns;
    }

    private function resolve_column( array $candidates ): ?string {
        $columns = $this->get_table_columns();
        foreach ( $candidates as $candidate ) {
            $key = strtolower( $candidate );
            if ( isset( $columns[ $key ] ) ) {
                return $columns[ $key ];
            }
        }

        return null;
    }

    private function get_column_map(): array {
        if ( null !== $this->column_map ) {
            return $this->column_map;
        }

        $this->column_map = [
            'id' => $this->resolve_column( [ 'id' ] ),
            'event_id' => $this->resolve_column( [ 'event_id' ] ),
            'event_uuid' => $this->resolve_column( [ 'event_uuid' ] ),
            'title' => $this->resolve_column( [ 'title' ] ),
            'datetime' => $this->resolve_column( [ 'datetime' ] ),
            'location' => $this->resolve_column( [ 'location', 'event_location' ] ),
            'jurisdiction' => $this->resolve_column( [ 'jurisdiction' ] ),
            'source_url' => $this->resolve_column( [ 'source_url', 'url' ] ),
            'agenda_url' => $this->resolve_column( [ 'agenda_url' ] ),
            'minutes_url' => $this->resolve_column( [ 'minutes_url' ] ),
            'video_url' => $this->resolve_column( [ 'video_url' ] ),
            'details_url' => $this->resolve_column( [ 'details_url' ] ),
            'status' => $this->resolve_column( [ 'status' ] ),
            'source_system' => $this->resolve_column( [ 'source_system' ] ),
            'event_type' => $this->resolve_column( [ 'event_type' ] ),
            'body_id' => $this->resolve_column( [ 'body_id' ] ),
            'canceled' => $this->resolve_column( [ 'canceled', 'cancelled' ] ),
            'normalized_data' => $this->resolve_column( [ 'normalized_data' ] ),
            'raw_data' => $this->resolve_column( [ 'raw_data' ] ),
            'last_updated' => $this->resolve_column( [ 'last_updated' ] ),
            'ingestion_date' => $this->resolve_column( [ 'ingestion_date' ] ),
        ];

        if ( null === $this->column_map['id'] ) {
            $this->column_map['id'] = $this->resolve_column( [ 'event_id' ] );
        }

        return $this->column_map;
    }

    private function build_select_clause( array $aliases, array $column_map ): string {
        $parts = [];

        foreach ( $aliases as $alias ) {
            $column = $column_map[ $alias ] ?? null;
            if ( null === $column ) {
                $parts[] = 'NULL AS `' . $alias . '`';
                continue;
            }
            $parts[] = '`' . $column . '` AS `' . $alias . '`';
        }

        return implode( ', ', $parts );
    }

    private function build_scope_sql( ?string $jurisdiction_column, string $state, string $jurisdiction_filter ): array {
        if ( null === $jurisdiction_column ) {
            return [ '', [] ];
        }

        if ( '' !== $jurisdiction_filter ) {
            return [
                'LOWER(`' . $jurisdiction_column . '`) LIKE %s',
                [ '%' . strtolower( $this->wpdb->esc_like( $jurisdiction_filter ) ) . '%' ],
            ];
        }

        if ( '' === $state ) {
            return [ '', [] ];
        }

        $state_l = strtolower( $state );
        $state_name_pattern = 'wi' === $state_l ? '%wisconsin%' : '%__never_match__%';

        return [
            '(LOWER(`' . $jurisdiction_column . '`) LIKE %s OR LOWER(`' . $jurisdiction_column . '`) LIKE %s OR LOWER(`' . $jurisdiction_column . '`) = %s OR LOWER(`' . $jurisdiction_column . '`) LIKE %s)',
            [
                '%:' . $state_l . ':%',
                $state_l . ':%',
                $state_l,
                $state_name_pattern,
            ],
        ];
    }

    private function prepare_sql( string $sql, array $values ): string {
        if ( empty( $values ) ) {
            return $sql;
        }

        return $this->wpdb->prepare( $sql, ...$values );
    }

    private function missing_table_result(): array {
        return [
            'rows' => [],
            'source_attribution' => '',
            'generated_at_utc' => gmdate( 'c' ),
            'error' => 'Library Core events table is unavailable. Ensure Library Core is active and data is ingested.',
            'scope' => [
                'type' => 'all_records',
                'value' => '',
                'applied' => false,
            ],
        ];
    }

    private function build_scope_meta( string $state, string $jurisdiction_filter, bool $scope_applied ): array {
        if ( ! $scope_applied ) {
            return [
                'type' => 'all_records',
                'value' => '',
                'applied' => false,
            ];
        }

        if ( '' !== $jurisdiction_filter ) {
            return [
                'type' => 'jurisdiction',
                'value' => sanitize_text_field( $jurisdiction_filter ),
                'applied' => true,
            ];
        }

        if ( '' !== $state ) {
            return [
                'type' => 'state',
                'value' => strtoupper( $state ),
                'applied' => true,
            ];
        }

        return [
            'type' => 'all_records',
            'value' => '',
            'applied' => false,
        ];
    }

    private function decode_json_object( $json ): array {
        if ( ! is_string( $json ) || '' === $json ) {
            return [];
        }

        $decoded = json_decode( $json, true );
        return is_array( $decoded ) ? $decoded : [];
    }

    private function extract_record( array $normalized ): array {
        $record = $normalized['record'] ?? null;
        return is_array( $record ) ? $record : [];
    }

    private function extract_raw_data_hash( array $normalized, $raw_data ): string {
        unset( $raw_data );

        $candidate_paths = [
            [ 'raw_data_hash' ],
            [ 'hash' ],
            [ 'metadata', 'raw_data_hash' ],
            [ 'metadata', 'hash' ],
            [ 'record', 'raw_data_hash' ],
            [ 'record', 'hash' ],
            [ 'item', 'raw_data_hash' ],
            [ 'item', 'hash' ],
            [ 'extendedProps', 'raw_data_hash' ],
            [ 'extendedProps', 'hash' ],
        ];

        foreach ( $candidate_paths as $path ) {
            $value = $this->get_nested_value( $normalized, $path );
            $hash = $this->sanitize_hash( $value );
            if ( '' !== $hash ) {
                return $hash;
            }
        }

        $status_paths = [
            [ 'hash_status' ],
            [ 'metadata', 'hash_status' ],
            [ 'record', 'hash_status' ],
            [ 'item', 'hash_status' ],
            [ 'extendedProps', 'hash_status' ],
        ];
        foreach ( $status_paths as $path ) {
            $status = $this->sanitize_hash_status( $this->get_nested_value( $normalized, $path ) );
            if ( '' === $status ) {
                continue;
            }

            if ( in_array( $status, [ 'hash_missing', 'missing', 'missing_hash', 'missing_raw_data_hash', 'unavailable' ], true ) ) {
                return 'hash_missing';
            }
        }

        return 'hash_missing';
    }

    private function get_nested_value( array $data, array $path ) {
        $cursor = $data;
        foreach ( $path as $segment ) {
            if ( ! is_array( $cursor ) || ! array_key_exists( $segment, $cursor ) ) {
                return null;
            }
            $cursor = $cursor[ $segment ];
        }

        return $cursor;
    }

    private function sanitize_hash( $value ): string {
        if ( ! is_string( $value ) ) {
            return '';
        }

        $candidate = strtolower( trim( $value ) );
        if ( preg_match( '/^[a-f0-9]{64}$/', $candidate ) ) {
            return $candidate;
        }

        if ( preg_match( '/^sha256:[a-f0-9]{64}$/', $candidate ) ) {
            return $candidate;
        }

        return '';
    }

    private function sanitize_hash_status( $value ): string {
        if ( ! is_string( $value ) ) {
            return '';
        }

        $status = strtolower( trim( $value ) );
        if ( '' === $status ) {
            return '';
        }

        return sanitize_key( $status );
    }

    private function first_non_empty( array $values ): string {
        foreach ( $values as $value ) {
            if ( is_string( $value ) && '' !== trim( $value ) ) {
                return trim( $value );
            }
        }

        return '';
    }

    private function format_datetime( string $value ): string {
        $timestamp = strtotime( $value );
        if ( ! $timestamp ) {
            return 'Unknown';
        }

        $format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
        return wp_date( $format, $timestamp, wp_timezone() );
    }

    private function format_date( string $value ): string {
        $timestamp = strtotime( $value );
        if ( ! $timestamp ) {
            return 'Unknown';
        }

        return wp_date( get_option( 'date_format' ), $timestamp, wp_timezone() );
    }

    private function normalize_status_label( string $status ): string {
        $status = trim( $status );
        if ( '' === $status ) {
            return 'Unknown';
        }

        $label = str_replace( [ '_', '-' ], ' ', strtolower( $status ) );
        return ucwords( $label );
    }

    private function is_closed_status( string $status ): bool {
        $normalized = strtolower( trim( $status ) );
        if ( '' === $normalized ) {
            return false;
        }

        $closed_terms = [ 'closed', 'fulfilled', 'complete', 'completed', 'withdrawn', 'denied' ];
        foreach ( $closed_terms as $term ) {
            if ( false !== strpos( $normalized, $term ) ) {
                return true;
            }
        }

        return false;
    }

    private function extract_due_date( array $record ): string {
        return $this->first_non_empty(
            [
                $record['due_date'] ?? '',
                $record['date_due'] ?? '',
                $record['response_due_at'] ?? '',
                $record['deadline'] ?? '',
            ]
        );
    }

    private function classify_foia_age( string $submitted_at, string $due_date, int $older_than_days ): array {
        $due_timestamp = strtotime( $due_date );
        if ( $due_timestamp ) {
            if ( time() > $due_timestamp ) {
                return [
                    'include' => true,
                    'basis' => 'Overdue: due date has passed',
                ];
            }

            return [
                'include' => false,
                'basis' => '',
            ];
        }

        $age_days = $this->calculate_age_days( $submitted_at );
        if ( null !== $age_days && $age_days > $older_than_days ) {
            return [
                'include' => true,
                'basis' => sprintf( 'Older than %d days', $older_than_days ),
            ];
        }

        return [
            'include' => false,
            'basis' => '',
        ];
    }

    private function calculate_age_days( string $value ): ?int {
        $timestamp = strtotime( $value );
        if ( ! $timestamp ) {
            return null;
        }

        $age_seconds = time() - $timestamp;
        if ( $age_seconds < 0 ) {
            return 0;
        }

        return (int) floor( $age_seconds / DAY_IN_SECONDS );
    }

    private function freshness_bucket( ?int $age_days, int $fresh_days, int $stale_days ): string {
        if ( null === $age_days ) {
            return 'unknown';
        }

        if ( $age_days <= $fresh_days ) {
            return 'fresh';
        }

        if ( $age_days <= $stale_days ) {
            return 'aging';
        }

        return 'stale';
    }

    private function sanitize_state( $value ): string {
        $state = strtoupper( trim( (string) $value ) );
        if ( '' === $state ) {
            return 'WI';
        }

        return substr( preg_replace( '/[^A-Z]/', '', $state ), 0, 2 ) ?: 'WI';
    }

    private function is_row_from_source( array $row, array $normalized, $expected_sources ): bool {
        $expected = is_array( $expected_sources ) ? $expected_sources : [ $expected_sources ];
        $expected = array_map( static function ( $value ): string {
            return strtolower( (string) $value );
        }, $expected );

        $sources = [];

        if ( ! empty( $row['source_system'] ) ) {
            $sources[] = strtolower( (string) $row['source_system'] );
        }

        if ( ! empty( $normalized['metadata']['source_system'] ) ) {
            $sources[] = strtolower( (string) $normalized['metadata']['source_system'] );
        }

        if ( ! empty( $normalized['record']['source'] ) ) {
            $sources[] = strtolower( (string) $normalized['record']['source'] );
        }

        $sources = array_values( array_unique( array_filter( $sources ) ) );
        if ( empty( $sources ) ) {
            return false;
        }

        foreach ( $sources as $source ) {
            if ( in_array( $source, $expected, true ) ) {
                return true;
            }
        }

        return false;
    }

    private function is_row_of_event_type( array $row, array $normalized, string $expected_type ): bool {
        $expected = strtolower( $expected_type );

        $types = [];
        if ( ! empty( $row['event_type'] ) ) {
            $types[] = strtolower( (string) $row['event_type'] );
        }

        if ( ! empty( $normalized['metadata']['event_type'] ) ) {
            $types[] = strtolower( (string) $normalized['metadata']['event_type'] );
        }

        if ( ! empty( $normalized['record']['record_type'] ) ) {
            $types[] = strtolower( (string) $normalized['record']['record_type'] );
        }

        $types = array_values( array_unique( array_filter( $types ) ) );
        if ( empty( $types ) ) {
            return false;
        }

        return in_array( $expected, $types, true );
    }

    private function is_row_of_event_types( array $row, array $normalized, array $expected_types ): bool {
        foreach ( $expected_types as $expected_type ) {
            if ( $this->is_row_of_event_type( $row, $normalized, (string) $expected_type ) ) {
                return true;
            }
        }

        return false;
    }

    private function is_canceled( array $row ): bool {
        if ( ! array_key_exists( 'canceled', $row ) ) {
            return false;
        }

        $value = $row['canceled'];
        if ( null === $value ) {
            return false;
        }

        return in_array( (string) $value, [ '1', 'true', 'yes' ], true );
    }

    private function passes_scope_filter( array $row, array $normalized, string $state, string $jurisdiction_filter ): bool {
        $targets = [];

        $row_jurisdiction = trim( (string) ( $row['jurisdiction'] ?? '' ) );
        if ( '' !== $row_jurisdiction ) {
            $targets[] = strtolower( $row_jurisdiction );
        }

        $normalized_jurisdiction = trim( (string) ( $normalized['jurisdiction'] ?? '' ) );
        if ( '' !== $normalized_jurisdiction ) {
            $targets[] = strtolower( $normalized_jurisdiction );
        }

        $record_jurisdiction = trim( (string) ( $normalized['record']['jurisdiction_name'] ?? '' ) );
        if ( '' !== $record_jurisdiction ) {
            $targets[] = strtolower( $record_jurisdiction );
        }

        $record_jurisdiction_alt = trim( (string) ( $normalized['record']['jurisdiction'] ?? '' ) );
        if ( '' !== $record_jurisdiction_alt ) {
            $targets[] = strtolower( $record_jurisdiction_alt );
        }

        $targets = array_values( array_unique( $targets ) );

        if ( '' !== $jurisdiction_filter ) {
            $needle = strtolower( $jurisdiction_filter );
            foreach ( $targets as $target ) {
                if ( false !== strpos( $target, $needle ) ) {
                    return true;
                }
            }
            return false;
        }

        $state_l = strtolower( $state );
        foreach ( $targets as $target ) {
            if (
                false !== strpos( $target, ':' . $state_l . ':' ) ||
                0 === strpos( $target, $state_l . ':' ) ||
                $target === $state_l ||
                ( 'wi' === $state_l && false !== strpos( $target, 'wisconsin' ) )
            ) {
                return true;
            }
        }

        return false;
    }
}
