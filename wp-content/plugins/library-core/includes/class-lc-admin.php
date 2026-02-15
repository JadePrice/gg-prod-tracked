<?php
/**
 * Admin interface for Library Core
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Enqueue admin assets
add_action( 'admin_enqueue_scripts', 'lc_admin_assets' );

// Register admin menu
add_action( 'admin_menu', 'lc_add_admin_menu' );

// Add admin notices
add_action( 'admin_notices', 'lc_admin_notices' );

// ============================================================================
// ASSETS & STYLES
// ============================================================================

function lc_admin_assets( $hook ) {
    // Only load on our pages
    if ( ! str_contains( $hook, 'library-core' ) ) {
        return;
    }
    
    $screen = get_current_screen();
    
    // Admin CSS
    wp_enqueue_style(
        'library-core-admin',
        LC_URL . 'assets/css/admin.css',
        [],
        LC_VERSION
    );
    
    // Dashboard specific
    if ( $screen->id === 'toplevel_page_library-core' ) {
        wp_enqueue_script(
            'library-core-dashboard',
            LC_URL . 'assets/js/dashboard.js',
            [ 'jquery' ],
            LC_VERSION,
            true
        );
    }
    
    // Tools specific
    if ( $screen->id === 'library-core_page_library-core-tools' ) {
        wp_enqueue_script(
            'library-core-tools',
            LC_URL . 'assets/js/tools.js',
            [ 'jquery' ],
            LC_VERSION,
            true
        );
        
        // Localize script for translations
        wp_localize_script( 'library-core-tools', 'lcTools', [
            'confirmUpgrade' => __( 'Are you sure you want to upgrade the database?', 'library-core' ),
            'confirmRepair'  => __( 'Are you sure you want to repair database tables?', 'library-core' ),
            'confirmClear'   => __( 'Are you sure you want to clear all logs? This action cannot be undone.', 'library-core' ),
            'upgrading'      => __( 'Upgrading...', 'library-core' ),
            'processing'     => __( 'Processing...', 'library-core' ),
        ] );
    }
}

// ============================================================================
// ADMIN MENU
// ============================================================================

function lc_add_admin_menu() {
    $menu_slug = 'library-core';
    
    // Main menu
    add_menu_page(
        __( 'Library Core', 'library-core' ),
        __( 'Library Core', 'library-core' ),
        'manage_options',
        $menu_slug,
        'lc_admin_dashboard',
        'dashicons-database',
        30
    );
    
    // Dashboard (same as main page)
    add_submenu_page(
        $menu_slug,
        __( 'Dashboard', 'library-core' ),
        __( 'Dashboard', 'library-core' ),
        'manage_options',
        $menu_slug,
        'lc_admin_dashboard'
    );
    
    // Tools
    add_submenu_page(
        $menu_slug,
        __( 'Tools', 'library-core' ),
        __( 'Tools', 'library-core' ),
        'manage_options',
        'library-core-tools',
        'lc_tools_page'
    );

    // Diagnostics (read-only)
    if ( lc_should_show_diagnostics_page() && function_exists( 'lc_render_diagnostics_page' ) ) {
        add_submenu_page(
            $menu_slug,
            __( 'Diagnostics', 'library-core' ),
            __( 'Diagnostics', 'library-core' ),
            'manage_options',
            'library-core-diagnostics',
            'lc_render_diagnostics_page'
        );
    }
}

/**
 * Diagnostics page is enabled in staging/dev by default and can be overridden.
 */
function lc_should_show_diagnostics_page(): bool {
    if ( defined( 'LC_ENABLE_DIAGNOSTICS_PAGE' ) ) {
        return (bool) LC_ENABLE_DIAGNOSTICS_PAGE;
    }

    $env = function_exists( 'wp_get_environment_type' )
        ? strtolower( (string) wp_get_environment_type() )
        : '';

    return in_array( $env, [ 'staging', 'development', 'local' ], true );
}

