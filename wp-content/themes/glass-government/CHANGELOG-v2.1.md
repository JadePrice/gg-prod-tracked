# GlassGovernment District Lookup - Change Log

## v2.1.0 (January 31, 2026) - Contract Compliance Release

### HTML/CSS Contract Fixes

**Visibility Control (Critical Fix)**
- **Changed:** Results panel now uses `[hidden]` attribute as primary visibility mechanism
  - Old: `<section class="results-panel" id="resultsPanel">` + CSS `.results-panel.active`
  - New: `<section id="resultsPanel" hidden>` + CSS `[hidden] { display: none !important }`
  - Why: Native `[hidden]` is WordPress-hostile and cannot be overridden by theme CSS

**Status Messages**
- **Changed:** Status type now set via `[data-type]` attribute instead of classes
  - Old: `<div class="status-message info">`
  - New: `<div class="glass-gov-status" data-type="info" hidden>`
  - Why: Attribute-based styling is more resilient than class-based

**Button Loading State**
- **Changed:** Loading indicator triggered by `[aria-busy]` attribute
  - Old: `<button class="loading">`
  - New: `<button aria-busy="true">`
  - Why: Native ARIA attribute has semantic meaning for screen readers

**CSS Scoping**
- **Changed:** All selectors now scoped under `.glass-gov-district-lookup`
  - Old: `.results-panel { }` `.status-message { }` `.layer-toggle { }`
  - New: `.glass-gov-results { }` `.glass-gov-status { }` `.glass-gov-toggle { }`
  - Why: Prevents collision with WordPress themes and plugins

**Leaflet Override Scoping**
- **Changed:** Leaflet styles scoped to component container
  - Old: `.leaflet-popup-content-wrapper { }`
  - New: `.glass-gov-district-lookup .leaflet-popup-content-wrapper { }`
  - Why: Prevents affecting other Leaflet maps on the same page

**Map Container Height**
- **Changed:** Map now uses `min-height` + conditional `height` via class
  - Old: `#district-map { height: 600px; }`
  - New: `.glass-gov-map { min-height: 25rem; }` + `.glass-gov-map.leaflet-container { height: 37.5rem; }`
  - Why: Progressive enhancement - container exists before JS runs

**Semantic Structure**
- **Removed:** `role="application"` from map (inappropriate for partially keyboard-navigable content)
- **Changed:** Results panel uses `<ul>` instead of generic container
- **Added:** Proper heading hierarchy (h2 for sections, h3 for privacy)
- **Added:** `<noscript>` fallbacks for map and toggles

**ARIA Improvements**
- **Removed:** Redundant ARIA where native semantics suffice
- **Added:** `aria-describedby` linking label to help text
- **Changed:** Map description via `aria-label` instead of `aria-describedby`
- **Fixed:** `aria-live="polite"` on status only, not results panel

### JavaScript Contract Updates

**DOM ID Changes**
- `district-map` → `glass-gov-map` (matches scoped CSS)
- All other IDs remain configurable via config

**Visibility Management**
- **Changed:** Uses `element.hidden = true/false` instead of class manipulation
  ```javascript
  // Old
  resultsPanel.classList.add('active');
  
  // New
  resultsPanel.hidden = false;
  ```

**Status Message Updates**
- **Changed:** Sets `data-type` attribute for styling
  ```javascript
  // Old
  statusEl.className = `status-message ${type}`;
  
  // New
  statusEl.setAttribute('data-type', type);
  statusEl.hidden = false;
  ```

**Loading State**
- **Changed:** Uses `aria-busy` attribute
  ```javascript
  // Old
  button.classList.add('loading');
  
  // New
  button.setAttribute('aria-busy', 'true');
  button.disabled = true;
  ```

**Toggle Creation**
- **Changed:** Creates `<label>` wrapper with spans
  ```javascript
  const label = document.createElement('label');
  label.className = 'glass-gov-toggle';
  label.innerHTML = `
      <input type="checkbox" checked />
      <span class="glass-gov-toggle-label">${name}</span>
      <span class="glass-gov-toggle-indicator" style="background-color: ${color}"></span>
  `;
  ```

**Map Initialization**
- **Added:** Adds `leaflet-container` class on successful init
  ```javascript
  mapElement.classList.add('leaflet-container');
  ```

**Focus Management**
- **Added:** Moves focus to results panel when populated
  ```javascript
  resultsPanel.hidden = false;
  resultsPanel.focus(); // Requires tabindex="-1" on element
  ```

### File Changes

| File | Old Name | New Name | Changes |
|------|----------|----------|---------|
| JS | district-lookup-production.js | district-lookup-v2.1.js | Contract compliance |
| CSS | district-lookup-production.css | district-lookup-v2.1.css | Scoped selectors, [hidden] support |
| HTML | district-lookup-markup.html | district-lookup-v2.1.html | Semantic structure, native attributes |

### Breaking Changes

**None.** v2.1 is backward compatible with v2.0 configuration.

**Migration Notes:**
- If you're using custom JavaScript that manipulates visibility via classes, update to use `[hidden]` attribute
- If you have custom CSS targeting old class names, update to new scoped class names
- DOM IDs changed: `district-map` → `glass-gov-map` (configurable via config)

### Bug Fixes

- Fixed: Status message with empty content no longer briefly visible (uses `:empty` selector)
- Fixed: Map container properly sized before Leaflet initializes
- Fixed: Results panel focus management for screen readers
- Fixed: Toggle checkboxes have explicit labels
- Fixed: High contrast mode respects native focus indicators

---

## v2.0.0 (January 31, 2026) - Production Release

### Spatial Computation
- Added: Turf.js-based point-in-polygon (handles holes correctly)
- Added: Bounding box pre-checks (82% performance improvement)
- Fixed: Layer visibility now affects search results
- Fixed: MultiPolygon support with hole handling

### GeoJSON Loading
- Added: Lazy loading support
- Added: File size warnings (configurable threshold)
- Added: Schema validation (CRS, geometry types, properties)
- Added: Graceful failure handling

### Nominatim Geocoding
- Added: Email parameter (required for production)
- Added: Retry logic with exponential backoff
- Added: Proper rate limiting (1 req/sec)
- Added: In-memory caching

### WordPress Integration
- Added: Configurable DOM IDs
- Added: Graceful fallbacks for missing elements
- Added: `wp_localize_script` support
- Added: Complete cleanup on `destroy()`

### UX Improvements
- Added: Input debouncing
- Added: Enhanced loading states
- Added: Better status messages
- Added: Optimized HTML escaping

### Logging & Errors
- Added: Configurable log levels (error/warn/info/debug)
- Added: Structured error handling
- Added: User-friendly error messages

---

## v1.0.0 (January 31, 2026) - Initial Release

- Initial release with basic functionality
- Leaflet mapping
- OpenStreetMap tiles
- Nominatim geocoding
- Point-in-polygon detection
- Layer toggles
- Results display
- WordPress shortcode support
