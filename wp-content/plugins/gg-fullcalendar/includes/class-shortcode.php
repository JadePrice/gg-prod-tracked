<?php

namespace GGFC;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcode management class
 */
class Shortcode {
	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'register_shortcode' ) );
	}

	public function register_shortcode() {
		add_shortcode( 'gg_fullcalendar', array( $this, 'render_shortcode' ) );
	}

	public function render_shortcode( $atts ) {
		                $atts = shortcode_atts( array(
		                        'preset'      => 'month',
		                        'view'        => '',
		                        'height'      => 'auto',
		                        'events_url'  => '',
		                        'aria_label'  => 'Events calendar',
		                        'locale'      => '',
		                        'timezone'    => '',
		                        'first_day'   => '',
		                        'week_numbers'=> '',
		                        'theme'       => 'glass', // 'glass' or 'archival'
		                ), $atts, 'gg_fullcalendar' );
		Assets::get_instance()->enqueue_assets();

		                $data_attrs = array();
		                foreach ( $atts as $key => $val ) {
		                        $attr_name = str_replace( '_', '-', $key );
		                        $data_attrs[] = sprintf( 'data-%s="%s"', esc_attr( $attr_name ), esc_attr( (string) $val ) );
		                }
		
		                $classes = array( 'gg-fullcalendar' );
		                if ( 'archival' === $atts['theme'] ) {
		                        $classes[] = 'ggfc-theme-archival';
		                } else {
		                        $classes[] = 'gg-glass-panel';
		                }
		
		                return sprintf(
		                        '<section class="%s" role="region" aria-label="%s" %s>' .
		                                '<div class="ggfc-sr-status" aria-live="polite" aria-atomic="true"></div>' .
		                        '</section>',
		                        esc_attr( implode( ' ', $classes ) ),
		                        esc_attr( (string) $atts['aria_label'] ),
		                        implode( ' ', $data_attrs )
		                );	}
}