// ============================================================================
// ADMIN NOTICES
// ============================================================================

function lc_admin_notices() {
    // Only show on our pages
    $screen = get_current_screen();
    if ( ! str_contains( $screen->id, 'library-core' ) ) {
        return;
    }
    
    // Check for upgrade needed
    if ( get_option( 'lc_data_version', 0 ) < LC_MIN_DATA_VERSION ) {
        ?>
        <div class="notice notice-warning">
            <p>
                <strong><?php esc_html_e( 'Library Core:', 'library-core' ); ?></strong>
                <?php esc_html_e( 'Database needs to be upgraded.', 'library-core' ); ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=library-core-tools' ) ); ?>">
                    <?php esc_html_e( 'Go to Tools', 'library-core' ); ?>
                </a>
            </p>
        </div>
        <?php
    }
}

// ============================================================================
// DASHBOARD PAGE
// ============================================================================

function lc_admin_dashboard() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( __( 'You do not have sufficient permissions to access this page.', 'library-core' ) );
    }
    
    $stats = lc_get_dashboard_stats();
    
    ?>
    <div class="wrap">
        <h1><?php esc_html_e( 'Library Core Dashboard', 'library-core' ); ?></h1>
        
        <div class="lc-stats">
            <div class="lc-stat-card">
                <div class="lc-stat-icon">
                    <span class="dashicons dashicons-calendar-alt"></span>
                </div>
                <div class="lc-stat-content">
                    <h3><?php esc_html_e( 'Events', 'library-core' ); ?></h3>
                    <p class="lc-stat-number"><?php echo esc_html( number_format_i18n( $stats['events'] ) ); ?></p>
                    <p class="lc-stat-desc"><?php esc_html_e( 'Total events in database', 'library-core' ); ?></p>
                </div>
            </div>
            
            <div class="lc-stat-card">
                <div class="lc-stat-icon">
                    <span class="dashicons dashicons-database"></span>
                </div>
                <div class="lc-stat-content">
                    <h3><?php esc_html_e( 'Database', 'library-core' ); ?></h3>
                    <p class="lc-stat-number"><?php echo esc_html( $stats['tables'] ); ?></p>
                    <p class="lc-stat-desc"><?php esc_html_e( 'Active tables', 'library-core' ); ?></p>
                </div>
            </div>
            
            <div class="lc-stat-card">
                <div class="lc-stat-icon">
                    <span class="dashicons dashicons-info"></span>
                </div>
                <div class="lc-stat-content">
                    <h3><?php esc_html_e( 'Version', 'library-core' ); ?></h3>
                    <p class="lc-stat-number"><?php echo esc_html( LC_VERSION ); ?></p>
                    <p class="lc-stat-desc"><?php esc_html_e( 'Plugin version', 'library-core' ); ?></p>
                </div>
            </div>
        </div>
        
        <div class="lc-card">
            <h2><?php esc_html_e( 'Quick Actions', 'library-core' ); ?></h2>
            <div class="lc-quick-actions">
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=library-core-tools' ) ); ?>" 
                   class="button button-primary">
                    <span class="dashicons dashicons-admin-tools"></span>
                    <?php esc_html_e( 'Database Tools', 'library-core' ); ?>
                </a>
                <a href="#" class="button" id="lc-refresh-stats">
                    <span class="dashicons dashicons-update"></span>
                    <?php esc_html_e( 'Refresh Stats', 'library-core' ); ?>
                </a>
            </div>
        </div>
        
        <?php if ( ! empty( $stats['last_updated'] ) ) : ?>
            <div class="lc-card">
                <h2><?php esc_html_e( 'Recent Activity', 'library-core' ); ?></h2>
                <p class="description">
                    <?php 
                    printf(
                        __( 'Last event added: %s ago', 'library-core' ),
                        human_time_diff( strtotime( $stats['last_updated'] ), current_time( 'timestamp' ) )
                    );
                    ?>
                </p>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

