<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Plugin Name: Glass Government
 * Plugin URI: https://github.com/glassgovernment/glass-government
 * Description: Civic transparency tools for local government data lookup and display.
 * Version: 2.2.0
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Author: Glass Government
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: glass-government
 * Domain Path: /languages
 *
 * @package GlassGovernment
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Plugin constants
define('GLASS_GOV_VERSION', '2.2.0');
define('GLASS_GOV_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('GLASS_GOV_PLUGIN_URL', plugin_dir_url(__FILE__));
define('GLASS_GOV_TEMPLATES_DIR', GLASS_GOV_PLUGIN_DIR . 'templates/');
define('GLASS_GOV_ASSETS_DIR', GLASS_GOV_PLUGIN_DIR . 'assets/');
define('GLASS_GOV_ASSETS_URL', GLASS_GOV_PLUGIN_URL . 'assets/');

/**
 * Main plugin class
 */
if ( ! class_exists('Glass_Government') ) {
class Glass_Government {
    /**
     * Singleton instance
     *
     * @var Glass_Government|null
     */
    private static ?Glass_Government $instance = null;

    /**
     * Get singleton instance
     *
     * @return Glass_Government
     */
    public static function get_instance(): Glass_Government {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor - initialize hooks
     */
    private function __construct() {
        add_action('init', array($this, 'load_textdomain'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('admin_init', array($this, 'register_settings'));
        add_filter('template_include', array($this, 'load_template'));
        add_shortcode('glass_gov_district_lookup', array($this, 'render_shortcode'));
    }

    /**
     * Load plugin text domain for translations
     */
    public function load_textdomain(): void {
        load_plugin_textdomain(
            'glass-government',
            false,
            dirname(plugin_basename(__FILE__)) . '/languages'
        );
    }

    /**
     * Enqueue frontend styles and scripts
     */
    public function enqueue_assets(): void {
        // Only load on pages with our content
        if (!$this->should_load_assets()) {
            return;
        }

        // Leaflet CSS
        wp_enqueue_style(
            'leaflet',
            GLASS_GOV_PLUGIN_URL . 'assets/leaflet/leaflet.css',
            array(),
            '1.9.4'
        );

        // Plugin CSS
        wp_enqueue_style(
            'glass-government',
            GLASS_GOV_ASSETS_URL . 'css/district-lookup.css',
            array('leaflet'),
            GLASS_GOV_VERSION
        );

        // Leaflet JS
        wp_enqueue_script(
            'leaflet',
            GLASS_GOV_PLUGIN_URL . 'assets/leaflet/leaflet.js',
            array(),
            '1.9.4',
            true
        );

        // Plugin JS
        wp_enqueue_script(
            'glass-government',
            GLASS_GOV_ASSETS_URL . 'js/district-lookup.js',
            array('leaflet'),
            GLASS_GOV_VERSION,
            true
        );


        // Address autocomplete
        wp_enqueue_script(
            'glass-government-autocomplete',
            GLASS_GOV_ASSETS_URL . 'js/address-autocomplete.js',
            array('glass-government'),
            GLASS_GOV_VERSION,
            true
        );

        // Localize script with config and translations
        wp_localize_script('glass-government', 'glassGovData', $this->get_localized_data());

        // Bootstrap: instantiate DistrictLookup + AddressAutocomplete using localized config
        // Attach after autocomplete so both classes are loaded.
        wp_add_inline_script('glass-government-autocomplete', $this->get_bootstrap_inline_js(), 'after');
    }

    /**
     * Inline bootstrap JS to instantiate the app from localized data.
     *
     * @return string
     */
    private function get_bootstrap_inline_js(): string {
        return <<<JS
(function() {
  'use strict';

  function init() {
    if (typeof window.glassGovData === 'undefined') return;
    if (typeof window.DistrictLookup === 'undefined') return;

    var cfg = window.glassGovData.config || {};
    cfg.districts = window.glassGovData.districts || [];

    try {
      window.glassGovLookup = new window.DistrictLookup(cfg);
    } catch (e) {
      console.error('[Glass Government] Failed to initialize DistrictLookup', e);
    }

    // Optional autocomplete
    if (typeof window.AddressAutocomplete !== 'undefined') {
      try {
        window.glassGovAutocomplete = new window.AddressAutocomplete({ inputId: (cfg.inputId || 'addressInput') });
      } catch (e2) {
        console.warn('[Glass Government] Autocomplete init failed', e2);
      }
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
JS;
    }

    /**
     * Check if assets should be loaded on current page
     *
     * @return bool
     */
    private function should_load_assets(): bool {
        // Load on district lookup page
        if (is_page() && get_page_template_slug() === 'district-lookup.php') {
            return true;
        }

        // Load if shortcode is present
        global $post;
        if ($post && has_shortcode($post->post_content, 'glass_gov_district_lookup')) {
            return true;
        }

        // Allow filtering
        return apply_filters('glass_gov_should_load_assets', false);
    }

    /**
     * Get localized data for JavaScript
     *
     * @return array<string, mixed>
     */
    private function get_localized_data(): array {
        return array(
            'ajaxUrl'   => admin_url('admin-ajax.php'),
            'nonce'     => wp_create_nonce('glass_gov_lookup'),
            'config'    => array(
                'mapId'          => 'glass-gov-map',
                'defaultCenter'  => array(
                    (float) get_option('glass_gov_map_lat', 43.0731),
                    (float) get_option('glass_gov_map_lng', -89.4012),
                ),
                'defaultZoom'    => (int) get_option('glass_gov_map_zoom', 12),
                'geocodeEmail'   => get_option('glass_gov_geocode_email', ''),
                'logLevel'       => defined('WP_DEBUG') && WP_DEBUG ? 'debug' : 'warn',
                'wpLocalized'    => true,
            ),
            'districts' => $this->get_district_configs(),
            'i18n'      => array(
                'loading'       => __('Loading...', 'glass-government'),
                'error'         => __('An error occurred.', 'glass-government'),
                'noResults'     => __('No districts found.', 'glass-government'),
                'verified'      => __('Verified', 'glass-government'),
                'hashMismatch'  => __('Hash mismatch detected', 'glass-government'),
                'rateLimit'     => __('Please wait before searching again.', 'glass-government'),
                'addressNotFound' => __('Address not found. Please check spelling.', 'glass-government'),
            ),
        );
    }

    /**
     * JavaScript bootstrapper.
     *
     * The frontend JS shipped with this plugin exposes classes (DistrictLookup
     * and AddressAutocomplete) but does not auto-initialize. This keeps the JS
     * usable in other contexts while still providing a turnkey WP experience.
     */
    private function get_bootstrap_inline_js(): string {
        return "(function(){\n" .
            "  function safeGet(path, fallback){\n" .
            "    try { return path.reduce(function(o,k){ return (o && o[k] !== undefined) ? o[k] : undefined; }, window) ?? fallback; }\n" .
            "    catch(e){ return fallback; }\n" .
            "  }\n" .
            "  document.addEventListener('DOMContentLoaded', function(){\n" .
            "    var data = window.glassGovData || {};\n" .
            "    if (!window.DistrictLookup) { console.error('[GlassGov] DistrictLookup if ( ! class_exists('missing') ) {
class missing'); return; }\n" .
            "    var cfg = Object.assign({}, (data.config || {}), { districts: (data.districts || []) });\n" .
            "    try { window.glassGovLookup = new window.DistrictLookup(cfg); }\n" .
            "    catch(e){ console.error('[GlassGov] Failed to init DistrictLookup', e); return; }\n" .
            "\n" .
            "    if (!window.AddressAutocomplete) { return; }\n" .
            "    try {\n" .
            "      var center = (data.config && data.config.defaultCenter) ? data.config.defaultCenter : [43.0731, -89.4012];\n" .
            "      window.glassGovAutocomplete = new window.AddressAutocomplete({\n" .
            "        inputId: 'addressInput',\n" .
            "        biasLat: Array.isArray(center) ? center[0] : 43.0731,\n" .
            "        biasLon: Array.isArray(center) ? center[1] : -89.4012,\n" .
            "        onSelect: function(){\n" .
            "          var btn = document.getElementById('searchButton');\n" .
            "          if (btn && !btn.disabled) { btn.click(); }\n" .
            "        }\n" .
            "      });\n" .
            "    } catch(e){ console.warn('[GlassGov] Autocomplete init failed', e); }\n" .
            "  });\n" .
            "})();";
    }

    /**
     * Get district layer configurations
     *
     * @return array<int, array<string, mixed>>
     */
    private function get_district_configs(): array {
        $districts = array();

        // Get districts from option or filter
        $raw_districts = get_option('glass_gov_districts', array());
        $raw_districts = apply_filters('glass_gov_district_configs', $raw_districts);

        foreach ($raw_districts as $district) {
            if (!isset($district['id'], $district['name'], $district['url'])) {
                continue;
            }

            $districts[] = array(
                'id'      => sanitize_key($district['id']),
                'name'    => sanitize_text_field($district['name']),
                'url'     => esc_url($district['url']),
                'visible' => isset($district['visible']) ? (bool) $district['visible'] : true,
            );
        }

        return $districts;
    }

    /**
     * Register plugin settings
     */
    public function register_settings(): void {
        register_setting('glass_gov_settings', 'glass_gov_map_lat', array(
            'type'              => 'number',
            'default'           => 43.0731,
            'sanitize_callback' => 'floatval',
        ));

        register_setting('glass_gov_settings', 'glass_gov_map_lng', array(
            'type'              => 'number',
            'default'           => -89.4012,
            'sanitize_callback' => 'floatval',
        ));

        register_setting('glass_gov_settings', 'glass_gov_map_zoom', array(
            'type'              => 'integer',
            'default'           => 12,
            'sanitize_callback' => 'absint',
        ));

        register_setting('glass_gov_settings', 'glass_gov_geocode_email', array(
            'type'              => 'string',
            'default'           => '',
            'sanitize_callback' => 'sanitize_email',
        ));

        register_setting('glass_gov_settings', 'glass_gov_districts', array(
            'type'              => 'array',
            'default'           => array(),
            'sanitize_callback' => array($this, 'sanitize_districts'),
        ));
    }

    /**
     * Sanitize district configuration array
     *
     * @param mixed $districts Raw districts input
     * @return array<int, array<string, mixed>>
     */
    public function sanitize_districts($districts): array {
        if (!is_array($districts)) {
            return array();
        }

        $sanitized = array();
        foreach ($districts as $district) {
            if (!is_array($district)) {
                continue;
            }

            $sanitized[] = array(
                'id'      => isset($district['id']) ? sanitize_key($district['id']) : '',
                'name'    => isset($district['name']) ? sanitize_text_field($district['name']) : '',
                'url'     => isset($district['url']) ? esc_url_raw($district['url']) : '',
                'visible' => isset($district['visible']) ? (bool) $district['visible'] : true,
            );
        }

        return array_filter($sanitized, function ($d) {
            return !empty($d['id']) && !empty($d['url']);
        });
    }

    /**
     * Load custom page template
     *
     * @param string $template Current template path
     * @return string
     */
    public function load_template(string $template): string {
        if (is_page() && get_page_template_slug() === 'district-lookup.php') {
            $custom_template = GLASS_GOV_TEMPLATES_DIR . 'district-lookup.php';
            if (file_exists($custom_template)) {
                return $custom_template;
            }
        }
        return $template;
    }

    /**
     * Render shortcode for embedding district lookup
     *
     * @param array<string, string> $atts Shortcode attributes
     * @return string
     */
    public function render_shortcode($atts): string {
        $atts = shortcode_atts(array(
            'show_data_tabs' => 'true',
        ), $atts, 'glass_gov_district_lookup');

        ob_start();

        // Force asset loading for shortcode
        add_filter('glass_gov_should_load_assets', '__return_true');

        // Include template
        include GLASS_GOV_TEMPLATES_DIR . 'district-lookup.php';

        return ob_get_clean();
    }
}

// -----------------------------------------------------------------------------
// Helper Functions
// -----------------------------------------------------------------------------

/**
 * Get districts for the current lookup
 *
 * This function is called by the template to retrieve district data.
 * Override via the 'glass_gov_districts' filter.
 *
 * @return array<int, array<string, mixed>>
 */
function glass_gov_get_districts(): array {
    $plugin = Glass_Government::get_instance();

    // Get from transient cache first
    $cached = get_transient('glass_gov_districts_cache');
    if (false !== $cached) {
        return $cached;
    }

    // Get fresh data
    $districts = apply_filters('glass_gov_load_districts', array());

    // Cache for 1 hour
    set_transient('glass_gov_districts_cache', $districts, HOUR_IN_SECONDS);

    return $districts;
}

/**
 * Get records for a specific district
 *
 * @param string $district_id District identifier
 * @param string $source      Data source (legistar, muckrock, datagov)
 * @return array<int, array<string, mixed>>
 */
function glass_gov_get_district_records(string $district_id, string $source = ''): array {
    $records = apply_filters('glass_gov_get_records', array(), $district_id, $source);

    // Validate each record has required fields
    return array_filter($records, function ($record) {
        return isset($record['id'], $record['title'], $record['source']);
    });
}

/**
 * Verify record hash integrity
 *
 * @param array<string, mixed> $record Record data
 * @return bool True if hash matches
 */
function glass_gov_verify_hash(array $record): bool {
    if (!isset($record['hash'], $record['data'])) {
        return false;
    }

    $computed = hash('sha256', json_encode($record['data']));
    return hash_equals($record['hash'], $computed);
}

// -----------------------------------------------------------------------------
// Initialization
// -----------------------------------------------------------------------------

/**
 * Initialize the plugin
 */
function glass_gov_init(): void {
    Glass_Government::get_instance();
}
add_action('plugins_loaded', 'glass_gov_init');

/**
 * Activation hook
 */
function glass_gov_activate(): void {
    // Set default options
    add_option('glass_gov_map_lat', 43.0731);
    add_option('glass_gov_map_lng', -89.4012);
    add_option('glass_gov_map_zoom', 12);
    // Default sample layers (can be overwritten in wp-admin / via filters).
    add_option('glass_gov_districts', array(
        array(
            'id'      => 'alder',
            'name'    => 'Madison Alders',
            'url'     => GLASS_GOV_ASSETS_URL . 'geojson/alder.geojson',
            'visible' => true,
        ),
        array(
            'id'      => 'assembly',
            'name'    => 'WI State Assembly',
            'url'     => GLASS_GOV_ASSETS_URL . 'geojson/assembly.geojson',
            'visible' => true,
        ),
        array(
            'id'      => 'senate',
            'name'    => 'WI State Senate',
            'url'     => GLASS_GOV_ASSETS_URL . 'geojson/senate.geojson',
            'visible' => true,
        ),
    ));

    // Flush rewrite rules
    flush_rewrite_rules();
}
register_activation_hook(__FILE__, 'glass_gov_activate');

/**
 * Deactivation hook
 */
function glass_gov_deactivate(): void {
    // Clear transients
    delete_transient('glass_gov_districts_cache');

    // Flush rewrite rules
    flush_rewrite_rules();
}
register_deactivation_hook(__FILE__, 'glass_gov_deactivate');

}

}
