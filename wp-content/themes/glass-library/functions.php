<?php
/**
 * Glass Library — Kadence child theme.
 *
 * Lean orchestrator: constants + three includes.
 */

defined( 'ABSPATH' ) || exit;

// Defensive constants (avoid notices if a loader double-includes functions.php).
if ( ! defined( 'GL_VERSION' ) ) {
	define( 'GL_VERSION', '0.2.0' );
}
if ( ! defined( 'GL_DIR' ) ) {
	define( 'GL_DIR', get_stylesheet_directory() );
}
if ( ! defined( 'GL_URI' ) ) {
	define( 'GL_URI', get_stylesheet_directory_uri() );
}

require_once GL_DIR . '/includes/theme-setup.php';
require_once GL_DIR . '/includes/enqueue.php';
require_once GL_DIR . '/includes/accessibility.php';
