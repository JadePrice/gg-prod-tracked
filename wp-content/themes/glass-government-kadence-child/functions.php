<?php
/**
 * Glass Government Kadence Child Theme functions
 *
 * This file enqueues the parent and child stylesheets, registers the
 * district lookup shortcode, loads the component assets and configuration,
 * and initialises the lookup via an inline script.  The child theme keeps
 * all Glass Government functionality outside of the parent theme directory
 * so updates to Kadence will not clobber the custom code.
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Enqueue parent and child theme styles.
 *
 * We enqueue the parent theme’s stylesheet first, followed by the child
 * theme’s stylesheet.  The version number for the child stylesheet is
 * derived from its file modified time to help with cache busting.
 */
add_action( 'wp_enqueue_scripts', function() {
    // Load the parent theme stylesheet from the Kadence theme directory.
    $parent_handle = 'kadence-style';
    wp_enqueue_style( $parent_handle, get_template_directory_uri() . '/style.css', [], wp_get_theme( 'kadence' )->get( 'Version' ) );

    // Load the child theme stylesheet, dependent on the parent stylesheet.
    $child_handle = 'glass-government-kadence-child-style';
    $child_style_path = get_stylesheet_directory() . '/style.css';
    $child_version    = file_exists( $child_style_path ) ? filemtime( $child_style_path ) : null;
    wp_enqueue_style( $child_handle, get_stylesheet_directory_uri() . '/style.css', [ $parent_handle ], $child_version );
});

/**
 * Enqueue Leaflet and district lookup assets when the shortcode is present.
 *
 * The district lookup component uses Leaflet for mapping and custom CSS/JS
 * shipped with the child theme.  We only enqueue these assets on pages
 * containing the [glass_gov_district_lookup] shortcode to avoid
 * unnecessary bloat elsewhere.
 */
function glass_government_enqueue_assets() {
    global $post;

    // Bail early if there is no post object or the shortcode isn't present.
    if ( ! is_a( $post, 'WP_Post' ) || ! has_shortcode( $post->post_content, 'glass_gov_district_lookup' ) ) {
        return;
    }

    // Leaflet CSS and JS from CDN.  These provide the interactive map.
    wp_enqueue_style( 'leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', [], '1.9.4' );
    wp_enqueue_script( 'leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', [], '1.9.4', true );

    // District lookup CSS and JS from the child theme assets directory.
    wp_enqueue_style( 'glass-gov-districts', get_stylesheet_directory_uri() . '/assets/css/district-lookup.css', [ 'leaflet' ], '2.1.0' );
    wp_enqueue_script( 'glass-gov-districts', get_stylesheet_directory_uri() . '/assets/js/district-lookup.js', [ 'leaflet' ], '2.1.0', true );

    // Build the configuration object for the script.  The districts data is served
    // from the uploads directory so site administrators can manage it without
    // editing code.  You may adjust defaultCenter/defaultZoom here.
    $upload_dir   = wp_upload_dir();
    $districts_url = trailingslashit( $upload_dir['baseurl'] ) . 'districts';

    $config = [
        'geocodeEmail'   => get_option( 'admin_email' ),
        'defaultCenter'  => [ 43.0731, -89.4012 ], // Madison, WI
        'defaultZoom'    => 12,
        'districts'      => [
            [
                'id'      => 'ward',
                'name'    => 'City Wards',
                'url'     => $districts_url . '/ward.geojson',
                'visible' => true,
            ],
            [
                'id'      => 'alder',
                'name'    => 'Alder Districts',
                'url'     => $districts_url . '/alder.geojson',
                'visible' => true,
            ],
            [
                'id'      => 'assembly',
                'name'    => 'Assembly Districts',
                'url'     => $districts_url . '/assembly.geojson',
                'visible' => false,
            ],
            [
                'id'      => 'senate',
                'name'    => 'Senate Districts',
                'url'     => $districts_url . '/senate.geojson',
                'visible' => false,
            ],
            [
                'id'      => 'supervisor',
                'name'    => 'Supervisor Districts',
                'url'     => $districts_url . '/supervisor.geojson',
                'visible' => false,
            ],
        ],
        'layerColors'    => [
            'ward'       => '#dc2626',
            'alder'      => '#2563eb',
            'council'    => '#16a34a',
            'school'     => '#9333ea',
            'county'     => '#ea580c',
        ],
        'enableSpatialIndex' => true,
        'lazyLoad'           => false,
        'logLevel'           => WP_DEBUG ? 'debug' : 'warn',
    ];

    wp_localize_script( 'glass-gov-districts', 'glassGovConfig', $config );

    // Initialise the DistrictLookup when scripts have loaded.  We use
    // wp_add_inline_script rather than printing directly in the footer.
    $init = <<<'JS'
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
JS;
    wp_add_inline_script( 'glass-gov-districts', $init );
}
add_action( 'wp_enqueue_scripts', 'glass_government_enqueue_assets' );

/**
 * Shortcode callback for [glass_gov_district_lookup].
 *
 * This simply loads the district lookup template from the child theme.
 * Output buffering is used to capture the template contents.
 *
 * @param array $atts Shortcode attributes (unused).
 * @return string
 */
function glass_government_district_lookup_shortcode( $atts ) {
    ob_start();
    $template = get_stylesheet_directory() . '/template/district-lookup.php';
    if ( file_exists( $template ) ) {
        include $template;
    }
    return ob_get_clean();
}
add_shortcode( 'glass_gov_district_lookup', 'glass_government_district_lookup_shortcode' );