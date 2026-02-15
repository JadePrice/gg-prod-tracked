<?php
/**
 * Plugin Name: Glass Government E2E Local Pipeline
 * Description: Local-only E2E pipeline runner for MuckRock and Data.gov with dashboard display.
 * Version: 0.1.0
 * Author: Glass Government
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'GG_E2E_VERSION', '0.1.0' );
define( 'GG_E2E_PATH', plugin_dir_path( __FILE__ ) );
define( 'GG_E2E_URL', plugin_dir_url( __FILE__ ) );

$gg_e2e_config_path = WP_CONTENT_DIR . '/glass-government-e2e-config.php';
if ( file_exists( $gg_e2e_config_path ) ) {
    require_once $gg_e2e_config_path;
}

require_once GG_E2E_PATH . 'includes/helpers.php';
require_once GG_E2E_PATH . 'includes/class-gg-e2e-runner.php';

register_activation_hook( __FILE__, 'gg_e2e_activate' );
add_shortcode( 'gg_e2e_dashboard', 'gg_e2e_render_dashboard' );
add_action( 'rest_api_init', 'gg_e2e_register_routes' );

function gg_e2e_activate(): void {
    gg_e2e_ensure_dashboard_page();
}

function gg_e2e_register_routes(): void {
    register_rest_route( 'glass-gov/v1', '/e2e-summary', [
        'methods' => 'GET',
        'callback' => 'gg_e2e_get_summary',
        'permission_callback' => '__return_true',
    ] );
}

function gg_e2e_get_summary() {
    $last_run = get_option( 'gg_e2e_last_run_summary', [] );
    $last_success = get_option( 'gg_e2e_last_success_summary', [] );

    if ( ! is_array( $last_run ) ) {
        $last_run = [];
    }
    if ( ! is_array( $last_success ) ) {
        $last_success = [];
    }

    return [
        'last_run' => $last_run,
        'last_success' => $last_success,
        'timestamp' => gmdate( 'c' ),
    ];
}

function gg_e2e_ensure_dashboard_page(): void {
    $existing = get_page_by_path( 'test-dashboard' );
    if ( $existing ) {
        return;
    }

    wp_insert_post( [
        'post_title' => 'Test Dashboard',
        'post_name' => 'test-dashboard',
        'post_status' => 'publish',
        'post_type' => 'page',
        'post_content' => '[gg_e2e_dashboard]',
    ] );
}

function gg_e2e_get_dashboard_url(): string {
    $page = get_page_by_path( 'test-dashboard' );
    if ( ! $page ) {
        return '';
    }
    return get_permalink( $page );
}

function gg_e2e_render_dashboard(): string {
    $last_run = get_option( 'gg_e2e_last_run_summary', [] );
    $last_success = get_option( 'gg_e2e_last_success_summary', [] );

    if ( ! is_array( $last_run ) ) {
        $last_run = [];
    }
    if ( ! is_array( $last_success ) ) {
        $last_success = [];
    }

    $sources = [ 'muckrock', 'datagov' ];
    $display_summary = $last_run;

    foreach ( $sources as $source ) {
        $source_run = $last_run['sources'][ $source ] ?? [];
        $status = $source_run['status'] ?? 'unknown';
        $counts = $source_run['counts'] ?? [];
        $known_good = $last_success[ $source ] ?? null;
        $using_known_good = false;

        if ( $status !== 'ok' && $known_good && ! empty( $known_good['counts'] ) ) {
            $counts = $known_good['counts'];
            $using_known_good = true;
        }

        if ( ! isset( $display_summary['sources'][ $source ] ) ) {
            $display_summary['sources'][ $source ] = [];
        }
        $display_summary['sources'][ $source ]['counts'] = $counts;
        $display_summary['sources'][ $source ]['display_using_last_known_good'] = $using_known_good;
    }

    $output = [];
    $output[] = '<div class="gg-e2e-dashboard" data-summary="' . esc_attr( wp_json_encode( $display_summary ) ) . '">';
    $output[] = '<style>
        .gg-e2e-dashboard { border: 1px solid #e5e7eb; padding: 16px; border-radius: 8px; background: #fafafa; }
        .gg-e2e-dashboard h2 { margin: 0 0 12px; }
        .gg-e2e-dashboard table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        .gg-e2e-dashboard th, .gg-e2e-dashboard td { border: 1px solid #e5e7eb; padding: 8px; text-align: left; }
        .gg-e2e-status-ok { color: #0f5132; font-weight: 600; }
        .gg-e2e-status-degraded { color: #8a6d3b; font-weight: 600; }
        .gg-e2e-status-error { color: #842029; font-weight: 600; }
        .gg-e2e-note { font-size: 0.9em; color: #555; }
    </style>';
    $output[] = '<h2>GG E2E Pipeline (Local)</h2>';

    $last_run_time = $last_run['finished_at_utc'] ?? 'No runs yet';
    $output[] = '<div class="gg-e2e-note">Last run: ' . esc_html( $last_run_time ) . '</div>';

    $output[] = '<table>';
    $output[] = '<thead><tr><th>Source</th><th>Status</th><th>Last Updated</th><th>Stored</th><th>Fetched</th><th>Rejected</th><th>Last Known Good</th></tr></thead>';
    $output[] = '<tbody>';

    foreach ( $sources as $source ) {
        $source_run = $last_run['sources'][ $source ] ?? [];
        $status = $source_run['status'] ?? 'unknown';
        $status_class = 'gg-e2e-status-' . esc_attr( $status );
        $last_updated = $source_run['finished_at_utc'] ?? 'n/a';
        $counts = $display_summary['sources'][ $source ]['counts'] ?? [];
        $using_known_good = $display_summary['sources'][ $source ]['display_using_last_known_good'] ?? false;
        $known_good = $last_success[ $source ] ?? null;

        $stored = $counts['stored'] ?? 0;
        $fetched = $counts['fetched'] ?? 0;
        $rejected = $counts['rejected'] ?? 0;

        $known_good_text = 'n/a';
        if ( $known_good ) {
            $known_good_text = sprintf(
                '%s (stored %d)%s',
                $known_good['at_utc'] ?? 'n/a',
                $known_good['counts']['stored'] ?? 0,
                $using_known_good ? ' • in use' : ''
            );
        }


        $output[] = '<tr>';
        $output[] = '<td>' . esc_html( ucfirst( $source ) ) . '</td>';
        $output[] = '<td class="' . $status_class . '">' . esc_html( $status ) . '</td>';
        $output[] = '<td>' . esc_html( $last_updated ) . '</td>';
        $output[] = '<td>' . esc_html( (string) $stored ) . '</td>';
        $output[] = '<td>' . esc_html( (string) $fetched ) . '</td>';
        $output[] = '<td>' . esc_html( (string) $rejected ) . '</td>';
        $output[] = '<td>' . esc_html( $known_good_text ) . '</td>';
        $output[] = '</tr>';
    }

    $output[] = '</tbody></table>';
    $output[] = '<div class="gg-e2e-note">If a source fails, counts above fall back to the last known good run.</div>';
    $output[] = '</div>';

    return implode( "\n", $output );
}
