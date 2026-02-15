<?php
/**
 * Legistar Sync Handler
 *
 * Fetches events from Legistar, normalizes them, and stores in Glass Core.
 */

namespace GlassGov\LegistarConnector\Sync;

use GlassGov\LegistarConnector\API\Glass_Legistar_API;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Glass_Legistar_Sync implements \LC_Adapter {

    /**
     * @var Glass_Legistar_API
     */
    private $api;

    /**
     * @var \LC_Storage|null
     */
    private $storage = null;

    public function __construct( Glass_Legistar_API $api ) {
        $this->api = $api;

        if ( class_exists( 'LC_Storage' ) ) {
            $this->storage = new \LC_Storage();
        }
    }

    /**
     * Adapter: source system key
     */
    public function get_source_system() {
        return 'legistar';
    }

    /**
     * Adapter: label
     */
    public function get_label() {
        return 'Legistar';
    }

    /**
     * Adapter: default params
     */
    public function get_default_params() {
        return [
            'days'         => 90,
            'batch_size'   => 100,
            'include_past' => true,
            'past_days'    => 30,
        ];
    }

    /**
     * Adapter: fetch raw events
     */
    public function fetch( array $params = [] ) {
        $defaults = $this->get_default_params();
        $params = wp_parse_args( $params, $defaults );

        $start_date = $params['include_past']
            ? gmdate( 'Y-m-d', strtotime( "-{$params['past_days']} days" ) )
            : gmdate( 'Y-m-d' );

        $end_date = gmdate( 'Y-m-d', strtotime( "+{$params['days']} days" ) );

        return $this->api->fetch_events( [
            'start_date' => $start_date,
            'end_date'   => $end_date,
            'top'        => (int) $params['batch_size'],
            'skip'       => 0,
        ] );
    }

    /**
     * Adapter: normalize raw data
     */
    public function normalize( $raw_data ) {
        if ( ! is_array( $raw_data ) ) {
            return [];
        }

        // If list, normalize each item
        if ( array_key_exists( 0, $raw_data ) && is_array( $raw_data[0] ) ) {
            $out = [];
            foreach ( $raw_data as $item ) {
                $out[] = $this->normalize_event( $item );
            }
            return $out;
        }

        return [ $this->normalize_event( $raw_data ) ];
    }

    /**
     * Verify storage availability
     */
    private function has_storage() {
        if ( ! $this->storage ) {
            return false;
        }

        if ( method_exists( $this->storage, 'is_stub' ) ) {
            try {
                if ( $this->storage->is_stub() ) {
                    return false;
                }
            } catch ( \Throwable $e ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Main sync entrypoint
     */
    public function sync_events( $args = [] ) {
        $defaults = [
            'days'         => 90,
            'batch_size'   => 100,
            'include_past' => true,
            'past_days'    => 30,
        ];

        $args = wp_parse_args( $args, $defaults );

        if ( ! $this->has_storage() ) {
            throw new \Exception( 'Glass Core storage unavailable or stubbed' );
        }

        $start_date = $args['include_past']
            ? gmdate( 'Y-m-d', strtotime( "-{$args['past_days']} days" ) )
            : gmdate( 'Y-m-d' );

        $end_date = gmdate( 'Y-m-d', strtotime( "+{$args['days']} days" ) );

        $results = [
            'fetched'    => 0,
            'stored'     => 0,
            'updated'    => 0,
            'skipped'    => 0,
            'errors'     => 0,
            'start_time' => time(),
        ];

        $this->log( 'Starting Legistar sync', 'info', [
            'start' => $start_date,
            'end'   => $end_date,
        ] );

        $skip = 0;
        $top  = (int) $args['batch_size'];

        try {
            do {
                $events = $this->api->fetch_events( [
                    'start_date' => $start_date,
                    'end_date'   => $end_date,
                    'top'        => $top,
                    'skip'       => $skip,
                ] );

                $count = count( $events );
                $results['fetched'] += $count;

                foreach ( $events as $raw_event ) {
                    try {
                        $normalized = $this->normalize_event( $raw_event );
                        $normalized = apply_filters( 'glc_before_store_event', $normalized, $raw_event );

                        if ( false === $normalized ) {
                            $results['skipped']++;
                            continue;
                        }

                        $existing_id = $this->find_existing_event( $normalized['source_id'] );
                        $event_id   = $this->store_event( $normalized, $raw_event, $existing_id );

                        if ( $event_id ) {
                            $existing_id ? $results['updated']++ : $results['stored']++;
                        }

                    } catch ( \Exception $e ) {
                        $results['errors']++;
                        $this->log( 'Event processing failed', 'error', [
                            'error' => $e->getMessage(),
                            'event' => $raw_event['EventId'] ?? null,
                        ] );
                    }
                }

                $skip += $top;
                do_action( 'glc_sync_batch_completed', $results, $skip );

            } while ( $count === $top );

        } catch ( \Exception $e ) {
            $this->log( 'Legistar sync aborted', 'error', [
                'error'   => $e->getMessage(),
                'results' => $results,
            ] );
            throw $e;
        }

        $results['end_time'] = time();
        $results['duration'] = $results['end_time'] - $results['start_time'];

        update_option( 'glc_last_sync_time', $results['end_time'] );
        update_option( 'glc_last_sync_results', $results );

        $this->log( 'Legistar sync completed', 'info', $results );

        return $results;
    }

    /**
     * Normalize Legistar event
     */
    private function normalize_event( array $raw ) {
        if ( empty( $raw['EventId'] ) ) {
            throw new \Exception( 'Missing EventId from Legistar payload' );
        }

        $event_date = $this->parse_date( $raw['EventDate'] ?? null );
        $event_time = $this->parse_time( $raw['EventDate'] ?? null );
        $event_datetime = $this->parse_datetime( $raw['EventDate'] ?? null );

        $source_url = $raw['EventInSiteURL'] ?? $raw['EventAgendaFile'] ?? $raw['EventMinutesFile'] ?? $raw['EventVideoPath'] ?? '';

        $status = $this->normalize_status( $raw['EventAgendaStatusName'] ?? '' );
        $is_canceled = ( $status === 'cancelled' );

        $jurisdiction = $this->resolve_jurisdiction();

        return apply_filters( 'glc_normalize_event', [
            'event_id'    => (string) $raw['EventId'],
            'title'       => $raw['EventBodyName'] ?? 'Untitled Event',
            'datetime'    => $event_datetime,
            'location'    => $raw['EventLocation'] ?? '',
            'jurisdiction'=> $jurisdiction,
            'source_url'  => $source_url,

            'date_original' => $event_date,
            'time_original' => $event_time,

            'virtual_links' => [],
            'virtual'       => false,
            'hybrid'        => false,

            'canceled'      => $is_canceled,

            'agenda_url' => $raw['EventAgendaFile'] ?? '',
            'accessible_agenda_url' => null,
            'minutes_url' => $raw['EventMinutesFile'] ?? '',
            'video_url' => $raw['EventVideoPath'] ?? '',
            'ical_url' => null,
            'details_url' => $source_url ?: null,

            'scraped_year' => $event_date ? intval( substr( $event_date, 0, 4 ) ) : intval( gmdate( 'Y' ) ),
            'timezone' => 'UTC',
            'timezone_offset' => '+00:00',
            'version' => 1,
            'first_seen' => current_time( 'mysql', true ),
            'last_updated' => $raw['EventLastModifiedUtc'] ?? current_time( 'mysql', true ),

            'body_id' => isset( $raw['EventBodyId'] ) ? intval( $raw['EventBodyId'] ) : null,
            'event_guid' => $raw['EventGuid'] ?? null,
            'last_modified' => $raw['EventLastModifiedUtc'] ?? null,

            'metadata' => [
                'source_system' => 'legistar',
                'event_type' => 'meeting',
                'ingestion_date' => current_time( 'mysql', true ),
            ],
        ], $raw );
    }

    /**
     * Store event
     */
    private function store_event( array $normalized, array $raw, $existing_id = null ) {
        if ( ! class_exists( 'LC_Event' ) ) {
            throw new \Exception( 'LC_Event unavailable' );
        }

        $event_id = (string) ( $normalized['event_id'] ?? $raw['EventId'] ?? '' );
        $raw_hash_payload = $this->build_raw_hash_payload( $raw, $event_id );
        if ( ! $raw_hash_payload['ok'] ) {
            $this->log( 'Adapter raw_data_hash generation failed', 'warning', [
                'source_system' => 'legistar',
                'event_id' => $event_id,
                'jurisdiction' => (string) ( $normalized['jurisdiction'] ?? '' ),
                'reason' => $raw_hash_payload['reason'],
            ] );
            throw new \Exception( 'raw_data_hash generation failed: ' . $raw_hash_payload['reason'] );
        }

        $normalized['raw_data_hash'] = $raw_hash_payload['raw_data_hash'];
        if ( ! isset( $normalized['metadata'] ) || ! is_array( $normalized['metadata'] ) ) {
            $normalized['metadata'] = [];
        }
        $normalized['metadata']['raw_data_hash'] = $raw_hash_payload['raw_data_hash'];

        $this->log( 'Adapter raw_data_hash generated', 'debug', [
            'source_system' => 'legistar',
            'event_id' => $event_id,
            'jurisdiction' => (string) ( $normalized['jurisdiction'] ?? '' ),
            'raw_data_hash' => $raw_hash_payload['raw_data_hash'],
            'raw_data_bytes' => $raw_hash_payload['raw_data_bytes'],
        ] );

        $event = \LC_Event::from_normalized( $normalized );
        $event->raw_data = $raw_hash_payload['raw_data'];
        $event->raw_format = 'json';

        if ( $existing_id ) {
            $id = $this->storage->store_event( $event, true );
            do_action( 'glc_event_updated', $id, $normalized, $raw );
            return $id;
        }

        $id = $this->storage->store_event( $event );
        do_action( 'glc_event_created', $id, $normalized, $raw );

        return $id;
    }

    /**
     * Find existing event
     */
    private function find_existing_event( $source_id ) {
        if ( ! method_exists( $this->storage, 'query_events' ) ) {
            return null;
        }

        $results = $this->storage->query_events( [
            'source_system' => 'legistar',
            'event_id' => $source_id,
            'per_page' => 1,
            'page' => 1,
        ] );

        if ( ! empty( $results['events'][0]['id'] ) ) {
            return (int) $results['events'][0]['id'];
        }

        return null;
    }

    private function parse_date( $value ) {
        if ( ! $value ) {
            return null;
        }

        $ts = strtotime( $value );
        return $ts ? gmdate( 'Y-m-d', $ts ) : null;
    }

    private function parse_datetime( $value ) {
        if ( ! $value ) {
            return '';
        }

        $ts = strtotime( $value );
        return $ts ? gmdate( 'c', $ts ) : '';
    }

    private function parse_time( $value ) {
        if ( ! $value ) {
            return null;
        }

        $ts = strtotime( $value );
        return $ts ? gmdate( 'H:i:s', $ts ) : null;
    }

    private function resolve_jurisdiction() {
        $client = '';
        if ( $this->api && method_exists( $this->api, 'get_client' ) ) {
            $client = $this->api->get_client();
        }

        $client = sanitize_key( (string) $client );
        $jurisdiction = $client ? 'us:' . $client : 'us:unknown';

        return apply_filters( 'glc_jurisdiction', $jurisdiction );
    }

    private function normalize_status( $status ) {
        $map = [
            'Final'     => 'published',
            'Draft'     => 'draft',
            'Canceled'  => 'cancelled',
            'Cancelled' => 'cancelled',
        ];

        return $map[ $status ] ?? 'published';
    }

    private function build_raw_hash_payload( array $raw, string $event_id ): array {
        if ( empty( $raw ) ) {
            return [
                'ok' => false,
                'reason' => 'raw_payload_empty',
            ];
        }

        $raw_data = $this->encode_canonical_raw_payload( $raw );
        if ( $raw_data === '' ) {
            return [
                'ok' => false,
                'reason' => 'canonical_raw_encode_failed',
            ];
        }

        $hash = strtolower( hash( 'sha256', $raw_data ) );
        if ( preg_match( '/^[a-f0-9]{64}$/', $hash ) !== 1 ) {
            return [
                'ok' => false,
                'reason' => 'invalid_raw_data_hash',
                'event_id' => $event_id,
            ];
        }

        return [
            'ok' => true,
            'raw_data' => $raw_data,
            'raw_data_hash' => $hash,
            'raw_data_bytes' => strlen( $raw_data ),
        ];
    }

    private function encode_canonical_raw_payload( array $raw ): string {
        $canonical = $this->canonicalize_for_hash( $raw );
        $json = wp_json_encode( $canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        if ( ! is_string( $json ) ) {
            return '';
        }

        $json = trim( $json );
        return $json;
    }

    private function canonicalize_for_hash( $value ) {
        if ( is_array( $value ) ) {
            if ( $this->is_assoc_array( $value ) ) {
                ksort( $value );
            }

            foreach ( $value as $key => $item ) {
                $value[ $key ] = $this->canonicalize_for_hash( $item );
            }

            return $value;
        }

        if ( is_object( $value ) ) {
            return $this->canonicalize_for_hash( (array) $value );
        }

        return $value;
    }

    private function is_assoc_array( array $value ): bool {
        if ( $value === [] ) {
            return false;
        }

        return array_keys( $value ) !== range( 0, count( $value ) - 1 );
    }

    private function log( $message, $level = 'info', $data = null ) {
        if ( class_exists( 'LC_Logger' ) ) {
            \LC_Logger::log( 'glass-legistar-sync', $message, $data, $level );
        }

        do_action( 'glc_sync_log', $message, $level, $data );
    }
}
