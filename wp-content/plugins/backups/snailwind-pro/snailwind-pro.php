<?php
/*
Plugin Name: Snailwind Pro Dashboard
Description: Interactive Dane County Workforce Dashboard with brutalist + glass aesthetics. Fully accessible.
Version: 1.0
Author: Your Name
*/

if ( ! defined( 'ABSPATH' ) ) exit;

// Enqueue CSS & JS
function snailwind_pro_assets() {
    wp_enqueue_style('snailwind-pro-css', plugin_dir_url(__FILE__) . 'assets/css/style.css', array(), '1.0');
    wp_enqueue_script('snailwind-pro-js', plugin_dir_url(__FILE__) . 'assets/js/app.js', array(), '1.0', true);
}
add_action('wp_enqueue_scripts', 'snailwind_pro_assets');

// Shortcode for dashboard
function snailwind_pro_dashboard() {
    ob_start();
    include plugin_dir_path(__FILE__) . 'templates/dashboard.php';
    return ob_get_clean();
}
add_shortcode('snailwind_dashboard', 'snailwind_pro_dashboard');