// ============================================================================
// TOOLS PAGE
// ============================================================================

function lc_tools_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( __( 'You do not have sufficient permissions to access this page.', 'library-core' ) );
    }
    
    $needs_upgrade = get_option( 'lc_data_version', 0 ) < LC_MIN_DATA_VERSION;
    
    // Handle actions
    if ( isset( $_POST['lc_action'] ) && check_admin_referer( 'lc_tools_action' ) ) {
        lc_handle_tools_action( sanitize_text_field( $_POST['lc_action'] ) );
    }
    
    ?>
    <div class="wrap">
        <h1><?php esc_html_e( 'Library Core Tools', 'library-core' ); ?></h1>
        
        <?php settings_errors( 'library-core' ); ?>
        
        <div class="lc-tools-grid">
            <div class="lc-tools-main">
                <div class="lc-card">
                    <h2><?php esc_html_e( 'Database Status', 'library-core' ); ?></h2>
                    <?php lc_display_database_status(); ?>
                </div>
                
                <?php if ( class_exists( 'LC_DB' ) ) : ?>
                    <div class="lc-card">
                        <h2><?php esc_html_e( 'Database Tables', 'library-core' ); ?></h2>
                        <?php lc_display_database_tables(); ?>
                    </div>
                <?php endif; ?>
                
                <?php if ( class_exists( 'LC_Error' ) ) : ?>
                    <div class="lc-card">
                        <h2><?php esc_html_e( 'System Logs', 'library-core' ); ?></h2>
                        <?php lc_display_system_logs(); ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <div class="lc-tools-sidebar">
                <div class="lc-card">
                    <h3><?php esc_html_e( 'Quick Tips', 'library-core' ); ?></h3>
                    <ul class="lc-tips">
                        <li><?php esc_html_e( 'Always backup your database before running upgrades.', 'library-core' ); ?></li>
                        <li><?php esc_html_e( 'Logs are automatically rotated monthly.', 'library-core' ); ?></li>
                        <li><?php esc_html_e( 'Missing tables can be recreated with the repair tool.', 'library-core' ); ?></li>
                    </ul>
                <div class="lc-card">
                    <h3><?php esc_html_e( 'Manual Sync', 'library-core' ); ?></h3>

                    <p class="description">
                    <?php esc_html_e(
                        'Immediately run the ingestion pipeline. This bypasses cron and scheduled jobs.',
                        'library-core'
                    ); ?>
                    </p>

    <form method="post" class="lc-tools-form">
        <?php wp_nonce_field( 'lc_tools_action' ); ?>
        <input type="hidden" name="lc_action" value="manual_sync">

        <p>
            <button type="submit"
                    class="button button-primary button-large lc-confirm-action">
                <span class="dashicons dashicons-update"></span>
                <?php esc_html_e( 'Run Manual Sync', 'library-core' ); ?>
            </button>
        </p>
    </form>
</div>

                
                </div>
                
                <div class="lc-card">
                    <h3><?php esc_html_e( 'System Info', 'library-core' ); ?></h3>
                    <table class="lc-sysinfo">
                        <tr>
                            <th><?php esc_html_e( 'PHP Version:', 'library-core' ); ?></th>
                            <td><?php echo esc_html( phpversion() ); ?></td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'MySQL Version:', 'library-core' ); ?></th>
                            <td><?php echo esc_html( lc_get_mysql_version() ); ?></td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'WordPress:', 'library-core' ); ?></th>
                            <td><?php echo esc_html( get_bloginfo( 'version' ) ); ?></td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <?php
}

// ============================================================================
// HELPER FUNCTIONS
// ============================================================================

