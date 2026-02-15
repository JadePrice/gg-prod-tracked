<?php
/**
 * Glass Government – Glassy Brutalist Child Theme
 *
 * @package GlassGovernment
 * @since 2.0.0
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Constants
 */
define('GLASS_THEME_VERSION', '2.0.0');
define('GLASS_THEME_DIR', get_stylesheet_directory());
define('GLASS_THEME_URI', get_stylesheet_directory_uri());

/**
 * Theme setup
 */
function glass_theme_setup(): void {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('responsive-embeds');
    add_theme_support('custom-logo');
    add_theme_support('align-wide');
    add_theme_support('editor-styles');

    add_theme_support('html5', [
        'search-form',
        'comment-form',
        'comment-list',
        'gallery',
        'caption',
        'script',
        'style',
    ]);

    register_nav_menus([
        'primary' => __('Primary Navigation', 'kadence-child-glass'),
        'footer'  => __('Footer Navigation', 'kadence-child-glass'),
    ]);
}
add_action('after_setup_theme', 'glass_theme_setup');

/**
 * Enqueue styles
 */
function glass_enqueue_styles(): void {
    // Parent theme
    wp_enqueue_style(
        'kadence-style',
        get_template_directory_uri() . '/style.css',
        [],
        wp_get_theme()->parent()?->get('Version') ?: null
    );

    // Child theme
    $child_css = GLASS_THEME_DIR . '/style.css';
    wp_enqueue_style(
        'glass-style',
        GLASS_THEME_URI . '/style.css',
        ['kadence-style'],
        file_exists($child_css) ? filemtime($child_css) : GLASS_THEME_VERSION
    );
}
add_action('wp_enqueue_scripts', 'glass_enqueue_styles');

/**
 * Enqueue scripts
 */
function glass_enqueue_scripts(): void {
    $scripts = [
        'glass-navigation'     => '/assets/js/navigation.js',
        'glass-mobile-menu'   => '/assets/js/mobile-menu.js',
        'glass-accessibility' => '/assets/js/accessibility.js',
    ];

    foreach ($scripts as $handle => $rel_path) {
        $path = GLASS_THEME_DIR . $rel_path;
        if (file_exists($path)) {
            wp_enqueue_script(
                $handle,
                GLASS_THEME_URI . $rel_path,
                [],
                filemtime($path),
                true
            );
        }
    }
}
add_action('wp_enqueue_scripts', 'glass_enqueue_scripts');

/**
 * Security hardening
 */
remove_action('wp_head', 'wp_generator');
remove_action('wp_head', 'wlwmanifest_link');
remove_action('wp_head', 'rsd_link');
remove_action('wp_head', 'wp_shortlink_wp_head');

function glass_send_security_headers(): void {
    if (!is_admin()) {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
    }
}
add_action('send_headers', 'glass_send_security_headers');

/**
 * Includes
 */
$includes = [
    'breadcrumbs.php',
    'card-templates.php',
    'accessibility.php',
    'class-mega-menu.php',
];

foreach ($includes as $file) {
    $path = GLASS_THEME_DIR . '/includes/' . $file;
    if (file_exists($path)) {
        require_once $path;
    }
}

/**
 * TEC template overrides
 */
function glass_tec_template_paths(array $paths): array {
    array_unshift($paths, GLASS_THEME_DIR . '/tribe/events/');
    return $paths;
}
add_filter('tribe_events_template_paths', 'glass_tec_template_paths');

/**
 * Body classes
 */
function glass_body_classes(array $classes): array {
    if (is_front_page()) {
        $classes[] = 'home-page';
    }
    if (function_exists('tribe_is_event_query') && tribe_is_event_query()) {
        $classes[] = 'events-page';
    }
    if (is_user_logged_in()) {
        $classes[] = 'user-logged-in';
    }
    return $classes;
}
add_filter('body_class', 'glass_body_classes');

/**
 * SVG uploads (admins only)
 */
function glass_allow_svg_upload(array $mimes): array {
    if (current_user_can('administrator')) {
        $mimes['svg']  = 'image/svg+xml';
        $mimes['svgz'] = 'image/svg+xml';
    }
    return $mimes;
}
add_filter('upload_mimes', 'glass_allow_svg_upload');

/**
 * Disable theme/plugin editor
 */
if (!defined('DISALLOW_FILE_EDIT')) {
    define('DISALLOW_FILE_EDIT', true);
}

/**
 * Excerpts
 */
add_filter('excerpt_length', fn () => 30);
add_filter('excerpt_more', fn () => '…');

