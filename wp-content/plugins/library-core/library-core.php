<?php
/**
 * Plugin Name: Glass Core Library
 * Description: Canonical data layer for civic documents - ingestion, normalization, versioning, REST API, and diagnostics control room.
 * Version: 3.0.1
 * Author: GlassGovernment.org
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* --------------------------------------------------------------------------
 * CONSTANTS (MUST COME FIRST – DO NOT MOVE)
 * -------------------------------------------------------------------------- */
if ( ! defined( 'LC_VERSION' ) )          define( 'LC_VERSION', '3.0.1' );
if ( ! defined( 'LC_API_VERSION' ) )      define( 'LC_API_VERSION', 1 );
if ( ! defined( 'LC_PATH' ) )             define( 'LC_PATH', plugin_dir_path( __FILE__ ) );
if ( ! defined( 'LC_URL' ) )              define( 'LC_URL', plugin_dir_url( __FILE__ ) );
if ( ! defined( 'LC_MIN_DATA_VERSION' ) ) define( 'LC_MIN_DATA_VERSION', 1 );

if ( ! defined( 'LC_LOG_PREFIX' ) ) define( 'LC_LOG_PREFIX', '[Library Core]' );

if ( ! defined( 'LC_STATUS_LOADED' ) )  define( 'LC_STATUS_LOADED', 'loaded' );
if ( ! defined( 'LC_STATUS_MISSING' ) ) define( 'LC_STATUS_MISSING', 'missing' );
if ( ! defined( 'LC_STATUS_ERROR' ) )   define( 'LC_STATUS_ERROR', 'error' );

/* --------------------------------------------------------------------------
 * GLOBAL STATE (BOOT-SAFE)
 * -------------------------------------------------------------------------- */
global $lc_plugin_state;

$lc_plugin_state = [
    'files' => [
        LC_STATUS_LOADED  => [],
        LC_STATUS_MISSING => [],
        LC_STATUS_ERROR   => [],
    ],
    'start_time'   => microtime( true ),
    'memory_start' => memory_get_usage( true ),
];

/* --------------------------------------------------------------------------
 * SAFE FILE LOADER
 * -------------------------------------------------------------------------- */
function lc_safe_require( $relative_path ) {
    global $lc_plugin_state;

    $full_path = LC_PATH . ltrim( $relative_path, '/' );

    if ( ! file_exists( $full_path ) ) {
        error_log( LC_LOG_PREFIX . ' Missing file: ' . $relative_path );
        $lc_plugin_state['files'][ LC_STATUS_MISSING ][] = $relative_path;
        return false;
    }

    try {
        require_once $full_path;
        $lc_plugin_state['files'][ LC_STATUS_LOADED ][] = $relative_path;
        return true;
    } catch ( Throwable $e ) {
        error_log(
            LC_LOG_PREFIX . ' Load error in ' . $relative_path . ': ' . $e->getMessage()
        );
        $lc_plugin_state['files'][ LC_STATUS_ERROR ][] = $relative_path;
        return false;
    }
}

/* --------------------------------------------------------------------------
 * CORE LOAD (ORDER MATTERS)
 * -------------------------------------------------------------------------- */
lc_safe_require( 'includes/interfaces/interface-lc-event.php' );
lc_safe_require( 'includes/interfaces/interface-lc-storage.php' );
lc_safe_require( 'includes/interface-class-adapter.php' );

