# GlassGovernment District Lookup - Production Usage Guide

## Quick Start

### 1. WordPress Shortcode Integration

**File: `functions.php` or custom plugin**

```php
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
        
        // Initialize with WordPress-provided config
        window.glassGovLookup = new DistrictLookup(glassGovConfig);
        
        // Optional: Custom callback when districts are found
        // This is handled via the config object, but you can also
        // listen to custom events if needed
    });
    </script>
    <?php
}
add_action('wp_footer', 'glass_gov_init_script');
```

### 2. Advanced: Custom Callbacks

```php
<?php
// In your wp_localize_script call, you cannot pass JavaScript functions.
// Instead, use data attributes or global callbacks.

// Example: Track analytics when districts are found
?>
<script>
// Define global callback BEFORE DistrictLookup initializes
window.glassGovOnDistrictsFound = function(districts, coords, address) {
    console.log('Found districts:', districts);
    
    // Example: Send to analytics
    if (typeof gtag !== 'undefined') {
        gtag('event', 'district_lookup', {
            'event_category': 'engagement',
            'event_label': address,
            'value': districts.length
        });
    }
    
    // Example: Update custom UI
    const count = districts.length;
    const summary = document.getElementById('custom-summary');
    if (summary) {
        summary.textContent = `You are in ${count} district${count !== 1 ? 's' : ''}`;
    }
};

// Then in your config:
// 'onDistrictsFound' => 'window.glassGovOnDistrictsFound'
// But this won't work with wp_localize_script...

// Better approach: Use custom events
document.addEventListener('DOMContentLoaded', function() {
    if (typeof glassGovConfig !== 'undefined') {
        glassGovConfig.onDistrictsFound = function(districts, coords, address) {
            window.glassGovOnDistrictsFound(districts, coords, address);
        };
        
        window.glassGovLookup = new DistrictLookup(glassGovConfig);
    }
});
</script>
```

### 3. Standalone Usage (Non-WordPress)

```html
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>District Lookup</title>
    
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link rel="stylesheet" href="css/district-lookup.css" />
</head>
<body>
    <!-- Include the markup from district-lookup-markup.html -->
    
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="js/district-lookup-production.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const lookup = new DistrictLookup({
            // DOM IDs
            mapId: 'district-map',
            formId: 'addressForm',
            inputId: 'addressInput',
            buttonId: 'searchButton',
            statusId: 'statusMessage',
            togglesId: 'layerToggles',
            resultsId: 'resultsPanel',
            listId: 'districtList',
            
            // Map settings
            defaultCenter: [43.0731, -89.4012],
            defaultZoom: 12,
            
            // REQUIRED: Your email for Nominatim
            geocodeEmail: 'your-email@example.com',
            
            // District layers
            districts: [
                {
                    id: 'ward',
                    name: 'Wards',
                    url: 'data/wards.geojson',
                    visible: true
                }
            ],
            
            // Callbacks
            onDistrictsFound: function(districts, coords, address) {
                console.log('Found:', districts);
            },
            
            onError: function(context, error) {
                console.error('Error:', context, error);
            },
            
            onLayerLoaded: function(layerId, geojson) {
                console.log('Loaded layer:', layerId);
            },
            
            // Logging
            logLevel: 'info' // 'error', 'warn', 'info', 'debug'
        });
        
        // Store globally for debugging
        window.lookup = lookup;
    });
    </script>
</body>
</html>
```

## Configuration Reference

### Required Options

| Option | Type | Required | Description |
|--------|------|----------|-------------|
| `geocodeEmail` | string | **YES** | Email for Nominatim (required for production) |
| `districts` | array | **YES** | Array of district layer configurations |

### DOM Element IDs

| Option | Default | Description |
|--------|---------|-------------|
| `mapId` | 'district-map' | Map container element ID |
| `formId` | 'addressForm' | Search form element ID |
| `inputId` | 'addressInput' | Address input element ID |
| `buttonId` | 'searchButton' | Submit button element ID |
| `statusId` | 'statusMessage' | Status message element ID |
| `togglesId` | 'layerToggles' | Layer toggles container ID |
| `resultsId` | 'resultsPanel' | Results panel element ID |
| `listId` | 'districtList' | Results list element ID |

