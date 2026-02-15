<?php
/**
 * Plugin Name: Glass Legistar Connector
 * Plugin URI: https://glassgovernment.org
 * Description: Connects Legistar Calendar Suite to Glass Core for event synchronization and display
 * Version: 1.0.0
 * Author: Glass Government
 * Author URI: https://glassgovernment.org
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: glass-legistar-connector
 * Domain Path: /languages
 */

namespace GlassGov\LegistarConnector;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Plugin constants
 */
define( 'GLC_VERSION', '1.0.0' );
define( 'GLC_PLUGIN_FILE', __FILE__ );
define( 'GLC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'GLC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'GLC_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Check if Glass Core (Library Core) is active
 *
 * @return bool
 */
function glc_is_glass_core_active() {
    return defined( 'LC_VERSION' );
}

/**
 * Load plugin text domain
 */
function glc_load_textdomain() {
    load_plugin_textdomain(
        'glass-legistar-connector',
        false,
        dirname( GLC_PLUGIN_BASENAME ) . '/languages'
    );
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\\glc_load_textdomain' );

/**
 * Initialize plugin
 */
function glc_init() {

    if ( ! glc_is_glass_core_active() ) {
        add_action( 'admin_notices', __NAMESPACE__ . '\\glc_dependency_notice' );
        return;
    }

    require_once GLC_PLUGIN_DIR . 'includes/class-glass-legistar-api.php';
    require_once GLC_PLUGIN_DIR . 'includes/class-glass-legistar-sync.php';
    require_once GLC_PLUGIN_DIR . 'includes/class-glass-legistar-connector.php';

    if ( is_admin() ) {
        require_once GLC_PLUGIN_DIR . 'admin/class-glass-legistar-admin.php';
        Admin\Glass_Legistar_Admin::init();
    }

    Connector::get_instance();
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\\glc_init', 20 );

/**
 * Dependency notice
 */
function glc_dependency_notice() {
    ?>
    <div class="notice notice-error">
        <p>
            <strong><?php esc_html_e( 'Glass Legistar Connector', 'glass-legistar-connector' ); ?></strong>
            <?php esc_html_e( 'requires Glass Core (Library Core) to be installed and activated.', 'glass-legistar-connector' ); ?>
        </p>
    </div>
    <?php
}

/**
 * Detect if legacy Legistar ingestion plugin is active
 */
function glc_is_legistar_ingestion_active() {
    if ( ! function_exists( 'is_plugin_active' ) ) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    if ( ! function_exists( 'is_plugin_active' ) ) {
        return false;
    }

    $candidates = [
        'legistar-ingestion/legistar-ingestion.php',
        'legistar-ingestion/legistar-ingestion(1).php',
    ];

    foreach ( $candidates as $plugin_file ) {
        if ( is_plugin_active( $plugin_file ) ) {
            return true;
        }
    }

    return false;
}

/**
 * Handle conflicting ingestion paths
 */
function glc_handle_legistar_ingestion_conflict() {
    if ( ! glc_is_glass_core_active() ) {
        return;
    }

    if ( ! glc_is_legistar_ingestion_active() ) {
        return;
    }

    $legacy_hooks = [
        'legistar_daily_sync',
        'legistar_hourly_sync',
        'legistar_cleanup',
    ];

    foreach ( $legacy_hooks as $hook ) {
        if ( wp_next_scheduled( $hook ) ) {
            wp_clear_scheduled_hook( $hook );
        }
    }

    if ( class_exists( 'LC_Jobs' ) ) {
        \LC_Jobs::schedule( 'legistar_sync' );
        $timestamp = wp_next_scheduled( 'glc_sync_events' );
        if ( $timestamp ) {
            wp_unschedule_event( $timestamp, 'glc_sync_events' );
        }
    } elseif ( ! wp_next_scheduled( 'glc_sync_events' ) ) {
        wp_schedule_event( time(), 'hourly', 'glc_sync_events' );
    }
}
add_action( 'init', __NAMESPACE__ . '\\glc_handle_legistar_ingestion_conflict', 5 );

/**
 * Admin notice for conflicting ingestion paths
 */
function glc_conflict_notice() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    if ( ! glc_is_legistar_ingestion_active() ) {
        return;
    }

    $migration_url = add_query_arg(
        [ 'page' => 'glass-legistar-sync' ],
        admin_url( 'admin.php' )
    );
    ?>
    <div class="notice notice-warning">
        <p>
            <strong><?php esc_html_e( 'Glass Government:', 'glass-legistar-connector' ); ?></strong>
            <?php esc_html_e( 'Both Glass Legistar Connector and Legistar Ingestion are active. Dual ingestion is unsupported and can create conflicting data.', 'glass-legistar-connector' ); ?>
        </p>
        <p>
            <?php esc_html_e( 'Canonical source of truth is Glass Legistar Connector → Library Core (wp_lc_*). Legacy Legistar Ingestion cron has been disabled. Please deactivate the legacy plugin after migrating.', 'glass-legistar-connector' ); ?>
        </p>
        <p>
            <a class="button button-secondary" href="<?php echo esc_url( $migration_url ); ?>">
                <?php esc_html_e( 'Open Migration Tool', 'glass-legistar-connector' ); ?>
            </a>
        </p>
    </div>
    <?php
}
add_action( 'admin_notices', __NAMESPACE__ . '\\glc_conflict_notice' );

/**
 * Admin notice for stale sync
 */
function glc_last_sync_notice() {
    $enabled = defined( 'GLC_ENABLE_STALE_SYNC_NOTICE' )
        ? (bool) GLC_ENABLE_STALE_SYNC_NOTICE
        : false;
    if ( ! $enabled ) {
        return;
    }

    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $last_sync = (int) get_option( 'glc_last_sync_time', 0 );
    $hours_ago = ( time() - $last_sync ) / 3600;

    if ( $hours_ago <= 48 ) {
        return;
    }
    ?>
    <div class="notice notice-warning">
        <p>
            <strong><?php esc_html_e( 'Glass Government:', 'glass-legistar-connector' ); ?></strong>
            <?php
            if ( $last_sync > 0 ) {
                printf(
                    esc_html__( 'Last Legistar sync was %s hours ago. Legistar data is sourced via Glass Legistar Connector into Library Core (wp_lc_*). Please check cron status.', 'glass-legistar-connector' ),
                    esc_html( number_format_i18n( round( $hours_ago ) ) )
                );
            } else {
                esc_html_e( 'No Legistar sync has been recorded. Legistar data is sourced via Glass Legistar Connector into Library Core (wp_lc_*). Please check cron status.', 'glass-legistar-connector' );
            }
            ?>
        </p>
    </div>
    <?php
}
add_action( 'admin_notices', __NAMESPACE__ . '\\glc_last_sync_notice' );

/**
 * Admin notice for upstream blocks in production
 */
function glc_upstream_blocked_notice() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $blocked_at = (int) get_option( 'glc_upstream_blocked_at', 0 );
    if ( ! $blocked_at ) {
        return;
    }

    if ( ( time() - $blocked_at ) > 6 * HOUR_IN_SECONDS ) {
        return;
    }
    ?>
    <div class="notice notice-warning">
        <p>
            <strong><?php esc_html_e( 'Glass Government:', 'glass-legistar-connector' ); ?></strong>
            <?php esc_html_e( 'Legistar upstream fetch was blocked (production read-only mode). Enable upstream adapters only in dev/test environments.', 'glass-legistar-connector' ); ?>
        </p>
    </div>
    <?php
}
add_action( 'admin_notices', __NAMESPACE__ . '\\glc_upstream_blocked_notice' );

/**
 * One-time migration from wp_legistar_events to Library Core
 */
function glc_migrate_legistar_events( array $args = [] ): array {
    global $wpdb;

    $defaults = [
        'batch_size' => 200,
    ];
    $args = wp_parse_args( $args, $defaults );

    if ( ! class_exists( 'LC_Storage' ) || ! class_exists( 'LC_Event' ) ) {
        return [ 'error' => 'Library Core storage unavailable.' ];
    }

    $legacy_table = $wpdb->prefix . 'legistar_events';
    $exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $legacy_table ) );
    if ( ! $exists ) {
        return [ 'error' => 'Legacy legistar_events table not found.' ];
    }

    $storage = new \LC_Storage();

    $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$legacy_table}" );
    $batch_size = max( 1, (int) $args['batch_size'] );

    $results = [
        'total' => $total,
        'processed' => 0,
        'stored' => 0,
        'updated' => 0,
        'skipped' => 0,
        'errors' => 0,
    ];

    for ( $offset = 0; $offset < $total; $offset += $batch_size ) {
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$legacy_table} ORDER BY id ASC LIMIT %d OFFSET %d",
                $batch_size,
                $offset
            ),
            ARRAY_A
        );

        if ( empty( $rows ) ) {
            break;
        }

        foreach ( $rows as $row ) {
            $results['processed']++;

            $event_id = isset( $row['event_id'] ) ? (string) $row['event_id'] : '';
            if ( $event_id === '' ) {
                $results['skipped']++;
                continue;
            }

            $normalized = [
                'event_id' => $event_id,
                'title' => $row['title'] ?? '',
                'datetime' => $row['datetime'] ?? '',
                'location' => $row['location'] ?? '',
                'jurisdiction' => $row['jurisdiction'] ?? '',
                'source_url' => $row['source_url'] ?? '',
                'date_original' => $row['date_original'] ?? null,
                'time_original' => $row['time_original'] ?? null,
                'virtual_links' => [],
                'virtual' => ! empty( $row['virtual'] ),
                'hybrid' => ! empty( $row['hybrid'] ),
                'canceled' => ! empty( $row['canceled'] ),
                'agenda_url' => $row['agenda_url'] ?? null,
                'accessible_agenda_url' => $row['accessible_agenda_url'] ?? null,
                'minutes_url' => $row['minutes_url'] ?? null,
                'video_url' => $row['video_url'] ?? null,
                'ical_url' => $row['ical_url'] ?? null,
                'details_url' => $row['details_url'] ?? null,
                'scraped_year' => isset( $row['scraped_year'] ) ? (int) $row['scraped_year'] : (int) gmdate( 'Y' ),
                'timezone' => $row['timezone'] ?? 'UTC',
                'timezone_offset' => $row['timezone_offset'] ?? null,
                'version' => isset( $row['version'] ) ? (int) $row['version'] : 1,
                'first_seen' => $row['first_seen'] ?? current_time( 'mysql', true ),
                'last_updated' => $row['last_updated'] ?? current_time( 'mysql', true ),
                'body_id' => $row['body_id'] ?? null,
                'event_guid' => $row['event_guid'] ?? null,
                'last_modified' => $row['last_modified'] ?? null,
                'metadata' => [
                    'source_system' => 'legistar',
                    'event_type' => 'meeting',
                ],
            ];

            $existing_id = $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}lc_events WHERE source_system = %s AND event_id = %s LIMIT 1",
                'legistar',
                $event_id
            ) );

            try {
                $event = \LC_Event::from_normalized( $normalized );
                $event->raw_data = $row['raw_payload'] ?? null;
                $event->raw_format = 'json';

                $storage->store_event( $event, true );

                if ( $existing_id ) {
                    $results['updated']++;
                } else {
                    $results['stored']++;
                }
            } catch ( \Throwable $e ) {
                $results['errors']++;
            }
        }
    }

    return $results;
}

