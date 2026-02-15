/**
 * Accessibility Enhancements
 * Skip links, focus management, ARIA live regions, external link indicators
 */

(function () {
    'use strict';

    /**
     * Announce page changes to screen readers
     */
    function announcePageChange() {
        const title = document.title;
        const liveRegion = document.getElementById('a11y-live-region') || createLiveRegion();
        liveRegion.textContent = `Page loaded: ${title}`;
    }

    function createLiveRegion() {
        const div = document.createElement('div');
        div.id = 'a11y-live-region';
        div.setAttribute('role', 'status');
        div.setAttribute('aria-live', 'polite');
        div.setAttribute('aria-atomic', 'true');
        div.className = 'sr-only';
        document.body.appendChild(div);
        return div;
    }

    /**
     * Keyboard focus detection for styling focus rings
     */
    let isUsingKeyboard = false;

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Tab') {
            if (!isUsingKeyboard) {
                isUsingKeyboard = true;
                document.body.classList.add('using-keyboard');
            }
        }
    });

    document.addEventListener('mousedown', () => {
        if (isUsingKeyboard) {
            isUsingKeyboard = false;
            document.body.classList.remove('using-keyboard');
        }
    });

    /**
     * External link handling
     * Adds rel, target, screen reader text, and visual icon
     */
    function handleExternalLinks() {
        const links = document.querySelectorAll('a[href^="http"]:not([data-external-processed])');

        links.forEach((link) => {
            const url = new URL(link.href, window.location.href);
            if (url.hostname !== window.location.hostname) {
                link.setAttribute('rel', 'noopener noreferrer');
                link.setAttribute('target', '_blank');

                // Add screen reader text if missing
                if (!link.querySelector('.sr-only.external')) {
                    const srText = document.createElement('span');
                    srText.className = 'sr-only external';
                    srText.textContent = ' (opens in new window)';
                    link.appendChild(srText);
                }

                // Add visual indicator if missing
                if (!link.querySelector('.external-icon')) {
                    const icon = document.createElement('span');
                    icon.className = 'external-icon';
                    icon.setAttribute('aria-hidden', 'true');
                    icon.textContent = ' ↗';
                    link.appendChild(icon);
                }

                // Mark as processed
                link.setAttribute('data-external-processed', 'true');
            }
        });
    }

    /**
     * Skip link focus management
     * Moves focus to main content targets
     */
    function handleSkipLinks() {
        const skipLinks = document.querySelectorAll('.skip-link, .skip-links a');
        skipLinks.forEach((link) => {
            link.addEventListener('click', (e) => {
                const targetId = link.getAttribute('href')?.replace('#', '');
                if (!targetId) return;

                const target = document.getElementById(targetId);
                if (target) {
                    e.preventDefault();
                    target.setAttribute('tabindex', '-1');
                    target.focus({ preventScroll: false });

                    // Remove tabindex after blur
                    target.addEventListener(
                        'blur',
                        () => target.removeAttribute('tabindex'),
                        { once: true }
                    );
                }
            });
        });
    }

    /**
     * Initialize accessibility features
     */
    function init() {
        announcePageChange();
        handleExternalLinks();
        handleSkipLinks();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    /**
     * Re-run external link handler for dynamically added content
     */
    const observer = new MutationObserver(() => handleExternalLinks());
    observer.observe(document.body, { childList: true, subtree: true });

})();
