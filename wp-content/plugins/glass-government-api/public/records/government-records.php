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
  global $post;
  if ( ! is_a( $post, 'WP_Post' ) || ! has_shortcode( $post->post_content, 'glassgovernment_records' ) ) {
    return;
  }
  $react_version = '18.3.1';
  $react_base = plugin_dir_path(__FILE__) . 'assets/vendor/react/' . $react_version;
  $react_url = plugin_dir_url(__FILE__) . 'assets/vendor/react/' . $react_version;

  if ( function_exists( 'gg_enqueue_script_local_first' ) ) {
    gg_enqueue_script_local_first(
      'react',
      $react_base . '/react.production.min.js',
      $react_url . '/react.production.min.js',
      'https://unpkg.com/react@18.3.1/umd/react.production.min.js',
      [],
      $react_version,
      true
    );

    gg_enqueue_script_local_first(
      'react-dom',
      $react_base . '/react-dom.production.min.js',
      $react_url . '/react-dom.production.min.js',
      'https://unpkg.com/react-dom@18.3.1/umd/react-dom.production.min.js',
      ['react'],
      $react_version,
      true
    );
  } else {
    wp_enqueue_script(
      'react',
      $react_url . '/react.production.min.js',
      [],
      $react_version,
      true
    );

    wp_enqueue_script(
      'react-dom',
      $react_url . '/react-dom.production.min.js',
      ['react'],
      $react_version,
      true
    );
  }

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
