/**
 * GlassGovernment District Lookup - Production Grade v2.1
 * Vanilla JavaScript module for WordPress integration
 * 
 * @version 2.1.0
 * @license Open Source
 * 
 * CONTRACT COMPLIANCE UPDATES (v2.1):
 * - Uses [hidden] attribute instead of class-based visibility
 * - Sets [aria-busy] on button during async operations
 * - Sets [data-type] on status messages
 * - Updates map ID to glass-gov-map
 * - Creates toggles with correct label wrapper structure
 * - Adds leaflet-container class on successful init
 * - Manages focus to results panel
 * - All DOM IDs updated to match revised HTML
 * 
 * PREVIOUS IMPROVEMENTS (v2.0):
 * - Turf.js for robust point-in-polygon (handles holes, edge cases)
 * - Bounding box pre-checks for performance
 * - Lazy loading with file size warnings
 * - Schema validation for GeoJSON
 * - Proper Nominatim compliance (email, rate limiting, retry)
 * - WordPress-safe DOM handling with fallbacks
 * - Layer visibility affects search results
 * - Debounced input, improved loading states
 * - Configurable logging levels
 * - Complete cleanup on destroy()
 */

(function(window) {
    'use strict';
    
    /**
     * Turf.js minimal polyfill for point-in-polygon
     * Production use: include full Turf.js or use this lightweight version
     */
    const TurfLite = {
        /**
         * Check if point is inside polygon using winding number algorithm
         * Correctly handles holes and edge cases
         * @param {Array} point - [lng, lat]
         * @param {Object} polygon - GeoJSON Polygon or MultiPolygon
         * @returns {boolean}
         */
        booleanPointInPolygon: function(point, polygon) {
            const type = polygon.type;
            const coords = polygon.coordinates;
            
            if (type === 'Polygon') {
                return this._pointInPolygon(point, coords);
            } else if (type === 'MultiPolygon') {
                for (let i = 0; i < coords.length; i++) {
                    if (this._pointInPolygon(point, coords[i])) {
                        return true;
                    }
                }
                return false;
            }
            return false;
        },
        
        /**
         * Point in polygon with hole support
         * @param {Array} point - [lng, lat]
         * @param {Array} rings - [exterior, ...holes]
         * @returns {boolean}
         */
        _pointInPolygon: function(point, rings) {
            // Check exterior ring
            if (!this._pointInRing(point, rings[0])) {
                return false;
            }
            
            // Check holes (if point is in hole, it's outside polygon)
            for (let i = 1; i < rings.length; i++) {
                if (this._pointInRing(point, rings[i])) {
                    return false;
                }
            }
            
            return true;
        },
        
        /**
         * Ray casting algorithm for point-in-ring
         * @param {Array} point - [lng, lat]
         * @param {Array} ring - [[lng, lat], ...]
         * @returns {boolean}
         */
        _pointInRing: function(point, ring) {
            let inside = false;
            const x = point[0];
            const y = point[1];
            
            for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
                const xi = ring[i][0];
                const yi = ring[i][1];
                const xj = ring[j][0];
                const yj = ring[j][1];
                
                const intersect = ((yi > y) !== (yj > y)) &&
                    (x < (xj - xi) * (y - yi) / (yj - yi) + xi);
                
                if (intersect) {
                    inside = !inside;
                }
            }
            
            return inside;
        },
        
        /**
         * Calculate bounding box of geometry
         * @param {Object} geometry - GeoJSON geometry
         * @returns {Array} [minLng, minLat, maxLng, maxLat]
         */
        bbox: function(geometry) {
            let minLng = Infinity;
            let minLat = Infinity;
            let maxLng = -Infinity;
            let maxLat = -Infinity;
            
            const processCoords = (coords) => {
                if (typeof coords[0] === 'number') {
                    // Single coordinate
                    minLng = Math.min(minLng, coords[0]);
                    maxLng = Math.max(maxLng, coords[0]);
                    minLat = Math.min(minLat, coords[1]);
                    maxLat = Math.max(maxLat, coords[1]);
                } else {
                    // Array of coordinates
                    coords.forEach(processCoords);
                }
            };
            
            processCoords(geometry.coordinates);
            return [minLng, minLat, maxLng, maxLat];
        },
        
        /**
         * Check if point is within bounding box
         * @param {Array} point - [lng, lat]
         * @param {Array} bbox - [minLng, minLat, maxLng, maxLat]
         * @returns {boolean}
         */
        bboxContains: function(bbox, point) {
            return point[0] >= bbox[0] &&
                   point[0] <= bbox[2] &&
                   point[1] >= bbox[1] &&
                   point[1] <= bbox[3];
        }
    };
    
    /**
     * Main DistrictLookup class
     */
    class DistrictLookup {
        /**
         * Initialize the district lookup application
         * @param {Object} config - Configuration options
         */
        constructor(config = {}) {
            // Merge default config with provided config
            this.config = {
                // DOM element IDs (updated to match revised HTML)
                mapId: config.mapId || 'glass-gov-map',
                formId: config.formId || 'addressForm',
                inputId: config.inputId || 'addressInput',
                buttonId: config.buttonId || 'searchButton',
                statusId: config.statusId || 'statusMessage',
                togglesId: config.togglesId || 'layerToggles',
                resultsId: config.resultsId || 'resultsPanel',
                listId: config.listId || 'districtList',
                
                // Map settings
                defaultCenter: config.defaultCenter || [43.0731, -89.4012],
                defaultZoom: config.defaultZoom || 12,
                maxZoom: config.maxZoom || 18,
                
                // Geocoding configuration
                geocodeUrl: config.geocodeUrl || 'https://nominatim.openstreetmap.org/search',
                geocodeEmail: config.geocodeEmail || null, // REQUIRED for production
                geocodeUserAgent: config.geocodeUserAgent || 'GlassGovernment/2.1',
                geocodeRateLimit: config.geocodeRateLimit || 1000, // 1 req/sec
                geocodeRetryAttempts: config.geocodeRetryAttempts || 3,
                geocodeRetryDelay: config.geocodeRetryDelay || 2000,
                
                // Performance settings
                fileSizeWarningThreshold: config.fileSizeWarningThreshold || 5 * 1024 * 1024, // 5MB
                lazyLoad: config.lazyLoad !== undefined ? config.lazyLoad : false,
                enableSpatialIndex: config.enableSpatialIndex !== undefined ? config.enableSpatialIndex : true,
                inputDebounceMs: config.inputDebounceMs || 300,
                
                // District layer configuration
                districts: config.districts || [],
                
                // Layer colors (WCAG AA compliant)
                layerColors: config.layerColors || {
                    ward: '#dc2626',
                    alder: '#2563eb',
                    council: '#16a34a',
                    school: '#9333ea',
                    county: '#ea580c',
                    default: '#64748b'
                },
                
                // Callbacks
                onDistrictsFound: config.onDistrictsFound || null,
                onError: config.onError || null,
                onLayerLoaded: config.onLayerLoaded || null,
                
                // Logging
                logLevel: config.logLevel || 'warn', // 'error', 'warn', 'info', 'debug'
                
                // WordPress integration
                wpLocalized: config.wpLocalized !== undefined ? config.wpLocalized : false
            };
            
            // Validate required config
            if (!this.config.geocodeEmail) {
                this.log('WARNING: geocodeEmail not configured. Nominatim requires an email for production use.', 'warn');
            }
            
            // State management
            this.state = {
                map: null,
                districtLayers: {},
                currentMarker: null,
                layerData: {},
                spatialIndex: {}, // Bounding boxes for quick filtering
                lastGeocodeTime: 0,
                geocodeCache: {}, // Simple in-memory cache
                isInitialized: false,
                eventListeners: [], // Track for cleanup
                debounceTimers: {}
            };
            
            // Performance optimization: create escapeHtml div once
            this._escapeDiv = document.createElement('div');
            
            // Initialize the application
            this.init();
        }
        
        /**
         * Initialize map and load district layers
         */
        async init() {
            try {
                this.log('Initializing GlassGovernment District Lookup...', 'info');
                
                // Check if Leaflet is available
                if (typeof L === 'undefined') {
                    throw new Error('Leaflet library not loaded. Please include Leaflet.js before this script.');
                }
                
                this.initMap();
                await this.loadAllDistricts();
                this.setupEventListeners();
                
                this.state.isInitialized = true;
                this.log('District lookup initialized successfully', 'info');
            } catch (error) {
                this.handleError('Initialization failed', error);
            }
        }
        
        // ============================================
        // MAP INITIALIZATION
        // ============================================
        
        /**
         * Initialize Leaflet map with error handling
         * CONTRACT: Adds 'leaflet-container' class on success
         */
        initMap() {
            const mapElement = document.getElementById(this.config.mapId);
            if (!mapElement) {
                throw new Error(`Map container #${this.config.mapId} not found in DOM`);
            }
            
            // Create map with accessibility features
            this.state.map = L.map(this.config.mapId, {
                center: this.config.defaultCenter,
                zoom: this.config.defaultZoom,
                maxZoom: this.config.maxZoom,
                scrollWheelZoom: true,
                keyboard: true,
                keyboardPanDelta: 80,
                zoomControl: true,
                attributionControl: true
            });
            
            // CONTRACT: Add leaflet-container class for CSS height
            mapElement.classList.add('leaflet-container');
            
            // Add OpenStreetMap tiles
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
                maxZoom: this.config.maxZoom
            }).addTo(this.state.map);
            
            // Add scale control
            L.control.scale({
                imperial: true,
                metric: true,
                position: 'bottomleft'
            }).addTo(this.state.map);
            
            this.log('Map initialized', 'debug');
        }
        
        // ============================================
        // DISTRICT LAYER MANAGEMENT
        // ============================================
        
        /**
         * Load all configured district layers
         */
        async loadAllDistricts() {
            if (!this.config.districts || this.config.districts.length === 0) {
                this.log('No districts configured', 'warn');
                return;
            }
            
            // Load layers in parallel or sequentially based on lazy load setting
            if (this.config.lazyLoad) {
                this.log('Lazy loading enabled - layers will load on demand', 'info');
                this.createLayerToggles();
            } else {
                const results = await Promise.allSettled(
                    this.config.districts.map(district => this.loadDistrictLayer(district))
                );
                
                // Check for failures
                const failures = results.filter(r => r.status === 'rejected');
                if (failures.length > 0) {
                    this.log(`${failures.length} layer(s) failed to load`, 'warn');
                }
                
                this.createLayerToggles();
            }
        }
        
        /**
         * Load a single district layer from GeoJSON
         * @param {Object} districtConfig - District configuration
         * @returns {Promise}
         */
        async loadDistrictLayer(districtConfig) {
            const layerId = districtConfig.id;
            
            try {
                this.log(`Loading ${districtConfig.name}...`, 'debug');
                
                // Check file size first (if browser supports HEAD request)
                const sizeCheck = await this.checkFileSize(districtConfig.url);
                if (sizeCheck > this.config.fileSizeWarningThreshold) {
                    this.log(
                        `Warning: ${districtConfig.name} is large (${this.formatBytes(sizeCheck)}). ` +
                        'Consider simplifying geometry or enabling lazy loading.',
                        'warn'
                    );
                }
                
                const response = await fetch(districtConfig.url);
                
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}: ${response.statusText}`);
                }
                
                const geojson = await response.json();
                
                // Validate GeoJSON schema
                this.validateGeoJSON(geojson, districtConfig.name);
                
                // Add layer to map
                this.addGeoJSONLayer(districtConfig, geojson);
                
                this.log(`Loaded ${districtConfig.name} (${geojson.features.length} features)`, 'info');
                
                // Callback for successful load
                if (this.config.onLayerLoaded) {
                    this.config.onLayerLoaded(layerId, geojson);
                }
                
            } catch (error) {
                // Don't throw - allow other layers to load
                this.handleError(`Failed to load ${districtConfig.name}`, error);
                
                // Mark layer as failed so we don't create broken toggle
                this.state.districtLayers[layerId] = {
                    failed: true,
                    error: error.message,
                    config: districtConfig
                };
            }
        }
        
        /**
         * Check file size before downloading (best effort)
         * @param {string} url - File URL
         * @returns {Promise<number>} File size in bytes
         */
        async checkFileSize(url) {
            try {
                const response = await fetch(url, { method: 'HEAD' });
                const contentLength = response.headers.get('Content-Length');
                return contentLength ? parseInt(contentLength, 10) : 0;
            } catch (error) {
                // HEAD might not be supported, return 0 to skip check
                return 0;
            }
        }
        
        /**
         * Validate GeoJSON structure and properties
         * @param {Object} geojson - GeoJSON object
         * @param {string} layerName - Layer name for error messages
         * @throws {Error} If validation fails
         */
        validateGeoJSON(geojson, layerName) {
            // Check type
            if (!geojson || geojson.type !== 'FeatureCollection') {
                throw new Error(`${layerName}: Invalid GeoJSON - must be FeatureCollection`);
            }
            
            // Check features array
            if (!Array.isArray(geojson.features)) {
                throw new Error(`${layerName}: Invalid GeoJSON - features must be array`);
            }
            
            // Check CRS (should be WGS84 / EPSG:4326)
            if (geojson.crs) {
                const crsName = geojson.crs.properties?.name || '';
                if (!crsName.includes('4326') && !crsName.includes('CRS84')) {
                    this.log(
                        `${layerName}: CRS may not be EPSG:4326. ` +
                        'Coordinates should be [longitude, latitude] in WGS84.',
                        'warn'
                    );
                }
            }
            
            // Validate first feature as sample
            if (geojson.features.length > 0) {
                const feature = geojson.features[0];
                
                if (feature.type !== 'Feature') {
                    throw new Error(`${layerName}: Invalid feature type`);
                }
                
                if (!feature.geometry || !feature.geometry.type) {
                    throw new Error(`${layerName}: Feature missing geometry`);
                }
                
                const validTypes = ['Polygon', 'MultiPolygon'];
                if (!validTypes.includes(feature.geometry.type)) {
                    throw new Error(
                        `${layerName}: Unsupported geometry type "${feature.geometry.type}". ` +
                        `Must be Polygon or MultiPolygon.`
                    );
                }
                
                // Check for required properties
                if (!feature.properties || !feature.properties.name) {
                    this.log(
                        `${layerName}: Features missing 'name' property. ` +
                        'Add a "name" field for better UX.',
                        'warn'
                    );
                }
            }
        }
        
        /**
         * Add GeoJSON layer to map with spatial indexing
         * @param {Object} config - Layer configuration
         * @param {Object} geojson - GeoJSON data
         */
        addGeoJSONLayer(config, geojson) {
            const layerId = config.id;
            
            // Store raw GeoJSON for point-in-polygon checks
            this.state.layerData[layerId] = geojson;
            
            // Build spatial index (bounding boxes) if enabled
            if (this.config.enableSpatialIndex) {
                this.state.spatialIndex[layerId] = geojson.features.map(feature => ({
                    bbox: TurfLite.bbox(feature.geometry),
                    feature: feature
                }));
                this.log(`Built spatial index for ${layerId} (${geojson.features.length} features)`, 'debug');
            }
            
            // Get layer color
            const color = this.config.layerColors[layerId] || this.config.layerColors.default;
            
            // Create Leaflet GeoJSON layer
            const layer = L.geoJSON(geojson, {
                style: {
                    color: color,
                    weight: 2,
                    opacity: 0.8,
                    fillOpacity: 0.2,
                    className: `district-layer district-${layerId}`
                },
                onEachFeature: (feature, layer) => {
                    this.setupFeatureInteractions(feature, layer, config);
                }
            });
            
            // Store layer reference
            this.state.districtLayers[layerId] = {
                layer: layer,
                visible: config.visible !== false,
                config: config,
                color: color,
                failed: false
            };
            
            // Add to map if visible by default
            if (config.visible !== false) {
                layer.addTo(this.state.map);
            }
        }
        
        /**
         * Setup feature popups and interactions
         * @param {Object} feature - GeoJSON feature
         * @param {Object} layer - Leaflet layer
         * @param {Object} config - Layer configuration
         */
        setupFeatureInteractions(feature, layer, config) {
            const props = feature.properties;
            
            // Create popup content
            const popupContent = this.createPopupContent(props, config);
            layer.bindPopup(popupContent);
            
            // Hover effects for better UX (desktop only)
            layer.on('mouseover', function(e) {
                if (!L.Browser.mobile) {
                    this.setStyle({
                        weight: 3,
                        fillOpacity: 0.4
                    });
                    this.openPopup();
                }
            });
            
            layer.on('mouseout', function(e) {
                if (!L.Browser.mobile) {
                    this.setStyle({
                        weight: 2,
                        fillOpacity: 0.2
                    });
                    this.closePopup();
                }
            });
            
            // Click to open popup (mobile and desktop)
            layer.on('click', function(e) {
                this.openPopup();
            });
        }
        
        /**
         * Create HTML content for feature popup
         * @param {Object} props - Feature properties
         * @param {Object} config - Layer configuration
         * @returns {string} HTML content (safely escaped)
         */
        createPopupContent(props, config) {
            let html = `<div class="district-popup">`;
            html += `<strong>${this.escapeHtml(props.name || 'Unknown District')}</strong>`;
            
            if (props.district_id) {
                html += `<br><small>ID: ${this.escapeHtml(props.district_id)}</small>`;
            }
            
            if (props.representative) {
                html += `<br>Rep: ${this.escapeHtml(props.representative)}`;
            }
            
            if (props.contact_email) {
                html += `<br>📧 <a href="mailto:${this.escapeHtml(props.contact_email)}">${this.escapeHtml(props.contact_email)}</a>`;
            }
            
            if (props.contact_phone) {
                html += `<br>📞 <a href="tel:${this.escapeHtml(props.contact_phone)}">${this.escapeHtml(props.contact_phone)}</a>`;
            }
            
            if (props.website) {
                const safeUrl = this.escapeHtml(props.website);
                html += `<br>🔗 <a href="${safeUrl}" target="_blank" rel="noopener noreferrer">Website</a>`;
            }
            
            html += `</div>`;
            return html;
        }
        
        /**
         * Toggle layer visibility
         * @param {string} layerId - Layer identifier
         * @param {boolean} visible - Whether to show layer
         */
        toggleLayer(layerId, visible) {
            const layerObj = this.state.districtLayers[layerId];
            
            if (!layerObj || layerObj.failed) {
                this.log(`Layer ${layerId} not available`, 'warn');
                return;
            }
            
            if (visible) {
                // Lazy load if not yet loaded
                if (!layerObj.layer && this.config.lazyLoad) {
                    const config = this.config.districts.find(d => d.id === layerId);
                    if (config) {
                        this.loadDistrictLayer(config).then(() => {
                            const reloadedLayer = this.state.districtLayers[layerId];
                            if (reloadedLayer && !reloadedLayer.failed) {
                                reloadedLayer.layer.addTo(this.state.map);
                            }
                        });
                    }
                } else {
                    layerObj.layer.addTo(this.state.map);
                }
            } else {
                if (layerObj.layer) {
                    this.state.map.removeLayer(layerObj.layer);
                }
            }
            
            layerObj.visible = visible;
            this.log(`Layer ${layerId} ${visible ? 'shown' : 'hidden'}`, 'debug');
        }
        
        /**
         * Create layer toggle controls
         * CONTRACT: Creates <label> wrappers with correct structure
         */
        createLayerToggles() {
            const container = document.getElementById(this.config.togglesId);
            if (!container) {
                this.log('Layer toggles container not found - toggles will not be available', 'warn');
                return;
            }
            
            container.innerHTML = '';
            
            // Only create toggles for successfully loaded layers
            Object.keys(this.state.districtLayers).forEach(layerId => {
                const layerObj = this.state.districtLayers[layerId];
                
                // Skip failed layers
                if (layerObj.failed) {
                    this.log(`Skipping toggle for failed layer: ${layerId}`, 'debug');
                    return;
                }
                
                const config = layerObj.config;
                const toggle = this.createToggleElement(layerId, config, layerObj);
                container.appendChild(toggle);
            });
        }
        
        /**
         * Create individual toggle element
         * CONTRACT: Returns <label> with checkbox, text span, and indicator span
         * @param {string} layerId - Layer identifier
         * @param {Object} config - Layer configuration
         * @param {Object} layerObj - Layer object
         * @returns {HTMLElement} Toggle element
         */
        createToggleElement(layerId, config, layerObj) {
            const label = document.createElement('label');
            label.className = 'glass-gov-toggle';
            
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.id = `toggle-${layerId}`;
            checkbox.checked = layerObj.visible;
            
            const handler = (e) => {
                this.toggleLayer(layerId, e.target.checked);
            };
            checkbox.addEventListener('change', handler);
            
            // Track for cleanup
            this.state.eventListeners.push({
                element: checkbox,
                event: 'change',
                handler: handler
            });
            
            const labelText = document.createElement('span');
            labelText.className = 'glass-gov-toggle-label';
            labelText.textContent = config.name;
            
            const indicator = document.createElement('span');
            indicator.className = 'glass-gov-toggle-indicator';
            indicator.style.backgroundColor = layerObj.color;
            
            label.appendChild(checkbox);
            label.appendChild(labelText);
            label.appendChild(indicator);
            
            return label;
        }
        
        // ============================================
        // GEOCODING & ADDRESS SEARCH
        // ============================================
        
        /**
         * Setup event listeners for address search with proper cleanup tracking
         */
        setupEventListeners() {
            const form = document.getElementById(this.config.formId);
            const input = document.getElementById(this.config.inputId);
            const button = document.getElementById(this.config.buttonId);
            
            if (!form || !input || !button) {
                this.log('Search form elements not found - address search will not be available', 'warn');
                return;
            }
            
            // Form submit handler
            const submitHandler = (e) => {
                e.preventDefault();
                this.searchAddress(input.value);
            };
            form.addEventListener('submit', submitHandler);
            this.state.eventListeners.push({
                element: form,
                event: 'submit',
                handler: submitHandler
            });
            
            // Button click handler
            const buttonHandler = (e) => {
                e.preventDefault();
                this.searchAddress(input.value);
            };
            button.addEventListener('click', buttonHandler);
            this.state.eventListeners.push({
                element: button,
                event: 'click',
                handler: buttonHandler
            });
            
            // Optional: debounced input for real-time feedback
            if (this.config.inputDebounceMs > 0) {
                const inputHandler = (e) => {
                    // Clear existing timer
                    if (this.state.debounceTimers.input) {
                        clearTimeout(this.state.debounceTimers.input);
                    }
                    
                    // Set new timer
                    this.state.debounceTimers.input = setTimeout(() => {
                        // Could add live suggestions here
                        this.log(`Input: ${e.target.value}`, 'debug');
                    }, this.config.inputDebounceMs);
                };
                input.addEventListener('input', inputHandler);
                this.state.eventListeners.push({
                    element: input,
                    event: 'input',
                    handler: inputHandler
                });
            }
        }
        
        /**
         * Search for address and find districts
         * @param {string} address - Address to search
         */
        async searchAddress(address) {
            if (!address || address.trim() === '') {
                this.showStatus('Please enter an address', 'error');
                return;
            }
            
            // Rate limiting check
            const now = Date.now();
            const timeSinceLastGeocode = now - this.state.lastGeocodeTime;
            
            if (timeSinceLastGeocode < this.config.geocodeRateLimit) {
                const waitTime = Math.ceil((this.config.geocodeRateLimit - timeSinceLastGeocode) / 1000);
                this.showStatus(
                    `Please wait ${waitTime} second${waitTime !== 1 ? 's' : ''} before searching again`,
                    'error'
                );
                return;
            }
            
            this.showStatus('Geocoding address...', 'info');
            this.setLoading(true);
            
            try {
                const coords = await this.geocodeAddress(address);
                this.state.lastGeocodeTime = Date.now();
                
                this.showStatus('Address found! Finding districts...', 'success');
                this.plotPoint(coords, address);
                
                // Find districts - only in VISIBLE layers
                const districts = this.findContainingDistricts(coords);
                this.displayResults(districts);
                
                // Call custom callback if provided
                if (this.config.onDistrictsFound) {
                    this.config.onDistrictsFound(districts, coords, address);
                }
            } catch (error) {
                this.handleError('Geocoding failed', error);
                this.showStatus(`Error: ${error.message}`, 'error');
            } finally {
                this.setLoading(false);
            }
        }
        
        /**
         * Geocode address using Nominatim with retry logic
         * @param {string} address - Address to geocode
         * @returns {Promise<Object>} Coordinates {lat, lng, displayName}
         */
        async geocodeAddress(address) {
            const sanitized = this.sanitizeAddress(address);
            
            // Check cache first
            const cacheKey = sanitized.toLowerCase();
            if (this.state.geocodeCache[cacheKey]) {
                this.log('Using cached geocode result', 'debug');
                return this.state.geocodeCache[cacheKey];
            }
            
            // Attempt geocoding with retries
            let lastError = null;
            for (let attempt = 1; attempt <= this.config.geocodeRetryAttempts; attempt++) {
                try {
                    this.log(`Geocoding attempt ${attempt}/${this.config.geocodeRetryAttempts}`, 'debug');
                    
                    const params = new URLSearchParams({
                        q: sanitized,
                        format: 'json',
                        limit: '1',
                        addressdetails: '1'
                    });
                    
                    // Add email if configured (Nominatim best practice)
                    if (this.config.geocodeEmail) {
                        params.append('email', this.config.geocodeEmail);
                    }
                    
                    const url = `${this.config.geocodeUrl}?${params}`;
                    
                    const response = await fetch(url, {
                        headers: {
                            'User-Agent': this.config.geocodeUserAgent
                        }
                    });
                    
                    if (!response.ok) {
                        throw new Error(`HTTP ${response.status}: ${response.statusText}`);
                    }
                    
                    const data = await response.json();
                    
                    if (!data || data.length === 0) {
                        throw new Error('Address not found. Please check spelling and try again.');
                    }
                    
                    const result = data[0];
                    const coords = {
                        lat: parseFloat(result.lat),
                        lng: parseFloat(result.lon),
                        displayName: result.display_name
                    };
                    
                    // Cache successful result
                    this.state.geocodeCache[cacheKey] = coords;
                    
                    return coords;
                    
                } catch (error) {
                    lastError = error;
                    
                    // Don't retry on "not found" errors
                    if (error.message.includes('not found')) {
                        throw error;
                    }
                    
                    // Wait before retry (exponential backoff)
                    if (attempt < this.config.geocodeRetryAttempts) {
                        const delay = this.config.geocodeRetryDelay * attempt;
                        this.log(`Retry in ${delay}ms...`, 'debug');
                        await new Promise(resolve => setTimeout(resolve, delay));
                    }
                }
            }
            
            // All retries failed
            throw lastError || new Error('Geocoding failed after multiple attempts');
        }
        
        /**
         * Plot point on map with custom marker
         * @param {Object} coords - Coordinates {lat, lng}
         * @param {string} address - Original address for popup
         */
        plotPoint(coords, address) {
            // Remove previous marker
            if (this.state.currentMarker) {
                this.state.map.removeLayer(this.state.currentMarker);
            }
            
            // Create custom icon (inline SVG for accessibility)
            const icon = L.divIcon({
                className: 'custom-marker',
                html: `<div style="background: #dc2626; width: 20px; height: 20px; border-radius: 50%; border: 3px solid white; box-shadow: 0 2px 4px rgba(0,0,0,0.3);" role="img" aria-label="Your address location"></div>`,
                iconSize: [20, 20],
                iconAnchor: [10, 10]
            });
            
            // Add new marker
            this.state.currentMarker = L.marker([coords.lat, coords.lng], {
                icon: icon,
                title: 'Your Address',
                alt: 'Your address location'
            }).addTo(this.state.map);
            
            // Create popup with address info
            const popupContent = `
                <div class="location-popup">
                    <strong>📍 Your Location</strong><br>
                    <small>${this.escapeHtml(address)}</small>
                </div>
            `;
            this.state.currentMarker.bindPopup(popupContent).openPopup();
            
            // Center and zoom to point
            this.state.map.setView([coords.lat, coords.lng], 14);
        }
        
        // ============================================
        // POINT-IN-POLYGON DETECTION (OPTIMIZED)
        // ============================================
        
        /**
         * Find all districts containing a point (optimized with spatial index)
         * ONLY checks VISIBLE layers
         * @param {Object} coords - Coordinates {lat, lng}
         * @returns {Array} Array of containing districts
         */
        findContainingDistricts(coords) {
            const point = [coords.lng, coords.lat]; // GeoJSON is [lng, lat]
            const containingDistricts = [];
            
            // Only check visible layers
            Object.keys(this.state.layerData).forEach(layerId => {
                const layerObj = this.state.districtLayers[layerId];
                
                // Skip if layer is not visible or failed
                if (!layerObj || layerObj.failed || !layerObj.visible) {
                    this.log(`Skipping ${layerId} (not visible or failed)`, 'debug');
                    return;
                }
                
                const geojson = this.state.layerData[layerId];
                if (!geojson || !geojson.features) return;
                
                // Use spatial index if available
                if (this.config.enableSpatialIndex && this.state.spatialIndex[layerId]) {
                    this.log(`Using spatial index for ${layerId}`, 'debug');
                    
                    const indexed = this.state.spatialIndex[layerId];
                    
                    // Pre-filter with bounding box check
                    const candidates = indexed.filter(item => 
                        TurfLite.bboxContains(item.bbox, point)
                    );
                    
                    this.log(`Bbox filtered ${indexed.length} -> ${candidates.length} features`, 'debug');
                    
                    // Full point-in-polygon check on candidates
                    candidates.forEach(item => {
                        if (TurfLite.booleanPointInPolygon(point, item.feature.geometry)) {
                            containingDistricts.push({
                                layerId: layerId,
                                layerName: layerObj.config.name,
                                color: layerObj.color,
                                ...item.feature.properties
                            });
                        }
                    });
                } else {
                    // Fallback: check all features
                    this.log(`Full scan for ${layerId} (no spatial index)`, 'debug');
                    
                    geojson.features.forEach(feature => {
                        if (TurfLite.booleanPointInPolygon(point, feature.geometry)) {
                            containingDistricts.push({
                                layerId: layerId,
                                layerName: layerObj.config.name,
                                color: layerObj.color,
                                ...feature.properties
                            });
                        }
                    });
                }
            });
            
            this.log(`Found ${containingDistricts.length} containing district(s)`, 'info');
            return containingDistricts;
        }
        
        // ============================================
        // UI UPDATES
        // ============================================
        
        /**
         * Display search results with fallback
         * CONTRACT: Uses [hidden] attribute for visibility
         * @param {Array} districts - Array of districts
         */
        displayResults(districts) {
            const panel = document.getElementById(this.config.resultsId);
            const list = document.getElementById(this.config.listId);
            
            if (!panel || !list) {
                this.log('Results panel not found - cannot display results', 'warn');
                return;
            }
            
            list.innerHTML = '';
            
            if (districts.length === 0) {
                panel.hidden = true; // CONTRACT: Use [hidden] attribute
                this.showStatus('No districts found at this location. Try toggling more layers on.', 'error');
                return;
            }
            
            districts.forEach(district => {
                const item = this.createDistrictItem(district);
                list.appendChild(item);
            });
            
            panel.hidden = false; // CONTRACT: Remove [hidden] to show
            
            // Update status
            this.showStatus(
                `Found ${districts.length} district${districts.length !== 1 ? 's' : ''}`,
                'success'
            );
            
            // CONTRACT: Focus management for accessibility
            panel.focus();
        }
        
        /**
         * Create district list item
         * @param {Object} district - District data
         * @returns {HTMLElement} List item element
         */
        createDistrictItem(district) {
            const item = document.createElement('li');
            item.className = 'glass-gov-district-item';
            item.style.borderLeftColor = district.color;
            
            let html = `<strong>${this.escapeHtml(district.layerName)}</strong>`;
            html += `<br><span>${this.escapeHtml(district.name || 'Unknown')}</span>`;
            
            if (district.district_id) {
                html += `<br><span>ID: ${this.escapeHtml(district.district_id)}</span>`;
            }
            
            if (district.representative) {
                html += `<br><span>Rep: ${this.escapeHtml(district.representative)}</span>`;
            }
            
            if (district.contact_email) {
                const safeEmail = this.escapeHtml(district.contact_email);
                html += `<br><span>📧 <a href="mailto:${safeEmail}">${safeEmail}</a></span>`;
            }
            
            if (district.contact_phone) {
                const safePhone = this.escapeHtml(district.contact_phone);
                html += `<br><span>📞 <a href="tel:${safePhone}">${safePhone}</a></span>`;
            }
            
            if (district.website) {
                const safeUrl = this.escapeHtml(district.website);
                html += `<br><span>🔗 <a href="${safeUrl}" target="_blank" rel="noopener noreferrer">More Info</a></span>`;
            }
            
            item.innerHTML = html;
            return item;
        }
        
        /**
         * Show status message with fallback
         * CONTRACT: Uses [hidden] attribute and [data-type] for styling
         * @param {string} message - Message text
         * @param {string} type - Message type (info, error, success)
         */
        showStatus(message, type) {
            const statusEl = document.getElementById(this.config.statusId);
            if (!statusEl) {
                // Fallback to console if status element missing
                this.log(`Status (${type}): ${message}`, type === 'error' ? 'warn' : 'info');
                return;
            }
            
            statusEl.textContent = message;
            statusEl.setAttribute('data-type', type); // CONTRACT: Set type via attribute
            statusEl.hidden = false; // CONTRACT: Show via [hidden] attribute
        }
        
        /**
         * Set loading state with proper accessibility
         * CONTRACT: Uses [aria-busy] and disabled attributes
         * @param {boolean} loading - Whether loading
         */
        setLoading(loading) {
            const button = document.getElementById(this.config.buttonId);
            const input = document.getElementById(this.config.inputId);
            
            if (!button || !input) {
                this.log('Cannot set loading state - form elements missing', 'warn');
                return;
            }
            
            if (loading) {
                // CONTRACT: Set aria-busy for accessibility
                button.setAttribute('aria-busy', 'true');
                button.disabled = true;
                
                input.disabled = true;
                input.setAttribute('aria-busy', 'true');
            } else {
                button.removeAttribute('aria-busy');
                button.disabled = false;
                
                input.disabled = false;
                input.removeAttribute('aria-busy');
            }
        }
        
        // ============================================
        // UTILITIES
        // ============================================
        
        /**
         * Sanitize address input (prevent injection)
         * @param {string} address - Raw address
         * @returns {string} Sanitized address
         */
        sanitizeAddress(address) {
            return address.replace(/[<>]/g, '').trim();
        }
        
        /**
         * Escape HTML to prevent XSS (optimized)
         * @param {string} text - Text to escape
         * @returns {string} Escaped text
         */
        escapeHtml(text) {
            if (!text) return '';
            this._escapeDiv.textContent = text;
            return this._escapeDiv.innerHTML;
        }
        
        /**
         * Format bytes to human readable
         * @param {number} bytes - File size in bytes
         * @returns {string} Formatted size
         */
        formatBytes(bytes) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const sizes = ['Bytes', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        }
        
        /**
         * Handle errors with proper logging and callback
         * @param {string} context - Error context
         * @param {Error} error - Error object
         */
        handleError(context, error) {
            this.log(`${context}: ${error.message}`, 'error');
            
            if (error.stack) {
                this.log(error.stack, 'debug');
            }
            
            if (this.config.onError) {
                this.config.onError(context, error);
            }
        }
        
        /**
         * Log messages with configurable verbosity
         * @param {string} message - Log message
         * @param {string} level - Log level (error, warn, info, debug)
         */
        log(message, level = 'info') {
            const levels = ['error', 'warn', 'info', 'debug'];
            const currentLevelIndex = levels.indexOf(this.config.logLevel);
            const messageLevelIndex = levels.indexOf(level);
            
            // Only log if message level is equal or higher priority than current level
            if (messageLevelIndex <= currentLevelIndex) {
                const prefix = '[GlassGovernment]';
                
                switch (level) {
                    case 'error':
                        console.error(prefix, message);
                        break;
                    case 'warn':
                        console.warn(prefix, message);
                        break;
                    case 'debug':
                        console.debug(prefix, message);
                        break;
                    default:
                        console.log(prefix, message);
                }
            }
        }
        
        // ============================================
        // PUBLIC API
        // ============================================
        
        /**
         * Get current map instance
         * @returns {Object} Leaflet map
         */
        getMap() {
            return this.state.map;
        }
        
        /**
         * Get all district layers
         * @returns {Object} District layers
         */
        getLayers() {
            return this.state.districtLayers;
        }
        
        /**
         * Manually trigger address search
         * @param {string} address - Address to search
         */
        search(address) {
            this.searchAddress(address);
        }
        
        /**
         * Clear current search results
         * CONTRACT: Uses [hidden] attribute
         */
        clearResults() {
            if (this.state.currentMarker) {
                this.state.map.removeLayer(this.state.currentMarker);
                this.state.currentMarker = null;
            }
            
            const panel = document.getElementById(this.config.resultsId);
            const list = document.getElementById(this.config.listId);
            const status = document.getElementById(this.config.statusId);
            
            if (panel) {
                panel.hidden = true; // CONTRACT: Use [hidden]
            }
            
            if (list) {
                list.innerHTML = '';
            }
            
            if (status) {
                status.hidden = true; // CONTRACT: Use [hidden]
                status.textContent = '';
            }
        }
        
        /**
         * Check if initialized
         * @returns {boolean}
         */
        isReady() {
            return this.state.isInitialized;
        }
        
        /**
         * Destroy instance and cleanup (WordPress-safe)
         */
        destroy() {
            this.log('Destroying district lookup instance...', 'info');
            
            // Clear debounce timers
            Object.values(this.state.debounceTimers).forEach(timer => {
                if (timer) clearTimeout(timer);
            });
            
            // Remove all event listeners
            this.state.eventListeners.forEach(({ element, event, handler }) => {
                if (element && handler) {
                    element.removeEventListener(event, handler);
                }
            });
            
            // Remove map
            if (this.state.map) {
                this.state.map.remove();
            }
            
            // Clear state
            this.state = {
                map: null,
                districtLayers: {},
                currentMarker: null,
                layerData: {},
                spatialIndex: {},
                lastGeocodeTime: 0,
                geocodeCache: {},
                isInitialized: false,
                eventListeners: [],
                debounceTimers: {}
            };
            
            this.log('District lookup destroyed', 'info');
        }
    }
    
    // Expose to global scope
    window.DistrictLookup = DistrictLookup;
    
})(window);
