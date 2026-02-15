<?php

namespace GGFC;

use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST API Adapter class
 */
class Rest_Adapter {
	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes() {
		register_rest_route( 'ggfc/v1', '/events', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_events' ),
			'permission_callback' => array( $this, 'check_permission' ),
			'args' => array(
				'start' => array(
					'required'          => false,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
				),
				'end' => array(
					'required'          => false,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		) );
	}

	public function check_permission() {
		return apply_filters( 'ggfc_events_permission', GGFC_PUBLIC_EVENTS ? true : current_user_can( 'manage_options' ) );
	}

	public function get_events( WP_REST_Request $req ) {
		$start = (string) $req->get_param( 'start' );
		$end   = (string) $req->get_param( 'end' );

		// 1) Try adapting existing routes
		$adapted = $this->try_adapt_existing_routes( $start, $end );
		if ( $adapted !== null ) {
			return rest_ensure_response( $adapted );
		}

		// 2) Fallback to DB query
		$mapper = Data_Mapper::get_instance();
		$fallback = $mapper->query_events_table( $start, $end );
		
		return rest_ensure_response( $fallback );
	}

	private function try_adapt_existing_routes( string $start, string $end ) : ?array {
		$routes_to_try = apply_filters( 'ggfc_upstream_routes', array( '/gg/v1/events' ) );

		$server = rest_get_server();
		$routes = $server ? $server->get_routes() : array();
		if ( empty( $routes ) ) {
			return null;
		}

		$mapper = Data_Mapper::get_instance();

		foreach ( (array) $routes_to_try as $route ) {
			if ( ! is_string( $route ) || $route === '' ) continue;
			if ( ! array_key_exists( $route, $routes ) ) continue;

			$r = new WP_REST_Request( 'GET', $route );
			if ( $start ) $r->set_param( 'start', $start );
			if ( $end )   $r->set_param( 'end', $end );

			$resp = rest_do_request( $r );
			if ( $resp->is_error() ) continue;

			$data = $resp->get_data();
			$items = $data;

			// Normalize common envelopes
			if ( is_array( $data ) ) {
				if ( isset( $data['events'] ) && is_array( $data['events'] ) ) $items = $data['events'];
				if ( isset( $data['data'] )   && is_array( $data['data'] ) )   $items = $data['data'];
			}

			if ( ! is_array( $items ) ) continue;

			$out = array();
			foreach ( $items as $item ) {
				$evt = $mapper->normalize_event( $item );
				if ( $evt ) $out[] = $evt;
			}

			if ( $this->events_have_hash( $out ) ) {
				return $out;
			}

			$this->record_hash_fallback( $route, count( $out ) );
		}

		return null;
	}

	private function events_have_hash( array $events ) : bool {
		foreach ( $events as $event ) {
			if ( ! is_array( $event ) ) {
				continue;
			}
			$hash = '';
			if ( isset( $event['raw_data_hash'] ) && is_scalar( $event['raw_data_hash'] ) ) {
				$hash = trim( (string) $event['raw_data_hash'] );
			}
			if ( $hash === '' && isset( $event['extendedProps'] ) && is_array( $event['extendedProps'] ) ) {
				$candidate = $event['extendedProps']['raw_data_hash'] ?? '';
				if ( is_scalar( $candidate ) ) {
					$hash = trim( (string) $candidate );
				}
			}
			if ( $hash !== '' ) {
				return true;
			}
		}

		return false;
	}

	private function record_hash_fallback( string $route, int $event_count ) : void {
		$stats = get_option( 'ggfc_hash_fallback_stats', array() );
		if ( ! is_array( $stats ) ) {
			$stats = array();
		}

		$stats['count'] = (int) ( $stats['count'] ?? 0 ) + 1;
		$stats['last_route'] = $route;
		$stats['last_event_count'] = max( 0, $event_count );
		$stats['last_at_utc'] = gmdate( 'c' );

		update_option( 'ggfc_hash_fallback_stats', $stats, false );
	}
}
