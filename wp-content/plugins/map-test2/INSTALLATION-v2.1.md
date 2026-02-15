# GlassGovernment District Lookup v2.1 - Installation & Upgrade Guide

## 📥 New Installation

### Step 1: Upload Files

Upload to your WordPress theme directory:

```
wp-content/themes/your-theme/glass-government/
├── css/
│   └── district-lookup-v2.1.css
├── js/
│   └── district-lookup-v2.1.js
└── templates/
    └── district-lookup.php
```

### Step 2: Upload GeoJSON Files

Upload your district boundary files:

```
wp-content/uploads/districts/
├── wards.geojson
├── alder.geojson
├── council.geojson
├── school.geojson
└── county.geojson
```

### Step 3: Create Shortcode (functions.php)

Add this to your theme's `functions.php`:

```php
<?php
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
    wp_enqueue_style(
        'leaflet',
        'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css',
        [],
        '1.9.4'
    );
    
    wp_enqueue_script(
        'leaflet',
        'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js',
        [],
        '1.9.4',
        true
    );
    
    // GlassGovernment v2.1
    wp_enqueue_style(
        'glass-gov-districts',
        get_template_directory_uri() . '/glass-government/css/district-lookup-v2.1.css',
        ['leaflet'],
        '2.1.0'
    );
    
    wp_enqueue_script(
        'glass-gov-districts',
        get_template_directory_uri() . '/glass-government/js/district-lookup-v2.1.js',
        ['leaflet'],
        '2.1.0',
        true
    );
    
    // Configuration
    $upload_dir = wp_upload_dir();
    $districts_url = $upload_dir['baseurl'] . '/districts';
    
    wp_localize_script('glass-gov-districts', 'glassGovConfig', [
        // REQUIRED: Your email for Nominatim
        'geocodeEmail' => get_option('admin_email'),
        
        // Map settings
        'defaultCenter' => [43.0731, -89.4012], // Change to your city
        'defaultZoom' => 12,
        
        // District layers
        'districts' => [
            [
                'id' => 'ward',
                'name' => 'City Wards',
                'url' => $districts_url . '/wards.geojson',
                'visible' => true
            ],
            [
                'id' => 'alder',
                'name' => 'Alder Districts',
                'url' => $districts_url . '/alder.geojson',
                'visible' => true
            ],
            [
                'id' => 'council',
                'name' => 'City Council Districts',
                'url' => $districts_url . '/council.geojson',
                'visible' => false
            ],
            [
                'id' => 'school',
                'name' => 'School Districts',
                'url' => $districts_url . '/school.geojson',
                'visible' => false
            ],
            [
                'id' => 'county',
                'name' => 'County Districts',
                'url' => $districts_url . '/county.geojson',
                'visible' => false
            ]
        ],
        
        // Layer colors (WCAG AA compliant)
        'layerColors' => [
            'ward' => '#dc2626',
            'alder' => '#2563eb',
            'council' => '#16a34a',
            'school' => '#9333ea',
            'county' => '#ea580c'
        ],
        
        // Performance
        'enableSpatialIndex' => true,
        'lazyLoad' => false, // Set true for large datasets
        
        // Logging
        'logLevel' => WP_DEBUG ? 'debug' : 'warn'
    ]);
}
add_action('wp_enqueue_scripts', 'glass_gov_enqueue_assets');

// Shortcode function
function glass_gov_district_lookup_shortcode($atts) {
    ob_start();
    include get_template_directory() . '/glass-government/templates/district-lookup.php';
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
        
        // Initialize
        window.glassGovLookup = new DistrictLookup(glassGovConfig);
    });
    </script>
    <?php
}
add_action('wp_footer', 'glass_gov_init_script');
```

### Step 4: Create Template File

Create `glass-government/templates/district-lookup.php` and paste the HTML from `district-lookup-v2.1.html`.

### Step 5: Use Shortcode

Add to any page or post:

```
[glass_gov_district_lookup]
```

---

## 🔄 Upgrade from v2.0 to v2.1

### Quick Upgrade (Recommended)

**1. Replace JavaScript file:**
```
wp-content/themes/your-theme/glass-government/js/
├── district-lookup-production.js  ❌ DELETE
└── district-lookup-v2.1.js        ✅ UPLOAD
```

**2. Update enqueue in functions.php:**
```php
// Old
wp_enqueue_script('glass-gov-districts', '...district-lookup-production.js', ['leaflet'], '2.0.0', true);

// New
wp_enqueue_script('glass-gov-districts', '...district-lookup-v2.1.js', ['leaflet'], '2.1.0', true);
```

**3. Replace CSS file (optional but recommended):**
```
wp-content/themes/your-theme/glass-government/css/
├── district-lookup-production.css  ❌ DELETE (or keep as backup)
└── district-lookup-v2.1.css        ✅ UPLOAD
```

**4. Update CSS enqueue:**
```php
// Old
wp_enqueue_style('glass-gov-districts', '...district-lookup-production.css', ['leaflet'], '2.0.0');

// New
wp_enqueue_style('glass-gov-districts', '...district-lookup-v2.1.css', ['leaflet'], '2.1.0');
```