lc_safe_require( 'includes/class-lc-security.php' );
if ( class_exists( 'LC_Security' ) ) {
    LC_Security::init();
}
lc_safe_require( 'includes/class-lc-utils.php' );
lc_safe_require( 'includes/class-lc-logger.php' );
lc_safe_require( 'includes/class-lc-error.php' );
lc_safe_require( 'includes/class-lc-version.php' );
lc_safe_require( 'includes/class-lc-stub-factory.php' );
lc_safe_require( 'includes/class-lc-loader.php' );
lc_safe_require( 'includes/class-lc-adapters.php' );
lc_safe_require( 'includes/class-lc-jobs.php' );
lc_safe_require( 'includes/class-lc-cpt.php' );
lc_safe_require( 'includes/class-lc-ingestor.php' );
lc_safe_require( 'includes/class-lc-activation.php' );
lc_safe_require( 'includes/class-lc-admin.php' );
lc_safe_require( 'includes/class-lc-admin-diagnostics.php' );
lc_safe_require( 'includes/class-lc-db.php' );
lc_safe_require( 'includes/class-lc-schema.php' );
lc_safe_require( 'includes/class-gg-jurisdiction-registry.php' );
lc_safe_require( 'includes/class-lc-query.php' );
lc_safe_require( 'includes/class-lc-event.php' );
lc_safe_require( 'includes/class-lc-storage.php' );
lc_safe_require( 'includes/class-lc-rest.php' );
lc_safe_require( 'includes/class-lc-rest-controller.php' );
lc_safe_require( 'includes/class-lc-gg-rest.php' );
lc_safe_require( 'includes/class-lc-jurisdiction-feed.php' );
lc_safe_require( 'includes/class-lc-library-card.php' );

/* --------------------------------------------------------------------------
 * LOGGER INIT (NON-FATAL)
 * -------------------------------------------------------------------------- */
add_action( 'plugins_loaded', function () {
    if ( ! class_exists( 'LC_Logger' ) || ! method_exists( 'LC_Logger', 'init' ) ) {
        return;
    }

    if ( ! function_exists( 'wp_generate_password' ) ) {
        return;
    }

    try {
        LC_Logger::init();
    } catch ( Throwable $e ) {
        error_log( LC_LOG_PREFIX . ' Logger init failed: ' . $e->getMessage() );
    }
}, 20 );

/* --------------------------------------------------------------------------
 * INIT HOOK
 * -------------------------------------------------------------------------- */
add_action( 'init', function () {

    if ( class_exists( 'LC_Error' ) && method_exists( 'LC_Error', 'init' ) ) {
        try {
            LC_Error::init();
        } catch ( Throwable $e ) {
            error_log( LC_LOG_PREFIX . ' LC_Error init failed: ' . $e->getMessage() );
        }
    }

    if ( class_exists( 'LC_DB' ) && method_exists( 'LC_DB', 'upgrade_if_needed' ) ) {
        try {
            LC_DB::upgrade_if_needed();
        } catch ( Throwable $e ) {
            error_log( LC_LOG_PREFIX . ' DB upgrade check failed: ' . $e->getMessage() );
        }
    }

    if ( class_exists( 'LC_CPT' ) && method_exists( 'LC_CPT', 'register' ) ) {
        LC_CPT::register();
    }

    if ( class_exists( 'LC_Jurisdiction_Feed' ) && method_exists( 'LC_Jurisdiction_Feed', 'init' ) ) {
        LC_Jurisdiction_Feed::init();
    }

    if ( class_exists( 'LC_Library_Card' ) && method_exists( 'LC_Library_Card', 'init' ) ) {
        LC_Library_Card::init();
    }

    load_plugin_textdomain(
        'library-core',
        false,
        dirname( plugin_basename( __FILE__ ) ) . '/languages/'
    );
}, 5 );

/* --------------------------------------------------------------------------
 * REST API
 * -------------------------------------------------------------------------- */
add_action( 'rest_api_init', function () {
    if ( class_exists( 'LC_GG_REST' ) && method_exists( 'LC_GG_REST', 'register_routes' ) ) {
        LC_GG_REST::register_routes();
    }
    if ( class_exists( 'LC_REST' ) && method_exists( 'LC_REST', 'register_routes' ) ) {
        LC_REST::register_routes();
    }
} );

/* --------------------------------------------------------------------------
 * FRONTEND API BASE (safe proxy)
 * -------------------------------------------------------------------------- */
add_action( 'wp_head', function () {
    if ( is_admin() ) {
        return;
    }

    $base = rest_url( 'gg/v1' );
    $base = untrailingslashit( $base );

    echo '<script>window.GG_API_BASE = ' . wp_json_encode( $base ) . ';</script>';
}, 1 );

