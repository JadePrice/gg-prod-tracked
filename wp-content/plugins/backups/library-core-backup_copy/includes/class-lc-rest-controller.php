<?php
/**
 * Schema Definitions
 * 
 * Defines the structure of API responses.
 * This is the contract - changes here are breaking changes.
 * 
 * @package LibraryCore
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class LC_Schema {
	
	/**
	 * Get document schema (single document response)
	 * 
	 * @return array JSON Schema
	 */
	public static function get_document_schema() {
		return [
			'$schema' => 'http://json-schema.org/draft-04/schema#',
			'title'   => 'document',
			'type'    => 'object',
			'properties' => [
				'slug' => [
					'type'        => 'string',
					'description' => 'Unique document identifier (URL-safe)',
					'required'    => true,
				],
				'title' => [
					'type'        => 'string',
					'description' => 'Human-readable document title',
					'required'    => true,
				],
				'date' => [
					'type'        => 'string',
					'format'      => 'date-time',
					'description' => 'Document date in ISO 8601 format (UTC)',
					'required'    => true,
				],
				'url' => [
					'type'        => 'string',
					'format'      => 'uri',
					'description' => 'Canonical URL to document detail page',
					'required'    => true,
				],
				'pdf_url' => [
					'type'        => [ 'string', 'null' ],
					'format'      => 'uri',
					'description' => 'Direct PDF download URL, or null if unavailable',
					'required'    => true,
				],
				'body' => [
					'type'        => 'string',
					'description' => 'Governing body (e.g., city-council)',
					'required'    => false,
				],
				'category' => [
					'type'        => 'string',
					'description' => 'Document type (e.g., minutes, agenda)',
					'required'    => false,
				],
				'accessible_text_url' => [
					'type'        => [ 'string', 'null' ],
					'format'      => 'uri',
					'description' => 'Plain text version for screen readers',
					'required'    => false,
				],
				'metadata' => [
					'type'        => 'object',
					'required'    => true,
					'properties'  => [
						'page_count' => [
							'type' => [ 'integer', 'null' ],
							'description' => 'Number of pages in PDF',
						],
						'file_size' => [
							'type' => [ 'integer', 'null' ],
							'description' => 'File size in bytes',
						],
						'version' => [
							'type' => 'integer',
							'description' => 'Document revision number',
							'required' => true,
						],
						'first_seen' => [
							'type' => 'string',
							'format' => 'date-time',
							'description' => 'When document was first ingested (ISO 8601 UTC)',
						],
						'last_updated' => [
							'type' => 'string',
							'format' => 'date-time',
							'description' => 'When document was last modified (ISO 8601 UTC)',
						],
					],
				],
				'related_event' => [
					'type' => [ 'object', 'null' ],
					'description' => 'Associated calendar event, if any',
					'properties' => [
						'title' => [ 'type' => 'string' ],
						'date'  => [ 'type' => 'string', 'format' => 'date-time' ],
						'url'   => [ 'type' => 'string', 'format' => 'uri' ],
					],
				],
			],
		];
	}
	
	/**
	 * Validate and enforce schema on document data
	 * 
	 * @param array $doc Raw document data
	 * @return array Schema-compliant document
	 */
	public static function enforce_document_schema( $doc ) {
		$schema = self::get_document_schema();
		$output = [];
		
		foreach ( $schema['properties'] as $field => $rules ) {
			$is_required = ! empty( $rules['required'] );
			$exists = isset( $doc[ $field ] );
			
			if ( $is_required && ! $exists ) {
				// Log error but provide fallback
				error_log( sprintf(
					'Library Core: Missing required field "%s" for document %s',
					$field,
					$doc['slug'] ?? 'unknown'
				) );
				$output[ $field ] = self::get_fallback_value( $field );
			} elseif ( $exists ) {
				$output[ $field ] = self::coerce_type( $doc[ $field ], $rules['type'] );
			} else {
				// Optional field, not present
				$output[ $field ] = null;
			}
		}
		
		return $output;
	}
	
	/**
	 * Get safe fallback value for required field
	 * 
	 * @param string $field Field name
	 * @return mixed
	 */
	private static function get_fallback_value( $field ) {
		$defaults = [
			'slug'     => '',
			'title'    => 'Untitled Document',
			'date'     => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'url'      => '',
			'pdf_url'  => null,
			'metadata' => [
				'version'      => 1,
				'page_count'   => null,
				'file_size'    => null,
				'first_seen'   => gmdate( 'Y-m-d\TH:i:s\Z' ),
				'last_updated' => gmdate( 'Y-m-d\TH:i:s\Z' ),
			],
		];
		
		return $defaults[ $field ] ?? null;
	}
	
	/**
	 * Coerce value to expected type
	 * 
	 * @param mixed  $value
	 * @param string|array $type
	 * @return mixed
	 */
	private static function coerce_type( $value, $type ) {
		// Handle nullable types
		if ( is_array( $type ) ) {
			if ( in_array( 'null', $type, true ) && $value === null ) {
				return null;
			}
			$type = $type[0]; // Use first non-null type
		}
		
		if ( $value === null ) {
			return null;
		}
		
		switch ( $type ) {
			case 'string':
				return (string) $value;
			case 'integer':
				return (int) $value;
			case 'number':
				return (float) $value;
			case 'boolean':
				return (bool) $value;
			case 'object':
			case 'array':
				return is_array( $value ) ? $value : [];
			default:
				return $value;
		}
	}
}

