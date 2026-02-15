<?php

namespace GGFC;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Assets management class
 */
class Assets {
	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	public function register_assets() {
		// FullCalendar 6.1.20 global build
		wp_register_script(
			'ggfc-fullcalendar',
			GGFC_URL . 'assets/fullcalendar/index.global.min.js',
			array(),
			'6.1.20',
			true
		);

		                // Glass theme + component polish
		                wp_register_style(
		                        'ggfc-glass',
		                        GGFC_URL . 'assets/css/ggfc-glass.css',
		                        array(),
		                        GGFC_VERSION
		                );
		
		                wp_register_style(
		                        'ggfc-archival',
		                        GGFC_URL . 'assets/css/archival-calendar.css',
		                        array(),
		                        GGFC_VERSION
		                );
		// Presets and initializer
		wp_register_script(
			'ggfc-presets',
			GGFC_URL . 'assets/js/ggfc-presets.js',
			array( 'ggfc-fullcalendar' ),
			GGFC_VERSION,
			true
		);

		wp_register_script(
			'ggfc-init',
			GGFC_URL . 'assets/js/ggfc-init.js',
			array( 'ggfc-fullcalendar', 'ggfc-presets' ),
			GGFC_VERSION,
			true
		);

		wp_localize_script( 'ggfc-init', 'GGFC', array(
			'eventsUrl' => rest_url( 'ggfc/v1/events' ),
			'siteUrl'   => site_url( '/' ),
			'debug'     => ( defined( 'WP_DEBUG' ) && WP_DEBUG ),
			'i18n'      => array(
				'loading' => __( 'Loading events…', 'ggfc' ),
				'error'   => __( 'Could not load events.', 'ggfc' ),
			),
		) );
	}

	                public function enqueue_assets() {

	                        wp_enqueue_script( 'ggfc-fullcalendar' );

	                        wp_enqueue_style( 'ggfc-glass' );

	                        wp_enqueue_style( 'ggfc-archival' );

	                        wp_enqueue_script( 'ggfc-presets' );

	                        wp_enqueue_script( 'ggfc-init' );

	        

	                        if ( class_exists( '\LC_Library_Card' ) ) {

	                                \LC_Library_Card::enqueue_assets();

	                        }

	                }}