/* --------------------------------------------------------------------------
 * ADMIN MENU (GUARDED)
 * -------------------------------------------------------------------------- */
add_action( 'admin_menu', function () {

    if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
        return;
    }

    add_menu_page(
        'Library Core Diagnostics',
        'Library Core',
        'manage_options',
        'library-core-diagnostics',
        'lc_render_diagnostics_page',
        'dashicons-shield-alt',
        100
    );

    add_submenu_page(
        'library-core-diagnostics',
        'Diagnostics',
        'Diagnostics',
        'manage_options',
        'library-core-diagnostics',
        'lc_render_diagnostics_page'
    );
} );

/* --------------------------------------------------------------------------
 * ADMIN POST: DB ACTIONS (HARD-GUARDED)
 * -------------------------------------------------------------------------- */
add_action( 'admin_post_lc_db_action', function () {

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Unauthorized' );
    }

    check_admin_referer( 'lc_db_action' );

    if ( ! class_exists( 'LC_DB' ) ) {
        set_transient( 'lc_db_action_results', [
            'error' => 'Database layer unavailable',
        ], 30 );
        wp_redirect( admin_url( 'admin.php?page=library-core-diagnostics' ) );
        exit;
    }

    $action  = sanitize_text_field( $_POST['lc_db_action'] ?? '' );
    $results = [];

    try {
        if ( $action === 'repair' && method_exists( 'LC_DB', 'repair_tables' ) ) {
            $results = LC_DB::repair_tables();
        } elseif ( $action === 'create' && method_exists( 'LC_DB', 'create_tables' ) ) {
            $results = LC_DB::create_tables();
        } else {
            $results = [ 'error' => 'Invalid or unsupported action' ];
        }
    } catch ( Throwable $e ) {
        $results = [ 'error' => $e->getMessage() ];
    }

    set_transient( 'lc_db_action_results', $results, 30 );
    wp_redirect( admin_url( 'admin.php?page=library-core-diagnostics' ) );
    exit;
} );

/* --------------------------------------------------------------------------
 * DIAGNOSTICS PAGE (ZERO-FATAL PROMISE)
 * -------------------------------------------------------------------------- */
function lc_render_diagnostics_page() {
    global $lc_plugin_state;

    echo '<div class="wrap lc-diagnostics">';
    echo '<h1>Library Core Diagnostics</h1>';

    if ( ! class_exists( 'LC_Admin_Diagnostics' ) ) {
        echo '<div class="notice notice-error"><p>Diagnostics system not available.</p></div>';
        echo '</div>';
        return;
    }

    try {
        $diagnostics = LC_Admin_Diagnostics::collect();
    } catch ( Throwable $e ) {
        echo '<div class="notice notice-error"><pre>' . esc_html( $e->getMessage() ) . '</pre></div>';
        echo '</div>';
        return;
    }

    if ( class_exists( 'LC_DB' ) && method_exists( 'LC_DB', 'get_table_info' ) ) {
        $tables = LC_DB::get_table_info();

        echo '<div class="card"><h2>Database Tables</h2>';
        echo '<table class="widefat striped"><thead>
                <tr><th>Table</th><th>Status</th><th>Rows</th><th>Size</th></tr>
              </thead><tbody>';

        foreach ( $tables as $name => $info ) {
            echo '<tr>';
            echo '<td><code>' . esc_html( $name ) . '</code></td>';
            echo '<td>' . ( $info['exists'] ? 'OK' : 'Missing' ) . '</td>';
            echo '<td>' . esc_html( $info['rows'] ?? 0 ) . '</td>';
            echo '<td>' . esc_html( $info['size'] ?? 'N/A' ) . '</td>';
            echo '</tr>';
        }

        echo '</tbody></table>';

        $results = get_transient( 'lc_db_action_results' );
        if ( $results ) {
            delete_transient( 'lc_db_action_results' );
            $message = is_array( $results ) ? wp_json_encode( $results ) : $results;
            echo '<div class="notice notice-info"><pre>' . esc_html( $message ) . '</pre></div>';
        }

        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="lc-tools-form">';
        wp_nonce_field( 'lc_db_action' );
        echo '<input type="hidden" name="action" value="lc_db_action">';
        echo '<input type="hidden" name="lc_db_action" value="repair">';
        echo '<p><button type="submit" class="button button-secondary">Repair Tables</button></p>';
        echo '</form>';

        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="lc-tools-form">';
        wp_nonce_field( 'lc_db_action' );
        echo '<input type="hidden" name="action" value="lc_db_action">';
        echo '<input type="hidden" name="lc_db_action" value="create">';
        echo '<p><button type="submit" class="button button-secondary">Create Tables</button></p>';
        echo '</form>';

        echo '</div>';
    }

    if ( method_exists( 'LC_Admin_Diagnostics', 'render_all_sections' ) ) {
        LC_Admin_Diagnostics::render_all_sections( $diagnostics );
    }

    echo '</div>';
}