### Map Configuration

| Option | Default | Description |
|--------|---------|-------------|
| `defaultCenter` | [43.0731, -89.4012] | Initial map center [lat, lng] |
| `defaultZoom` | 12 | Initial zoom level |
| `maxZoom` | 18 | Maximum zoom level |

### Geocoding

| Option | Default | Description |
|--------|---------|-------------|
| `geocodeUrl` | nominatim | Geocoding API endpoint |
| `geocodeEmail` | null | **REQUIRED** Email for Nominatim |
| `geocodeUserAgent` | 'GlassGovernment/2.0' | User agent string |
| `geocodeRateLimit` | 1000 | Rate limit in ms (1 req/sec) |
| `geocodeRetryAttempts` | 3 | Number of retry attempts |
| `geocodeRetryDelay` | 2000 | Delay between retries in ms |

### Performance

| Option | Default | Description |
|--------|---------|-------------|
| `fileSizeWarningThreshold` | 5242880 | File size warning (5MB) |
| `lazyLoad` | false | Load layers on demand |
| `enableSpatialIndex` | true | Use bounding box optimization |
| `inputDebounceMs` | 300 | Input debounce delay |

### Callbacks

| Option | Type | Description |
|--------|------|-------------|
| `onDistrictsFound` | function | Called when districts found: `(districts, coords, address) => {}` |
| `onError` | function | Called on error: `(context, error) => {}` |
| `onLayerLoaded` | function | Called when layer loads: `(layerId, geojson) => {}` |

### Logging

| Option | Default | Values | Description |
|--------|---------|--------|-------------|
| `logLevel` | 'warn' | 'error', 'warn', 'info', 'debug' | Console logging verbosity |

## District Layer Configuration

Each district in the `districts` array should have:

```javascript
{
    id: 'ward',              // Unique identifier
    name: 'City Wards',      // Display name
    url: '/path/to/wards.geojson', // GeoJSON file URL
    visible: true            // Show on map by default
}
```

## Public API Methods

```javascript
const lookup = new DistrictLookup(config);

// Get map instance
const map = lookup.getMap();

// Get all layers
const layers = lookup.getLayers();

// Trigger search programmatically
lookup.search('123 Main St, Madison, WI 53703');

// Clear results
lookup.clearResults();

// Check if ready
if (lookup.isReady()) {
    console.log('Lookup is initialized');
}

// Clean up (important for SPA or dynamic content)
lookup.destroy();
```

## Error Handling

### Graceful Degradation

The production version handles missing DOM elements gracefully:

```javascript
// If map container is missing
// Error logged, no crash

// If form elements are missing
// Warning logged, search unavailable but map still works

// If layer fails to load
// Other layers continue to load
// Failed layer doesn't get toggle control
```

### Custom Error Handling

```javascript
new DistrictLookup({
    // ... config ...
    
    onError: function(context, error) {
        // Log to your error tracking service
        if (window.Sentry) {
            Sentry.captureException(error, {
                tags: { context: context }
            });
        }
        
        // Show user-friendly message
        alert('An error occurred. Please try again or contact support.');
    }
});
```

## Performance Best Practices

### 1. File Size Management

**Simplify large GeoJSON files:**

```bash
# Using mapshaper (recommended)
mapshaper input.geojson -simplify 10% -o output.geojson

# Or online: https://mapshaper.org/
```

### 2. Lazy Loading

For sites with many district layers:

```php
'lazyLoad' => true
```

This loads layers only when toggled on, reducing initial page load.

### 3. Spatial Index

Keep enabled (default) for better performance:

```php
'enableSpatialIndex' => true
```

This creates bounding boxes for quick pre-filtering before point-in-polygon checks.

### 4. Caching

