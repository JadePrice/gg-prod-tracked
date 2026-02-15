<?php
/**
 * Admin Interface
 *
 * Handles WordPress admin pages, settings, and manual sync controls.
 *
 * @package GlassGov\LegistarConnector
 */

namespace GlassGov\LegistarConnector\Admin;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Glass_Legistar_Admin class
 * 
 * Manages admin interface and settings.
 */
class Glass_Legistar_Admin {

    /**
     * Cached settings for this request
     *
     * @var array
     */
    private $settings = [];

    /**
     * Initialize admin hooks
     */
    public static function init() {
        $instance = new self();

        add_action( 'admin_menu', [ $instance, 'add_admin_menu' ] );
        add_action( 'admin_init', [ $instance, 'register_settings' ] );
        add_action( 'admin_enqueue_scripts', [ $instance, 'enqueue_admin_assets' ] );
        add_action( 'admin_post_glc_manual_sync', [ $instance, 'handle_manual_sync' ] );
        add_action( 'admin_post_glc_migrate_legistar', [ $instance, 'handle_migration' ] );
    }

    /**
     * Add admin menu pages
     */
    public function add_admin_menu() {
        add_submenu_page(
            'library-core',
            __( 'Legistar Connector', 'glass-legistar-connector' ),
            __( 'Legistar', 'glass-legistar-connector' ),
            'manage_options',
            'glass-legistar',
            [ $this, 'render_settings_page' ]
        );

        add_submenu_page(
            'glass-legistar',
            __( 'Sync Status', 'glass-legistar-connector' ),
            __( 'Sync Status', 'glass-legistar-connector' ),
            'manage_options',
            'glass-legistar-sync',
            [ $this, 'render_sync_page' ]
        );
    }

    /**
     * Register plugin settings
     */
    public function register_settings() {
        register_setting(
            'glc_settings_group',
            'glc_settings',
            [
                'sanitize_callback' => [ $this, 'sanitize_settings' ],
            ]
        );

        // API Settings Section
        add_settings_section(
            'glc_api_section',
            __( 'Legistar API Configuration', 'glass-legistar-connector' ),
            [ $this, 'render_api_section' ],
            'glass-legistar'
        );

        add_settings_field(
            'api_base_url',
            __( 'API Base URL', 'glass-legistar-connector' ),
            [ $this, 'render_field_text' ],
            'glass-legistar',
            'glc_api_section',
            [
                'name' => 'api_base_url',
                'placeholder' => 'https://webapi.legistar.com/v1',
                'description' => __( 'Base URL for Legistar API endpoint', 'glass-legistar-connector' ),
            ]
        );

        add_settings_field(
            'api_client_id',
            __( 'Client ID', 'glass-legistar-connector' ),
            [ $this, 'render_field_text' ],
            'glass-legistar',
            'glc_api_section',
            [
                'name' => 'api_client_id',
                'description' => __( 'API Client ID from Legistar', 'glass-legistar-connector' ),
            ]
        );

        add_settings_field(
            'api_client_secret',
            __( 'Client Secret', 'glass-legistar-connector' ),
            [ $this, 'render_field_password' ],
            'glass-legistar',
            'glc_api_section',
            [
                'name' => 'api_client_secret',
                'description' => __( 'API Client Secret from Legistar', 'glass-legistar-connector' ),
            ]
        );

        // Sync Settings Section
        add_settings_section(
            'glc_sync_section',
            __( 'Sync Configuration', 'glass-legistar-connector' ),
            [ $this, 'render_sync_section' ],
            'glass-legistar'
        );

        add_settings_field(
            'sync_enabled',
            __( 'Enable Automatic Sync', 'glass-legistar-connector' ),
            [ $this, 'render_field_checkbox' ],
            'glass-legistar',
            'glc_sync_section',
            [
                'name' => 'sync_enabled',
                'label' => __( 'Automatically sync events on schedule', 'glass-legistar-connector' ),
            ]
        );

        add_settings_field(
            'sync_interval',
            __( 'Sync Interval', 'glass-legistar-connector' ),
            [ $this, 'render_field_select' ],
            'glass-legistar',
            'glc_sync_section',
            [
                'name' => 'sync_interval',
                'options' => [
                    'hourly'     => __( 'Hourly', 'glass-legistar-connector' ),
                    'twicedaily' => __( 'Twice Daily', 'glass-legistar-connector' ),
                    'daily'      => __( 'Daily', 'glass-legistar-connector' ),
                ],
            ]
        );

        add_settings_field(
            'days_to_fetch',
            __( 'Days to Fetch', 'glass-legistar-connector' ),
            [ $this, 'render_field_number' ],
            'glass-legistar',
            'glc_sync_section',
            [
                'name' => 'days_to_fetch',
                'min'  => 1,
                'max'  => 365,
                'description' => __( 'Number of days in the future to fetch events', 'glass-legistar-connector' ),
            ]
        );
    }

