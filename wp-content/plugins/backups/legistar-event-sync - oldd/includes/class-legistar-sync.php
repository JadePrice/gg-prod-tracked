<?php
/**
 * Main Plugin Class
 *
 * @package Legistar_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Main Legistar_Sync class
 */
class Legistar_Sync {
    
    /**
     * Single instance of the class
     *
     * @var Legistar_Sync
     */
    private static $instance = null;
    
    /**
     * Logger instance
     *
     * @var Legistar_Sync_Logger
     */
    public $logger;
    
    /**
     * Admin menu instance
     *
     * @var Legistar_Sync_Admin_Menu
     */
    public $admin_menu;
    
    /**
     * AJAX handler instance
     *
     * @var Legistar_Sync_Ajax_Handler
     */
    public $ajax_handler;
    
    /**
     * TEC compatibility checker
     *
     * @var Legistar_Sync_TEC_Compatibility
     */
    public $tec_compatibility;
    
    /**
     * Get singleton instance
     *
     * @return Legistar_Sync
     */
    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        // Initialize logger first
        $this->logger = new Legistar_Sync_Logger();
        
        // Initialize TEC compatibility checker
        $this->tec_compatibility = new Legistar_Sync_TEC_Compatibility();
    }
    
    /**
     * Run the plugin
     */
    public function run() {
        // Admin hooks
        if ( is_admin() ) {
            $this->init_admin();
        }
        
        // Frontend hooks
        $this->init_frontend();
        
        // Common hooks
        $this->init_common();
        
        $this->logger->log( 'Plugin initialized', 'info' );
    }
    
    /**
     * Initialize admin-specific functionality
     */
    private function init_admin() {
        // Admin menu
        $this->admin_menu = new Legistar_Sync_Admin_Menu();
        add_action( 'admin_menu', [ $this->admin_menu, 'register_menu' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
        
        // AJAX handlers
        $this->ajax_handler = new Legistar_Sync_Ajax_Handler();
        $this->ajax_handler->register_handlers();
    }
    
    /**
     * Initialize frontend-specific functionality
     */
    private function init_frontend() {
        // Shortcodes
        add_shortcode( 'legistar_events', [ $this, 'render_events_shortcode' ] );
        
        // Frontend assets
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_public_assets' ] );
    }
    
    /**
     * Initialize common functionality (both admin and frontend)
     */
    private function init_common() {
        // Custom taxonomies (only if TEC is active)
        if ( $this->tec_compatibility->is_tec_active() ) {
            $taxonomies = new Legistar_Sync_TEC_Taxonomies();
            add_action( 'init', [ $taxonomies, 'register_taxonomies' ] );
        }
        
        // Cron hooks
        add_action( 'legistar_daily_sync', [ $this, 'perform_scheduled_sync' ] );
    }
    
    /**
     * Enqueue admin assets
     *
     * @param string $hook Current admin page hook
     */
    public function enqueue_admin_assets( $hook ) {
        // Only load on our admin pages
        if ( strpos( $hook, 'legistar-sync' ) === false ) {
            return;
        }
        
        // Admin CSS
        wp_enqueue_style(
            'legistar-sync-admin',
            LEGISTAR_SYNC_PLUGIN_URL . 'assets/css/admin.css',
            [],
            LEGISTAR_SYNC_VERSION
        );
        
        // Chart.js for statistics
        wp_enqueue_script(
            'chartjs',
            'https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js',
            [],
            '4.4.0',
            true
        );
        
        // Admin JS
        wp_enqueue_script(
            'legistar-sync-admin',
            LEGISTAR_SYNC_PLUGIN_URL . 'assets/js/admin.js',
            [ 'jquery', 'chartjs' ],
            LEGISTAR_SYNC_VERSION,
            true
        );
        
        // Localize script with AJAX URL and nonces
        wp_localize_script(
            'legistar-sync-admin',
            'legistarSync',
            [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonces' => [
                    'test_api' => wp_create_nonce( 'legistar_test_api' ),
                    'clear_cache' => wp_create_nonce( 'legistar_clear_cache' ),
                    'force_sync' => wp_create_nonce( 'legistar_force_sync' ),
                    'validate_format' => wp_create_nonce( 'legistar_validate_format' ),
                    'debug' => wp_create_nonce( 'legistar_debug' ),
                    'repair' => wp_create_nonce( 'legistar_repair' ),
                ],
                'i18n' => [
                    'confirmSync' => __( 'Force sync now? This may take several minutes.', 'legistar-sync' ),
                    'confirmClear' => __( 'Clear all sync cache, statistics, and debug logs?', 'legistar-sync' ),
                    'confirmRepair' => __( 'Repair all Legistar events? This will fix missing TEC table entries and correct meta data.', 'legistar-sync' ),
                ],
            ]
        );
    }
    
    /**
     * Enqueue public assets
     */
    public function enqueue_public_assets() {
        // Only load if shortcode is present
        global $post;
        if ( ! is_a( $post, 'WP_Post' ) || ! has_shortcode( $post->post_content, 'legistar_events' ) ) {
            return;
        }
        
        wp_enqueue_style(
            'legistar-sync-public',
            LEGISTAR_SYNC_PLUGIN_URL . 'assets/css/public.css',
            [],
            LEGISTAR_SYNC_VERSION
        );
    }
    
    /**
     * Render events shortcode
     *
     * @param array $atts Shortcode attributes
     * @return string Rendered shortcode output
     */
    public function render_events_shortcode( $atts ) {
        if ( ! $this->tec_compatibility->is_tec_active() ) {
            return '<div class="legistar-error"><p>' . 
                   esc_html__( 'The Events Calendar is required to display events.', 'legistar-sync' ) . 
                   '</p></div>';
        }
        
        // Load shortcode handler
        require_once LEGISTAR_SYNC_INCLUDES_DIR . 'class-shortcode-handler.php';
        $shortcode_handler = new Legistar_Sync_Shortcode_Handler();
        
        return $shortcode_handler->render( $atts );
    }
    
    /**
     * Perform scheduled sync via cron
     */
    public function perform_scheduled_sync() {
        $this->logger->log( 'Starting scheduled sync', 'info' );
        
        // Load sync manager
        $sync_manager = new Legistar_Sync_Sync_Manager();
        $results = $sync_manager->perform_full_sync();
        
        $this->logger->log( 'Scheduled sync completed', 'success', $results );
    }
    
    /**
     * Get plugin version
     *
     * @return string
     */
    public function get_version() {
        return LEGISTAR_SYNC_VERSION;
    }
}