The geocoder includes in-memory caching. For persistent caching:

```javascript
// Store in localStorage (optional enhancement)
const lookup = new DistrictLookup({
    onDistrictsFound: function(districts, coords, address) {
        // Cache results
        const cacheKey = address.toLowerCase();
        localStorage.setItem(
            'district_cache_' + cacheKey,
            JSON.stringify({ districts, coords, timestamp: Date.now() })
        );
    }
});
```

## Accessibility Features

### Keyboard Navigation

- **Tab**: Navigate between form fields and controls
- **Enter**: Submit form / activate buttons
- **Space**: Toggle layer checkboxes
- **Arrow keys**: Pan map
- **+ / -**: Zoom map

### Screen Reader Support

- ARIA labels on all interactive elements
- ARIA live regions for status updates
- Semantic HTML structure
- Focus management on results

### Visual Accessibility

- WCAG AA contrast ratios (4.5:1 minimum)
- Focus indicators on all interactive elements
- Color + text for district identification
- Resizable text support

## Testing

### Manual Testing Checklist

- [ ] Map loads and displays tiles
- [ ] Address search returns results
- [ ] Layer toggles work
- [ ] Only visible layers affect search results
- [ ] Results panel displays correctly
- [ ] Keyboard navigation works
- [ ] Screen reader announces updates
- [ ] Mobile responsive
- [ ] Works with JavaScript disabled (shows noscript message)

### Automated Testing

```javascript
// Example test (using Jest)
describe('DistrictLookup', () => {
    let lookup;
    
    beforeEach(() => {
        document.body.innerHTML = `
            <div id="district-map"></div>
            <form id="addressForm">
                <input id="addressInput" />
                <button id="searchButton"></button>
            </form>
            <div id="statusMessage"></div>
            <div id="layerToggles"></div>
            <div id="resultsPanel">
                <ul id="districtList"></ul>
            </div>
        `;
        
        lookup = new DistrictLookup({
            geocodeEmail: 'test@example.com',
            districts: []
        });
    });
    
    afterEach(() => {
        lookup.destroy();
    });
    
    test('initializes without errors', () => {
        expect(lookup.isReady()).toBe(true);
    });
    
    test('sanitizes address input', () => {
        const dirty = '<script>alert("xss")</script>123 Main St';
        const clean = lookup.sanitizeAddress(dirty);
        expect(clean).not.toContain('<script>');
    });
});
```

## Troubleshooting

### Issue: Nominatim returns 403 Forbidden

**Solution:** Add your email to the config:

```php
'geocodeEmail' => get_option('admin_email')
```

### Issue: Layer not visible after toggle

**Check:**
1. Layer loaded successfully (check console for errors)
2. GeoJSON file is valid
3. CRS is EPSG:4326
4. File is accessible (check network tab)

### Issue: Point-in-polygon not working

**Check:**
1. Coordinates are [longitude, latitude] (not [lat, lng])
2. Polygon rings are closed (first point == last point)
3. Polygon winding order (exterior = counter-clockwise)
4. MultiPolygon structure is correct

### Issue: Slow performance

**Solutions:**
1. Enable spatial indexing (default)
2. Simplify GeoJSON geometry
3. Enable lazy loading
4. Check file sizes (< 5MB recommended)

## Migration from v1.0

### Breaking Changes

None - v2.0 is backwards compatible with v1.0 configuration.

### New Features

1. Turf.js-based point-in-polygon (handles holes correctly)
2. Bounding box optimization
3. Schema validation
4. Proper Nominatim compliance
5. Layer visibility affects search results
6. Graceful error handling
7. Complete cleanup on destroy()

### Recommended Updates

```php
// Add these to your config:
'geocodeEmail' => get_option('admin_email'),
'enableSpatialIndex' => true,
'logLevel' => WP_DEBUG ? 'debug' : 'warn'
```

## Support

- Documentation: See ARCHITECTURE.md for technical details
- Issues: [Your GitHub repository]
- Email: [Your support email]
