/**
 * Address Autocomplete for Glass Government
 * Uses Photon (Komoot) - free, OSM-based, no API key required
 *
 * @version 1.0.0
 */

(function(window) {
    'use strict';

    class AddressAutocomplete {
        /**
         * Initialize autocomplete on an input element
         * @param {Object} config - Configuration options
         */
        constructor(config = {}) {
            this.config = {
                inputId: config.inputId || 'addressInput',
                minChars: config.minChars || 3,
                debounceMs: config.debounceMs || 300,
                maxResults: config.maxResults || 5,

                // Photon API (free, OSM-based)
                apiUrl: config.apiUrl || 'https://photon.komoot.io/api/',

                // Bias results toward a location (Wisconsin)
                biasLat: config.biasLat || 43.0731,
                biasLon: config.biasLon || -89.4012,

                // Limit to USA
                countryFilter: config.countryFilter || 'us',

                // Callbacks
                onSelect: config.onSelect || null,

                // Styling
                dropdownClass: config.dropdownClass || 'glass-gov-autocomplete',
                itemClass: config.itemClass || 'glass-gov-autocomplete-item',
                activeClass: config.activeClass || 'glass-gov-autocomplete-active'
            };

            this.state = {
                input: null,
                dropdown: null,
                debounceTimer: null,
                activeIndex: -1,
                suggestions: [],
                isOpen: false
            };

            this.init();
        }

        /**
         * Initialize the autocomplete
         */
        init() {
            this.state.input = document.getElementById(this.config.inputId);

            if (!this.state.input) {
                console.error(`[Autocomplete] Input #${this.config.inputId} not found`);
                return;
            }

            this.createDropdown();
            this.bindEvents();

            // Set autocomplete attribute to prevent browser autocomplete
            this.state.input.setAttribute('autocomplete', 'off');
            this.state.input.setAttribute('role', 'combobox');
            this.state.input.setAttribute('aria-autocomplete', 'list');
            this.state.input.setAttribute('aria-expanded', 'false');
            this.state.input.setAttribute('aria-controls', 'address-suggestions');
        }

        /**
         * Create the dropdown element
         */
        createDropdown() {
            this.state.dropdown = document.createElement('ul');
            this.state.dropdown.id = 'address-suggestions';
            this.state.dropdown.className = this.config.dropdownClass;
            this.state.dropdown.setAttribute('role', 'listbox');
            this.state.dropdown.setAttribute('aria-label', 'Address suggestions');
            this.state.dropdown.hidden = true;

            // Insert after input
            this.state.input.parentNode.insertBefore(
                this.state.dropdown,
                this.state.input.nextSibling
            );
        }

        /**
         * Bind event listeners
         */
        bindEvents() {
            // Input event for typing
            this.state.input.addEventListener('input', (e) => {
                this.handleInput(e.target.value);
            });

            // Keyboard navigation
            this.state.input.addEventListener('keydown', (e) => {
                this.handleKeydown(e);
            });

            // Close on blur (with delay to allow click)
            this.state.input.addEventListener('blur', () => {
                setTimeout(() => this.close(), 200);
            });

            // Close on outside click
            document.addEventListener('click', (e) => {
                if (!this.state.input.contains(e.target) &&
                    !this.state.dropdown.contains(e.target)) {
                    this.close();
                }
            });
        }

        /**
         * Handle input changes with debouncing
         * @param {string} value - Input value
         */
        handleInput(value) {
            // Clear previous timer
            if (this.state.debounceTimer) {
                clearTimeout(this.state.debounceTimer);
            }

            // Check minimum characters
            if (value.length < this.config.minChars) {
                this.close();
                return;
            }

            // Debounce the API call
            this.state.debounceTimer = setTimeout(() => {
                this.fetchSuggestions(value);
            }, this.config.debounceMs);
        }

        /**
         * Fetch suggestions from Photon API
         * @param {string} query - Search query
         */
        async fetchSuggestions(query) {
            try {
                const params = new URLSearchParams({
                    q: query,
                    limit: this.config.maxResults,
                    lat: this.config.biasLat,
                    lon: this.config.biasLon,
                    lang: 'en'
                });

                const response = await fetch(`${this.config.apiUrl}?${params}`);

                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                const data = await response.json();

                // Filter to USA if configured
                let features = data.features || [];
                if (this.config.countryFilter) {
                    features = features.filter(f =>
                        f.properties.country === 'United States' ||
                        f.properties.countrycode === 'US'
                    );
                }

                this.state.suggestions = features;
                this.renderSuggestions();

            } catch (error) {
                console.error('[Autocomplete] Fetch error:', error);
                this.close();
            }
        }

        /**
         * Render suggestions in dropdown
         */
        renderSuggestions() {
            if (this.state.suggestions.length === 0) {
                this.close();
                return;
            }

            this.state.dropdown.innerHTML = '';
            this.state.activeIndex = -1;

            this.state.suggestions.forEach((feature, index) => {
                const item = document.createElement('li');
                item.className = this.config.itemClass;
                item.setAttribute('role', 'option');
                item.setAttribute('id', `suggestion-${index}`);
                item.setAttribute('aria-selected', 'false');

                const props = feature.properties;
                const parts = [];

                if (props.name) parts.push(props.name);
                if (props.street) parts.push(props.street);
                if (props.housenumber) parts[parts.length - 1] = `${props.housenumber} ${parts[parts.length - 1] || ''}`;
                if (props.city) parts.push(props.city);
                if (props.state) parts.push(props.state);
                if (props.postcode) parts.push(props.postcode);

                const displayText = parts.filter(p => p).join(', ') || 'Unknown location';

                // Primary text (address)
                const primary = document.createElement('span');
                primary.className = 'glass-gov-autocomplete-primary';
                primary.textContent = displayText;

                // Secondary text (type)
                const secondary = document.createElement('span');
                secondary.className = 'glass-gov-autocomplete-secondary';
                secondary.textContent = props.type || '';

                item.appendChild(primary);
                if (props.type) {
                    item.appendChild(secondary);
                }

                // Click handler
                item.addEventListener('click', () => {
                    this.selectSuggestion(index);
                });

                // Mouse hover
                item.addEventListener('mouseenter', () => {
                    this.setActiveIndex(index);
                });

                this.state.dropdown.appendChild(item);
            });

            this.open();
        }

        /**
         * Handle keyboard navigation
         * @param {KeyboardEvent} e - Keyboard event
         */
        handleKeydown(e) {
            if (!this.state.isOpen) {
                return;
            }

            switch (e.key) {
                case 'ArrowDown':
                    e.preventDefault();
                    this.setActiveIndex(
                        Math.min(this.state.activeIndex + 1, this.state.suggestions.length - 1)
                    );
                    break;

                case 'ArrowUp':
                    e.preventDefault();
                    this.setActiveIndex(
                        Math.max(this.state.activeIndex - 1, 0)
                    );
                    break;

                case 'Enter':
                    if (this.state.activeIndex >= 0) {
                        e.preventDefault();
                        this.selectSuggestion(this.state.activeIndex);
                    }
                    break;

                case 'Escape':
                    e.preventDefault();
                    this.close();
                    break;

                case 'Tab':
                    this.close();
                    break;
            }
        }

        /**
         * Set active (highlighted) suggestion
         * @param {number} index - Suggestion index
         */
        setActiveIndex(index) {
            // Remove active class from previous
            const items = this.state.dropdown.querySelectorAll(`.${this.config.itemClass}`);
            items.forEach((item, i) => {
                item.classList.remove(this.config.activeClass);
                item.setAttribute('aria-selected', 'false');
            });

            // Add active class to new
            this.state.activeIndex = index;
            if (items[index]) {
                items[index].classList.add(this.config.activeClass);
                items[index].setAttribute('aria-selected', 'true');
                this.state.input.setAttribute('aria-activedescendant', `suggestion-${index}`);

                // Scroll into view
                items[index].scrollIntoView({ block: 'nearest' });
            }
        }

        /**
         * Select a suggestion
         * @param {number} index - Suggestion index
         */
        selectSuggestion(index) {
            const feature = this.state.suggestions[index];
            if (!feature) return;

            const props = feature.properties;
            const coords = feature.geometry.coordinates; // [lon, lat]

            // Build address string
            const parts = [];
            if (props.housenumber && props.street) {
                parts.push(`${props.housenumber} ${props.street}`);
            } else if (props.street) {
                parts.push(props.street);
            } else if (props.name) {
                parts.push(props.name);
            }
            if (props.city) parts.push(props.city);
            if (props.state) parts.push(props.state);
            if (props.postcode) parts.push(props.postcode);

            const addressText = parts.join(', ');

            // Update input
            this.state.input.value = addressText;
            this.close();

            // Callback with coordinates
            if (this.config.onSelect) {
                this.config.onSelect({
                    address: addressText,
                    lat: coords[1],
                    lng: coords[0],
                    properties: props,
                    feature: feature
                });
            }
        }

        /**
         * Open the dropdown
         */
        open() {
            this.state.dropdown.hidden = false;
            this.state.isOpen = true;
            this.state.input.setAttribute('aria-expanded', 'true');
        }

        /**
         * Close the dropdown
         */
        close() {
            this.state.dropdown.hidden = true;
            this.state.isOpen = false;
            this.state.activeIndex = -1;
            this.state.input.setAttribute('aria-expanded', 'false');
            this.state.input.removeAttribute('aria-activedescendant');
        }

        /**
         * Destroy the autocomplete
         */
        destroy() {
            if (this.state.dropdown) {
                this.state.dropdown.remove();
            }
            if (this.state.debounceTimer) {
                clearTimeout(this.state.debounceTimer);
            }
        }
    }

    // Expose to global scope
    window.AddressAutocomplete = AddressAutocomplete;

})(window);
