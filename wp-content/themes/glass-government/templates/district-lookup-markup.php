<!-- 
  GlassGovernment District Lookup - Production HTML
  Semantic, accessible, WordPress-hostile markup
  
  CONTRACTS:
  - Visibility controlled via [hidden] attribute, NOT classes
  - All state changes must update native attributes (hidden, disabled, aria-busy)
  - No CSS-only state representation
  - Progressive enhancement: works without JS (shows noscript)
  - Map container has min-height, not fixed height
-->

<div class="glass-gov-district-lookup">
    
    <!-- Skip link: absolute positioned, visible on focus -->
    <a href="#glass-gov-map" class="glass-gov-skip-link">Skip to map</a>
    
    <!-- Search Section -->
    <section class="glass-gov-search">
        <h2 class="glass-gov-section-heading">Find Your Districts</h2>
        
        <form 
            class="glass-gov-form" 
            id="addressForm"
            novalidate
        >
            <div class="glass-gov-field">
                <label for="addressInput" class="glass-gov-label">
                    Street Address
                    <abbr class="glass-gov-required" title="required" aria-label="required">*</abbr>
                </label>
                <input 
                    type="text" 
                    id="addressInput" 
                    name="address"
                    class="glass-gov-input"
                    placeholder="123 Main St, Madison, WI 53703"
                    autocomplete="street-address"
                    required
                    aria-required="true"
                    aria-describedby="addressHelp"
                />
                <small id="addressHelp" class="glass-gov-help">
                    Include city, state, and ZIP code for best results
                </small>
            </div>
            
            <button 
                type="submit" 
                id="searchButton"
                class="glass-gov-button glass-gov-button--primary"
            >
                Find My Districts
            </button>
        </form>
        
        <!-- Status: visible when text content present, hidden when empty -->
        <div 
            id="statusMessage" 
            class="glass-gov-status" 
            role="status" 
            aria-live="polite"
            aria-atomic="true"
            hidden
        ></div>
    </section>
    
    <!-- Layer Controls -->
    <section class="glass-gov-controls">
        <h2 class="glass-gov-section-heading">District Layers</h2>
        <p class="glass-gov-description">
            Toggle layers on or off. Only visible layers are searched.
        </p>
        
        <div id="layerToggles" class="glass-gov-toggles">
            <!-- JS inserts checkboxes here -->
            <!-- Each toggle should be: 
                <label class="glass-gov-toggle">
                    <input type="checkbox" checked />
                    <span class="glass-gov-toggle-label">Layer Name</span>
                    <span class="glass-gov-toggle-indicator" style="background-color: #color"></span>
                </label>
            -->
            <noscript>
                <p class="glass-gov-error">JavaScript is required to display district layers.</p>
            </noscript>
        </div>
    </section>
    
    <!-- Map Container -->
    <div class="glass-gov-map-wrapper">
        <h2 class="visually-hidden">Interactive Map</h2>
        <div 
            id="glass-gov-map"
            class="glass-gov-map"
            aria-label="District boundaries map. Use arrow keys to pan, plus and minus to zoom."
        >
            <!-- Leaflet initializes here -->
            <noscript>
                <div class="glass-gov-map-fallback">
                    <p><strong>JavaScript Required</strong></p>
                    <p>This interactive map requires JavaScript. Please enable JavaScript in your browser.</p>
                </div>
            </noscript>
        </div>
    </div>
    
    <!-- Results Panel: hidden by default, JS removes [hidden] when results exist -->
    <section 
        id="resultsPanel"
        class="glass-gov-results"
        aria-labelledby="resultsHeading"
        hidden
    >
        <h2 id="resultsHeading" class="glass-gov-section-heading">Your Districts</h2>
        <p class="glass-gov-description">
            Based on your address, you are represented by:
        </p>
        
        <ul id="districtList" class="glass-gov-district-list">
            <!-- JS inserts <li class="glass-gov-district-item"> here -->
        </ul>
    </section>
    
    <!-- Privacy Notice -->
    <aside class="glass-gov-privacy">
        <h3 class="glass-gov-privacy-heading">
            <svg class="glass-gov-icon" aria-hidden="true" width="16" height="16" viewBox="0 0 16 16">
                <path d="M8 1L3 3v4c0 3.5 2.4 6.3 5 7 2.6-.7 5-3.5 5-7V3l-5-2z" fill="currentColor"/>
            </svg>
            Privacy First
        </h3>
        <p>
            Your address is geocoded via 
            <a href="https://nominatim.openstreetmap.org/" target="_blank" rel="noopener noreferrer">OpenStreetMap Nominatim</a>. 
            We do not store, log, or transmit your address to our servers. 
            All district matching happens in your browser.
        </p>
    </aside>
    
</div>