<?php
/**
 * TEC Repair Class
 *
 * Diagnoses and repairs common The Events Calendar issues,
 * including ghost events caused by timezone / UTC desync.
 *
 * @package Legistar_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Legistar_Sync_TEC_Repair {

    private $tec_compat;
    private $processor;
    private $backup_dir;

    public function __construct() {
        $this->tec_compat = new Legistar_Sync_TEC_Compatibility();

        require_once LEGISTAR_SYNC_INCLUDES_DIR . 'sync/class-event-processor.php';
        $this->processor = new Legistar_Sync_Event_Processor();

        $upload = wp_upload_dir();
        $this->backup_dir = trailingslashit( $upload['basedir'] ) . 'legistar_tec_backups/';

        if ( ! file_exists( $this->backup_dir ) ) {
            wp_mkdir_p( $this->backup_dir );
        }
    }

    /* ======================================================
     * BACKUP
     * ====================================================== */

    public function backup_tec_table() {
        global $wpdb;
        $table = $wpdb->prefix . 'tec_events';

        if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) ) !== $table ) {
            Legistar_Sync_Logger::warning( "TEC table missing, backup skipped" );
            return false;
        }

        $rows = $wpdb->get_results( "SELECT * FROM $table", ARRAY_A );
        if ( empty( $rows ) ) {
            Legistar_Sync_Logger::warning( "TEC table empty, backup skipped" );
            return false;
        }

        $file = $this->backup_dir . 'tec-backup-' . gmdate( 'Ymd-His' ) . '.sql';

        $sql = '';
        foreach ( $rows as $row ) {
            $values = array_map(
                function ( $value ) {
                    return is_null( $value ) ? 'NULL' : "'" . esc_sql( $value ) . "'";
                },
                array_values( $row )
            );

            $sql .= "INSERT INTO `$table` VALUES (" . implode( ',', $values ) . ");\n";
        }

        if ( file_put_contents( $file, $sql ) === false ) {
            Legistar_Sync_Logger::error( "Failed writing TEC backup" );
            return false;
        }

        Legistar_Sync_Logger::info( "TEC table backed up to $file" );
        return $file;
    }

    /* ======================================================
     * RESTORE
     * ====================================================== */

    public function restore_tec_table( $backup_file ) {
        global $wpdb;
        $table = $wpdb->prefix . 'tec_events';

        if ( ! file_exists( $backup_file ) ) {
            Legistar_Sync_Logger::error( "Backup file not found" );
            return false;
        }

        $sql = file_get_contents( $backup_file );
        if ( ! $sql ) {
            Legistar_Sync_Logger::error( "Backup file empty" );
            return false;
        }

        $wpdb->query( 'START TRANSACTION' );

        try {
            $wpdb->query( "TRUNCATE TABLE $table" );

            foreach ( explode( ";\n", $sql ) as $statement ) {
                $statement = trim( $statement );
                if ( $statement ) {
                    $wpdb->query( $statement );
                }
            }

            $wpdb->query( 'COMMIT' );
            Legistar_Sync_Logger::success( "TEC table restored from backup" );
            return true;

        } catch ( Exception $e ) {
            $wpdb->query( 'ROLLBACK' );
            Legistar_Sync_Logger::error( $e->getMessage() );
            return false;
        }
    }

    /* ======================================================
     * REPAIR ENTRY POINT
     * ====================================================== */

    public function repair_all_events( $options = [] ) {
        if ( ! $this->tec_compat->is_tec_active() ) {
            return [
                'success' => false,
                'error'   => 'The Events Calendar is not active',
            ];
        }

        $defaults = [
            'fix_tec_table'         => true,
            'fix_metadata'          => true,
            'fix_timezones'         => true,
            'fix_utc'               => true,
            'backup_before_repair'  => true,
            'dry_run'               => false,
            'limit'                 => 0,
        ];

        $options = wp_parse_args( $options, $defaults );

        if ( $options['backup_before_repair'] && ! $options['dry_run'] ) {
            $this->backup_tec_table();
        }

        return $this->perform_repairs( $options );
    }

    private function perform_repairs( $options ) {
        $args = [
            'post_type'      => 'tribe_events',
            'post_status'    => 'any',
            'posts_per_page' => $options['limit'] ?: -1,
            'fields'         => 'ids',
        ];

        $events = get_posts( $args );
        $report = [];

        foreach ( $events as $event_id ) {

            if ( $options['fix_timezones'] ) {
                $report[ $event_id ]['timezone'] =
                    $this->normalize_timezone( $event_id, $options['dry_run'] );
            }

            if ( $options['fix_utc'] ) {
                $report[ $event_id ]['utc'] =
                    $this->rebuild_utc_dates( $event_id, $options['dry_run'] );
            }

            if ( $options['fix_tec_table'] ) {
                $report[ $event_id ]['table'] =
                    $this->restore_tec_table_row( $event_id, $options['dry_run'] );
            }
        }

        return [
            'success' => true,
            'count'   => count( $events ),
            'report'  => $report,
        ];
    }

    /* ======================================================
     * TIMEZONE + UTC FIXES
     * ====================================================== */

    private function normalize_timezone( $event_id, $dry_run = false ) {
        $tz = wp_timezone_string();
        $current = get_post_meta( $event_id, '_EventTimezone', true );

        if ( $current !== $tz ) {
            if ( ! $dry_run ) {
                update_post_meta( $event_id, '_EventTimezone', $tz );
            }
            return [ 'changed' => true ];
        }

        return [ 'changed' => false ];
    }

    private function rebuild_utc_dates( $event_id, $dry_run = false ) {
        $start = get_post_meta( $event_id, '_EventStartDate', true );
        $end   = get_post_meta( $event_id, '_EventEndDate', true );

        if ( ! $start ) {
            return [ 'error' => 'Missing start date' ];
        }

        try {
            $local = wp_timezone();
            $utc   = new DateTimeZone( 'UTC' );

            $start_utc = ( new DateTime( $start, $local ) )
                ->setTimezone( $utc )
                ->format( 'Y-m-d H:i:s' );

            if ( ! $dry_run ) {
                update_post_meta( $event_id, '_EventStartDateUTC', $start_utc );
            }

            if ( $end ) {
                $end_utc = ( new DateTime( $end, $local ) )
                    ->setTimezone( $utc )
                    ->format( 'Y-m-d H:i:s' );

                if ( ! $dry_run ) {
                    update_post_meta( $event_id, '_EventEndDateUTC', $end_utc );
                }
            }

            return [ 'rebuilt' => true ];

        } catch ( Exception $e ) {
            return [ 'error' => $e->getMessage() ];
        }
    }

    private function restore_tec_table_row( $event_id, $dry_run = false ) {
        global $wpdb;
        $table = $wpdb->prefix . 'tec_events';

        $start = get_post_meta( $event_id, '_EventStartDate', true );
        $end   = get_post_meta( $event_id, '_EventEndDate', true );
        $utc_s = get_post_meta( $event_id, '_EventStartDateUTC', true );
        $utc_e = get_post_meta( $event_id, '_EventEndDateUTC', true );

        if ( ! $start || ! $utc_s ) {
            return [ 'error' => 'Missing dates' ];
        }

        if ( ! $dry_run ) {
            $wpdb->replace(
                $table,
                [
                    'post_id'        => $event_id,
                    'start_date'     => $start,
                    'end_date'       => $end ?: $start,
                    'utc_start_date' => $utc_s,
                    'utc_end_date'   => $utc_e ?: $utc_s,
                    'timezone'       => wp_timezone_string(),
                    'duration'       => strtotime( $end ?: $start ) - strtotime( $start ),
                    'hide_from_upcoming' => 'no',
                ],
                [ '%d','%s','%s','%s','%s','%s','%d','%s' ]
            );
        }

        return [ 'restored' => true ];
    }

    /* ======================================================
     * GHOST EVENT DIAGNOSTICS
     * ====================================================== */

    private function get_ghost_events() {
        global $wpdb;

        $tec_events_table = $wpdb->prefix . 'tec_events';

        $results = $wpdb->get_col( $wpdb->prepare(
            "
            SELECT pm.post_id
            FROM {$wpdb->postmeta} pm
            LEFT JOIN {$tec_events_table} tec ON pm.post_id = tec.ID
            WHERE pm.meta_key = %s
            AND tec.ID IS NULL
            ",
            '_legistar_event_id'
        ) );

        return is_array( $results ) ? $results : [];
    }

    public function repair_ghost_events() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'legistar-sync' ) );
        }

        if ( function_exists( 'tribe_get_event' ) && function_exists( 'tribe_update_event' ) ) {
            $fixed_count = 0;
            $ghosts = $this->get_ghost_events();

            foreach ( $ghosts as $event_id ) {
                $event = tribe_get_event( $event_id );
                if ( $event ) {
                    tribe_update_event( $event_id, [] );
                    $fixed_count++;
                } else {
                    wp_delete_post( $event_id, true );
                }
            }

            echo '<div class="notice notice-success is-dismissible"><p>' .
                 sprintf( esc_html__( 'Repaired %d ghost events successfully.', 'legistar-sync' ), $fixed_count ) .
                 '</p></div>';
        } else {
            echo '<div class="notice notice-error"><p>' .
                 esc_html__( 'TEC functions missing, cannot repair events.', 'legistar-sync' ) .
                 '</p></div>';
        }
    }
}
