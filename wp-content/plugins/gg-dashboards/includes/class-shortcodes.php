<?php

namespace GG_Dashboards;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Shortcode registration and rendering.
 */
class Shortcodes {

    private static ?self $instance = null;
    private Data $data;

    public static function get_instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->data = Data::get_instance();
        add_action( 'init', [ $this, 'register_shortcodes' ] );
    }

    public function register_shortcodes(): void {
        add_shortcode( 'gg_dashboard_legistar', [ $this, 'render_legistar_dashboard' ] );
        add_shortcode( 'gg_dashboard_muckrock', [ $this, 'render_muckrock_dashboard' ] );
        add_shortcode( 'gg_dashboard_datagov', [ $this, 'render_datagov_dashboard' ] );
    }

    public function render_legistar_dashboard( $atts ): string {
        $raw_atts = is_array( $atts ) ? $atts : [];
        $atts = shortcode_atts(
            [
                'limit' => 10,
                'heading' => 'Legistar Upcoming Meetings',
                'caption' => '',
                'cache_ttl' => 300,
                'state' => 'WI',
                'jurisdiction' => '',
                'details_mode' => 'calendar',
                'show_fields' => 'basic',
            ],
            $atts,
            'gg_dashboard_legistar'
        );

        $this->enqueue_assets();

        $result = $this->data->get_legistar_upcoming_meetings(
            [
                'limit' => (int) $atts['limit'],
                'cache_ttl' => (int) $atts['cache_ttl'],
                'state' => (string) $atts['state'],
                'jurisdiction' => (string) $atts['jurisdiction'],
                'details_mode' => (string) $atts['details_mode'],
                'show_fields' => (string) $atts['show_fields'],
            ]
        );

        $rows = is_array( $result['rows'] ?? null ) ? $result['rows'] : [];
        $table = is_array( $result['table'] ?? null ) ? $result['table'] : [ 'columns' => [], 'rows' => [] ];
        $records_shown = is_array( $table['rows'] ?? null ) ? count( $table['rows'] ) : count( $rows );
        $json_endpoint = add_query_arg(
            [ 'source' => 'legistar' ],
            home_url( '/wp-json/ggfc/v1/events' )
        );
        $summary_scope = $this->build_scope_summary_text( $result, $raw_atts );
        $show_fields = in_array( (string) $atts['show_fields'], [ 'basic', 'expanded' ], true ) ? (string) $atts['show_fields'] : 'basic';
        $details_mode = in_array( (string) $atts['details_mode'], [ 'calendar', 'none' ], true ) ? (string) $atts['details_mode'] : 'calendar';
        $field_note = 'expanded' === $show_fields ? 'Expanded fields are turned on.' : 'Basic fields are shown.';
        $details_note = 'calendar' === $details_mode ? 'Use View details to open the calendar event page.' : 'Details links are hidden.';

        $caption = trim( (string) $atts['caption'] );
        if ( '' === $caption ) {
            $caption = 'Upcoming meetings from Legistar records stored in Library Core.';
        }

        return $this->render_template(
            'legistar-upcoming-table.php',
            [
                'module_id' => wp_unique_id( 'ggd-legistar-' ),
                'heading' => sanitize_text_field( (string) $atts['heading'] ),
                'summary' => 'This table lists upcoming public meetings from stored Legistar records. ' . $field_note . ' ' . $details_note . ' ' . $summary_scope,
                'caption' => $caption,
                'rows' => $rows,
                'table' => $table,
                'records_shown' => $records_shown,
                'json_endpoint' => $json_endpoint,
                'source_attribution' => (string) ( $result['source_attribution'] ?? 'Source: Legistar records stored in Library Core (lc_events).' ),
                'last_updated' => $this->format_generated_time( (string) ( $result['generated_at_utc'] ?? '' ) ),
                'error' => (string) ( $result['error'] ?? '' ),
            ]
        );
    }

    public function render_muckrock_dashboard( $atts ): string {
        $raw_atts = is_array( $atts ) ? $atts : [];
        $atts = shortcode_atts(
            [
                'limit' => 25,
                'older_than_days' => 20,
                'overdue_days' => '',
                'heading' => '',
                'caption' => '',
                'cache_ttl' => 300,
                'state' => 'WI',
                'jurisdiction' => '',
            ],
            $atts,
            'gg_dashboard_muckrock'
        );

        $this->enqueue_assets();

        $older_than_days = (int) $atts['older_than_days'];
        if ( $older_than_days <= 0 && '' !== (string) $atts['overdue_days'] ) {
            $older_than_days = (int) $atts['overdue_days'];
        }
        $older_than_days = max( 1, $older_than_days );

        $result = $this->data->get_muckrock_requests_older_than(
            [
                'limit' => (int) $atts['limit'],
                'older_than_days' => $older_than_days,
                'cache_ttl' => (int) $atts['cache_ttl'],
                'state' => (string) $atts['state'],
                'jurisdiction' => (string) $atts['jurisdiction'],
            ]
        );

        $rows = is_array( $result['rows'] ?? null ) ? $result['rows'] : [];
        $table = is_array( $result['table'] ?? null ) ? $result['table'] : [ 'columns' => [], 'rows' => [] ];
        $records_shown = is_array( $table['rows'] ?? null ) ? count( $table['rows'] ) : count( $rows );
        $json_endpoint = add_query_arg(
            [ 'source' => 'muckrock' ],
            home_url( '/wp-json/ggfc/v1/events' )
        );
        $summary_scope = $this->build_scope_summary_text( $result, $raw_atts );

        $caption = trim( (string) $atts['caption'] );
        if ( '' === $caption ) {
            $caption = sprintf(
                'Open requests older than %d days. Overdue is shown only when a real due date exists.',
                $older_than_days
            );
        }
        $heading = trim( (string) $atts['heading'] );
        if ( '' === $heading ) {
            $heading = sprintf( 'MuckRock Requests Older Than %d Days', $older_than_days );
        }

        return $this->render_template(
            'muckrock-overdue-table.php',
            [
                'module_id' => wp_unique_id( 'ggd-muckrock-' ),
                'heading' => sanitize_text_field( $heading ),
                'summary' => sprintf(
                    'This table shows open MuckRock requests older than %d days. Overdue is only based on real due dates. %s',
                    $older_than_days,
                    $summary_scope
                ),
                'caption' => $caption,
                'rows' => $rows,
                'table' => $table,
                'records_shown' => $records_shown,
                'json_endpoint' => $json_endpoint,
                'source_attribution' => (string) ( $result['source_attribution'] ?? 'Source: MuckRock FOIA records stored in Library Core (lc_events).' ),
                'last_updated' => $this->format_generated_time( (string) ( $result['generated_at_utc'] ?? '' ) ),
                'error' => (string) ( $result['error'] ?? '' ),
            ]
        );
    }

    public function render_datagov_dashboard( $atts ): string {
        $raw_atts = is_array( $atts ) ? $atts : [];
        $atts = shortcode_atts(
            [
                'limit' => 25,
                'fresh_days' => 30,
                'stale_days' => 180,
                'heading' => 'Data.gov Dataset Freshness',
                'caption' => '',
                'cache_ttl' => 600,
                'state' => 'WI',
                'jurisdiction' => '',
                'curated' => 0,
                'require_resources' => 1,
                'max_rows' => '',
            ],
            $atts,
            'gg_dashboard_datagov'
        );

        $this->enqueue_assets();

        $fresh_days = max( 1, (int) $atts['fresh_days'] );
        $stale_days = max( $fresh_days + 1, (int) $atts['stale_days'] );
        $result = $this->data->get_datagov_dataset_freshness(
            [
                'limit' => (int) $atts['limit'],
                'fresh_days' => $fresh_days,
                'stale_days' => $stale_days,
                'cache_ttl' => (int) $atts['cache_ttl'],
                'state' => (string) $atts['state'],
                'jurisdiction' => (string) $atts['jurisdiction'],
                'curated' => $atts['curated'],
                'require_resources' => $atts['require_resources'],
                'max_rows' => '' === (string) $atts['max_rows'] ? (int) $atts['limit'] : (int) $atts['max_rows'],
            ]
        );

        $rows = is_array( $result['rows'] ?? null ) ? $result['rows'] : [];
        $table = is_array( $result['table'] ?? null ) ? $result['table'] : [ 'columns' => [], 'rows' => [] ];
        $records_shown = is_array( $table['rows'] ?? null ) ? count( $table['rows'] ) : count( $rows );
        $json_endpoint = add_query_arg(
            [ 'source' => 'datagov' ],
            home_url( '/wp-json/ggfc/v1/events' )
        );
        $data_note = (string) ( $result['data_note'] ?? '' );
        $summary_scope = $this->build_scope_summary_text( $result, $raw_atts );

        $caption = trim( (string) $atts['caption'] );
        if ( '' === $caption ) {
            $caption = sprintf(
                'Dataset freshness buckets: fresh (<= %d days), aging (%d-%d days), stale (> %d days).',
                $fresh_days,
                $fresh_days + 1,
                $stale_days,
                $stale_days
            );
        }

        return $this->render_template(
            'datagov-freshness-table.php',
            [
                'module_id' => wp_unique_id( 'ggd-datagov-' ),
                'heading' => sanitize_text_field( (string) $atts['heading'] ),
                'summary' => 'This table groups Data.gov datasets by freshness age buckets using stored records. ' . $summary_scope,
                'caption' => $caption,
                'rows' => $rows,
                'table' => $table,
                'records_shown' => $records_shown,
                'json_endpoint' => $json_endpoint,
                'data_note' => $data_note,
                'source_attribution' => (string) ( $result['source_attribution'] ?? 'Source: Data.gov dataset records stored in Library Core (lc_events).' ),
                'last_updated' => $this->format_generated_time( (string) ( $result['generated_at_utc'] ?? '' ) ),
                'error' => (string) ( $result['error'] ?? '' ),
            ]
        );
    }

    private function build_scope_summary_text( array $result, array $raw_atts ): string {
        unset( $raw_atts );

        $scope = $result['scope'] ?? null;
        if ( is_array( $scope ) && ! empty( $scope['applied'] ) ) {
            $scope_type = sanitize_key( (string) ( $scope['type'] ?? '' ) );
            $scope_value = sanitize_text_field( (string) ( $scope['value'] ?? '' ) );

            if ( 'jurisdiction' === $scope_type && '' !== $scope_value ) {
                return sprintf( 'Scope: jurisdiction = "%s".', $scope_value );
            }

            if ( 'state' === $scope_type && '' !== $scope_value ) {
                return sprintf( 'Scope: state = %s.', strtoupper( $scope_value ) );
            }
        }

        return 'Shows: all records.';
    }

    private function enqueue_assets(): void {
        wp_enqueue_style(
            'gg-dashboards',
            GGD_URL . 'assets/gg-dashboards.css',
            [],
            GGD_VERSION
        );
    }

    private function render_template( string $template, array $context ): string {
        $template_path = trailingslashit( GGD_PATH . 'templates' ) . $template;
        if ( ! file_exists( $template_path ) ) {
            return '<p class="ggd-error" role="status">Dashboard template missing.</p>';
        }

        ob_start();
        include $template_path;
        return (string) ob_get_clean();
    }

    private function format_generated_time( string $utc_time ): string {
        $timestamp = strtotime( $utc_time );
        if ( ! $timestamp ) {
            return 'Unknown';
        }

        $format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
        return wp_date( $format, $timestamp, wp_timezone() );
    }
}
