<?php
/**
 * GlassGovernment District Lookup - Production Integration
 */

function glass_gov_enqueue_assets() {
    global $post;
    
    if (!is_a($post, 'WP_Post') || !has_shortcode($post->post_content, 'glass_gov_district_lookup')) {
        return;
    }
    
    // Leaflet library
    wp_enqueue_style(
        'leaflet',
        'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css',
        array(),
        '1.9.4'
    );
    
    wp_enqueue_script(
        'leaflet',
        'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js',
        array(),
        '1.9.4',
        true
    );
    
    // Custom styles
    wp_enqueue_style(
        'glass-gov-districts',
        get_template_directory_uri() . '/glass-government/css/district-lookup.css',
        array('leaflet'),
        '2.0.0'
    );
    
    // Production JavaScript
    wp_enqueue_script(
        'glass-gov-districts',
        get_template_directory_uri() . '/glass-government/js/district-lookup-production.js',
        array('leaflet'),
        '2.0.0',
        true
    );
    
    // Configuration via wp_localize_script
    $upload_dir = wp_upload_dir();
    $districts_url = $upload_dir['baseurl'] . '/districts';
    
    wp_localize_script('glass-gov-districts', 'glassGovConfig', array(
        // DOM element IDs (must match your HTML)
        'mapId' => 'district-map',
        'formId' => 'addressForm',
        'inputId' => 'addressInput',
        'buttonId' => 'searchButton',
        'statusId' => 'statusMessage',
        'togglesId' => 'layerToggles',
        'resultsId' => 'resultsPanel',
        'listId' => 'districtList',
        
        // Map configuration
        'defaultCenter' => array(43.0731, -89.4012), // Madison, WI
        'defaultZoom' => 12,
        'maxZoom' => 18,
        
        // Geocoding (REQUIRED for production)
        'geocodeEmail' => get_option('admin_email'), // Use site admin email
        'geocodeUserAgent' => get_bloginfo('name') . '/1.0',
        'geocodeRateLimit' => 1000,
        'geocodeRetryAttempts' => 3,
        
        // Performance
        'fileSizeWarningThreshold' => 5 * 1024 * 1024, // 5MB
        'lazyLoad' => false, // Set true for large datasets
        'enableSpatialIndex' => true,
        'inputDebounceMs' => 300,
        
        // District layers
        'districts' => array(
            array(
                'id' => 'ward',
                'name' => 'City Wards',
                'url' => $districts_url . '/wards.geojson',
                'visible' => true
            ),
            array(
                'id' => 'alder',
                'name' => 'Alder Districts',
                'url' => $districts_url . '/alder.geojson',
                'visible' => true
            ),
            array(
                'id' => 'council',
                'name' => 'City Council Districts',
                'url' => $districts_url . '/council.geojson',
                'visible' => false
            ),
            array(
                'id' => 'school',
                'name' => 'School Districts',
                'url' => $districts_url . '/school.geojson',
                'visible' => false
            ),
            array(
                'id' => 'county',
                'name' => 'County Districts',
                'url' => $districts_url . '/county.geojson',
                'visible' => false
            )
        ),
        
        // Layer colors (WCAG AA compliant)
        'layerColors' => array(
            'ward' => '#dc2626',
            'alder' => '#2563eb',
            'council' => '#16a34a',
            'school' => '#9333ea',
            'county' => '#ea580c',
            'default' => '#64748b'
        ),
        
        // Logging
        'logLevel' => WP_DEBUG ? 'debug' : 'warn',
        
        // WordPress integration flag
        'wpLocalized' => true
    ));
}
add_action('wp_enqueue_scripts', 'glass_gov_enqueue_assets');

/**
 * Shortcode function
 */
function glass_gov_district_lookup_shortcode($atts) {
    $atts = shortcode_atts(array(
        'height' => '600px'
    ), $atts);
    
    // Include the HTML markup
    ob_start();
    include get_template_directory() . '/glass-government/templates/district-lookup-markup.php';
    return ob_get_clean();
}
add_shortcode('glass_gov_district_lookup', 'glass_gov_district_lookup_shortcode');

/**
 * Initialize the lookup on page load
 */
function glass_gov_init_script() {
    if (!has_shortcode(get_post()->post_content, 'glass_gov_district_lookup')) {
        return;
    }
    ?>
    
    document.addEventListener('DOMContentLoaded', function() {
        if (typeof DistrictLookup === 'undefined') {
            console.error('GlassGovernment: DistrictLookup class not found');
            return;
        }
        
        if (typeof glassGovConfig === 'undefined') {
            console.error('GlassGovernment: Configuration not found');
            return;
        }
        
        // Initialize with WordPress-provided config
        window.glassGovLookup = new DistrictLookup(glassGovConfig);
        
        // Optional: Custom callback when districts are found
        // This is handled via the config object, but you can also
        // listen to custom events if needed
    });
    
    <?php
}
add_action('wp_footer', 'glass_gov_init_script');
?>