    /** Section descriptions */
    public function render_api_section() {
        echo '<p>' . esc_html__( 'Configure your Legistar API credentials below.', 'glass-legistar-connector' ) . '</p>';
    }

    public function render_sync_section() {
        echo '<p>' . esc_html__( 'Configure automatic event synchronization settings.', 'glass-legistar-connector' ) . '</p>';
    }

    /** Field renderers */
    private function get_setting( $name ) {
        if ( empty( $this->settings ) ) {
            $this->settings = get_option( 'glc_settings', [] );
        }
        return $this->settings[ $name ] ?? '';
    }

    public function render_field_text( $args ) {
        $value = $this->get_setting( $args['name'] );
        $placeholder = $args['placeholder'] ?? '';
        ?>
        <input type="text" 
               name="glc_settings[<?php echo esc_attr( $args['name'] ); ?>]" 
               value="<?php echo esc_attr( $value ); ?>"
               placeholder="<?php echo esc_attr( $placeholder ); ?>"
               class="regular-text">
        <?php if ( ! empty( $args['description'] ) ) : ?>
            <p class="description"><?php echo esc_html( $args['description'] ); ?></p>
        <?php endif; ?>
        <?php
    }

    public function render_field_password( $args ) {
        $has_value = ! empty( $this->get_setting( $args['name'] ) );
        ?>
        <input type="password" 
               name="glc_settings[<?php echo esc_attr( $args['name'] ); ?>]" 
               value="<?php echo $has_value ? '••••••••••••' : ''; ?>"
               class="regular-text">
        <?php if ( ! empty( $args['description'] ) ) : ?>
            <p class="description"><?php echo esc_html( $args['description'] ); ?></p>
        <?php endif; ?>
        <?php
    }

    public function render_field_checkbox( $args ) {
        $checked = ! empty( $this->get_setting( $args['name'] ) );
        ?>
        <label>
            <input type="checkbox" 
                   name="glc_settings[<?php echo esc_attr( $args['name'] ); ?>]" 
                   value="1"
                   <?php checked( $checked ); ?>>
            <?php echo esc_html( $args['label'] ?? '' ); ?>
        </label>
        <?php
    }

