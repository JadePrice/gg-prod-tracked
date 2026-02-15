/**
 * GlassGovernment District Lookup - Production Grade v2.2.1 (audited + revised)
 * Vanilla JavaScript module for WordPress integration
 *
 * Key fixes in this revision:
 * - Mixed content defense: normalize GeoJSON URLs to HTTPS on HTTPS pages
 * - URL resolution: supports relative paths and scheme-relative URLs
 * - Browser-safe geocoding: does NOT attempt to set forbidden User-Agent header
 * - Accessibility: results panel gets tabindex=-1 before focus
 * - Better fetch error messages for layer loading
 *
 * Notes:
 * - Best practice is still to generate correct HTTPS GeoJSON URLs in PHP using plugins_url()/plugin_dir_url()
 * - If Cloudflare Rocket Loader causes ordering issues, exclude this script from Rocket Loader.
 */

(function (window) {
  'use strict';

  /**
   * Turf.js minimal polyfill for point-in-polygon + bbox
   */
  const TurfLite = {
    booleanPointInPolygon: function (point, polygon) {
      const type = polygon.type;
      const coords = polygon.coordinates;

      if (type === 'Polygon') return this._pointInPolygon(point, coords);
      if (type === 'MultiPolygon') {
        for (let i = 0; i < coords.length; i++) {
          if (this._pointInPolygon(point, coords[i])) return true;
        }
      }
      return false;
    },

    _pointInPolygon: function (point, rings) {
      if (!this._pointInRing(point, rings[0])) return false;
      for (let i = 1; i < rings.length; i++) {
        if (this._pointInRing(point, rings[i])) return false;
      }
      return true;
    },

    _pointInRing: function (point, ring) {
      let inside = false;
      const x = point[0];
      const y = point[1];

      for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
        const xi = ring[i][0];
        const yi = ring[i][1];
        const xj = ring[j][0];
        const yj = ring[j][1];

        const denom = (yj - yi);
        const intersect =
          ((yi > y) !== (yj > y)) &&
          (denom !== 0) &&
          (x < ((xj - xi) * (y - yi)) / denom + xi);

        if (intersect) inside = !inside;
      }

      return inside;
    },

    bbox: function (geometry) {
      let minLng = Infinity, minLat = Infinity, maxLng = -Infinity, maxLat = -Infinity;

      const processCoords = (coords) => {
        if (typeof coords[0] === 'number') {
          minLng = Math.min(minLng, coords[0]);
          maxLng = Math.max(maxLng, coords[0]);
          minLat = Math.min(minLat, coords[1]);
          maxLat = Math.max(maxLat, coords[1]);
        } else {
          coords.forEach(processCoords);
        }
      };

      processCoords(geometry.coordinates);
      return [minLng, minLat, maxLng, maxLat];
    },

    bboxContains: function (bbox, point) {
      return (
        point[0] >= bbox[0] &&
        point[0] <= bbox[2] &&
        point[1] >= bbox[1] &&
        point[1] <= bbox[3]
      );
    }
  };

  class DistrictLookup {
    constructor(config = {}) {
      // Optional: WordPress-localized global config (wp_localize_script)
      const wpCfg = (window.GG_DISTRICT_LOOKUP && typeof window.GG_DISTRICT_LOOKUP === 'object')
        ? window.GG_DISTRICT_LOOKUP
        : {};

      const merged = Object.assign({}, wpCfg, config);

      this.config = {
        // DOM element IDs
        mapId: merged.mapId || 'glass-gov-map',
        formId: merged.formId || 'addressForm',
        inputId: merged.inputId || 'addressInput',
        buttonId: merged.buttonId || 'searchButton',
        statusId: merged.statusId || 'statusMessage',
        togglesId: merged.togglesId || 'layerToggles',
        resultsId: merged.resultsId || 'resultsPanel',
        listId: merged.listId || 'districtList',

        // Map settings
        defaultCenter: merged.defaultCenter || [43.0731, -89.4012],
        defaultZoom: merged.defaultZoom || 12,
        maxZoom: merged.maxZoom || 18,

        // Geocoding configuration
        geocodeUrl: merged.geocodeUrl || 'https://nominatim.openstreetmap.org/search',
        geocodeEmail: merged.geocodeEmail || null, // recommended for production use
        geocodeUserAgent: merged.geocodeUserAgent || 'GlassGovernment/2.2', // browser cannot set UA header
        geocodeRateLimit: merged.geocodeRateLimit || 1000, // ms
        geocodeRetryAttempts: merged.geocodeRetryAttempts || 3,
        geocodeRetryDelay: merged.geocodeRetryDelay || 2000,

        // Performance settings
        fileSizeWarningThreshold: merged.fileSizeWarningThreshold || 5 * 1024 * 1024, // 5MB
        lazyLoad: merged.lazyLoad !== undefined ? merged.lazyLoad : false,
        enableSpatialIndex: merged.enableSpatialIndex !== undefined ? merged.enableSpatialIndex : true,
        inputDebounceMs: merged.inputDebounceMs || 300,

        // Mixed content defense (true: upgrade http->https when page is https)
        forceHttps: merged.forceHttps !== undefined ? merged.forceHttps : true,

        // District layer configuration
        districts: Array.isArray(merged.districts) ? merged.districts : [],

        // Layer colors
        layerColors: merged.layerColors || {
          ward: '#dc2626',
          alder: '#2563eb',
          council: '#16a34a',
          school: '#9333ea',
          county: '#ea580c',
          default: '#64748b'
        },

        // Callbacks
        onDistrictsFound: merged.onDistrictsFound || null,
        onError: merged.onError || null,
        onLayerLoaded: merged.onLayerLoaded || null,

        // Internationalization
        i18n: merged.i18n || {
          loading: 'Loading...',
          error: 'Something went wrong.',
          noResults: 'No districts found.',
          geocodeError: 'Geocoding failed.',
          addressNotFound: 'Address not found. Check spelling.'
        },

        // Logging
        logLevel: merged.logLevel || 'warn' // error|warn|info|debug
      };

      if (!this.config.geocodeEmail) {
        this.log(
          'WARNING: geocodeEmail not configured. Nominatim requests should include an email for production use.',
          'warn'
        );
      }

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

      this._escapeDiv = document.createElement('div');

      this.init();
    }

    async init() {
      try {
        this.log('Initializing GlassGovernment District Lookup...', 'info');

        if (typeof window.L === 'undefined') {
          throw new Error('Leaflet is not loaded. Enqueue Leaflet before district-lookup.js.');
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

    initMap() {
      const mapElement = document.getElementById(this.config.mapId);
      if (!mapElement) throw new Error(`Map container #${this.config.mapId} not found`);

      this.state.map = window.L.map(this.config.mapId, {
        center: this.config.defaultCenter,
        zoom: this.config.defaultZoom,
        maxZoom: this.config.maxZoom,
        scrollWheelZoom: true,
        keyboard: true,
        keyboardPanDelta: 80,
        zoomControl: true,
        attributionControl: true
      });

      // Ensure CSS height rules can target Leaflet container
      mapElement.classList.add('leaflet-container');

      window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution:
          '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        maxZoom: this.config.maxZoom
      }).addTo(this.state.map);

      window.L.control.scale({ imperial: true, metric: true, position: 'bottomleft' })
        .addTo(this.state.map);

      this.log('Map initialized', 'debug');
    }

    // ============================================
    // DISTRICT LAYER MANAGEMENT
    // ============================================

    async loadAllDistricts() {
      if (!this.config.districts.length) {
        this.log('No districts configured', 'warn');
        return;
      }

      // Normalize all configured URLs up front to avoid mixed content
      this.config.districts = this.config.districts.map(d => {
        return Object.assign({}, d, { url: this.resolveUrl(d.url) });
      });

      if (this.config.lazyLoad) {
        this.log('Lazy loading enabled - layers load on demand', 'info');
        this.createLayerTogglesSkeleton();
        return;
      }

      const results = await Promise.allSettled(
        this.config.districts.map(d => this.loadDistrictLayer(d))
      );

      const failures = results.filter(r => r.status === 'rejected');
      if (failures.length) this.log(`${failures.length} layer(s) failed to load`, 'warn');

      this.createLayerToggles();
    }

    createLayerTogglesSkeleton() {
      const container = document.getElementById(this.config.togglesId);
      if (!container) {
        this.log('Layer toggles container not found', 'warn');
        return;
      }

      container.innerHTML = '';

      this.config.districts.forEach(d => {
        const fauxObj = {
          layer: null,
          visible: d.visible !== false,
          config: d,
          color: this.config.layerColors[d.id] || this.config.layerColors.default,
          failed: false
        };

        // Seed layer state so toggles can function before lazy load completes
        this.state.districtLayers[d.id] = this.state.districtLayers[d.id] || fauxObj;

        container.appendChild(this.createToggleElement(d.id, d, fauxObj));
      });
    }

    /**
     * Resolve URL to avoid mixed content and support relative paths:
     * - scheme-relative //example.com stays scheme-relative
     * - absolute http(s) URLs are optionally upgraded to https if page is https
     * - relative URLs become absolute to current origin
     */
    resolveUrl(url) {
      if (!url || typeof url !== 'string') return url;

      // scheme-relative
      if (url.startsWith('//')) return url;

      // absolute
      if (/^https?:\/\//i.test(url)) {
        if (this.config.forceHttps && window.location.protocol === 'https:' && url.startsWith('http://')) {
          return url.replace(/^http:\/\//i, 'https://');
        }
        return url;
      }

      // relative -> absolute
      try {
        const abs = new URL(url, window.location.origin).toString();
        if (this.config.forceHttps && window.location.protocol === 'https:' && abs.startsWith('http://')) {
          return abs.replace(/^http:\/\//i, 'https://');
        }
        return abs;
      } catch (_) {
        return url;
      }
    }

    async loadDistrictLayer(districtConfig) {
      const layerId = districtConfig.id;
      const url = this.resolveUrl(districtConfig.url);

      try {
        this.log(`Loading ${districtConfig.name}...`, 'debug');

        // Mixed content hard-fail early
        if (window.location.protocol === 'https:' && /^http:\/\//i.test(url)) {
          throw new Error('Blocked mixed content (http on https). Use https URL for GeoJSON.');
        }

        // Optional size check
        const size = await this.checkFileSize(url);
        if (size > this.config.fileSizeWarningThreshold) {
          this.log(
            `Warning: ${districtConfig.name} is large (${this.formatBytes(size)}). Consider simplifying or lazy loading.`,
            'warn'
          );
        }

        const response = await fetch(url, { credentials: 'same-origin' });

        if (!response.ok) {
          throw new Error(`GeoJSON HTTP ${response.status}: ${response.statusText}`);
        }

        const geojson = await response.json();

        this.validateGeoJSON(geojson, districtConfig.name);
        this.addGeoJSONLayer(Object.assign({}, districtConfig, { url }), geojson);

        this.log(`Loaded ${districtConfig.name} (${geojson.features.length} features)`, 'info');

        if (this.config.onLayerLoaded) this.config.onLayerLoaded(layerId, geojson);
      } catch (error) {
        this.handleError(`Failed to load ${districtConfig.name}`, this.enrichFetchError(error, url));

        this.state.districtLayers[layerId] = {
          failed: true,
          error: (error && error.message) ? error.message : String(error || 'Unknown error'),
          config: Object.assign({}, districtConfig, { url })
        };
      }
    }

    enrichFetchError(error, url) {
      const msg = (error && error.message) ? error.message : String(error || 'Unknown error');
      if (msg === 'Failed to fetch') {
        return new Error(
          `Failed to fetch GeoJSON. Possible causes: CORS blocked, redirect to HTML, 404, or network error. URL: ${url}`
        );
      }
      return error;
    }

    async checkFileSize(url) {
      try {
        if (window.location.protocol === 'https:' && /^http:\/\//i.test(url)) return 0;
        const resp = await fetch(url, { method: 'HEAD', credentials: 'same-origin' });
        const cl = resp.headers.get('Content-Length');
        return cl ? parseInt(cl, 10) : 0;
      } catch (_) {
        return 0;
      }
    }

    validateGeoJSON(geojson, layerName) {
      if (!geojson || geojson.type !== 'FeatureCollection') {
        throw new Error(`${layerName}: invalid GeoJSON (expected FeatureCollection)`);
      }
      if (!Array.isArray(geojson.features)) {
        throw new Error(`${layerName}: invalid GeoJSON (features must be an array)`);
      }

      // Lightweight sample validation
      if (geojson.features.length > 0) {
        const f = geojson.features[0];
        if (f.type !== 'Feature') throw new Error(`${layerName}: invalid feature type`);
        if (!f.geometry || !f.geometry.type) throw new Error(`${layerName}: feature missing geometry`);
        if (!['Polygon', 'MultiPolygon'].includes(f.geometry.type)) {
          throw new Error(`${layerName}: unsupported geometry type "${f.geometry.type}"`);
        }
        if (!f.properties || typeof f.properties !== 'object') {
          throw new Error(`${layerName}: feature missing properties object`);
        }
      }
    }

    addGeoJSONLayer(config, geojson) {
      const layerId = config.id;

      this.state.layerData[layerId] = geojson;

      if (this.config.enableSpatialIndex) {
        this.state.spatialIndex[layerId] = geojson.features.map(feature => ({
          bbox: TurfLite.bbox(feature.geometry),
          feature
        }));
      }

      const color = this.config.layerColors[layerId] || this.config.layerColors.default;

      const layer = window.L.geoJSON(geojson, {
        style: {
          color,
          weight: 2,
          opacity: 0.8,
          fillOpacity: 0.2,
          className: `district-layer district-${layerId}`
        },
        onEachFeature: (feature, lyr) => this.setupFeatureInteractions(feature, lyr, config)
      });

      this.state.districtLayers[layerId] = {
        layer,
        visible: config.visible !== false,
        config,
        color,
        failed: false
      };

      if (config.visible !== false) layer.addTo(this.state.map);
    }

    setupFeatureInteractions(feature, layer, config) {
      const popupContent = this.createPopupContent(feature.properties, config);
      layer.bindPopup(popupContent);

      layer.on('mouseover', function () {
        if (!window.L.Browser.mobile) {
          this.setStyle({ weight: 3, fillOpacity: 0.4 });
          this.openPopup();
        }
      });

      layer.on('mouseout', function () {
        if (!window.L.Browser.mobile) {
          this.setStyle({ weight: 2, fillOpacity: 0.2 });
          this.closePopup();
        }
      });

      layer.on('click', function () {
        this.openPopup();
      });
    }

    createPopupContent(props, config) {
      const display = this.extractDistrictDisplay(props, config);

      let html = `<div class="district-popup">`;
      html += `<strong>${this.escapeHtml(display.name)}</strong>`;
      html += `<br><small>${this.escapeHtml(display.layerName)}</small>`;

      if (display.id) html += `<br><small>ID: ${this.escapeHtml(display.id)}</small>`;
      if (display.representative) html += `<br>Rep: ${this.escapeHtml(display.representative)}`;

      if (display.contactEmail) {
        const e = this.escapeHtml(display.contactEmail);
        html += `<br>Email: <a href="mailto:${e}">${e}</a>`;
      }

      if (display.contactPhone) {
        const p = this.escapeHtml(display.contactPhone);
        html += `<br>Phone: <a href="tel:${p}">${p}</a>`;
      }

      if (display.website) {
        const u = this.escapeHtml(display.website);
        html += `<br><a href="${u}" target="_blank" rel="noopener noreferrer">Website</a>`;
      }

      html += `</div>`;
      return html;
    }

    toggleLayer(layerId, visible) {
      const layerObj = this.state.districtLayers[layerId];
      if (!layerObj || layerObj.failed) {
        this.log(`Layer ${layerId} not available`, 'warn');
        return;
      }

      // Lazy load if checked on and not loaded yet
      if (visible && !layerObj.layer && this.config.lazyLoad) {
        const cfg = this.config.districts.find(d => d.id === layerId);
        if (cfg) {
          this.loadDistrictLayer(cfg).then(() => {
            const re = this.state.districtLayers[layerId];
            if (re && !re.failed && re.layer) re.layer.addTo(this.state.map);
          });
        }
      } else if (layerObj.layer) {
        if (visible) layerObj.layer.addTo(this.state.map);
        else this.state.map.removeLayer(layerObj.layer);
      }

      layerObj.visible = visible;
    }

    createLayerToggles() {
      const container = document.getElementById(this.config.togglesId);
      if (!container) {
        this.log('Layer toggles container not found', 'warn');
        return;
      }

      container.innerHTML = '';

      Object.keys(this.state.districtLayers).forEach(layerId => {
        const layerObj = this.state.districtLayers[layerId];
        if (!layerObj || layerObj.failed) return;
        container.appendChild(this.createToggleElement(layerId, layerObj.config, layerObj));
      });
    }

    createToggleElement(layerId, config, layerObj) {
      const label = document.createElement('label');
      label.className = 'glass-gov-toggle';

      const checkbox = document.createElement('input');
      checkbox.type = 'checkbox';
      checkbox.id = `toggle-${layerId}`;
      checkbox.checked = !!layerObj.visible;

      const handler = (e) => this.toggleLayer(layerId, e.target.checked);
      checkbox.addEventListener('change', handler);

      this.state.eventListeners.push({ element: checkbox, event: 'change', handler });

      const labelText = document.createElement('span');
      labelText.className = 'glass-gov-toggle-label';
      labelText.textContent = config.name || layerId;

      const indicator = document.createElement('span');
      indicator.className = 'glass-gov-toggle-indicator';
      indicator.style.backgroundColor = layerObj.color || this.config.layerColors.default;

      label.appendChild(checkbox);
      label.appendChild(labelText);
      label.appendChild(indicator);

      return label;
    }

    // ============================================
    // EVENT LISTENERS
    // ============================================

    setupEventListeners() {
      const form = document.getElementById(this.config.formId);
      const input = document.getElementById(this.config.inputId);
      const button = document.getElementById(this.config.buttonId);

      if (!form || !input || !button) {
        this.log('Search form elements not found', 'warn');
        return;
      }

      const submitHandler = (e) => {
        e.preventDefault();
        this.searchAddress(input.value);
      };
      form.addEventListener('submit', submitHandler);
      this.state.eventListeners.push({ element: form, event: 'submit', handler: submitHandler });

      const buttonHandler = (e) => {
        e.preventDefault();
        this.searchAddress(input.value);
      };
      button.addEventListener('click', buttonHandler);
      this.state.eventListeners.push({ element: button, event: 'click', handler: buttonHandler });

      if (this.config.inputDebounceMs > 0) {
        const inputHandler = (e) => {
          if (this.state.debounceTimers.input) clearTimeout(this.state.debounceTimers.input);
          this.state.debounceTimers.input = setTimeout(() => {
            this.log(`Input: ${e.target.value}`, 'debug');
          }, this.config.inputDebounceMs);
        };
        input.addEventListener('input', inputHandler);
        this.state.eventListeners.push({ element: input, event: 'input', handler: inputHandler });
      }
    }

    // ============================================
    // GEOCODING & SEARCH
    // ============================================

    async searchAddress(address) {
      if (!address || String(address).trim() === '') {
        this.showStatus('Please enter an address', 'error');
        return;
      }

      const now = Date.now();
      const dt = now - this.state.lastGeocodeTime;
      if (dt < this.config.geocodeRateLimit) {
        const waitTime = Math.ceil((this.config.geocodeRateLimit - dt) / 1000);
        this.showStatus(`Please wait ${waitTime} second${waitTime !== 1 ? 's' : ''} and try again.`, 'error');
        return;
      }

      this.showStatus(this.config.i18n.loading, 'info');
      this.setLoading(true);

      try {
        const coords = await this.geocodeAddress(address);
        this.state.lastGeocodeTime = Date.now();

        this.plotPoint(coords, address);

        const districts = this.findContainingDistricts(coords);
        this.displayResults(districts);

        if (this.config.onDistrictsFound) this.config.onDistrictsFound(districts, coords, address);
      } catch (error) {
        this.handleError('Geocoding failed', error);
        this.showStatus(`Error: ${error.message}`, 'error');
      } finally {
        this.setLoading(false);
      }
    }

    async geocodeAddress(address) {
      const sanitized = this.sanitizeAddress(address);
      const cacheKey = sanitized.toLowerCase();

      if (this.state.geocodeCache[cacheKey]) return this.state.geocodeCache[cacheKey];

      let lastError = null;

      for (let attempt = 1; attempt <= this.config.geocodeRetryAttempts; attempt++) {
        try {
          const params = new URLSearchParams({
            q: sanitized,
            format: 'json',
            limit: '1',
            addressdetails: '1'
          });

          if (this.config.geocodeEmail) params.append('email', this.config.geocodeEmail);

          const url = `${this.config.geocodeUrl}?${params.toString()}`;

          // Browser cannot set User-Agent header. Keep it simple.
          const response = await fetch(url, { method: 'GET' });

          if (!response.ok) throw new Error(`HTTP ${response.status}: ${response.statusText}`);

          const data = await response.json();
          if (!data || data.length === 0) throw new Error('Address not found. Check spelling and try again.');

          const result = data[0];
          const coords = {
            lat: parseFloat(result.lat),
            lng: parseFloat(result.lon),
            displayName: result.display_name
          };

          this.state.geocodeCache[cacheKey] = coords;
          return coords;
        } catch (err) {
          lastError = err;

          if (String(err.message || '').toLowerCase().includes('not found')) throw err;

          if (attempt < this.config.geocodeRetryAttempts) {
            const delay = this.config.geocodeRetryDelay * attempt;
            await new Promise(r => setTimeout(r, delay));
          }
        }
      }

      throw lastError || new Error('Geocoding failed after multiple attempts');
    }

    plotPoint(coords, address) {
      if (this.state.currentMarker) this.state.map.removeLayer(this.state.currentMarker);

      const icon = window.L.divIcon({
        className: 'custom-marker',
        html:
          `<div style="background:#dc2626;width:20px;height:20px;border-radius:50%;border:3px solid #fff;box-shadow:0 2px 4px rgba(0,0,0,0.3);" role="img" aria-label="Your address location"></div>`,
        iconSize: [20, 20],
        iconAnchor: [10, 10]
      });

      this.state.currentMarker = window.L.marker([coords.lat, coords.lng], {
        icon,
        title: 'Your address',
        alt: 'Your address location'
      }).addTo(this.state.map);

      this.state.currentMarker.bindPopup(
        `<div class="location-popup"><strong>Your Location</strong><br><small>${this.escapeHtml(address)}</small></div>`
      ).openPopup();

      this.state.map.setView([coords.lat, coords.lng], 14);
    }

    // ============================================
    // POINT-IN-POLYGON
    // ============================================

    findContainingDistricts(coords) {
      const point = [coords.lng, coords.lat]; // GeoJSON is [lng, lat]
      const out = [];

      Object.keys(this.state.layerData).forEach(layerId => {
        const layerObj = this.state.districtLayers[layerId];
        if (!layerObj || layerObj.failed || !layerObj.visible) return;

        const geojson = this.state.layerData[layerId];
        if (!geojson || !geojson.features) return;

        if (this.config.enableSpatialIndex && this.state.spatialIndex[layerId]) {
          const indexed = this.state.spatialIndex[layerId];
          const candidates = indexed.filter(item => TurfLite.bboxContains(item.bbox, point));
          candidates.forEach(item => {
            if (TurfLite.booleanPointInPolygon(point, item.feature.geometry)) {
              out.push({
                layerId,
                layerName: layerObj.config.name,
                color: layerObj.color,
                ...item.feature.properties
              });
            }
          });
        } else {
          geojson.features.forEach(feature => {
            if (TurfLite.booleanPointInPolygon(point, feature.geometry)) {
              out.push({
                layerId,
                layerName: layerObj.config.name,
                color: layerObj.color,
                ...feature.properties
              });
            }
          });
        }
      });

      return out;
    }

    // ============================================
    // UI
    // ============================================

    displayResults(districts) {
      const panel = document.getElementById(this.config.resultsId);
      const list = document.getElementById(this.config.listId);

      if (!panel || !list) {
        this.log('Results panel/list not found', 'warn');
        return;
      }

      list.innerHTML = '';

      if (!districts || districts.length === 0) {
        panel.hidden = true;
        this.showStatus(this.config.i18n.noResults, 'error');
        return;
      }

      districts.forEach(d => list.appendChild(this.createDistrictItem(d)));

      panel.hidden = false;

      this.showStatus(`Found ${districts.length} district${districts.length !== 1 ? 's' : ''}`, 'success');

      // Ensure focus is possible
      if (!panel.hasAttribute('tabindex')) panel.setAttribute('tabindex', '-1');
      panel.focus();
    }

    createDistrictItem(district) {
      const item = document.createElement('li');
      item.className = 'glass-gov-district-item';
      item.style.borderLeftColor = district.color || this.config.layerColors.default;

      const display = this.extractDistrictDisplay(district, { name: district.layerName });

      let html = `<strong>${this.escapeHtml(display.layerName)}</strong>`;
      html += `<br><span>${this.escapeHtml(display.name)}</span>`;
      if (display.id) html += `<br><span>ID: ${this.escapeHtml(display.id)}</span>`;
      if (display.representative) html += `<br><span>Rep: ${this.escapeHtml(display.representative)}</span>`;

      if (display.contactEmail) {
        const e = this.escapeHtml(display.contactEmail);
        html += `<br><span>Email: <a href="mailto:${e}">${e}</a></span>`;
      }

      if (display.contactPhone) {
        const p = this.escapeHtml(display.contactPhone);
        html += `<br><span>Phone: <a href="tel:${p}">${p}</a></span>`;
      }

      if (display.website) {
        const u = this.escapeHtml(display.website);
        html += `<br><span><a href="${u}" target="_blank" rel="noopener noreferrer">More info</a></span>`;
      }

      if (display.metadata.length > 0) {
        const details = display.metadata
          .map(entry => `<span>${this.escapeHtml(entry.label)}: ${this.escapeHtml(entry.value)}</span>`)
          .join('<br>');
        html += `<br><small>${details}</small>`;
      }

      item.innerHTML = html;
      return item;
    }

    extractDistrictDisplay(props = {}, config = {}) {
      const name =
        this.firstProperty(props, ['name', 'NAME', 'DistrictName', 'district_name', 'Label', 'label']) ||
        'Unknown District';

      const id = this.firstProperty(props, [
        'district_id', 'DistrictID', 'WardID', 'AlderID', 'SUPERID', 'ASSEMID', 'senid',
        'AldDistric', 'AsmDistric', 'SenDistric', 'DistrictNu', 'WardNumber'
      ]);

      const repFirst = this.firstProperty(props, ['FirstName', 'first_name']);
      const repLast = this.firstProperty(props, ['LastName', 'last_name']);

      const representative =
        this.firstProperty(props, ['representative', 'rep_name', 'REPNAME', 'Representative', 'RepName']) ||
        [repFirst, repLast].filter(Boolean).join(' ').trim();

      const contactEmail = this.firstProperty(props, ['contact_email', 'email', 'EmailAddre', 'EmailAddress']);
      const contactPhone = this.firstProperty(props, ['contact_phone', 'phone', 'Phone', 'PHONENUMBER']);
      const website = this.firstProperty(props, ['website', 'DISTURL', 'url']);

      return {
        name: String(name),
        id: id ? String(id) : '',
        representative: representative ? String(representative) : '',
        contactEmail: contactEmail ? String(contactEmail) : '',
        contactPhone: contactPhone ? String(contactPhone) : '',
        website: website ? String(website) : '',
        layerName: String(config.name || 'District Layer'),
        metadata: this.buildMetadataEntries(props)
      };
    }

    firstProperty(props, keys) {
      for (let i = 0; i < keys.length; i++) {
        const k = keys[i];
        if (!Object.prototype.hasOwnProperty.call(props, k)) continue;
        const v = props[k];
        if (v === null || v === undefined) continue;
        const s = String(v).trim();
        if (s) return s;
      }
      return '';
    }

    buildMetadataEntries(props) {
      const mapping = [
        { key: 'WardNumber', label: 'Ward' },
        { key: 'AldDistric', label: 'Alder district' },
        { key: 'SupDistric', label: 'Supervisor district' },
        { key: 'AsmDistric', label: 'Assembly district' },
        { key: 'SenDistric', label: 'Senate district' },
        { key: 'DistrictNu', label: 'District' },
        { key: 'PARTY', label: 'Party' },
        { key: 'City', label: 'City' },
        { key: 'STATE', label: 'State' },
        { key: 'Zip', label: 'ZIP' }
      ];

      const rows = [];
      mapping.forEach(entry => {
        const value = this.firstProperty(props, [entry.key]);
        if (value) rows.push({ label: entry.label, value });
      });

      return rows.slice(0, 4);
    }

    showStatus(message, type) {
      const statusEl = document.getElementById(this.config.statusId);
      if (!statusEl) {
        this.log(`Status (${type}): ${message}`, type === 'error' ? 'warn' : 'info');
        return;
      }
      statusEl.textContent = message;
      statusEl.setAttribute('data-type', type);
      statusEl.hidden = false;
    }

    setLoading(loading) {
      const button = document.getElementById(this.config.buttonId);
      const input = document.getElementById(this.config.inputId);
      if (!button || !input) return;

      if (loading) {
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

    sanitizeAddress(address) {
      return String(address || '').replace(/[<>]/g, '').trim();
    }

    escapeHtml(text) {
      if (!text) return '';
      this._escapeDiv.textContent = String(text);
      return this._escapeDiv.innerHTML;
    }

    formatBytes(bytes) {
      if (!bytes) return '0 Bytes';
      const k = 1024;
      const sizes = ['Bytes', 'KB', 'MB', 'GB'];
      const i = Math.floor(Math.log(bytes) / Math.log(k));
      return `${parseFloat((bytes / Math.pow(k, i)).toFixed(2))} ${sizes[i]}`;
    }

    handleError(context, error) {
      const msg = (error && error.message) ? error.message : String(error || 'Unknown error');
      this.log(`${context}: ${msg}`, 'error');
      if (error && error.stack) this.log(error.stack, 'debug');
      if (this.config.onError) this.config.onError(context, error);
    }

    log(message, level = 'info') {
      const levels = ['error', 'warn', 'info', 'debug'];
      const current = levels.indexOf(this.config.logLevel);
      const msgLevel = levels.indexOf(level);

      if (msgLevel <= current) {
        const prefix = '[GlassGovernment]';
        if (level === 'error') console.error(prefix, message);
        else if (level === 'warn') console.warn(prefix, message);
        else if (level === 'debug') console.debug(prefix, message);
        else console.log(prefix, message);
      }
    }

    // ============================================
    // PUBLIC API
    // ============================================

    getMap() {
      return this.state.map;
    }

    getLayers() {
      return this.state.districtLayers;
    }

    search(address) {
      this.searchAddress(address);
    }

    clearResults() {
      if (this.state.currentMarker) {
        this.state.map.removeLayer(this.state.currentMarker);
        this.state.currentMarker = null;
      }

      const panel = document.getElementById(this.config.resultsId);
      const list = document.getElementById(this.config.listId);
      const status = document.getElementById(this.config.statusId);

      if (panel) panel.hidden = true;
      if (list) list.innerHTML = '';
      if (status) {
        status.hidden = true;
        status.textContent = '';
      }
    }

    isReady() {
      return this.state.isInitialized;
    }

    destroy() {
      Object.values(this.state.debounceTimers).forEach(t => t && clearTimeout(t));

      this.state.eventListeners.forEach(({ element, event, handler }) => {
        if (element && handler) element.removeEventListener(event, handler);
      });

      if (this.state.map) this.state.map.remove();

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
    }
  }

  window.DistrictLookup = DistrictLookup;
})(window);
