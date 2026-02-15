<?php
/**
 * Library Core - Admin Diagnostics
 *
 * Read-only health check system.
 * MUST NEVER fatal. Ever.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class LC_Admin_Diagnostics {

    /**
     * Collect full diagnostic snapshot
     */
    public static function collect(): array {
        return [
            'constants'   => self::check_constants(),
            'classes'     => self::check_classes(),
            'files'       => self::check_files(),
            'database'    => self::check_database(),
            'options'     => self::check_options(),
            'environment' => self::check_environment(),
            'state'       => self::check_global_state(),
            'summary'     => self::generate_summary(),
        ];
    }

    /**
     * Constants sanity check
     */
    private static function check_constants(): array {
        $required = [
            'LC_VERSION',
            'LC_API_VERSION',
            'LC_PATH',
            'LC_URL',
            'LC_MIN_DATA_VERSION',
            'LC_LOG_PREFIX',
        ];

        $results = [];

        foreach ( $required as $c ) {
            $defined = defined( $c );
            $results[ $c ] = [
                'defined' => $defined,
                'value'   => $defined ? constant( $c ) : null,
            ];
        }

        return $results;
    }

    /**
     * Class availability and stub detection
     */
    private static function check_classes(): array {
        $expected = [
            'LC_Logger'        => ['critical' => true],
            'LC_Version'       => ['critical' => true],
            'LC_DB'            => ['critical' => true],
            'LC_Stub_Factory'  => ['critical' => true],

            'LC_Error'         => ['critical' => false],
            'LC_Event'         => ['critical' => false],
            'LC_Storage'       => ['critical' => false],
            'LC_Schema'        => ['critical' => false],
            'LC_REST'          => ['critical' => false],
            'LC_Cron'          => ['critical' => false],
            'LC_CPT'           => ['critical' => false],
            'LC_Registry'      => ['critical' => false],
        ];

        $results = [];

        foreach ( $expected as $class => $cfg ) {
            $exists  = class_exists( $class, false );
            $is_stub = false;

            if ( $exists && method_exists( $class, 'is_stub' ) ) {
                try {
                    $rm = new ReflectionMethod( $class, 'is_stub' );
                    if ( $rm->isStatic() && $rm->getNumberOfRequiredParameters() === 0 ) {
                        $is_stub = (bool) $class::is_stub();
                    } else {
                        $is_stub = 'invalid_signature';
                    }
                } catch ( Throwable $e ) {
                    $is_stub = 'error';
                }
            }

            $results[ $class ] = [
                'exists'   => $exists,
                'is_stub'  => $is_stub,
                'critical' => (bool) $cfg['critical'],
                'status'   => self::classify_class_status( $exists, $is_stub, $cfg['critical'] ),
            ];
        }

        return $results;
    }

    private static function classify_class_status( bool $exists, $is_stub, bool $critical ): string {
        if ( ! $exists ) {
            return 'missing';
        }

        if ( $is_stub === 'error' ) {
            return 'error';
        }

        if ( $is_stub === true ) {
            return $critical ? 'degraded' : 'stub';
        }

        return 'ok';
    }

    /**
     * File tracking state
     */
    private static function check_files(): array {
        global $lc_plugin_state;

        if ( ! is_array( $lc_plugin_state ) || ! isset( $lc_plugin_state['files'] ) ) {
            return [
                'available' => false,
                'message'   => 'File tracking not initialized',
            ];
        }

        $files = (array) $lc_plugin_state['files'];

        return [
            'available'     => true,
            'loaded_count'  => count( $files['loaded']  ?? [] ),
            'missing_count' => count( $files['missing'] ?? [] ),
            'error_count'   => count( $files['errors']  ?? [] ),
            'stub_count'    => count( $files['stubs']   ?? [] ),

            'loaded'  => $files['loaded']  ?? [],
            'missing' => $files['missing'] ?? [],
            'errors'  => $files['errors']  ?? [],
            'stubs'   => $files['stubs']   ?? [],
        ];
    }

    /**
     * Database health
     */
    private static function check_database(): array {
        global $wpdb;

        $results = [
            'wpdb_available' => isset( $wpdb ) && is_object( $wpdb ),
        ];

        if (
            class_exists( 'LC_DB', false ) &&
            method_exists( 'LC_DB', 'get_table_info' )
        ) {
            try {
                $results['table_info_available'] = true;
                $results['table_info'] = LC_DB::get_table_info();
            } catch ( Throwable $e ) {
                $results['table_info_available'] = false;
                $results['table_info_error'] = $e->getMessage();
            }
        } else {
            $results['table_info_available'] = false;
            $results['table_info_error'] = 'LC_DB not available';
        }

        $expected_tables = [ 'lc_events', 'lc_sources', 'lc_event_meta' ];
        $results['expected_tables'] = [];

        if ( $results['wpdb_available'] ) {
            foreach ( $expected_tables as $table ) {
                $full = $wpdb->prefix . $table;
                $exists = false;

                try {
                    $exists = ( $wpdb->get_var(
                        $wpdb->prepare( 'SHOW TABLES LIKE %s', $full )
                    ) === $full );
                } catch ( Throwable $e ) {
                    $exists = false;
                }

                $results['expected_tables'][ $table ] = [
                    'full_name' => $full,
                    'exists'    => $exists,
                ];
            }
        }

        return $results;
    }

    /**
     * WordPress options sanity
     */
    private static function check_options(): array {
        $expected = [
            'lc_data_version',
            'lc_plugin_version',
            'lc_activated_at',
            'lc_db_version',
        ];

        $results = [];

        foreach ( $expected as $opt ) {
            $value = get_option( $opt, '__NOT_SET__' );
            $exists = ( $value !== '__NOT_SET__' );

            $results[ $opt ] = [
                'exists' => $exists,
                'value'  => $exists ? $value : null,
            ];
        }

        return $results;
    }

    /**
     * Runtime environment
     */
    private static function check_environment(): array {
        return [
            'php_version'        => PHP_VERSION,
            'wp_version'         => function_exists( 'get_bloginfo' ) ? get_bloginfo( 'version' ) : 'unknown',
            'is_admin'           => function_exists( 'is_admin' ) ? is_admin() : false,
            'is_multisite'       => function_exists( 'is_multisite' ) ? is_multisite() : false,
            'memory_limit'       => ini_get( 'memory_limit' ),
            'max_execution_time' => ini_get( 'max_execution_time' ),
            'upload_max_filesize'=> ini_get( 'upload_max_filesize' ),
            'shell_exec_enabled' => function_exists( 'shell_exec' ),
            'disabled_functions' => ini_get( 'disable_functions' ),
        ];
    }

    /**
     * Internal global state
     */
    private static function check_global_state(): array {
        global $lc_plugin_state;

        if ( ! is_array( $lc_plugin_state ) ) {
            return [
                'available' => false,
                'message'   => 'Global plugin state not initialized',
            ];
        }

        $state = [ 'available' => true ];

        if ( isset( $lc_plugin_state['start_time'] ) ) {
            $state['load_time_ms'] = round(
                ( microtime( true ) - (float) $lc_plugin_state['start_time'] ) * 1000,
                2
            );
        }

        if ( isset( $lc_plugin_state['memory_start'] ) ) {
            $state['memory_used_kb'] = round(
                ( memory_get_usage( true ) - (int) $lc_plugin_state['memory_start'] ) / 1024,
                2
            );
        }

        $state['peak_memory_kb'] = round(
            memory_get_peak_usage( true ) / 1024,
            2
        );

        if ( isset( $lc_plugin_state['classes'] ) && is_array( $lc_plugin_state['classes'] ) ) {
            $state['stub_classes'] = $lc_plugin_state['classes']['stubs'] ?? [];
            $state['real_classes'] = $lc_plugin_state['classes']['real'] ?? [];
        }

        return $state;
    }

    /**
     * Overall system summary
     */
    private static function generate_summary(): array {
        $classes = self::check_classes();
        $files   = self::check_files();
        $db      = self::check_database();

        $missing_critical = 0;
        $stub_critical    = 0;
        $total_stubs      = 0;

        foreach ( $classes as $info ) {
            if ( $info['status'] === 'missing' && $info['critical'] ) {
                $missing_critical++;
            }
            if ( $info['status'] === 'degraded' ) {
                $stub_critical++;
            }
            if ( $info['is_stub'] === true ) {
                $total_stubs++;
            }
        }

        $file_errors  = $files['error_count']   ?? 0;
        $file_missing = $files['missing_count'] ?? 0;

        $tables_missing = 0;
        if ( isset( $db['expected_tables'] ) ) {
            foreach ( $db['expected_tables'] as $t ) {
                if ( empty( $t['exists'] ) ) {
                    $tables_missing++;
                }
            }
        }

        $status = 'operational';
        $issues = [];

        if ( $missing_critical > 0 ) {
            $status = 'critical';
            $issues[] = "$missing_critical critical classes missing";
        }

        if ( $stub_critical > 0 && $status !== 'critical' ) {
            $status = 'degraded';
            $issues[] = "$stub_critical critical classes are stubs";
        }

        if ( $total_stubs > 5 && $status === 'operational' ) {
            $status = 'degraded';
            $issues[] = "$total_stubs total stub classes";
        }

        if ( ( $file_errors > 0 || $file_missing > 0 ) && $status === 'operational' ) {
            $status = 'degraded';
            $issues[] = "$file_errors file errors, $file_missing missing files";
        }

        if ( $tables_missing > 0 && $status === 'operational' ) {
            $status = 'degraded';
            $issues[] = "$tables_missing database tables missing";
        }

        return [
            'status'           => $status,
            'issues'           => $issues,
            'missing_critical' => $missing_critical,
            'stub_critical'    => $stub_critical,
            'total_stubs'      => $total_stubs,
            'file_errors'      => $file_errors,
            'file_missing'     => $file_missing,
            'tables_missing'   => $tables_missing,
            'message'          => self::generate_status_message( $status, $issues ),
        ];
    }

    private static function generate_status_message( string $status, array $issues ): string {
        if ( $status === 'operational' ) {
            return 'All systems operational';
        }

        if ( empty( $issues ) ) {
            return ucfirst( $status ) . ' state';
        }

        return ucfirst( $status ) . ': ' . implode( '; ', $issues );
    }

    /**
     * Optional helpers
     */
    public static function get_logger_stats() {
        if ( ! class_exists( 'LC_Logger', false ) || ! method_exists( 'LC_Logger', 'get_stats' ) ) {
            return null;
        }

        try {
            return LC_Logger::get_stats();
        } catch ( Throwable $e ) {
            return [ 'error' => $e->getMessage() ];
        }
    }

    public static function get_recent_logs( int $limit = 50 ) {
        if ( ! class_exists( 'LC_Logger', false ) || ! method_exists( 'LC_Logger', 'get_recent_logs' ) ) {
            return null;
        }

        try {
            return LC_Logger::get_recent_logs( $limit );
        } catch ( Throwable $e ) {
            return null;
        }
    }

    public static function get_stub_info(): ?array {
        if (
            ! class_exists( 'LC_Stub_Factory', false ) ||
            ! method_exists( 'LC_Stub_Factory', 'get_created_stubs' )
        ) {
            return null;
        }

        try {
            $stubs = LC_Stub_Factory::get_created_stubs();
            return [
                'available' => true,
                'count'     => count( $stubs ),
                'stubs'     => $stubs,
            ];
        } catch ( Throwable $e ) {
            return [
                'available' => false,
                'error'     => $e->getMessage(),
            ];
        }
    }

    /**
     * Render diagnostics sections for admins (display-only).
     */
    public static function render_all_sections( array $diagnostics ): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $runtime = self::collect_runtime_snapshot();

        echo '<div class="card"><h2>Environment + Versions</h2>';
        echo '<table class="widefat striped"><tbody>';
        echo '<tr><th>WordPress</th><td>' . esc_html( (string) ( $runtime['environment']['wp_version'] ?? 'unknown' ) ) . '</td></tr>';
        echo '<tr><th>PHP</th><td>' . esc_html( (string) ( $runtime['environment']['php_version'] ?? 'unknown' ) ) . '</td></tr>';
        echo '<tr><th>Active Theme</th><td>' . esc_html( (string) ( $runtime['environment']['active_theme'] ?? 'unknown' ) ) . '</td></tr>';
        echo '<tr><th>Key Active Plugins</th><td>' . esc_html( implode( ', ', (array) ( $runtime['environment']['active_plugins'] ?? [] ) ) ) . '</td></tr>';
        echo '</tbody></table></div>';

        echo '<div class="card"><h2>Data Health Snapshot</h2>';
        echo '<table class="widefat striped"><tbody>';
        echo '<tr><th>wp_lc_events Count</th><td>' . esc_html( (string) ( $runtime['data']['events_count'] ?? 0 ) ) . '</td></tr>';
        echo '<tr><th>library_item CPT Counts</th><td>' . esc_html( self::format_status_counts( (array) ( $runtime['data']['library_item_counts'] ?? [] ) ) ) . '</td></tr>';
        echo '</tbody></table>';
        echo '<h3>Last 5 Canonical Events</h3>';
        echo '<table class="widefat striped"><thead><tr><th>ID</th><th>Title</th><th>Start</th><th>Source</th></tr></thead><tbody>';
        foreach ( (array) ( $runtime['data']['last_events'] ?? [] ) as $row ) {
            echo '<tr>';
            echo '<td>' . esc_html( (string) ( $row['id'] ?? '' ) ) . '</td>';
            echo '<td>' . esc_html( (string) ( $row['title'] ?? '' ) ) . '</td>';
            echo '<td>' . esc_html( (string) ( $row['datetime'] ?? '' ) ) . '</td>';
            echo '<td>' . esc_html( (string) ( $row['source_system'] ?? '' ) ) . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table></div>';

        echo '<div class="card"><h2>Ingest Status</h2>';
        echo '<table class="widefat striped"><tbody>';
        echo '<tr><th>Legistar Last Sync</th><td>' . esc_html( self::format_timestamp( $runtime['ingest']['legistar_last_sync'] ?? null ) ) . '</td></tr>';
        echo '<tr><th>Legistar Last Result (C/U/S/E)</th><td>' . esc_html( self::format_sync_legend( (array) ( $runtime['ingest']['legistar_last_result'] ?? [] ) ) ) . '</td></tr>';
        echo '<tr><th>MuckRock Last Sync</th><td>' . esc_html( self::format_timestamp( $runtime['ingest']['muckrock_last_sync'] ?? null ) ) . '</td></tr>';
        echo '<tr><th>MuckRock Last Result</th><td>' . esc_html( self::format_sync_legend( (array) ( $runtime['ingest']['muckrock_last_result'] ?? [] ) ) ) . '</td></tr>';
        echo '<tr><th>Data.gov Last Sync</th><td>' . esc_html( self::format_timestamp( $runtime['ingest']['datagov_last_sync'] ?? null ) ) . '</td></tr>';
        echo '<tr><th>Data.gov Last Result</th><td>' . esc_html( self::format_sync_legend( (array) ( $runtime['ingest']['datagov_last_result'] ?? [] ) ) ) . '</td></tr>';
        echo '<tr><th>Last Attempted Request URL (Legistar)</th><td><code>' . esc_html( (string) ( $runtime['ingest']['last_request_urls']['legistar'] ?? 'n/a' ) ) . '</code></td></tr>';
        echo '<tr><th>Last Attempted Request URL (MuckRock)</th><td><code>' . esc_html( (string) ( $runtime['ingest']['last_request_urls']['muckrock'] ?? 'n/a' ) ) . '</code></td></tr>';
        echo '<tr><th>Last Attempted Request URL (Data.gov)</th><td><code>' . esc_html( (string) ( $runtime['ingest']['last_request_urls']['datagov'] ?? 'n/a' ) ) . '</code></td></tr>';
        echo '</tbody></table>';
        echo '<p><strong>Legend:</strong> C=Created, U=Updated, S=Skipped, E=Errors</p>';
        echo '</div>';

        echo '<div class="card"><h2>REST Sanity Checks</h2>';
        echo '<table class="widefat striped"><tbody>';
        echo '<tr><th>/wp-json/ggfc/v1/events</th><td>' . esc_html( ! empty( $runtime['rest']['ggfc_events_present'] ) ? 'present' : 'missing' ) . '</td></tr>';
        echo '<tr><th>Canonical Events Endpoint</th><td>' . esc_html( ! empty( $runtime['rest']['canonical_events_present'] ) ? 'present (/wp-json/gg/v1/events)' : 'missing (/wp-json/gg/v1/events)' ) . '</td></tr>';
        echo '<tr><th>Sample Event Hash Field Path</th><td>' . esc_html( (string) ( $runtime['rest']['sample_event_hash_path'] ?? 'not found' ) ) . '</td></tr>';
        echo '</tbody></table>';
        echo '<h3>Sample Event JSON</h3>';
        echo '<pre style="max-height:320px;overflow:auto;">' . esc_html( wp_json_encode( $runtime['rest']['sample_event'] ?? [], JSON_PRETTY_PRINT ) ) . '</pre>';
        echo '</div>';

        echo '<div class="card"><h2>Hash Integrity Checks</h2>';
        echo '<table class="widefat striped"><tbody>';
        echo '<tr><th>Total Rows (wp_lc_events)</th><td>' . esc_html( (string) ( $runtime['hash']['total_rows'] ?? 0 ) ) . '</td></tr>';
        echo '<tr><th>Events Missing raw_data_hash</th><td>' . esc_html( (string) ( $runtime['hash']['missing_hash_count'] ?? $runtime['hash']['missing_count'] ?? 0 ) ) . '</td></tr>';
        echo '<tr><th>Events With raw_data_hash</th><td>' . esc_html( (string) ( $runtime['hash']['has_hash_count'] ?? $runtime['hash']['present_count'] ?? 0 ) ) . '</td></tr>';
        echo '<tr><th>Latest Event last_updated</th><td>' . esc_html( self::format_timestamp( $runtime['hash']['last_updated_max'] ?? null ) ) . '</td></tr>';
        echo '</tbody></table>';
        echo '<p><strong>Policy:</strong> hash is required at ingestion entry; missing hashes indicate ingestion or mapping issue.</p>';
        echo '<h3>Sample Events With Hash</h3>';
        echo '<pre style="max-height:220px;overflow:auto;">' . esc_html( wp_json_encode( $runtime['hash']['sample_with_hash'] ?? [], JSON_PRETTY_PRINT ) ) . '</pre>';
        echo '<h3>Sample Events Missing Hash</h3>';
        echo '<pre style="max-height:220px;overflow:auto;">' . esc_html( wp_json_encode( $runtime['hash']['sample_without_hash'] ?? [], JSON_PRETTY_PRINT ) ) . '</pre>';
        echo '</div>';
    }

    private static function collect_runtime_snapshot(): array {
        global $wpdb;

        $events_table = is_object( $wpdb ) ? $wpdb->prefix . 'lc_events' : '';
        $posts_table = is_object( $wpdb ) ? $wpdb->posts : '';
        $active_theme = wp_get_theme();
        $active_plugins = self::get_active_plugins();

        $events_count = 0;
        $library_item_counts = [];
        $last_events = [];

        if ( '' !== $events_table ) {
            $events_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$events_table}" );
            $last_events = (array) $wpdb->get_results(
                "SELECT id, title, datetime, source_system FROM {$events_table} ORDER BY id DESC LIMIT 5",
                ARRAY_A
            );
        }

        if ( '' !== $posts_table ) {
            $rows = (array) $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT post_status, COUNT(*) AS total FROM {$posts_table} WHERE post_type = %s GROUP BY post_status",
                    'library_item'
                ),
                ARRAY_A
            );
            foreach ( $rows as $row ) {
                $status = (string) ( $row['post_status'] ?? '' );
                if ( '' === $status ) {
                    continue;
                }
                $library_item_counts[ $status ] = (int) ( $row['total'] ?? 0 );
            }
        }

        $rest_routes = rest_get_server()->get_routes();
        $sample_event = self::fetch_sample_event();
        $sample_hash_path = self::detect_hash_path( $sample_event );

        $hash_coverage = self::collect_hash_coverage( $events_table );
        $ingest_status = self::collect_ingest_status();

        return [
            'environment' => [
                'wp_version' => get_bloginfo( 'version' ),
                'php_version' => PHP_VERSION,
                'active_theme' => $active_theme ? $active_theme->get( 'Name' ) : 'unknown',
                'active_plugins' => $active_plugins,
            ],
            'data' => [
                'events_count' => $events_count,
                'library_item_counts' => $library_item_counts,
                'last_events' => $last_events,
            ],
            'ingest' => $ingest_status,
            'rest' => [
                'ggfc_events_present' => isset( $rest_routes['/ggfc/v1/events'] ),
                'canonical_events_present' => isset( $rest_routes['/gg/v1/events'] ),
                'sample_event' => $sample_event,
                'sample_event_hash_path' => $sample_hash_path,
            ],
            'hash' => $hash_coverage,
        ];
    }

    private static function fetch_sample_event(): array {
        if ( ! class_exists( 'LC_Storage' ) ) {
            return [];
        }

        try {
            $storage = new LC_Storage();
            $result = $storage->query_events( [
                'per_page' => 1,
                'page' => 1,
                'orderby' => 'id',
                'order' => 'DESC',
            ] );
            if ( ! empty( $result['events'][0] ) && is_array( $result['events'][0] ) ) {
                return $result['events'][0];
            }
        } catch ( Throwable $e ) {
            return [ 'error' => $e->getMessage() ];
        }

        return [];
    }

    private static function detect_hash_path( array $event ): string {
        if ( isset( $event['raw_data_hash'] ) && is_string( $event['raw_data_hash'] ) && '' !== trim( $event['raw_data_hash'] ) ) {
            return 'raw_data_hash';
        }

        if ( isset( $event['normalized_data'] ) ) {
            $normalized = $event['normalized_data'];
            if ( is_string( $normalized ) ) {
                $decoded = json_decode( $normalized, true );
                if ( is_array( $decoded ) ) {
                    $normalized = $decoded;
                }
            }
            if ( is_array( $normalized ) ) {
                $candidates = [
                    [ 'metadata', 'raw_data_hash' ],
                    [ 'metadata', 'hash' ],
                    [ 'record', 'raw_data_hash' ],
                    [ 'record', 'hash' ],
                    [ 'hash' ],
                ];
                foreach ( $candidates as $path ) {
                    $cursor = $normalized;
                    $found = true;
                    foreach ( $path as $segment ) {
                        if ( ! is_array( $cursor ) || ! array_key_exists( $segment, $cursor ) ) {
                            $found = false;
                            break;
                        }
                        $cursor = $cursor[ $segment ];
                    }
                    if ( $found && is_string( $cursor ) && '' !== trim( $cursor ) ) {
                        return implode( '.', $path );
                    }
                }
            }
        }

        return 'not found';
    }

    private static function collect_hash_coverage( string $events_table ): array {
        global $wpdb;

        $total_rows = 0;
        $present = 0;
        $missing = 0;
        $last_updated_max = null;
        $sample_with = [];
        $sample_without = [];

        if ( '' !== $events_table && self::table_has_column( $events_table, 'raw_data_hash' ) ) {
            $summary = $wpdb->get_row(
                "SELECT COUNT(*) AS total_rows,
                        SUM(CASE WHEN raw_data_hash IS NULL OR TRIM(raw_data_hash) = '' THEN 1 ELSE 0 END) AS missing_hash_count,
                        SUM(CASE WHEN raw_data_hash IS NOT NULL AND TRIM(raw_data_hash) <> '' THEN 1 ELSE 0 END) AS has_hash_count,
                        MAX(last_updated) AS last_updated_max
                 FROM {$events_table}",
                ARRAY_A
            );

            if ( is_array( $summary ) ) {
                $total_rows = (int) ( $summary['total_rows'] ?? 0 );
                $missing = (int) ( $summary['missing_hash_count'] ?? 0 );
                $present = (int) ( $summary['has_hash_count'] ?? 0 );
                $last_updated_max = $summary['last_updated_max'] ?? null;
            }

            $rows_with_hash = (array) $wpdb->get_results(
                "SELECT id, title, source_system, raw_data_hash
                 FROM {$events_table}
                 WHERE raw_data_hash IS NOT NULL AND TRIM(raw_data_hash) <> ''
                 ORDER BY id DESC
                 LIMIT 3",
                ARRAY_A
            );

            foreach ( $rows_with_hash as $row ) {
                $sample_with[] = [
                    'id' => (int) ( $row['id'] ?? 0 ),
                    'title' => (string) ( $row['title'] ?? '' ),
                    'source_system' => (string) ( $row['source_system'] ?? '' ),
                    'raw_data_hash' => (string) ( $row['raw_data_hash'] ?? '' ),
                ];
            }

            $rows_without_hash = (array) $wpdb->get_results(
                "SELECT id, title, source_system, raw_data_hash
                 FROM {$events_table}
                 WHERE raw_data_hash IS NULL OR TRIM(raw_data_hash) = ''
                 ORDER BY id DESC
                 LIMIT 3",
                ARRAY_A
            );

            foreach ( $rows_without_hash as $row ) {
                $sample_without[] = [
                    'id' => (int) ( $row['id'] ?? 0 ),
                    'title' => (string) ( $row['title'] ?? '' ),
                    'source_system' => (string) ( $row['source_system'] ?? '' ),
                    'raw_data_hash' => (string) ( $row['raw_data_hash'] ?? '' ),
                ];
            }
        }

        return [
            'total_rows' => $total_rows,
            'missing_hash_count' => $missing,
            'has_hash_count' => $present,
            'last_updated_max' => $last_updated_max,
            'present_count' => $present,
            'missing_count' => $missing,
            'sample_with_hash' => $sample_with,
            'sample_without_hash' => $sample_without,
        ];
    }

    private static function table_has_column( string $table, string $column ): bool {
        global $wpdb;

        return (bool) $wpdb->get_var(
            $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", $column )
        );
    }

    private static function extract_hash_from_normalized( array $normalized ): string {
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
            $hash = strtolower( trim( (string) $candidate ) );
            if ( preg_match( '/^[a-f0-9]{64}$/', $hash ) ) {
                return $hash;
            }
        }

        return '';
    }

    private static function collect_ingest_status(): array {
        $legistar_results = get_option( 'glc_last_sync_results', [] );
        if ( ! is_array( $legistar_results ) ) {
            $legistar_results = [];
        }

        $job_statuses = get_option( 'lc_job_status', [] );
        $job_logs = get_option( 'lc_job_run_logs', [] );
        if ( ! is_array( $job_statuses ) ) {
            $job_statuses = [];
        }
        if ( ! is_array( $job_logs ) ) {
            $job_logs = [];
        }

        $muckrock_status = self::find_source_status( 'muckrock', $job_statuses, $job_logs );
        $datagov_status = self::find_source_status( 'data_gov', $job_statuses, $job_logs );

        return [
            'legistar_last_sync' => get_option( 'glc_last_sync_time', null ),
            'legistar_last_result' => $legistar_results,
            'muckrock_last_sync' => $muckrock_status['last_sync'] ?? null,
            'muckrock_last_result' => $muckrock_status['last_result'] ?? [],
            'datagov_last_sync' => $datagov_status['last_sync'] ?? null,
            'datagov_last_result' => $datagov_status['last_result'] ?? [],
            'last_request_urls' => self::collect_last_request_urls(),
        ];
    }

    private static function find_source_status( string $source, array $statuses, array $logs ): array {
        $last_sync = null;
        $last_result = [];

        foreach ( $statuses as $job_key => $status ) {
            if ( ! is_string( $job_key ) || false === strpos( strtolower( $job_key ), strtolower( $source ) ) ) {
                continue;
            }
            if ( is_array( $status ) && ! empty( $status['last_run'] ) ) {
                $last_sync = (int) $status['last_run'];
                break;
            }
        }

        foreach ( $logs as $entry ) {
            if ( ! is_array( $entry ) ) {
                continue;
            }
            $job = strtolower( (string) ( $entry['job'] ?? '' ) );
            if ( false === strpos( $job, strtolower( $source ) ) ) {
                continue;
            }
            $last_result = [
                'created' => (int) ( $entry['created'] ?? 0 ),
                'updated' => (int) ( $entry['updated'] ?? 0 ),
                'skipped' => (int) ( $entry['skipped'] ?? 0 ),
                'errors' => (int) ( $entry['errors'] ?? ( $entry['status'] === 'error' ? 1 : 0 ) ),
            ];
            if ( null === $last_sync && ! empty( $entry['timestamp'] ) ) {
                $last_sync = (int) $entry['timestamp'];
            }
            break;
        }

        return [
            'last_sync' => $last_sync,
            'last_result' => $last_result,
        ];
    }

    private static function collect_last_request_urls(): array {
        $urls = [
            'legistar' => (string) get_option( 'glc_last_legistar_request_url', 'n/a' ),
            'muckrock' => 'n/a',
            'datagov' => 'n/a',
        ];

        $observed = get_option( 'gg_api_observed_endpoints', [] );
        if ( ! is_array( $observed ) ) {
            $observed = [];
        }

        foreach ( $observed as $entry ) {
            if ( ! is_array( $entry ) ) {
                continue;
            }
            $source = strtolower( (string) ( $entry['source'] ?? '' ) );
            $target = '';
            if ( $source === 'muckrock' ) {
                $target = 'muckrock';
            } elseif ( $source === 'datagov' || $source === 'data_gov' ) {
                $target = 'datagov';
            }
            if ( '' === $target ) {
                continue;
            }

            $url = self::build_observed_url( $source, (string) ( $entry['endpoint'] ?? '' ), (array) ( $entry['params'] ?? [] ) );
            if ( '' !== $url ) {
                $urls[ $target ] = $url;
            }
        }

        return $urls;
    }

    private static function build_observed_url( string $source, string $endpoint, array $params ): string {
        $settings = function_exists( 'gg_api_get_settings' )
            ? gg_api_get_settings()
            : get_option( 'gg_api_settings', [] );

        if ( ! is_array( $settings ) ) {
            $settings = [];
        }

        $base = '';
        if ( $source === 'muckrock' ) {
            $base = (string) ( $settings['muckrock_base_url'] ?? '' );
        } elseif ( $source === 'datagov' || $source === 'data_gov' ) {
            $base = (string) ( $settings['datagov_base_url'] ?? '' );
        }

        if ( '' === $base || '' === $endpoint ) {
            return '';
        }

        foreach ( $params as $key => $value ) {
            $lower = strtolower( (string) $key );
            if ( false !== strpos( $lower, 'token' ) || false !== strpos( $lower, 'key' ) || false !== strpos( $lower, 'secret' ) ) {
                $params[ $key ] = 'REDACTED';
            }
        }

        $url = rtrim( $base, '/' ) . '/' . ltrim( $endpoint, '/' );
        if ( ! empty( $params ) ) {
            $url .= '?' . http_build_query( $params );
        }

        return $url;
    }

    private static function get_active_plugins(): array {
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $active = get_option( 'active_plugins', [] );
        if ( ! is_array( $active ) ) {
            return [];
        }

        $plugins = function_exists( 'get_plugins' ) ? get_plugins() : [];
        $out = [];
        foreach ( $active as $plugin_file ) {
            $plugin_file = (string) $plugin_file;
            if ( false === strpos( $plugin_file, 'library-core' )
                && false === strpos( $plugin_file, 'glass-government-api' )
                && false === strpos( $plugin_file, 'gg-fullcalendar' )
                && false === strpos( $plugin_file, 'gg-dashboards' )
                && false === strpos( $plugin_file, 'district-maps' ) ) {
                continue;
            }

            $name = $plugins[ $plugin_file ]['Name'] ?? $plugin_file;
            $version = $plugins[ $plugin_file ]['Version'] ?? '';
            $out[] = trim( $name . ( $version ? ' (' . $version . ')' : '' ) );
        }

        return $out;
    }

    private static function format_status_counts( array $counts ): string {
        if ( empty( $counts ) ) {
            return 'none';
        }
        $parts = [];
        foreach ( $counts as $status => $count ) {
            $parts[] = $status . ':' . (int) $count;
        }
        return implode( ', ', $parts );
    }

    private static function format_timestamp( $timestamp ): string {
        if ( empty( $timestamp ) ) {
            return 'Never';
        }
        $ts = is_numeric( $timestamp ) ? (int) $timestamp : strtotime( (string) $timestamp );
        if ( ! $ts ) {
            return 'Unknown';
        }
        return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts, wp_timezone() );
    }

    private static function format_sync_legend( array $result ): string {
        if ( empty( $result ) ) {
            return 'No data';
        }

        $created = (int) ( $result['created'] ?? $result['stored'] ?? 0 );
        $updated = (int) ( $result['updated'] ?? 0 );
        $skipped = (int) ( $result['skipped'] ?? 0 );
        $errors = (int) ( $result['errors'] ?? 0 );

        return sprintf( 'C:%d U:%d S:%d E:%d', $created, $updated, $skipped, $errors );
    }
}
