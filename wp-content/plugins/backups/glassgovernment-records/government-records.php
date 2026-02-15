<?php
/**
 * Plugin Name: Glass Government Open Records Tool
 * Description: React-based Wisconsin open records request and contacts tool.
 * Version: 0.1
 * Author: Glass Government
 */

if (!defined('ABSPATH')) {
  exit;
}

/**
 * Enqueue scripts
 */
function glassgov_enqueue_records_app() {
  wp_enqueue_script(
    'react',
    'https://unpkg.com/react@18/umd/react.production.min.js',
    [],
    null,
    true
  );

  wp_enqueue_script(
    'react-dom',
    'https://unpkg.com/react-dom@18/umd/react-dom.production.min.js',
    ['react'],
    null,
    true
  );

  wp_enqueue_script(
    'glassgov-records-app',
    plugin_dir_url(__FILE__) . 'open-records-app.js',
    ['react', 'react-dom'],
    '0.1',
    true
  );
}
add_action('wp_enqueue_scripts', 'glassgov_enqueue_records_app');

/**
 * Shortcode to render the app
 */
function glassgov_records_shortcode() {
  return '<div id="glassgov-records-app"></div>';
}
add_shortcode('glassgovernment_records', 'glassgov_records_shortcode');