function lc_get_dashboard_stats() {
    $stats = [
        'events'        => 0,
        'tables'        => 0,
        'last_updated'  => null,
    ];
    
    // Get event count and last update
    if ( class_exists( 'LC_Storage' ) ) {
        try {
            $storage = new LC_Storage();
            
            // Get total events
            $events = $storage->query_events( [ 
                'per_page' => 1,
                'orderby'  => 'datetime',
                'order'    => 'DESC',
            ] );
            
            $stats['events'] = $events['total'] ?? 0;
            
            // Get most recent event date
            if ( $stats['events'] > 0 && ! empty( $events['events'][0]['datetime'] ) ) {
                $stats['last_updated'] = $events['events'][0]['datetime'];
            }
            
        } catch ( Exception $e ) {
            // Silently fail for dashboard
            error_log( 'Library Core: Failed to get dashboard stats - ' . $e->getMessage() );
        }
    }
    
    // Get table count
    if ( class_exists( 'LC_DB' ) ) {
        try {
            $table_info = LC_DB::get_table_info();
            $stats['tables'] = count( $table_info );
        } catch ( Exception $e ) {
            error_log( 'Library Core: Failed to get table info - ' . $e->getMessage() );
        }
    }
    
    return $stats;
}

function lc_get_mysql_version() {
    global $wpdb;
    
    try {
        $version = $wpdb->db_version();
        return $version ? $version : __( 'Unknown', 'library-core' );
    } catch ( Exception $e ) {
        return __( 'Error', 'library-core' );
    }
}

function lc_display_database_status() {
    $current_version = get_option( 'lc_data_version', 0 );
    $needs_upgrade = $current_version < LC_MIN_DATA_VERSION;
    
    ?>
    <table class="lc-status-table">
        <tbody>
            <tr>
                <th><?php esc_html_e( 'Current Data Version', 'library-core' ); ?></th>
                <td><code><?php echo esc_html( $current_version ); ?></code></td>
            </tr>
            <tr>
                <th><?php esc_html_e( 'Required Data Version', 'library-core' ); ?></th>
                <td><code><?php echo esc_html( LC_MIN_DATA_VERSION ); ?></code></td>
            </tr>
            <tr>
                <th><?php esc_html_e( 'Status', 'library-core' ); ?></th>
                <td>
                    <?php if ( $needs_upgrade ) : ?>
                        <span class="lc-badge lc-badge-warning">
                            <span class="dashicons dashicons-warning"></span>
                            <?php esc_html_e( 'Needs Upgrade', 'library-core' ); ?>
                        </span>
                    <?php else : ?>
                        <span class="lc-badge lc-badge-success">
                            <span class="dashicons dashicons-yes-alt"></span>
                            <?php esc_html_e( 'Up to Date', 'library-core' ); ?>
                        </span>
                    <?php endif; ?>
                </td>
            </tr>
        </tbody>
    </table>
    
    <?php if ( $needs_upgrade ) : ?>
        <form method="post" class="lc-tools-form">
            <?php wp_nonce_field( 'lc_tools_action' ); ?>
            <input type="hidden" name="lc_action" value="upgrade_database">
            <p>
                <button type="submit" class="button button-primary button-large">
                    <span class="dashicons dashicons-migrate"></span>
                    <?php esc_html_e( 'Upgrade Database', 'library-core' ); ?>
                </button>
                <span class="description">
                    <?php esc_html_e( 'Create or update database tables to the latest version.', 'library-core' ); ?>
                </span>
            </p>
        </form>
    <?php else : ?>
        <form method="post" class="lc-tools-form">
            <?php wp_nonce_field( 'lc_tools_action' ); ?>
            <input type="hidden" name="lc_action" value="verify_database">
            <p>
                <button type="submit" class="button button-secondary">
                    <span class="dashicons dashicons-search"></span>
                    <?php esc_html_e( 'Verify Database', 'library-core' ); ?>
                </button>
                <span class="description">
                    <?php esc_html_e( 'Check database integrity and repair if needed.', 'library-core' ); ?>
                </span>
            </p>
        </form>
    <?php endif;
}

