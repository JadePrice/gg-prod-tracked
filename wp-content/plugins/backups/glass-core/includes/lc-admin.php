<?php
/**
 * Admin interface for Library Core
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Admin menu
add_action( 'admin_menu', 'lc_admin_menu' );
function lc_admin_menu() {
    add_menu_page(
        'Library Core',
        'Library Core',
        'manage_options',
        'library-core',
        'lc_admin_page',
        'dashicons-database',
        30
    );
    
    add_submenu_page(
        'library-core',
        'Status',
        'Status',
        'manage_options',
        'library-core-status',
        'lc_admin_status_page'
    );
}

function lc_admin_page() {
    global $lc_plugin_state;
    $stubs = LC_Stub_Factory::get_created_stubs();
    
    // Verify nonce for actions
    if ( isset( $_POST['action'] ) && lc_verify_nonce( 'lc_admin_action' ) ) {
        lc_handle_admin_action( $_POST['action'] );
    }
    ?>
    <div class="wrap">
        <h1>Library Core Status</h1>
        
        <div class="lc-status-grid">
            <div class="lc-status-card lc-status-healthy">
                <h3><span class="dashicons dashicons-yes"></span> Plugin Active</h3>
                <p class="lc-stat">Version <?php echo esc_html( LC_VERSION ); ?></p>
                <p class="lc-desc">Core infrastructure running</p>
            </div>
            
            <div class="lc-status-card <?php echo count( $lc_plugin_state['files'][LC_STATUS_LOADED] ) > 5 ? 'lc-status-healthy' : 'lc-status-warning'; ?>">
                <h3><span class="dashicons dashicons-media-code"></span> Files Loaded</h3>
                <p class="lc-stat"><?php echo count( $lc_plugin_state['files'][LC_STATUS_LOADED] ); ?></p>
                <p class="lc-desc">of <?php echo count( $lc_plugin_state['files'][LC_STATUS_LOADED] ) + count( $lc_plugin_state['files'][LC_STATUS_MISSING] ); ?> files</p>
            </div>
            
            <div class="lc-status-card <?php echo empty( $stubs ) ? 'lc-status-healthy' : 'lc-status-warning'; ?>">
                <h3><span class="dashicons dashicons-editor-code"></span> Stub Classes</h3>
                <p class="lc-stat"><?php echo count( $stubs ); ?></p>
                <p class="lc-desc">Limited functionality</p>
            </div>
        </div>
        
        <div class="card">
            <h2>Actions</h2>
            <form method="post" action="">
                <?php wp_nonce_field( 'lc_admin_action', '_lc_nonce' ); ?>
                <p>
                    <button type="submit" name="action" value="clear_logs" class="button">Clear Logs</button>
                    <button type="submit" name="action" value="recheck_files" class="button">Recheck Files</button>
                    <button type="submit" name="action" value="flush_cache" class="button">Flush Cache</button>
                </p>
            </form>
        </div>
        
        <div class="card">
            <h2>Detailed Status</h2>
            <!-- Content remains similar to original -->
        </div>
    </div>
    
    <style>
        .lc-status-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin: 20px 0; }
        .lc-status-card { background: #fff; border: 1px solid #ccd0d4; border-radius: 4px; padding: 20px; text-align: center; }
        .lc-status-card.lc-status-healthy { border-left: 4px solid #46b450; }
        .lc-status-card.lc-status-warning { border-left: 4px solid #f0ad4e; }
        .lc-stat { font-size: 2em; font-weight: bold; margin: 10px 0; color: #2271b1; }
    </style>
    <?php
}

function lc_handle_admin_action( $action ) {
    switch ( $action ) {
        case 'clear_logs':
            LC_Logger::clear_logs();
            add_settings_error( 'lc_messages', 'lc_message', 'Logs cleared successfully.', 'success' );
            break;
        case 'recheck_files':
            // Clear syntax cache
            global $wpdb;
            $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_lc_syntax_%'" );
            add_settings_error( 'lc_messages', 'lc_message', 'File cache cleared.', 'success' );
            break;
    }
}

// Welcome notice
add_action( 'admin_notices', 'lc_welcome_notice' );
function lc_welcome_notice() {
    if ( get_transient( 'lc_show_welcome' ) ) {
        delete_transient( 'lc_show_welcome' );
        ?>
        <div class="notice notice-success is-dismissible">
            <p><strong>Welcome to Library Core v<?php echo LC_VERSION; ?>!</strong> The plugin infrastructure is now active.</p>
            <p><a href="<?php echo esc_url( admin_url( 'admin.php?page=library-core' ) ); ?>">Go to Dashboard</a> to check status and configure.</p>
        </div>
        <?php
    }
}

// Site Health integration
add_filter( 'site_status_tests', 'lc_add_site_health_tests' );
function lc_add_site_health_tests( $tests ) {
    $tests['direct']['library_core_health'] = [
        'label' => __( 'Library Core Health', 'library-core' ),
        'test'  => 'lc_site_health_test'
    ];
    return $tests;
}

function lc_site_health_test() {
    $stubs = LC_Stub_Factory::get_created_stubs();
    $stub_count = count( $stubs );
    
    if ( empty( $stubs ) ) {
        return [
            'label'       => __( 'Library Core is fully loaded', 'library-core' ),
            'status'      => 'good',
            'badge'       => ['label' => __( 'Library Core', 'library-core' ), 'color' => 'blue'],
            'description' => sprintf( '<p>Version %s with all files loaded successfully.</p>', LC_VERSION ),
            'actions'     => '',
            'test'        => 'library_core_health'
        ];
    }
    
    // Determine status based on stub count
    if ( $stub_count <= 2 ) {
        $status = 'good';
        $label = __( 'Library Core is mostly loaded', 'library-core' );
    } elseif ( $stub_count <= 5 ) {
        $status = 'recommended';
        $label = __( 'Library Core has some missing components', 'library-core' );
    } else {
        $status = 'critical';
        $label = __( 'Library Core has critical missing components', 'library-core' );
    }
    
    return [
        'label'       => $label,
        'status'      => $status,
        'badge'       => ['label' => __( 'Library Core', 'library-core' ), 'color' => 'blue'],
        'description' => sprintf( '<p>Version %s with %d components using fallback stubs.</p>', LC_VERSION, $stub_count ),
        'actions'     => sprintf( '<a href="%s">%s</a>', admin_url( 'admin.php?page=library-core-status' ), __( 'View detailed status', 'library-core' ) ),
        'test'        => 'library_core_health'
    ];
}