/* --------------------------------------------------------------------------
 * INGESTION SANITIZATION (REST)
 * -------------------------------------------------------------------------- */
function lc_sanitize_ingest_text( $value, $max_len = 200 ) {
    if ( ! is_string( $value ) ) {
        return '';
    }
    $value = trim( $value );
    if ( $max_len > 0 && strlen( $value ) > $max_len ) {
        $value = substr( $value, 0, $max_len );
    }
    return sanitize_text_field( $value );
}

add_filter( 'rest_pre_insert_post', function ( $prepared_post, $request ) {
    if ( ! ( $request instanceof WP_REST_Request ) ) {
        return $prepared_post;
    }

    $meta = $request->get_param( 'meta' );
    if ( ! is_array( $meta ) ) {
        return $prepared_post;
    }

    if ( empty( $meta['civic_record_id'] ) && empty( $meta['civic_source'] ) ) {
        return $prepared_post;
    }

    // Sanitize core fields.
    if ( isset( $prepared_post->post_title ) ) {
        $prepared_post->post_title = lc_sanitize_ingest_text( $prepared_post->post_title, 200 );
    }
    if ( isset( $prepared_post->post_content ) ) {
        $content = is_string( $prepared_post->post_content ) ? $prepared_post->post_content : '';
        if ( strlen( $content ) > 50000 ) {
            $content = substr( $content, 0, 50000 );
        }
        $prepared_post->post_content = wp_kses_post( $content );
    }
    if ( isset( $prepared_post->post_excerpt ) ) {
        $prepared_post->post_excerpt = lc_sanitize_ingest_text( $prepared_post->post_excerpt, 200 );
    }

    // Sanitize known meta fields.
    $meta['civic_record_id'] = lc_sanitize_ingest_text( $meta['civic_record_id'] ?? '', 128 );
    $meta['civic_source']    = lc_sanitize_ingest_text( $meta['civic_source'] ?? '', 64 );
    $meta['record_type']     = lc_sanitize_ingest_text( $meta['record_type'] ?? '', 64 );
    $meta['fetched_at']      = lc_sanitize_ingest_text( $meta['fetched_at'] ?? '', 64 );
    $meta['source_url']      = isset( $meta['source_url'] ) ? esc_url_raw( $meta['source_url'] ) : '';

    $request->set_param( 'meta', $meta );

    return $prepared_post;
}, 10, 2 );

/* --------------------------------------------------------------------------
 * READY SIGNAL
 * -------------------------------------------------------------------------- */
add_action( 'plugins_loaded', function () {
    if ( class_exists( 'LC_Logger' ) && method_exists( 'LC_Logger', 'log' ) ) {
        LC_Logger::log(
            'info',
            'Library Core loaded',
            [
                'version' => LC_VERSION,
                'files'   => $GLOBALS['lc_plugin_state']['files'],
            ]
        );
    }
}, 999 );
