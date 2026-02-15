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

class Glass_Legistar_Sync {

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

        return apply_filters( 'glc_normalize_event', [
            'source'        => 'legistar',
            'source_id'     => (string) $raw['EventId'],
            'title'         => $raw['EventBodyName'] ?? 'Untitled Event',
            'description'   => $raw['EventAgendaFile'] ?? '',
            'event_date'    => $this->parse_date( $raw['EventDate'] ?? null ),
            'event_time'    => $this->parse_time( $raw['EventDate'] ?? null ),
            'location'      => $raw['EventLocation'] ?? '',
            'status'        => $this->normalize_status( $raw['EventAgendaStatusName'] ?? '' ),
            'agenda_url'    => $raw['EventAgendaFile'] ?? '',
            'minutes_url'   => $raw['EventMinutesFile'] ?? '',
            'video_url'     => $raw['EventVideoPath'] ?? '',
            'raw_data'      => $raw,
            'last_modified' => $raw['EventLastModifiedUtc'] ?? null,
            'imported_at'   => current_time( 'mysql' ),
        ], $raw );
    }

    /**
     * Store event
     */
    private function store_event( array $normalized, array $raw, $existing_id = null ) {
        if ( ! class_exists( 'LC_Event' ) ) {
            throw new \Exception( 'LC_Event unavailable' );
        }

        $event = \LC_Event::from_normalized( $normalized );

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
            'source'    => 'legistar',
            'source_id' => $source_id,
            'limit'     => 1,
        ] );

        if ( ! empty( $results['events'][0]->id ) ) {
            return (int) $results['events'][0]->id;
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

    private function parse_time( $value ) {
        if ( ! $value ) {
            return null;
        }

        $ts = strtotime( $value );
        return $ts ? gmdate( 'H:i:s', $ts ) : null;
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

    private function log( $message, $level = 'info', $data = null ) {
        if ( class_exists( 'LC_Logger' ) ) {
            \LC_Logger::log( 'glass-legistar-sync', $message, $data, $level );
        }

        do_action( 'glc_sync_log', $message, $level, $data );
    }
}