/**
 * Plugin activation
 */
function glc_activate() {

    if ( ! glc_is_glass_core_active() ) {
        wp_die(
            esc_html__( 'Glass Legistar Connector requires Glass Core (Library Core).', 'glass-legistar-connector' ),
            esc_html__( 'Plugin Activation Error', 'glass-legistar-connector' ),
            [ 'back_link' => true ]
        );
    }

    /**
     * IMPORTANT:
     * api_base_url MUST include the Legistar client slug.
     * Example: https://webapi.legistar.com/v1/seattle
     *
     * api_client_secret is treated as an optional API key (Legistar does not use OAuth).
     */
    $default_options = [
        'api_base_url'      => 'https://webapi.legistar.com/v1/{client-slug}',
        'api_client_id'     => '',
        'api_client_secret' => '',
        'sync_enabled'      => false,
        'sync_interval'     => 'hourly',
        'days_to_fetch'     => 90,
        'log_level'         => 'info',
    ];

    if ( ! get_option( 'glc_settings' ) ) {
        add_option( 'glc_settings', $default_options );
    }

    if ( class_exists( 'LC_Jobs' ) ) {
        \LC_Jobs::schedule( 'legistar_sync' );
        $timestamp = wp_next_scheduled( 'glc_sync_events' );
        if ( $timestamp ) {
            wp_unschedule_event( $timestamp, 'glc_sync_events' );
        }
    } elseif ( ! wp_next_scheduled( 'glc_sync_events' ) ) {
        wp_schedule_event( time(), 'hourly', 'glc_sync_events' );
    }

    if ( class_exists( 'LC_Logger' ) ) {
        \LC_Logger::log(
            'glass-legistar',
            'Plugin activated',
            [ 'version' => GLC_VERSION ]
        );
    }

    flush_rewrite_rules();
}
register_activation_hook( __FILE__, __NAMESPACE__ . '\\glc_activate' );

/**
 * Plugin deactivation
 */
function glc_deactivate() {

    if ( class_exists( 'LC_Jobs' ) ) {
        \LC_Jobs::unschedule( 'legistar_sync' );
    }

    $timestamp = wp_next_scheduled( 'glc_sync_events' );
    if ( $timestamp ) {
        wp_unschedule_event( $timestamp, 'glc_sync_events' );
    }

    if ( class_exists( 'LC_Logger' ) ) {
        \LC_Logger::log( 'glass-legistar', 'Plugin deactivated' );
    }

    flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\\glc_deactivate' );

/**
 * Uninstall handled in uninstall.php
 */