function lc_display_database_tables() {
    $table_info = LC_DB::get_table_info();
    
    if ( empty( $table_info ) ) {
        echo '<p>' . esc_html__( 'No database tables found.', 'library-core' ) . '</p>';
        return;
    }
    
    ?>
    <div class="lc-table-responsive">
        <table class="lc-tables-table">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Table', 'library-core' ); ?></th>
                    <th><?php esc_html_e( 'Status', 'library-core' ); ?></th>
                    <th><?php esc_html_e( 'Rows', 'library-core' ); ?></th>
                    <th><?php esc_html_e( 'Size', 'library-core' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $table_info as $table_name => $info ) : ?>
                    <tr>
                        <td><code><?php echo esc_html( $table_name ); ?></code></td>
                        <td>
                            <?php if ( $info['exists'] ) : ?>
                                <span class="lc-badge lc-badge-success">
                                    <span class="dashicons dashicons-yes"></span>
                                    <?php esc_html_e( 'OK', 'library-core' ); ?>
                                </span>
                            <?php else : ?>
                                <span class="lc-badge lc-badge-error">
                                    <span class="dashicons dashicons-no"></span>
                                    <?php esc_html_e( 'Missing', 'library-core' ); ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html( number_format_i18n( $info['rows'] ) ); ?></td>
                        <td><?php echo esc_html( $info['size'] ); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    
    <form method="post" class="lc-tools-form">
        <?php wp_nonce_field( 'lc_tools_action' ); ?>
        <input type="hidden" name="lc_action" value="repair_tables">
        <p>
            <button type="submit" class="button button-secondary lc-confirm-action">
                <span class="dashicons dashicons-hammer"></span>
                <?php esc_html_e( 'Repair Tables', 'library-core' ); ?>
            </button>
            <span class="description">
                <?php esc_html_e( 'Attempt to repair any corrupted tables. Use with caution.', 'library-core' ); ?>
            </span>
        </p>
    </form>
    <?php
}

function lc_display_system_logs() {
    $logs = LC_Error::get_recent_logs( 10 );
    
    if ( empty( $logs ) ) {
        echo '<p>' . esc_html__( 'No logs available.', 'library-core' ) . '</p>';
        return;
    }
    
    ?>
    <div class="lc-table-responsive">
        <table class="lc-logs-table">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Time', 'library-core' ); ?></th>
                    <th><?php esc_html_e( 'Category', 'library-core' ); ?></th>
                    <th><?php esc_html_e( 'Message', 'library-core' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $logs as $log ) : 
                    $log_time = strtotime( $log['timestamp'] );
                    $time_ago = human_time_diff( $log_time, current_time( 'timestamp' ) );
                ?>
                    <tr>
                        <td>
                            <span class="lc-log-time" title="<?php echo esc_attr( date_i18n( 'Y-m-d H:i:s', $log_time ) ); ?>">
                                <?php echo esc_html( $time_ago . ' ago' ); ?>
                            </span>
                        </td>
                        <td>
                            <span class="lc-log-category lc-log-<?php echo esc_attr( $log['category'] ); ?>">
                                <?php echo esc_html( $log['category'] ); ?>
                            </span>
                        </td>
                        <td>
                            <div class="lc-log-message">
                                <?php echo esc_html( $log['message'] ); ?>
                                <?php if ( ! empty( $log['data'] ) ) : ?>
                                    <button type="button" class="button-link lc-log-toggle" 
                                            data-log-id="<?php echo esc_attr( md5( json_encode( $log ) ) ); ?>">
                                        <span class="dashicons dashicons-arrow-down-alt2"></span>
                                        <?php esc_html_e( 'Details', 'library-core' ); ?>
                                    </button>
                                    <div class="lc-log-details" id="log-<?php echo esc_attr( md5( json_encode( $log ) ) ); ?>" style="display: none;">
                                        <pre><?php echo esc_html( json_encode( $log['data'], JSON_PRETTY_PRINT ) ); ?></pre>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    
    <form method="post" class="lc-tools-form">
        <?php wp_nonce_field( 'lc_tools_action' ); ?>
        <input type="hidden" name="lc_action" value="clear_logs">
        <p>
            <button type="submit" class="button button-secondary lc-confirm-action">
                <span class="dashicons dashicons-trash"></span>
                <?php esc_html_e( 'Clear Logs', 'library-core' ); ?>
            </button>
            <span class="description">
                <?php esc_html_e( 'Clear all system logs. This action cannot be undone.', 'library-core' ); ?>
            </span>
        </p>
    </form>
    <?php
}

