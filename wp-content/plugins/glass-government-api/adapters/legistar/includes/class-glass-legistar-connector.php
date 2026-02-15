<?php
/**
 * Main Connector Class
 *
 * Coordinates API, sync, and integration with Glass Core.
 *
 * @package GlassGov\LegistarConnector
 */

namespace GlassGov\LegistarConnector;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Main plugin connector
 */
class Connector {

    /**
     * Singleton instance
     *
     * @var Connector|null
     */
    private static $instance = null;

    /**
     * API handler
     *
     * @var API\Glass_Legistar_API|null
     */
    private $api = null;

    /**
     * Sync handler
     *
     * @var Sync\Glass_Legistar_Sync|null
     */
    private $sync = null;

    /**
     * Plugin settings
     *
     * @var array
     */
    private $settings = [];

    /**
     * Get singleton instance
     *
     * @return Connector
     */
    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Private constructor
     */
    private function __construct() {
        $this->load_settings();
        $this->init_components();
        $this->setup_hooks();
    }

    /**
     * Load plugin settings
     */
    private function load_settings() {
        $defaults = [
            'api_client_id'     => '',
            'api_client_secret' => '',
            // MUST include Legistar client slug
            'api_base_url'      => 'https://webapi.legistar.com/v1/{client-slug}',
            'sync_enabled'      => false,
            'sync_interval'     => 'hourly',
            'days_to_fetch'     => 90,
            'log_level'         => 'info',
        ];

        $this->settings = wp_parse_args(
            get_option( 'glc_settings', [] ),
            $defaults
        );
    }

    /**
     * Initialize API and Sync components
     */
    private function init_components() {
        try {
            $this->api = new API\Glass_Legistar_API(
                $this->settings['api_client_id'],
                $this->settings['api_base_url']
            );

            $this->sync = new Sync\Glass_Legistar_Sync( $this->api );

        } catch ( \Throwable $e ) {
            $this->api  = null;
            $this->sync = null;

            $this->log(
                'Failed to initialize connector components',
                'error',
                [ 'error' => $e->getMessage() ]
            );
        }
    }

    /**
     * Register hooks
     */
    private function setup_hooks() {
        add_action( 'glc_sync_events', [ $this, 'handle_cron_sync' ] );
        add_action( 'rest_api_init', [ $this, 'register_rest_routes' ] );

        do_action( 'glc_connector_initialized', $this );

        // Register adapter + job with Core if available
        if ( class_exists( 'LC_Adapters' ) && $this->sync ) {
            \LC_Adapters::register( $this->sync );
        }

        if ( class_exists( 'LC_Jobs' ) ) {
            $enabled = (bool) $this->settings['sync_enabled'];
            \LC_Jobs::register( 'legistar_sync', [
                'label' => 'Legistar Sync',
                'callback' => [ $this, 'run_scheduled_sync' ],
                'schedule' => $this->settings['sync_interval'] ?? 'hourly',
                'enabled' => $enabled,
            ] );

            if ( $enabled ) {
                \LC_Jobs::schedule( 'legistar_sync' );
            }

            $timestamp = wp_next_scheduled( 'glc_sync_events' );
            if ( $timestamp ) {
                wp_unschedule_event( $timestamp, 'glc_sync_events' );
            }
        }
    }

    /**
     * Cron entrypoint wrapper (Core job registry if available)
     */
    public function handle_cron_sync() {
        if ( class_exists( 'LC_Jobs' ) ) {
            \LC_Jobs::run( 'legistar_sync', 'cron' );
            return;
        }

        $this->run_scheduled_sync();
    }

    /**
     * Get API instance
     */
    public function get_api() {
        return $this->api;
    }

    /**
     * Get sync instance
     */
    public function get_sync() {
        return $this->sync;
    }

    /**
     * Get settings
     */
    public function get_settings( $key = null ) {
        return $key === null
            ? $this->settings
            : ( $this->settings[ $key ] ?? null );
    }

    /**
     * Update settings
     */
    public function update_settings( $settings ) {
        $this->settings = wp_parse_args( $settings, $this->settings );
        $updated = update_option( 'glc_settings', $this->settings );

        if ( $updated ) {
            $this->init_components();
        }

        return $updated;
    }

    /**
     * Run cron-based sync
     */
    public function run_scheduled_sync() {
        if ( ! $this->sync_feature_enabled() ) {
            $this->log( 'Scheduled sync skipped (feature flag disabled)', 'debug' );
            return;
        }
        if ( ! $this->settings['sync_enabled'] ) {
            $this->log( 'Scheduled sync skipped (disabled)', 'debug' );
            return;
        }

        if ( function_exists( 'lc_gg_upstream_enabled' ) && ! lc_gg_upstream_enabled() ) {
            update_option( 'glc_upstream_blocked_at', time(), false );
            $this->log( 'Scheduled sync blocked (upstream disabled in production)', 'warning' );
            return;
        }

        if ( ! $this->sync ) {
            $this->log( 'Scheduled sync skipped (sync unavailable)', 'error' );
            return;
        }

        $this->log( 'Scheduled sync started', 'info' );

        try {
            $result = $this->sync->sync_events( [
                'days' => (int) $this->settings['days_to_fetch'],
            ] );

            update_option( 'glc_last_sync_time', time() );

            $this->log( 'Scheduled sync completed', 'info', $result );

            do_action( 'glc_sync_completed', $result );

        } catch ( \Exception $e ) {
            $this->log(
                'Scheduled sync failed',
                'error',
                [ 'error' => $e->getMessage() ]
            );

            do_action( 'glc_sync_failed', $e );
        }
    }