/**
 * GlassGovernment District Lookup v2.1
 */

// Enqueue assets
function glass_gov_enqueue_assets() {
    global $post;

    if (!is_a($post, 'WP_Post') || !has_shortcode($post->post_content, 'glass_gov_district_lookup')) {
        return;
    }

    // Leaflet library
    wp_enqueue_style('leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', [], '1.9.4');
    wp_enqueue_script('leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', [], '1.9.4', true);

    // District Lookup CSS & JS
    wp_enqueue_style(
        'glass-gov-districts',
        get_template_directory_uri() . '/css/district-lookup-v2.1.css',
        ['leaflet'],
        '2.1.0'
    );

    wp_enqueue_script(
        'glass-gov-districts',
        get_template_directory_uri() . '/js/district-lookup-v2.1.js',
        ['leaflet'],
        '2.1.0',
        true
    );

    // Configuration
    $upload_dir = wp_upload_dir();
    $districts_url = $upload_dir['baseurl'] . '/districts';

    wp_localize_script('glass-gov-districts', 'glassGovConfig', [
        'geocodeEmail' => get_option('admin_email'),
        'defaultCenter' => [43.0731, -89.4012], // Adjust to your city
        'defaultZoom' => 12,
        'districts' => [
            ['id' => 'ward', 'name' => 'City Wards', 'url' => $districts_url . '/wards.geojson', 'visible' => true],
            ['id' => 'alder', 'name' => 'Alder Districts', 'url' => $districts_url . '/alder.geojson', 'visible' => true],
            ['id' => 'supervisor', 'name' => 'Supervisor Districts', 'url' => $districts_url . '/supervisor.geojson', 'visible' => false],
            ['id' => 'assembly', 'name' => 'Assembly Districts', 'url' => $districts_url . '/assembly.geojson', 'visible' => false],
            ['id' => 'senate', 'name' => 'Senate Districts', 'url' => $districts_url . '/senate.geojson', 'visible' => false],
        ],
        'layerColors' => [
            'ward' => '#dc2626',
            'alder' => '#2563eb',
            'supervisor' => '#16a34a',
            'assembly' => '#9333ea',
            'senate' => '#ea580c',
        ],
        'enableSpatialIndex' => true,
        'lazyLoad' => false,
        'logLevel' => WP_DEBUG ? 'debug' : 'warn',
    ]);
}
add_action('wp_enqueue_scripts', 'glass_gov_enqueue_assets');

// Shortcode function
function glass_gov_district_lookup_shortcode($atts) {
    ob_start();
    include get_template_directory() . '/templates/district-lookup.php';
    return ob_get_clean();
}
add_shortcode('glass_gov_district_lookup', 'glass_gov_district_lookup_shortcode');

// Initialize script
function glass_gov_init_script() {
    global $post;

    if (!is_a($post, 'WP_Post') || !has_shortcode($post->post_content, 'glass_gov_district_lookup')) {
        return;
    }
    ?>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        if (typeof DistrictLookup === 'undefined') {
            console.error('GlassGovernment: DistrictLookup class not found');
            return;
        }
        if (typeof glassGovConfig === 'undefined') {
            console.error('GlassGovernment: Configuration not found');
            return;
        }
        window.glassGovLookup = new DistrictLookup(glassGovConfig);
    });
    </script>
    <?php
}
add_action('wp_footer', 'glass_gov_init_script');

/**
 * Transparency slider (site-wide, footer).
 */
function glass_transparency_slider_footer(): void {
    ?>
    <div id="transparency-control" aria-live="polite">
        <label for="transparency-range">Glass transparency</label>
        <input
            id="transparency-range"
            type="range"
            min="0.05"
            max="0.6"
            step="0.01"
            value="0.18"
        />
    </div>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        var root = document.documentElement;
        var slider = document.getElementById('transparency-range');
        if (!slider) {
            return;
        }
        var getOpacity = function() {
            var val = getComputedStyle(root).getPropertyValue('--glass-opacity');
            var parsed = parseFloat(val);
            return Number.isFinite(parsed) ? parsed : 0.18;
        };
        slider.value = getOpacity().toFixed(2);
        slider.addEventListener('input', function() {
            var alpha = parseFloat(slider.value);
            if (!Number.isFinite(alpha)) {
                return;
            }
            root.style.setProperty('--glass-opacity', alpha.toString());
        });
    });
    </script>
    <?php
}
add_action('wp_footer', 'glass_transparency_slider_footer');
