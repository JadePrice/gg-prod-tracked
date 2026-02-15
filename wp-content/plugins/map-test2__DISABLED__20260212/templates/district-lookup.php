<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * District Lookup template.
 *
 * This file is loaded by the Glass Government plugin when a Page uses the
 * "district-lookup.php" template slug.
 *
 * @package GlassGovernment
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<main class="glass-gov-district-lookup">

    <a href="#glass-gov-map" class="glass-gov-skip-link">Skip to map</a>

    <section class="glass-gov-search">
        <h1 class="glass-gov-section-heading">Find Your Districts</h1>

        <form class="glass-gov-form" id="addressForm" novalidate>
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

            <button type="submit" id="searchButton" class="glass-gov-button glass-gov-button--primary">
                Find My Districts
            </button>
        </form>

        <div id="statusMessage" class="glass-gov-status" role="status" aria-live="polite" aria-atomic="true" hidden></div>
    </section>

    <section class="glass-gov-controls">
        <h2 class="glass-gov-section-heading">District Layers</h2>
        <p class="glass-gov-description">Toggle layers on or off. Only visible layers are searched.</p>

        <div id="layerToggles" class="glass-gov-toggles">
            <noscript>
                <p class="glass-gov-error">JavaScript is required to display district layers.</p>
            </noscript>
        </div>
    </section>

    <div class="glass-gov-map-wrapper">
        <h2 class="visually-hidden">Interactive Map</h2>
        <div
            id="glass-gov-map"
            class="glass-gov-map"
            role="application"
            aria-label="District boundaries map. Use arrow keys to pan, plus and minus to zoom."
            tabindex="0"
        >
            <noscript>
                <div class="glass-gov-map-fallback">
                    <p><strong>JavaScript Required</strong></p>
                    <p>This interactive map requires JavaScript. Please enable JavaScript in your browser.</p>
                </div>
            </noscript>
        </div>
    </div>

    <section id="resultsPanel" class="glass-gov-results" aria-labelledby="resultsHeading" tabindex="-1" hidden>
        <h2 id="resultsHeading" class="glass-gov-section-heading">Your Districts</h2>
        <p class="glass-gov-description">Based on your address, you are represented by:</p>
        <ul id="districtList" class="glass-gov-district-list"></ul>
    </section>

    <aside class="glass-gov-privacy">
        <h3 class="glass-gov-privacy-heading">
            <svg class="glass-gov-icon" aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 16 16">
                <path d="M8 1L3 3v4c0 3.5 2.4 6.3 5 7 2.6-.7 5-3.5 5-7V3l-5-2z" fill="currentColor" />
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

</main>
