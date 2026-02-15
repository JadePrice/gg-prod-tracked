/**
 * Glass Library — Accessibility Toggle
 *
 * Manages reduce-transparency + high-contrast preferences.
 * Reads system prefs, localStorage overrides, syncs UI, announces changes.
 */
( function () {
	'use strict';

	var PREFS = [
		{ key: 'reduce-transparency', cls: 'gl-reduce-transparency', media: 'prefers-reduced-transparency' },
		{ key: 'high-contrast',       cls: 'gl-high-contrast',       media: 'prefers-contrast'            }
	];

	var root   = document.documentElement;
	var status = document.getElementById( 'gl-a11y-status' );

	/**
	 * Check if a system media query matches.
	 */
	function systemPref( mediaFeature ) {
		if ( mediaFeature === 'prefers-reduced-transparency' ) {
			return window.matchMedia( '(prefers-reduced-transparency: reduce)' ).matches;
		}
		if ( mediaFeature === 'prefers-contrast' ) {
			return window.matchMedia( '(prefers-contrast: more)' ).matches ||
			       window.matchMedia( '(prefers-contrast: high)' ).matches;
		}
		return false;
	}

	/**
	 * Read stored preference or fall back to system pref.
	 */
	function getState( pref ) {
		var stored = null;
		try { stored = localStorage.getItem( 'gl-' + pref.key ); } catch { /* private browsing */ }
		if ( stored === 'true' )  return true;
		if ( stored === 'false' ) return false;
		return systemPref( pref.media );
	}

	/**
	 * Apply a preference: toggle class on <html>, sync buttons.
	 */
	function apply( pref, active ) {
		root.classList.toggle( pref.cls, active );

		var buttons = document.querySelectorAll( '[data-pref="' + pref.key + '"]' );
		for ( var i = 0; i < buttons.length; i++ ) {
			buttons[ i ].setAttribute( 'aria-pressed', String( active ) );
		}
	}

	/**
	 * Announce a change to screen readers.
	 */
	function announce( label, active ) {
		if ( ! status ) return;
		status.textContent = label + ( active ? ' enabled' : ' disabled' );
	}

	/**
	 * Initialize: apply all prefs, bind toggle buttons, listen for system changes.
	 */
	function init() {
		// Apply initial state
		PREFS.forEach( function ( pref ) {
			apply( pref, getState( pref ) );
		} );

		// Bind toggle buttons
		document.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( '[data-pref]' );
			if ( ! btn ) return;

			var key  = btn.getAttribute( 'data-pref' );
			var pref = PREFS.filter( function ( p ) { return p.key === key; } )[ 0 ];
			if ( ! pref ) return;

			var next = ! ( btn.getAttribute( 'aria-pressed' ) === 'true' );

			try { localStorage.setItem( 'gl-' + pref.key, String( next ) ); } catch { /* ok */ }

			apply( pref, next );
			announce( btn.textContent.trim(), next );
		} );

		// Listen for system preference changes
		PREFS.forEach( function ( pref ) {
			var queries = [];
			if ( pref.media === 'prefers-contrast' ) {
				queries.push( window.matchMedia( '(prefers-contrast: more)' ) );
				queries.push( window.matchMedia( '(prefers-contrast: high)' ) );
			} else {
				queries.push( window.matchMedia( '(' + pref.media + ': reduce)' ) );
			}

			queries.forEach( function ( mql ) {
				if ( mql.addEventListener ) {
					mql.addEventListener( 'change', function () {
						// Only apply if user hasn't set an explicit override
						var stored = null;
							try { stored = localStorage.getItem( 'gl-' + pref.key ); } catch { /* ok */ }
						if ( stored === null ) {
							apply( pref, systemPref( pref.media ) );
						}
					} );
				}
			} );
		} );
	}

	// Run when DOM is ready
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
