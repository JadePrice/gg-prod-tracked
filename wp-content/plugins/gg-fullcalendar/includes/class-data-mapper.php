<?php

namespace GGFC;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Data mapping and normalization class
 */
class Data_Mapper {
	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	/**
	 * Normalize an upstream item into FullCalendar event shape.
	 */
	public function normalize_event( $item ) : ?array {
		if ( ! is_array( $item ) ) {
			return null;
		}

		// Allow custom mapping entirely.
		$filtered = apply_filters( 'ggfc_map_event', null, $item );
		if ( is_array( $filtered ) ) {
			return $filtered;
		}

		$metadata = isset( $item['metadata'] ) && is_array( $item['metadata'] ) ? $item['metadata'] : [];
		$record = isset( $item['record'] ) && is_array( $item['record'] ) ? $item['record'] : [];

		$source = $this->first_non_empty( [
			$item['source_system'] ?? '',
			$item['source'] ?? '',
			$item['origin'] ?? '',
			$metadata['source_system'] ?? '',
			$record['source'] ?? '',
		] );
		$id = $item['event_uuid'] ?? $item['id'] ?? $item['uuid'] ?? null;
		$title = $this->first_non_empty( [
			$item['title'] ?? '',
			$item['name'] ?? '',
			$item['label'] ?? '',
			$item['body'] ?? '',
			$record['title'] ?? '',
		] );
		if ( '' === $title ) {
			$title = 'Event';
		}

		$start_dt = $this->first_non_empty( [
			$item['start'] ?? '',
			$item['start_date'] ?? '',
			$item['datetime'] ?? '',
			$item['event_datetime'] ?? '',
			$item['event_date'] ?? '',
			$item['date'] ?? '',
			$record['start'] ?? '',
			$record['datetime'] ?? '',
			$record['date'] ?? '',
		] );
		$end_dt = $this->first_non_empty( [
			$item['end'] ?? '',
			$item['end_date'] ?? '',
			$item['end_datetime'] ?? '',
			$record['end'] ?? '',
			$record['end_date'] ?? '',
		] );

		if ( '' === $start_dt ) {
			return null;
		}

		$url = $this->first_non_empty( [
			$item['url'] ?? '',
			$item['permalink'] ?? '',
			$item['details_url'] ?? '',
			$item['source_url'] ?? '',
			$record['url'] ?? '',
		] );
		$timezone = $this->first_non_empty( [
			$item['timezone'] ?? '',
			$metadata['timezone'] ?? '',
			$record['timezone'] ?? '',
		] );
		$location = $this->first_non_empty( [
			$item['location'] ?? '',
			$item['event_location'] ?? '',
			$record['location'] ?? '',
		] );
		$jurisdiction = $this->first_non_empty( [
			$item['jurisdiction'] ?? '',
			$item['jurisdiction_name'] ?? '',
			$record['jurisdiction'] ?? '',
			$record['jurisdiction_name'] ?? '',
			$item['agency'] ?? '',
			$record['agency'] ?? '',
		] );
		$body = $this->first_non_empty( [
			$item['body'] ?? '',
			$item['description'] ?? '',
			$item['summary'] ?? '',
			$record['description'] ?? '',
		] );
		$raw_data_hash = $this->extract_raw_data_hash( $item );

		$evt = array(
			'id'    => (string) ( $id ?: md5( (string) $title . '|' . (string) $start_dt ) ),
			'title' => (string) $title,
			'start' => (string) $start_dt,
			'end'   => $end_dt ? (string) $end_dt : null,
			'url'   => $url ? (string) $url : null,
			'extendedProps' => array(
				'source' => $source ? (string) $source : null,
				'source_display' => $source ? (string) $source : 'Unknown',
				'location' => $location,
				'jurisdiction' => $jurisdiction,
				                                'body' => $body,
				                                'timezone' => $timezone ?: null,
				                                'raw_data_hash' => $raw_data_hash,
				                                'hash_status' => '' !== $raw_data_hash ? 'verified' : 'missing',
				                                'card_html' => $this->get_card_html( [
				                                        'jurisdiction'  => $jurisdiction,
				                                        'title'         => $title,
				                                        'source'        => $source,
				                                        'start'         => $start_dt,
				                                        'location'      => $location,
				                                        'raw_data_hash' => $raw_data_hash,
				                                        'url'           => $url,
				                                ] ),
				                        ),
				                );
		return apply_filters( 'ggfc_normalized_event', $evt, $item );
	}

