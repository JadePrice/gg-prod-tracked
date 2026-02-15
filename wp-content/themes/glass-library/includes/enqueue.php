<?php
/**
 * Fonts, CSS chain, and JS enqueue.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Enqueue theme CSS chain + toggle JS.
 */
add_action( 'wp_enqueue_scripts', function () {
	$css_dir  = GL_DIR . '/assets/css/';
	$css_uri  = GL_URI . '/assets/css/';
	$js_uri   = GL_URI . '/assets/js/';
	$js_dir   = GL_DIR . '/assets/js/';

	$sheets = array(
		'gl-tokens'            => array( 'file' => 'tokens.css',           'deps' => array( 'kadence-global' ) ),
		'gl-base'              => array( 'file' => 'base.css',             'deps' => array( 'gl-tokens' ) ),
		'gl-layout'            => array( 'file' => 'layout.css',           'deps' => array( 'gl-base' ) ),
		'gl-wood-texture'      => array( 'file' => 'wood-texture.css',     'deps' => array( 'gl-base' ) ),
		'gl-glass-panels'      => array( 'file' => 'glass-panels.css',     'deps' => array( 'gl-base' ) ),
		'gl-forms'             => array( 'file' => 'forms.css',            'deps' => array( 'gl-base' ) ),
		'gl-kadence-overrides' => array( 'file' => 'kadence-overrides.css','deps' => array( 'gl-base', 'kadence-global' ) ),
		'gl-dashboards'        => array( 'file' => 'dashboards.css',       'deps' => array( 'gl-base' ) ),
		'gl-plugin-parity'     => array( 'file' => 'plugin-parity.css',    'deps' => array( 'gl-base', 'gl-dashboards' ) ),
		'gl-accessibility'     => array( 'file' => 'accessibility.css',    'deps' => array( 'gl-base' ) ),
	);

	foreach ( $sheets as $handle => $meta ) {
		$path = $css_dir . $meta['file'];
		wp_enqueue_style(
			$handle,
			$css_uri . $meta['file'],
			$meta['deps'],
			file_exists( $path ) ? filemtime( $path ) : GL_VERSION
		);
	}

	$js_path = $js_dir . 'accessibility-toggle.js';
	wp_enqueue_script(
		'gl-accessibility-toggle',
		$js_uri . 'accessibility-toggle.js',
		array(),
		file_exists( $js_path ) ? filemtime( $js_path ) : GL_VERSION,
		true
	);
}, 20 );