function lc_handle_tools_action( $action ) {
    switch ( $action ) {
        case 'upgrade_database':
            lc_upgrade_database();
            break;
            
        case 'verify_database':
            lc_verify_database();
            break;
            
        case 'repair_tables':
            lc_repair_tables();
            break;
            
        case 'clear_logs':
            lc_clear_logs();
            break;
            
        case 'manual_sync':
            lc_run_manual_sync();
            break;

            
        default:
            add_settings_error(
                'library-core',
                'unknown_action',
                __( 'Unknown action requested.', 'library-core' ),
                'error'
            );
            break;
    }
}

function lc_upgrade_database() {
    try {
        $current_version = get_option( 'lc_data_version', 0 );
        
        // Create/update tables
        if ( class_exists( 'LC_DB' ) ) {
            $results = LC_DB::create_tables();
            
            // Check results
            $success_count = 0;
            foreach ( $results as $result ) {
                if ( $result ) {
                    $success_count++;
                }
            }
            
            if ( $success_count !== count( $results ) ) {
                throw new Exception( sprintf( 
                    __( 'Only %d of %d tables were created successfully.', 'library-core' ),
                    $success_count,
                    count( $results )
                ) );
            }
        } else {
            throw new Exception( __( 'Database class not available.', 'library-core' ) );
        }
        
        // Update version
        update_option( 'lc_data_version', LC_MIN_DATA_VERSION );
        
        add_settings_error(
            'library-core',
            'upgrade_success',
            sprintf(
                __( 'Database successfully upgraded from version %d to %d.', 'library-core' ),
                $current_version,
                LC_MIN_DATA_VERSION
            ),
            'success'
        );
        
        // Log the upgrade
        if ( class_exists( 'LC_Error' ) ) {
            LC_Error::log( 'system', 'Database upgraded', [
                'from' => $current_version,
                'to'   => LC_MIN_DATA_VERSION,
            ] );
        }
        
    } catch ( Exception $e ) {
        add_settings_error(
            'library-core',
            'upgrade_failed',
            sprintf( __( 'Upgrade failed: %s', 'library-core' ), $e->getMessage() ),
            'error'
        );
        
        // Log the error
        error_log( 'Library Core: Database upgrade failed - ' . $e->getMessage() );
    }
}

function lc_run_manual_sync() {
    if ( ! current_user_can( 'manage_options' ) ) {
        add_settings_error(
            'library-core',
            'sync_unauthorized',
            __( 'You are not allowed to run a manual sync.', 'library-core' ),
            'error'
        );
        return;
    }

    if ( ! class_exists( 'LC_Ingestor' ) ) {
        add_settings_error(
            'library-core',
            'sync_missing',
            __( 'Ingestor system is not available.', 'library-core' ),
            'error'
        );
        return;
    }

    try {
        $start = microtime( true );

        LC_Ingestor::run_manual();

        $elapsed = round( ( microtime( true ) - $start ), 2 );

        add_settings_error(
            'library-core',
            'sync_success',
            sprintf(
                __( 'Manual sync completed successfully in %s seconds.', 'library-core' ),
                $elapsed
            ),
            'success'
        );

        if ( class_exists( 'LC_Error' ) ) {
            LC_Error::log( 'system', 'Manual sync completed', [
                'duration_seconds' => $elapsed,
            ] );
        }

    } catch ( Throwable $e ) {
        add_settings_error(
            'library-core',
            'sync_failed',
            sprintf(
                __( 'Manual sync failed: %s', 'library-core' ), $e->getMessage()
            ),
            'error'
        );

        error_log( 'Library Core: Manual sync failed - ' . $e->getMessage() );
    }
}