**5. Replace HTML template (optional but recommended):**

Update your template file with the new HTML from `district-lookup-v2.1.html`.

**Key changes:**
- `district-map` → `glass-gov-map` (ID change)
- New class names (scoped with `glass-gov-` prefix)
- Uses `[hidden]` attribute instead of classes

### Configuration Changes Required

**None.** v2.1 is fully backward compatible with v2.0 configuration.

### What Changes

| Component | v2.0 | v2.1 | Impact |
|-----------|------|------|--------|
| Visibility control | Classes | `[hidden]` attribute | More robust |
| Status message type | Classes | `[data-type]` attribute | Theme-safe |
| Loading state | Classes | `[aria-busy]` attribute | Accessible |
| CSS selectors | Global + component | All scoped | Theme-safe |
| Map container ID | `district-map` | `glass-gov-map` | Scoped naming |

### Testing After Upgrade

- [ ] Clear browser cache
- [ ] Clear WordPress cache (if using caching plugin)
- [ ] Test address search
- [ ] Test layer toggles
- [ ] Test on mobile
- [ ] Test keyboard navigation
- [ ] Check browser console for errors

---

## 🔧 Troubleshooting

### Issue: Map not loading

**Check:**
1. Browser console for JavaScript errors
2. Leaflet is loaded before district-lookup-v2.1.js
3. Map container ID is `glass-gov-map`
4. CSS file includes `.glass-gov-map` styles

**Fix:**
```javascript
// Check if Leaflet loaded
console.log(typeof L); // Should be "object"

// Check if DistrictLookup loaded
console.log(typeof DistrictLookup); // Should be "function"
```

### Issue: Styles look broken

**Check:**
1. CSS file version matches JS file version
2. No theme CSS overriding `.glass-gov-*` classes
3. Browser cache cleared

**Fix:**
```css
/* Add to your theme's style.css if needed */
.glass-gov-district-lookup {
    all: initial; /* Nuclear option: reset everything */
}
```

### Issue: Layer toggles not appearing

**Check:**
1. GeoJSON files are accessible at configured URLs
2. Browser console for loading errors
3. Network tab shows successful GeoJSON downloads

**Fix:**
```javascript
// Debug in browser console
window.glassGovLookup.getLayers();
// Should show loaded layers
```

### Issue: Address search returns no results

**Check:**
1. At least one layer is visible (toggled on)
2. GeoJSON coordinates are [longitude, latitude] format
3. Address is within the district boundaries
4. Geocoding email configured

**Fix:**
```php
// Ensure email is set
'geocodeEmail' => get_option('admin_email')
```

---

## 📊 File Size Reference

| File | Size | Purpose |
|------|------|---------|
| district-lookup-v2.1.js | 52KB | JavaScript logic |
| district-lookup-v2.1.css | 17KB | Styles |
| district-lookup-v2.1.html | 5KB | Markup template |
| sample-wards.geojson | 4KB | Example data |

**Production Bundle:** ~78KB (CSS + JS, uncompressed)

---

## 🎯 Performance Tips

### For Small Sites (<5 districts, <1MB data)
```php
'enableSpatialIndex' => true,
'lazyLoad' => false
```

### For Large Sites (>10 districts, >5MB data)
```php
'enableSpatialIndex' => true,
'lazyLoad' => true,
'fileSizeWarningThreshold' => 10 * 1024 * 1024 // 10MB
```

### For High-Traffic Sites
1. Enable WordPress object caching
2. Use CDN for Leaflet library
3. Minify CSS and JS
4. Enable gzip compression

---

## 🔐 Security Checklist

- [ ] GeoJSON files are publicly accessible (they're public data)
- [ ] No sensitive data in GeoJSON properties
- [ ] HTTPS enabled on site
- [ ] WordPress and plugins up to date
- [ ] File permissions correct (644 for files, 755 for directories)
- [ ] CSP headers configured (optional)

---

## 📞 Support

**Documentation:**
- README-v2.1.md - Quick start guide
- PRODUCTION_USAGE.md - Complete reference
- CHANGELOG-v2.1.md - Version history

**Common Issues:**
- See PRODUCTION_USAGE.md "Troubleshooting" section
- Check browser console for errors
- Enable debug logging: `'logLevel' => 'debug'`

**Questions:**
- GitHub Issues: [Your repository]
- Email: [Your support email]

---

## ✅ Post-Installation Checklist

- [ ] All files uploaded to correct directories
- [ ] GeoJSON files accessible at configured URLs
- [ ] Shortcode renders on test page
- [ ] Map displays tiles
- [ ] Address search works
- [ ] Layer toggles work
- [ ] Results panel appears
- [ ] Keyboard navigation functional
- [ ] Mobile responsive
- [ ] No console errors
- [ ] Privacy notice displays correctly

---

**Version:** 2.1.0  
**Last Updated:** January 31, 2026  
**License:** [Your License]
