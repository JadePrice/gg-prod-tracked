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

    if ( ! wp_next_scheduled( 'glc_sync_events' ) ) {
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
