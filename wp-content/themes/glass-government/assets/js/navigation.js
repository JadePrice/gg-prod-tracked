/**
 * Navigation System
 * Handles mega menu interactions with full keyboard support and accessibility
 */

(function () {
    'use strict';

    class MegaMenu {
        constructor(element) {
            this.element = element;
            this.trigger = element.querySelector('.primary-nav__link');
            this.menu = element.querySelector('.mega-menu');
            this.links = this.menu ? Array.from(this.menu.querySelectorAll('a')) : [];
            this.firstLink = this.links[0];
            this.lastLink = this.links[this.links.length - 1];
            this.isOpen = false;

            this.init();
        }

        init() {
            if (!this.trigger || !this.menu) return;

            // Set ARIA attributes
            this.trigger.setAttribute('aria-haspopup', 'true');
            this.trigger.setAttribute('aria-expanded', 'false');
            this.menu.setAttribute('role', 'menu');

            // Mouse events
            this.element.addEventListener('mouseenter', () => this.open());
            this.element.addEventListener('mouseleave', () => this.close());

            // Keyboard events
            this.trigger.addEventListener('keydown', (e) => this.handleTriggerKeydown(e));
            this.menu.addEventListener('keydown', (e) => this.handleMenuKeydown(e));

            // Focus management
            this.menu.addEventListener('focusout', (e) => {
                if (!this.element.contains(e.relatedTarget)) {
                    this.close();
                }
            });

            // Hide menu by default
            this.menu.style.display = 'none';
        }

        open() {
            if (this.isOpen) return;

            this.isOpen = true;
            this.trigger.setAttribute('aria-expanded', 'true');
            this.menu.style.display = 'block';

            this.announceToScreenReader('Submenu opened');
        }

        close() {
            if (!this.isOpen) return;

            this.isOpen = false;
            this.trigger.setAttribute('aria-expanded', 'false');

            // Slight delay for smoother UX
            setTimeout(() => {
                if (!this.isOpen) {
                    this.menu.style.display = 'none';
                }
            }, 100);

            this.announceToScreenReader('Submenu closed');
        }

        handleTriggerKeydown(e) {
            switch (e.key) {
                case 'Enter':
                case ' ':
                    e.preventDefault();
                    this.isOpen ? this.close() : this.open();
                    if (this.isOpen) this.firstLink?.focus();
                    break;

                case 'ArrowDown':
                    e.preventDefault();
                    this.open();
                    this.firstLink?.focus();
                    break;

                case 'ArrowUp':
                    e.preventDefault();
                    this.open();
                    this.lastLink?.focus();
                    break;

                case 'Escape':
                    e.preventDefault();
                    this.close();
                    this.trigger.focus();
                    break;

                default:
                    break;
            }
        }

        handleMenuKeydown(e) {
            switch (e.key) {
                case 'Escape':
                    e.preventDefault();
                    this.close();
                    this.trigger.focus();
                    break;

                case 'Tab':
                    if (this.links.length === 0) break;

                    // Close menu if focus leaves first/last link
                    if (e.shiftKey && document.activeElement === this.firstLink) {
                        this.close();
                    } else if (!e.shiftKey && document.activeElement === this.lastLink) {
                        this.close();
                    }
                    break;

                case 'ArrowDown':
                    e.preventDefault();
                    this.focusNextLink();
                    break;

                case 'ArrowUp':
                    e.preventDefault();
                    this.focusPreviousLink();
                    break;

                default:
                    break;
            }
        }

        focusNextLink() {
            if (!this.links.length) return;
            const currentIndex = this.links.indexOf(document.activeElement);
            const nextIndex = currentIndex < this.links.length - 1 ? currentIndex + 1 : 0;
            this.links[nextIndex].focus();
        }

        focusPreviousLink() {
            if (!this.links.length) return;
            const currentIndex = this.links.indexOf(document.activeElement);
            const prevIndex = currentIndex > 0 ? currentIndex - 1 : this.links.length - 1;
            this.links[prevIndex].focus();
        }

        announceToScreenReader(message) {
            const liveRegion = document.createElement('div');
            liveRegion.setAttribute('role', 'status');
            liveRegion.setAttribute('aria-live', 'polite');
            liveRegion.className = 'sr-only';
            liveRegion.textContent = message;
            document.body.appendChild(liveRegion);

            setTimeout(() => {
                document.body.removeChild(liveRegion);
            }, 1000);
        }
    }

    // Initialize all mega menus
    function initMegaMenus() {
        const megaMenus = document.querySelectorAll('.primary-nav__item--has-mega');
        megaMenus.forEach(menu => new MegaMenu(menu));
    }

    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initMegaMenus);
    } else {
        initMegaMenus();
    }
})();
