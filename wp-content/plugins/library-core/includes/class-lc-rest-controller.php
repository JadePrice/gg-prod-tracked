<?php
/**
 * REST API Controller
 * 
 * Read-only endpoints for document access.
 * All responses follow schemas defined in LC_Schema.
 * 
 * @package LibraryCore
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class LC_REST_Controller {
	
	/**
	 * Register REST routes
	 */
	public static function register_routes() {
		// Documents list
		register_rest_route( 'library-core/v1', '/documents', [
			'methods'             => 'GET',
			'callback'            => [ __CLASS__, 'get_documents' ],
			'permission_callback' => '__return_true',
			'args'                => self::get_collection_params(),
		] );
		
		// Single document
		register_rest_route( 'library-core/v1', '/documents/(?P<slug>[a-z0-9-]+)', [
			'methods'             => 'GET',
			'callback'            => [ __CLASS__, 'get_document' ],
			'permission_callback' => '__return_true',
			'args'                => [
				'slug' => [
					'required'          => true,
					'validate_callback' => function( $param ) {
						return preg_match( '/^[a-z0-9-]+$/', $param );
					},
				],
			],
		] );
		
		// Version info
		register_rest_route( 'library-core/v1', '/version', [
			'methods'             => 'GET',
			'callback'            => [ __CLASS__, 'get_version' ],
			'permission_callback' => '__return_true',
		] );
		
		// Health check
		register_rest_route( 'library-core/v1', '/health', [
			'methods'             => 'GET',
			'callback'            => [ __CLASS__, 'health_check' ],
			'permission_callback' => '__return_true',
		] );
	}
	
	/**
	 * GET /library-core/v1/documents
	 */
	public static function get_documents( $request ) {
		$params = [
			'page'       => $request->get_param( 'page' ) ?: 1,
			'per_page'   => $request->get_param( 'per_page' ) ?: 20,
			'body'       => $request->get_param( 'body' ) ?: '',
			'category'   => $request->get_param( 'category' ) ?: '',
			'start_date' => $request->get_param( 'start_date' ) ?: '',
			'end_date'   => $request->get_param( 'end_date' ) ?: '',
			'search'     => $request->get_param( 's' ) ?: '',
			'orderby'    => $request->get_param( 'orderby' ) ?: 'date',
			'order'      => $request->get_param( 'order' ) ?: 'desc',
		];
		
		if ( ! class_exists( 'LC_Query' ) ) {
			return new WP_REST_Response( [ 'error' => 'Query layer unavailable' ], 503 );
		}

		$result = LC_Query::get_documents( $params );
		
		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response(
				LC_Error::format_for_response( $result ),
				LC_Error::get_status_code( $result )
			);
		}
		
		return rest_ensure_response( $result );
	}
	
	/**
	 * GET /library-core/v1/documents/{slug}
	 */
	public static function get_document( $request ) {
		$slug = $request->get_param( 'slug' );
		
		if ( ! class_exists( 'LC_Query' ) ) {
			return new WP_REST_Response( [ 'error' => 'Query layer unavailable' ], 503 );
		}

		$result = LC_Query::get_document( $slug );
		
		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response(
				LC_Error::format_for_response( $result ),
				LC_Error::get_status_code( $result )
			);
		}
		
		return rest_ensure_response( $result );
	}
	
	/**
	 * GET /library-core/v1/version
	 */
	public static function get_version( $request ) {
		if ( ! class_exists( 'LC_Version' ) ) {
			return new WP_REST_Response( [ 'error' => 'Version info unavailable' ], 503 );
		}
		return rest_ensure_response( LC_Version::get_info() );
	}
	
	/**
	 * GET /library-core/v1/health
	 */
	public static function health_check( $request ) {
		$start = microtime( true );
		
		$checks = [
			'database' => self::check_database(),
			'storage'  => self::check_storage(),
		];
		
		$elapsed = round( ( microtime( true ) - $start ) * 1000, 2 );
		$all_healthy = ! in_array( false, $checks, true );
		
		$response = [
			'status'           => $all_healthy ? 'healthy' : 'degraded',
			'checks'           => $checks,
			'response_time_ms' => $elapsed,
			'timestamp'        => gmdate( 'Y-m-d\TH:i:s\Z' ),
		];
		
		$status_code = $all_healthy ? 200 : 503;
		
		return new WP_REST_Response( $response, $status_code );
	}
	
	/**
	 * Check database connectivity
	 */
	private static function check_database() {
		global $wpdb;
		$result = $wpdb->get_var( "SELECT 1" );
		return $result !== null;
	}
	
	/**
	 * Check storage writability
	 */
	private static function check_storage() {
		$upload_dir = wp_upload_dir();
		return is_writable( $upload_dir['basedir'] );
	}
	
	/**
	 * Get collection endpoint parameters
	 */
	private static function get_collection_params() {
		return [
			'page' => [
				'type'    => 'integer',
				'default' => 1,
				'minimum' => 1,
			],
			'per_page' => [
				'type'    => 'integer',
				'default' => 20,
				'minimum' => 1,
				'maximum' => 100,
			],
			'body' => [
				'type' => 'string',
			],
			'category' => [
				'type' => 'string',
			],
			'start_date' => [
				'type'   => 'string',
				'format' => 'date',
			],
			'end_date' => [
				'type'   => 'string',
				'format' => 'date',
			],
			's' => [
				'type' => 'string',
			],
			'orderby' => [
				'type'    => 'string',
				'enum'    => [ 'date', 'title' ],
				'default' => 'date',
			],
			'order' => [
				'type'    => 'string',
				'enum'    => [ 'asc', 'desc' ],
				'default' => 'desc',
			],
		];
	}
}