function lc_verify_database() {
    if ( ! class_exists( 'LC_DB' ) ) {
        add_settings_error(
            'library-core',
            'verify_failed',
            __( 'Database class not available.', 'library-core' ),
            'error'
        );
        return;
    }
    
    try {
        $table_info = LC_DB::get_table_info();
        $missing_tables = [];
        
        foreach ( $table_info as $table_name => $info ) {
            if ( ! $info['exists'] ) {
                $missing_tables[] = $table_name;
            }
        }
        
        if ( empty( $missing_tables ) ) {
            add_settings_error(
                'library-core',
                'verify_success',
                __( 'All database tables are present and accessible.', 'library-core' ),
                'success'
            );
        } else {
            add_settings_error(
                'library-core',
                'verify_warning',
                sprintf(
                    __( 'Missing tables detected: %s. Consider running a repair.', 'library-core' ),
                    implode( ', ', $missing_tables )
                ),
                'warning'
            );
        }
        
    } catch ( Exception $e ) {
        add_settings_error(
            'library-core',
            'verify_error',
            sprintf( __( 'Verification failed: %s', 'library-core' ), $e->getMessage() ),
            'error'
        );
    }
}

function lc_repair_tables() {
    if ( ! class_exists( 'LC_DB' ) ) {
        add_settings_error(
            'library-core',
            'repair_failed',
            __( 'Database class not available.', 'library-core' ),
            'error'
        );
        return;
    }
    
    try {
        $results = LC_DB::repair_tables();
        $repaired_tables = [];
        $failed_tables = [];
        
        foreach ( $results as $table_name => $result ) {
            if ( strpos( $result, 'Repaired' ) !== false || strpos( $result, 'OK' ) !== false ) {
                $repaired_tables[] = $table_name;
            } else {
                $failed_tables[] = $table_name . ' (' . $result . ')';
            }
        }
        
        $messages = [];
        
        if ( ! empty( $repaired_tables ) ) {
            $messages[] = sprintf(
                __( 'Successfully repaired: %s', 'library-core' ),
                implode( ', ', $repaired_tables )
            );
        }
        
        if ( ! empty( $failed_tables ) ) {
            $messages[] = sprintf(
                __( 'Failed to repair: %s', 'library-core' ),
                implode( ', ', $failed_tables )
            );
        }
        
        add_settings_error(
            'library-core',
            'repair_result',
            implode( ' ', $messages ),
            empty( $failed_tables ) ? 'success' : 'warning'
        );
        
    } catch ( Exception $e ) {
        add_settings_error(
            'library-core',
            'repair_error',
            sprintf( __( 'Repair failed: %s', 'library-core' ), $e->getMessage() ),
            'error'
        );
    }
}

function lc_clear_logs() {
    if ( ! class_exists( 'LC_Error' ) ) {
        add_settings_error(
            'library-core',
            'clear_failed',
            __( 'Error class not available.', 'library-core' ),
            'error'
        );
        return;
    }
    
    try {
        LC_Error::clear_logs();
        
        add_settings_error(
            'library-core',
            'logs_cleared',
            __( 'All system logs have been cleared.', 'library-core' ),
            'success'
        );
        
    } catch ( Exception $e ) {
        add_settings_error(
            'library-core',
            'clear_error',
            sprintf( __( 'Failed to clear logs: %s', 'library-core' ), $e->getMessage() ),
            'error'
        );
    }
}