    /**
     * Manually trigger sync
     */
    public function trigger_sync( $args = [] ) {
        if ( ! $this->sync_feature_enabled() ) {
            throw new \RuntimeException( 'Sync disabled by GLASS_LEGISTAR_SYNC_ENABLED' );
        }
        if ( ! $this->sync ) {
            throw new \RuntimeException( 'Sync handler unavailable' );
        }

        $this->log( 'Manual sync triggered', 'info', $args );

        $result = $this->sync->sync_events( $args );

        update_option( 'glc_last_sync_time', time() );

        do_action( 'glc_manual_sync_completed', $result );

        if ( class_exists( 'LC_Jobs' ) ) {
            \LC_Jobs::record_run( 'legistar_sync', 'success', [
                'context' => 'manual',
            ] );
        }

        return $result;
    }

    /**
     * Register REST routes
     */
    public function register_rest_routes() {

        register_rest_route( 'glass-legistar/v1', '/sync', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'rest_trigger_sync' ],
            'permission_callback' => fn() => current_user_can( 'manage_options' ),
            'args'                => [
                'days' => [
                    'type'    => 'integer',
                    'minimum' => 1,
                ],
            ],
        ] );

        register_rest_route( 'glass-legistar/v1', '/status', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'rest_get_status' ],
            'permission_callback' => fn() => current_user_can( 'manage_options' ),
        ] );

        register_rest_route( 'glass-legistar/v1', '/test-connection', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'rest_test_connection' ],
            'permission_callback' => fn() => current_user_can( 'manage_options' ),
        ] );

        do_action( 'glc_register_rest_routes' );
    }

    /**
     * REST: trigger sync
     */
    public function rest_trigger_sync( $request ) {
        try {
            return rest_ensure_response( [
                'success' => true,
                'data'    => $this->trigger_sync( $request->get_params() ),
                'deprecated' => [
                    'message' => 'Use Core job registry + diagnostics endpoints in /wp-json/gg/v1/status.',
                    'sunset'  => '2026-06-30',
                ],
            ] );
        } catch ( \Throwable $e ) {
            return rest_ensure_response( [
                'success' => false,
                'message' => $e->getMessage(),
                'deprecated' => [
                    'message' => 'Use Core job registry + diagnostics endpoints in /wp-json/gg/v1/status.',
                    'sunset'  => '2026-06-30',
                ],
            ] );
        }
    }

    /**
     * REST: status
     */
    public function rest_get_status() {
        return rest_ensure_response( [
            'success' => true,
            'data'    => [
                'sync_feature_enabled' => $this->sync_feature_enabled(),
                'sync_enabled'   => (bool) $this->settings['sync_enabled'],
                'last_sync'      => get_option( 'glc_last_sync_time' ),
                'next_scheduled' => wp_next_scheduled( 'glc_sync_events' ),
                'api_configured' => str_contains(
                    (string) $this->settings['api_base_url'],
                    '/v1/'
                ),
            ],
            'deprecated' => [
                'message' => 'Use Core diagnostics in /wp-json/gg/v1/status.',
                'sunset'  => '2026-06-30',
            ],
        ] );
    }

    /**
     * REST: connectivity probe for admin UI
     */
    public function rest_test_connection() {
        if ( ! $this->api ) {
            return rest_ensure_response( [
                'success' => false,
                'message' => 'Legistar API client unavailable.',
            ] );
        }

        $result = $this->api->test_connection();
        $last_url = (string) get_option( 'glc_last_legistar_request_url', '' );

        return rest_ensure_response( [
            'success' => ! empty( $result['success'] ),
            'message' => (string) ( $result['message'] ?? 'Connection test completed.' ),
            'last_request_url' => $last_url,
        ] );
    }

    /**
     * Feature flag for Legistar ingestion (disabled by default).
     */
    private function sync_feature_enabled() {
        if ( defined( 'GLASS_LEGISTAR_SYNC_ENABLED' ) ) {
            return (bool) GLASS_LEGISTAR_SYNC_ENABLED;
        }
        $env = getenv( 'GLASS_LEGISTAR_SYNC_ENABLED' );
        return ( $env && '1' === $env );
    }

    /**
     * Logging wrapper
     */
    public function log( $message, $level = 'info', $data = null ) {
        if ( class_exists( 'LC_Logger' ) ) {
            \LC_Logger::log( 'glass-legistar', $message, $data, $level );
        } else {
            error_log(
                '[Glass Legistar][' . strtoupper( $level ) . '] ' .
                $message .
                ( $data ? ' ' . wp_json_encode( $data ) : '' )
            );
        }

        do_action( 'glc_log', $message, $level, $data );
    }

    /**
     * Version helper
     */
    public function get_version() {
        return defined( 'GLC_VERSION' ) ? GLC_VERSION : 'unknown';
    }
}
