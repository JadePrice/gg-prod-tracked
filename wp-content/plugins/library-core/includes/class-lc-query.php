<?php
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
			return class_exists('LC_Error') ? LC_Error::service_unavailable( 'Database query failed' ) : new WP_Error('db_error', 'Database query failed');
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
			return class_exists('LC_Error') ? LC_Error::document_not_found( $slug ) : new WP_Error('not_found', 'Document not found');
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
		return class_exists('LC_Schema') ? LC_Schema::enforce_document_schema( $doc ) : $doc;
	}
	
	/**
	 * Generate canonical document URL
	 * 
	 * @param string $slug
	 * @return string
	 */
	private static function generate_document_url( $slug ) {
		return trailingslashit( home_url( 'library/documents' ) ) . $slug;
	}
	
	/**
	 * Get related event (if any)
	 * 
	 * @param int $post_id
	 * @return array|null
	 */
	private static function get_related_event( $post_id ) {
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
	 */
	private static function get_facet_counts( $meta_key, $filters, $exclude ) {
		$query_args = [
			'post_type'      => 'library_item',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		];
		
		$meta_query = [ 'relation' => 'AND' ];
		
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
	 */
	private static function get_year_counts( $filters ) {
		global $wpdb;
		$query = "
			SELECT YEAR(post_date) as year, COUNT(*) as count
			FROM {$wpdb->posts}
			WHERE post_type = 'library_item' AND post_status = 'publish'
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
	 */
	private static function validate_params( $params ) {
		if ( $params['per_page'] < 1|| $params['per_page'] > 100 ) {
            return class_exists('LC_Error') ? LC_Error::invalid_parameter( 'per_page', 'must be between 1 and 100' ) : new WP_Error('invalid_param', 'per_page must be between 1 and 100');
        }
        return true;
    }
}