    public function render_field_select( $args ) {
        $value = $this->get_setting( $args['name'] );
        ?>
        <select name="glc_settings[<?php echo esc_attr( $args['name'] ); ?>]">
            <?php foreach ( $args['options'] as $key => $label ) : ?>
                <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $value, $key ); ?>>
                    <?php echo esc_html( $label ); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php
    }

    public function render_field_number( $args ) {
        $value = $this->get_setting( $args['name'] );
        $min = $args['min'] ?? '';
        $max = $args['max'] ?? '';
        ?>
        <input type="number" 
               name="glc_settings[<?php echo esc_attr( $args['name'] ); ?>]" 
               value="<?php echo esc_attr( $value ); ?>"
               min="<?php echo esc_attr( $min ); ?>"
               max="<?php echo esc_attr( $max ); ?>"
               class="small-text">
        <?php if ( ! empty( $args['description'] ) ) : ?>
            <p class="description"><?php echo esc_html( $args['description'] ); ?></p>
        <?php endif; ?>
        <?php
    }

    /** Sanitize settings before saving */
    public function sanitize_settings( $input ) {
        $old_settings = get_option( 'glc_settings', [] );
        $sanitized = [];

        $sanitized['api_base_url'] = esc_url_raw( $input['api_base_url'] ?? '' );
        $sanitized['api_client_id'] = sanitize_text_field( $input['api_client_id'] ?? '' );

        // Only update secret if changed
        if ( isset( $input['api_client_secret'] ) && $input['api_client_secret'] !== '••••••••••••' ) {
            $sanitized['api_client_secret'] = sanitize_text_field( $input['api_client_secret'] );
        } else {
            $sanitized['api_client_secret'] = $old_settings['api_client_secret'] ?? '';
        }

        $sanitized['sync_enabled'] = ! empty( $input['sync_enabled'] );
        $sanitized['sync_interval'] = in_array( $input['sync_interval'] ?? '', [ 'hourly', 'twicedaily', 'daily' ] )
            ? $input['sync_interval']
            : 'hourly';
        $sanitized['days_to_fetch'] = absint( $input['days_to_fetch'] ?? 90 );

        return $sanitized;
    }

    /** Render main settings page */
    public function render_settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $this->settings = get_option( 'glc_settings', [] );
        ?>
        <div class="wrap">
            <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

            <?php settings_errors( 'glc_settings' ); ?>

            <form method="post" action="options.php">
                <?php
                settings_fields( 'glc_settings_group' );
                do_settings_sections( 'glass-legistar' );
                submit_button();
                ?>
            </form>

            <hr>

            <h2><?php esc_html_e( 'Connection Test', 'glass-legistar-connector' ); ?></h2>
            <?php $this->render_connection_test(); ?>
        </div>
        <?php
    }

    /** Render connection test */
    private function render_connection_test() {
        ?>
        <p><?php esc_html_e( 'Test your Legistar API connection.', 'glass-legistar-connector' ); ?></p>
        <button type="button" class="button" id="glc-test-connection">
            <?php echo esc_html__( 'Test Connection', 'glass-legistar-connector' ); ?>
        </button>
        <div id="glc-connection-result" style="margin-top: 10px;"></div>

        <script>
        jQuery(document).ready(function($) {
            $('#glc-test-connection').on('click', function() {
                var $button = $(this);
                var $result = $('#glc-connection-result');

                $button.prop('disabled', true).text('<?php echo esc_js( esc_html__( 'Testing...', 'glass-legistar-connector' ) ); ?>');
                $result.html('');

                $.ajax({
                    url: '<?php echo esc_url( rest_url( 'glass-legistar/v1/test-connection' ) ); ?>',
                    method: 'POST',
                    beforeSend: function(xhr) {
                        xhr.setRequestHeader('X-WP-Nonce', '<?php echo esc_js( wp_create_nonce( 'wp_rest' ) ); ?>');
                    },
                    success: function(response) {
                        if (response.success) {
                            $result.html('<div class="notice notice-success inline"><p>' + response.message + '</p></div>');
                        } else {
                            $result.html('<div class="notice notice-error inline"><p>' + response.message + '</p></div>');
                        }
                    },
                    error: function() {
                        $result.html('<div class="notice notice-error inline"><p><?php echo esc_js( esc_html__( 'Connection test failed', 'glass-legistar-connector' ) ); ?></p></div>');
                    },
                    complete: function() {
                        $button.prop('disabled', false).text('<?php echo esc_js( esc_html__( 'Test Connection', 'glass-legistar-connector' ) ); ?>');
                    }
                });
            });
        });
        </script>
        <?php
    }

    /** Render sync status page */
    public function render_sync_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $connector = \GlassGov\LegistarConnector\Connector::get_instance();
        $sync = $connector->get_sync();
        $stats = $sync->get_sync_stats();
        $settings = $connector->get_settings();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Legistar Sync Status', 'glass-legistar-connector' ); ?></h1>

            <?php settings_errors( 'glc_sync' ); ?>

            <div class="card">
                <h2><?php esc_html_e( 'Current Status', 'glass-legistar-connector' ); ?></h2>
                <table class="widefat striped">
                    <tbody>
                        <tr>
                            <th><?php esc_html_e( 'Automatic Sync', 'glass-legistar-connector' ); ?></th>
                            <td>
                                <?php if ( ! empty( $settings['sync_enabled'] ) ) : ?>
                                    <span style="color: #46b450;">✓ <?php esc_html_e( 'Enabled', 'glass-legistar-connector' ); ?></span>
                                <?php else : ?>
                                    <span style="color: #dc3232;">✗ <?php esc_html_e( 'Disabled', 'glass-legistar-connector' ); ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'Last Sync', 'glass-legistar-connector' ); ?></th>
                            <td>
                                <?php
                                if ( ! empty( $stats['last_sync_time'] ) ) {
                                    echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $stats['last_sync_time'] ) );
                                } else {
                                    esc_html_e( 'Never', 'glass-legistar-connector' );
                                }
                                ?>
                            </td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'Total Events', 'glass-legistar-connector' ); ?></th>
                            <td><?php echo esc_html( number_format_i18n( $stats['total_events'] ?? 0 ) ); ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <?php if ( ! empty( $stats['last_sync_results'] ) ) : ?>
                <div class="card">
                    <h2><?php esc_html_e( 'Last Sync Results', 'glass-legistar-connector' ); ?></h2>
                    <table class="widefat striped">
                        <tbody>
                            <tr>
                                <th><?php esc_html_e( 'Events Fetched', 'glass-legistar-connector' ); ?></th>
                                <td><?php echo esc_html( number_format_i18n( $stats['last_sync_results']['fetched'] ?? 0 ) ); ?></td>
                            </tr>
                            <tr>
                                <th><?php esc_html_e( 'Events Stored', 'glass-legistar-connector' ); ?></th>
                                <td><?php echo esc_html( number_format_i18n( $stats['last_sync_results']['stored'] ?? 0 ) ); ?></td>
                            </tr>
                            <tr>
                                <th><?php esc_html_e( 'Errors', 'glass-legistar-connector' ); ?></th>
                                <td><?php echo esc_html( number_format_i18n( $stats['last_sync_results']['errors'] ?? 0 ) ); ?></td>
                            </tr>
                            <tr>
                                <th><?php esc_html_e( 'Duration', 'glass-legistar-connector' ); ?></th>
                                <td><?php echo esc_html( sprintf( __( '%d seconds', 'glass-legistar-connector' ), $stats['last_sync_results']['duration'] ?? 0 ) ); ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <div class="card">
                <h2><?php esc_html_e( 'Manual Sync', 'glass-legistar-connector' ); ?></h2>
                <p><?php esc_html_e( 'Trigger a manual sync to fetch events immediately.', 'glass-legistar-connector' ); ?></p>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <?php wp_nonce_field( 'glc_manual_sync', 'glc_sync_nonce' ); ?>
                    <input type="hidden" name="action" value="glc_manual_sync">
                    <?php submit_button( __( 'Run Sync Now', 'glass-legistar-connector' ), 'primary', 'submit', false ); ?>
                </form>
            </div>

            <div class="card">
                <h2><?php esc_html_e( 'Legacy Legistar Migration', 'glass-legistar-connector' ); ?></h2>
                <p><?php esc_html_e( 'Migrate events from the legacy legistar_events table into Library Core (wp_lc_*). Safe to re-run.', 'glass-legistar-connector' ); ?></p>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <?php wp_nonce_field( 'glc_migrate_legistar', 'glc_migrate_nonce' ); ?>
                    <input type="hidden" name="action" value="glc_migrate_legistar">
                    <?php submit_button( __( 'Run Migration', 'glass-legistar-connector' ), 'secondary', 'submit', false ); ?>
                </form>
            </div>
        </div>
        <?php
    }

    /** Handle manual sync submission */
    public function handle_manual_sync() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to perform this action.', 'glass-legistar-connector' ) );
        }

        check_admin_referer( 'glc_manual_sync', 'glc_sync_nonce' );

        try {
            $connector = \GlassGov\LegistarConnector\Connector::get_instance();
            $result = $connector->trigger_sync();

            add_settings_error(
                'glc_sync',
                'sync_success',
                sprintf(
                    __( 'Sync completed successfully. Fetched: %d, Stored: %d, Errors: %d', 'glass-legistar-connector' ),
                    $result['fetched'] ?? 0,
                    $result['stored'] ?? 0,
                    $result['errors'] ?? 0
                ),
                'success'
            );

        } catch ( \Exception $e ) {
            add_settings_error(
                'glc_sync',
                'sync_error',
                sprintf( __( 'Sync failed: %s', 'glass-legistar-connector' ), $e->getMessage() ),
                'error'
            );
        }

        set_transient( 'settings_errors', get_settings_errors(), 30 );

        wp_safe_redirect( add_query_arg(
            [ 'page' => 'glass-legistar-sync', 'settings-updated' => 'true' ],
            admin_url( 'admin.php' )
        ) );
        exit;
    }

    /** Handle legacy migration */
    public function handle_migration() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to perform this action.', 'glass-legistar-connector' ) );
        }

        check_admin_referer( 'glc_migrate_legistar', 'glc_migrate_nonce' );

        $results = \GlassGov\LegistarConnector\glc_migrate_legistar_events();

        if ( ! empty( $results['error'] ) ) {
            add_settings_error(
                'glc_migration',
                'migration_error',
                sprintf( __( 'Migration failed: %s', 'glass-legistar-connector' ), $results['error'] ),
                'error'
            );
        } else {
            add_settings_error(
                'glc_migration',
                'migration_success',
                sprintf(
                    __( 'Migration completed. Processed: %d, Stored: %d, Updated: %d, Skipped: %d, Errors: %d', 'glass-legistar-connector' ),
                    $results['processed'] ?? 0,
                    $results['stored'] ?? 0,
                    $results['updated'] ?? 0,
                    $results['skipped'] ?? 0,
                    $results['errors'] ?? 0
                ),
                'success'
            );
        }

        set_transient( 'settings_errors', get_settings_errors(), 30 );

        wp_safe_redirect( add_query_arg(
            [ 'page' => 'glass-legistar-sync', 'settings-updated' => 'true' ],
            admin_url( 'admin.php' )
        ) );
        exit;
    }

    /** Enqueue admin assets */
    public function enqueue_admin_assets( $hook ) {
        if ( strpos( $hook, 'glass-legistar' ) === false ) {
            return;
        }

        wp_enqueue_style( 'glc-admin', GLC_PLUGIN_URL . 'assets/admin.css', [], GLC_VERSION );
    }
}