	/**
	 * Query the canonical events table.
	 */
	public function query_events_table( string $start, string $end ) : array {
		global $wpdb;

		$table = apply_filters( 'ggfc_table_name', $wpdb->prefix . 'lc_events' );

		// Check table exists
		$exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) );
		if ( $exists !== $table ) {
			return array();
		}

		// Discover columns
		static $cols = null;
		if ( $cols === null ) {
			$cols = array();
			$rows = $wpdb->get_results( "SHOW COLUMNS FROM {$table}", ARRAY_A );
			foreach ( (array) $rows as $r ) {
				if ( isset( $r['Field'] ) ) $cols[ $r['Field'] ] = true;
			}
		}

		$date_candidates   = apply_filters( 'ggfc_date_columns', array( 'event_date', 'start', 'start_date', 'date', 'meeting_date', 'starts_at' ) );
		$title_candidates  = apply_filters( 'ggfc_title_columns', array( 'title', 'name', 'event_title' ) );
		$source_candidates = apply_filters( 'ggfc_source_columns', array( 'source_system', 'source', 'origin' ) );
		$url_candidates    = apply_filters( 'ggfc_url_columns', array( 'url', 'permalink', 'link' ) );

		$pick = function( array $cands ) use ( $cols ) : ?string {
			foreach ( $cands as $cand ) {
				if ( is_string( $cand ) && isset( $cols[ $cand ] ) ) return $cand;
			}
			return null;
		};

		$date_col   = $pick( (array) $date_candidates );
		$title_col  = $pick( (array) $title_candidates );
		$source_col = $pick( (array) $source_candidates );
		$url_col    = $pick( (array) $url_candidates );

		$where = '';
		$args  = array();
		if ( $date_col && $start && $end ) {
			$where = "WHERE {$date_col} >= %s AND {$date_col} <= %s";
			$args  = array( $start, $end );
		}

		$order_col = $date_col ?: ( isset( $cols['created_at'] ) ? 'created_at' : ( isset( $cols['id'] ) ? 'id' : ( $date_candidates[0] ?? 'id' ) ) );
		$sql = "SELECT * FROM {$table} {$where} ORDER BY {$order_col} DESC LIMIT 500";

		$rows = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A )
					 : $wpdb->get_results( $sql, ARRAY_A );

		$rows = apply_filters( 'ggfc_db_rows', $rows, array(
			'table'      => $table,
			'date_col'   => $date_col,
			'title_col'  => $title_col,
			'source_col' => $source_col,
			'url_col'    => $url_col,
			'start'      => $start,
			'end'        => $end,
		) );

		$out = array();
		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) ) continue;

			$evt = $this->normalize_db_row( $row, $date_col, $title_col, $source_col, $url_col );
			if ( $evt ) {
				$evt = apply_filters( 'ggfc_db_event', $evt, $row );
				if ( is_array( $evt ) ) $out[] = $evt;
			}
		}

		return $out;
	}

	private function normalize_db_row( $row, $date_col, $title_col, $source_col, $url_col ) : ?array {
		$normalized = [];
		if ( ! empty( $row['normalized_data'] ) && is_string( $row['normalized_data'] ) ) {
			$decoded = json_decode( $row['normalized_data'], true );
			if ( is_array( $decoded ) ) {
				$normalized = $decoded;
			}
		}
		$metadata = isset( $normalized['metadata'] ) && is_array( $normalized['metadata'] ) ? $normalized['metadata'] : [];
		$record = isset( $normalized['record'] ) && is_array( $normalized['record'] ) ? $normalized['record'] : [];

		$start_dt = $this->first_non_empty( [
			$date_col ? ( $row[ $date_col ] ?? '' ) : '',
			$row['datetime'] ?? '',
			$row['start'] ?? '',
			$row['start_date'] ?? '',
			$record['start'] ?? '',
			$record['datetime'] ?? '',
			$record['date'] ?? '',
		] );
		if ( '' === $start_dt ) {
			return null;
		}

		$end_dt = $this->first_non_empty( [
			$row['end'] ?? '',
			$row['end_date'] ?? '',
			$row['end_datetime'] ?? '',
			$record['end'] ?? '',
			$record['end_date'] ?? '',
		] );

		$title = $this->first_non_empty( [
			$title_col ? ( $row[ $title_col ] ?? '' ) : '',
			$row['title'] ?? '',
			$record['title'] ?? '',
		] );
		if ( '' === $title ) {
			$title = 'Event';
		}

		$source = $this->first_non_empty( [
			$source_col ? ( $row[ $source_col ] ?? '' ) : '',
			$row['source_system'] ?? '',
			$metadata['source_system'] ?? '',
			$record['source'] ?? '',
		] );
		$url = $this->first_non_empty( [
			$url_col ? ( $row[ $url_col ] ?? '' ) : '',
			$row['details_url'] ?? '',
			$row['source_url'] ?? '',
			$record['url'] ?? '',
		] );
		$timezone = $this->first_non_empty( [
			$row['timezone'] ?? '',
			$metadata['timezone'] ?? '',
			$record['timezone'] ?? '',
		] );
		$location = $this->first_non_empty( [
			$row['location'] ?? '',
			$record['location'] ?? '',
		] );
		$jurisdiction = $this->first_non_empty( [
			$row['jurisdiction'] ?? '',
			$normalized['jurisdiction'] ?? '',
			$record['jurisdiction'] ?? '',
			$record['jurisdiction_name'] ?? '',
		] );
		$body = $this->first_non_empty( [
			$record['description'] ?? '',
			$record['summary'] ?? '',
			$normalized['description'] ?? '',
		] );
		$hash_context = $normalized;
		if ( ! isset( $hash_context['raw_data_hash'] ) && isset( $row['raw_data_hash'] ) ) {
			$hash_context['raw_data_hash'] = (string) $row['raw_data_hash'];
		}
		$raw_data_hash = $this->extract_raw_data_hash( $hash_context );
		$event_type = $this->first_non_empty( [
			$row['event_type'] ?? '',
			$metadata['event_type'] ?? '',
			$record['record_type'] ?? '',
		] );

		$id = $row['event_uuid'] ?? $row['id'] ?? null;

		return array(
			'id'    => (string) ( $id ?: md5( (string) $title . '|' . (string) $start_dt ) ),
			'title' => (string) $title,
			'start' => (string) $start_dt,
			'end'   => '' !== $end_dt ? (string) $end_dt : null,
			'url'   => $url ? (string) $url : null,
			'extendedProps' => array(
				'source' => $source ? (string) $source : null,
				'source_display' => $source ? (string) $source : 'Unknown',
				'location' => $location,
				'jurisdiction' => $jurisdiction,
				'body' => $body,
				                                'timezone' => $timezone ?: null,
				                                'event_type' => $event_type,
				                                'raw_data_hash' => $raw_data_hash,
				                                'hash_status' => '' !== $raw_data_hash ? 'verified' : 'missing',
				                                'card_html' => $this->get_card_html( [
				                                        'jurisdiction'  => $jurisdiction,
				                                        'title'         => $title,
				                                        'source'        => $source,
				                                        'start'         => $start_dt,
				                                        'location'      => $location,
				                                        'raw_data_hash' => $raw_data_hash,
				                                        'url'           => $url,
				                                ] ),
				                        ),
				                );	}

	private function first_non_empty( array $values ) : string {
		foreach ( $values as $value ) {
			if ( ! is_scalar( $value ) ) {
				continue;
			}
			$text = trim( (string) $value );
			if ( '' !== $text ) {
				return $text;
			}
		}

		return '';
	}

	private function extract_raw_data_hash( array $data ) : string {
		$candidates = [
			$data['raw_data_hash'] ?? '',
			$data['raw_hash'] ?? '',
			$data['hash'] ?? '',
			$data['metadata']['raw_data_hash'] ?? '',
			$data['metadata']['raw_hash'] ?? '',
			$data['metadata']['hash'] ?? '',
			$data['record']['raw_data_hash'] ?? '',
			$data['record']['raw_hash'] ?? '',
			$data['record']['hash'] ?? '',
		];

		foreach ( $candidates as $candidate ) {
			if ( ! is_scalar( $candidate ) ) {
				continue;
			}
			$hash = strtolower( trim( (string) $candidate ) );
			                        if ( preg_match( '/^[a-f0-9]{64}$/', $hash ) ) {
			                                return $hash;
			                        }
			                }
			
			                return '';
			        }
			
			        private function get_card_html( array $data ) : string {
			                if ( ! class_exists( '\LC_Library_Card' ) ) {
			                        return '';
			                }
			
			                return \LC_Library_Card::render( [
			                        'agency'        => $data['jurisdiction'] ?? '',
			                        'title'         => $data['title'] ?? 'RECORD',
			                        'source'        => $data['source'] ?? '',
			                        'when'          => $data['start'] ?? '',
			                        'where'         => $data['location'] ?? '',
			                        'hash'          => $data['raw_data_hash'] ?? '',
			                        'url'           => $data['url'] ?? '',
			                ] );
			        }
			}
