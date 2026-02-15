/**
 * Mobile Menu System
 * Touch-friendly drawer with proper focus management and accessibility
 */

(function () {
    'use strict';

    class MobileMenu {
        constructor() {
            this.toggleBtn = document.querySelector('.mobile-menu-toggle');
            this.closeBtn = document.querySelector('.mobile-nav__close');
            this.drawer = document.querySelector('.mobile-nav');
            this.overlay = document.querySelector('.mobile-overlay');
            this.isOpen = false;
            this.focusableElements = [];
            this.firstFocusable = null;
            this.lastFocusable = null;

            this.init();
        }

        init() {
            if (!this.toggleBtn || !this.drawer) return;

            // Set ARIA attributes
            this.toggleBtn.setAttribute('aria-expanded', 'false');
            this.drawer.setAttribute('aria-hidden', 'true');
            this.drawer.setAttribute('role', 'dialog');
            this.drawer.setAttribute('aria-modal', 'true');

            // Event listeners
            this.toggleBtn.addEventListener('click', () => this.toggle());
            this.closeBtn?.addEventListener('click', () => this.close());
            this.overlay?.addEventListener('click', () => this.close());

            // Keyboard support
            document.addEventListener('keydown', (e) => this.handleKeydown(e));

            // Update focusable elements whenever menu opens
            this.drawer.addEventListener('transitionend', () => this.updateFocusableElements());
        }

        toggle() {
            this.isOpen ? this.close() : this.open();
        }

        open() {
            this.isOpen = true;

            this.drawer.classList.add('mobile-nav--open', 'glass-panel');
            this.overlay?.classList.add('mobile-overlay--active');
            this.toggleBtn.setAttribute('aria-expanded', 'true');
            this.drawer.setAttribute('aria-hidden', 'false');

            // Prevent body scroll
            document.body.style.overflow = 'hidden';

            // Update focusable elements
            this.updateFocusableElements();

            // Focus first element in drawer
            setTimeout(() => {
                this.firstFocusable?.focus();
            }, 100);
        }

        close() {
            this.isOpen = false;

            this.drawer.classList.remove('mobile-nav--open');
            this.overlay?.classList.remove('mobile-overlay--active');
            this.toggleBtn.setAttribute('aria-expanded', 'false');
            this.drawer.setAttribute('aria-hidden', 'true');

            // Restore body scroll
            document.body.style.overflow = '';

            // Return focus to toggle button
            this.toggleBtn.focus();
        }

        handleKeydown(e) {
            if (!this.isOpen) return;

            switch (e.key) {
                case 'Escape':
                    e.preventDefault();
                    this.close();
                    break;

                case 'Tab':
                    // Focus trap
                    if (!this.firstFocusable || !this.lastFocusable) return;

                    if (e.shiftKey) {
                        if (document.activeElement === this.firstFocusable) {
                            e.preventDefault();
                            this.lastFocusable.focus();
                        }
                    } else {
                        if (document.activeElement === this.lastFocusable) {
                            e.preventDefault();
                            this.firstFocusable.focus();
                        }
                    }
                    break;

                default:
                    break;
            }
        }

        updateFocusableElements() {
            const focusableSelectors = [
                'a[href]',
                'button:not([disabled])',
                'input:not([disabled])',
                'select:not([disabled])',
                'textarea:not([disabled])',
                '[tabindex]:not([tabindex="-1"])'
            ];

            this.focusableElements = Array.from(
                this.drawer.querySelectorAll(focusableSelectors.join(','))
            );

            this.firstFocusable = this.focusableElements[0] || this.closeBtn;
            this.lastFocusable = this.focusableElements[this.focusableElements.length - 1] || this.closeBtn;
        }
    }

    // Initialize when DOM is ready
    function initMobileMenu() {
        new MobileMenu();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initMobileMenu);
    } else {
        initMobileMenu();
    }

})();
