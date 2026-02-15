<?php
/**
 * Theme supports and navigation menus.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'after_setup_theme', function () {
	add_theme_support( 'title-tag' );
	add_theme_support( 'html5', array(
		'search-form',
		'comment-form',
		'comment-list',
		'gallery',
		'caption',
		'style',
		'script',
	) );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'wp-block-styles' );

	register_nav_menus( array(
		'primary'   => __( 'Primary Menu', 'glass-library' ),
		'secondary' => __( 'Secondary Menu', 'glass-library' ),
		'footer'    => __( 'Footer Menu', 'glass-library' ),
	) );
} );