includes/class-lc-query.php
php<?php
/**
 * Database Queries
 * 
 * All database access goes through this class.
 * Read-only for REST API, write access for ingestion only.
 * 
 * @package LibraryCore
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class LC_Query {
	
	/**
	 * Get documents with filters and pagination
	 * 
	 * @param array $args Query arguments
	 * @return array|WP_Error
	 */
	public static function get_documents( $args = [] ) {
		$defaults = [
			'page'       => 1,
			'per_page'   => 20,
			'body'       => '',
			'category'   => '',
			'start_date' => '',
			'end_date'   => '',
			'search'     => '',
			'orderby'    => 'date',
			'order'      => 'desc',
		];
		
		$args = wp_parse_args( $args, $defaults );
		
		// Validate parameters
		$validation = self::validate_params( $args );
		if ( is_wp_error( $validation ) ) {
			return $validation;
		}
		
		// Build WP_Query args
		$query_args = [
			'post_type'      => 'library_item',
			'posts_per_page' => min( 100, max( 1, $args['per_page'] ) ),
			'paged'          => max( 1, $args['page'] ),
			'orderby'        => $args['orderby'] === 'title' ? 'title' : 'date',
			'order'          => strtoupper( $args['order'] ),
		];
		
		// Meta query for filters
		$meta_query = [ 'relation' => 'AND' ];
		
		if ( ! empty( $args['body'] ) ) {
			$bodies = array_map( 'trim', explode( ',', $args['body'] ) );
			$meta_query[] = [
				'key'     => '_lc_body',
				'value'   => $bodies,
				'compare' => 'IN',
			];
		}
		
		if ( ! empty( $args['category'] ) ) {
			$categories = array_map( 'trim', explode( ',', $args['category'] ) );
			$meta_query[] = [
				'key'     => '_lc_category',
				'value'   => $categories,
				'compare' => 'IN',
			];
		}
		
		// Date range
		if ( ! empty( $args['start_date'] ) || ! empty( $args['end_date'] ) ) {
			$date_query = [];
			
			if ( ! empty( $args['start_date'] ) ) {
				$date_query['after'] = $args['start_date'];
			}
			
			if ( ! empty( $args['end_date'] ) ) {
				$date_query['before'] = $args['end_date'];
			}
			
			$query_args['date_query'] = [ $date_query ];
		}
		
		// Search
		if ( ! empty( $args['search'] ) ) {
			$query_args['s'] = sanitize_text_field( $args['search'] );
		}
		
		if ( count( $meta_query ) > 1 ) {
			$query_args['meta_query'] = $meta_query;
		}
		
		// Execute query
		try {
			$query = new WP_Query( $query_args );
		} catch ( Exception $e ) {
			error_log( 'Library Core query failed: ' . $e->getMessage() );
			return LC_Error::service_unavailable( 'Database query failed' );
		}
		
		// Format documents
		$documents = [];
		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();
				$documents[] = self::format_document( get_post() );
			}
			wp_reset_postdata();
		}
		
		// Build response
		return [
			'documents'  => $documents,
			'pagination' => self::get_pagination( $args, $query->found_posts ),
			'facets'     => self::get_facets( $args ),
		];
	}
	
	/**
	 * Get single document by slug
	 * 
	 * @param string $slug
	 * @return array|WP_Error
	 */
	public static function get_document( $slug ) {
		$posts = get_posts( [
			'post_type'   => 'library_item',
			'name'        => $slug,
			'numberposts' => 1,
		] );
		
		if ( empty( $posts ) ) {
			return LC_Error::document_not_found( $slug );
		}
		
		return self::format_document( $posts[0] );
	}
	
	/**
	 * Format post object as document array
	 * 
	 * @param WP_Post $post
	 * @return array
	 */
	private static function format_document( $post ) {
		$doc = [
			'slug'                => $post->post_name,
			'title'               => $post->post_title,
			'date'                => mysql2date( 'Y-m-d\TH:i:s\Z', $post->post_date_gmt, false ),
			'url'                 => self::generate_document_url( $post->post_name ),
			'pdf_url'             => get_post_meta( $post->ID, '_lc_pdf_url', true ) ?: null,
			'body'                => get_post_meta( $post->ID, '_lc_body', true ) ?: null,
			'category'            => get_post_meta( $post->ID, '_lc_category', true ) ?: null,
			'accessible_text_url' => null, // Future enhancement
			'metadata'            => [
				'page_count'   => (int) get_post_meta( $post->ID, '_lc_page_count', true ) ?: null,
				'file_size'    => (int) get_post_meta( $post->ID, '_lc_file_size', true ) ?: null,
				'version'      => (int) get_post_meta( $post->ID, '_lc_version', true ) ?: 1,
				'first_seen'   => get_post_meta( $post->ID, '_lc_first_seen', true ) ?: $post->post_date_gmt,
				'last_updated' => mysql2date( 'Y-m-d\TH:i:s\Z', $post->post_modified_gmt, false ),
			],
			'related_event'       => self::get_related_event( $post->ID ),
		];
		
		// Enforce schema
		return LC_Schema::enforce_document_schema( $doc );
	}
	
	/**
	 * Generate canonical document URL
	 * 
	 * @param string $slug
	 * @return string
	 */
	private static function generate_document_url( $slug ) {
		// Library Core owns URL format
		// Front End must respect this
		return trailingslashit( home_url( 'library/documents' ) ) . $slug;
	}
	
	/**
	 * Get related event (if any)
	 * 
	 * @param int $post_id
	 * @return array|null
	 */
	private static function get_related_event( $post_id ) {
		$event_id = get_post_meta( $post_id, '_lc_related_event', true );
		
		if ( ! $event_id ) {
			return null;
		}
		
		// Integration with Events Calendar or similar
		// This is a placeholder - implement based on your events system
		return null;
	}
	
	/**
	 * Get pagination data
	 * 
	 * @param array $params Query params
	 * @param int   $total  Total results
	 * @return array
	 */
	private static function get_pagination( $params, $total ) {
		$page     = max( 1, $params['page'] );
		$per_page = min( 100, max( 1, $params['per_page'] ) );
		
		return [
			'page'        => $page,
			'per_page'    => $per_page,
			'total'       => $total,
			'total_pages' => (int) ceil( $total / $per_page ),
			'has_more'    => ( $page * $per_page ) < $total,
		];
	}
	
	/**
	 * Get facet counts
	 * 
	 * Always returns facets, even when filtered.
	 * Counts reflect OTHER active filters but not the facet being counted.
	 * 
	 * @param array $current_filters Active filters
	 * @return array
	 */
	private static function get_facets( $current_filters = [] ) {
		return [
			'bodies'          => self::get_facet_counts( '_lc_body', $current_filters, 'body' ),
			'categories'      => self::get_facet_counts( '_lc_category', $current_filters, 'category' ),
			'years'           => self::get_year_counts( $current_filters ),
			'_active_filters' => array_filter( [
				'body'     => $current_filters['body'] ?? null,
				'category' => $current_filters['category'] ?? null,
			] ),
		];
	}
	
	/**
	 * Get counts for a specific facet
	 * 
	 * @param string $meta_key Meta key to count
	 * @param array  $filters  Active filters
	 * @param string $exclude  Facet to exclude from filter
	 * @return array
	 */
	private static function get_facet_counts( $meta_key, $filters, $exclude ) {
		// Build query that excludes current facet filter
		$query_args = [
			'post_type'      => 'library_item',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		];
		
		$meta_query = [ 'relation' => 'AND' ];
		
		// Apply other filters
		foreach ( [ 'body' => '_lc_body', 'category' => '_lc_category' ] as $filter_key => $filter_meta ) {
			if ( $filter_key !== $exclude && ! empty( $filters[ $filter_key ] ) ) {
				$values = array_map( 'trim', explode( ',', $filters[ $filter_key ] ) );
				$meta_query[] = [
					'key'     => $filter_meta,
					'value'   => $values,
					'compare' => 'IN',
				];
			}
		}
		
		if ( count( $meta_query ) > 1 ) {
			$query_args['meta_query'] = $meta_query;
		}
		
		$posts = get_posts( $query_args );
		
		// Count values
		$counts = [];
		foreach ( $posts as $post_id ) {
			$value = get_post_meta( $post_id, $meta_key, true );
			if ( $value ) {
				$counts[ $value ] = isset( $counts[ $value ] ) ? $counts[ $value ] + 1 : 1;
			}
		}
		
		arsort( $counts );
		return $counts;
	}
	
	/**
	 * Get document counts by year
	 * 
	 * @param array $filters Active filters
	 * @return array
	 */
	private static function get_year_counts( $filters ) {
		global $wpdb;
		
		$where = "post_type = 'library_item' AND post_status = 'publish'";
		
		// Apply filters (simplified for year counts)
		// In production, build proper WHERE clause based on filters
		
		$query = "
			SELECT YEAR(post_date) as year, COUNT(*) as count
			FROM {$wpdb->posts}
			WHERE {$where}
			GROUP BY YEAR(post_date)
			ORDER BY year DESC
		";
		
		$results = $wpdb->get_results( $query );
		
		$counts = [];
		foreach ( $results as $row ) {
			$counts[ $row->year ] = (int) $row->count;
		}
		
		return $counts;
	}
	
	/**
	 * Validate query parameters
	 * 
	 * @param array $params
	 * @return true|WP_Error
	 */
	private static function validate_params( $params ) {
		if ( $params['per_page'] < 1|| $params['per_page'] > 100 ) {
return LC_Error::invalid_parameter( 'per_page', 'must be between 1 and 100' );
}
	if ( $params['page'] < 1 ) {
		return LC_Error::invalid_parameter( 'page', 'must be >= 1' );
	}
	
	if ( ! in_array( $params['orderby'], [ 'date', 'title' ], true ) ) {
		return LC_Error::invalid_parameter( 'orderby', 'must be date or title' );
	}
	
	if ( ! in_array( strtolower( $params['order'] ), [ 'asc', 'desc' ], true ) ) {
		return LC_Error::invalid_parameter( 'order', 'must be asc or desc' );
	}
	
	return true;
}
}

---

## includes/class-lc-rest-controller.php
```php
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
		$result = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'library_item' LIMIT 1" );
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
```
