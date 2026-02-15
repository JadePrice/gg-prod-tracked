<?php
namespace GlassGov\LegistarConnector\API;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Glass_Legistar_API {

    /**
     * Base API URL (without trailing slash)
     *
     * Example: https://webapi.legistar.com/v1
     *
     * @var string
     */
    private $base_url;

    /**
     * Legistar client slug (city / agency name)
     *
     * Example: Seattle, Chicago, LosAngeles
     *
     * @var string
     */
    private $client;

    /**
     * Constructor
     *
     * @param string $client Legistar client slug
     * @param string $base_url Optional override
     */
    public function __construct( $client, $base_url = 'https://webapi.legistar.com/v1' ) {
        $this->client   = trim( $client );
        $this->base_url = rtrim( $base_url, '/' );
    }

    /**
     * Build full endpoint URL
     */
    private function endpoint( $path ) {
        return sprintf(
            '%s/%s/%s',
            $this->base_url,
            rawurlencode( $this->client ),
            ltrim( $path, '/' )
        );
    }

    /**
     * Perform API request
     */
    private function request( $path, array $query = [] ) {
        $url = $this->endpoint( $path );

        if ( ! empty( $query ) ) {
            $url = add_query_arg( $query, $url );
        }

        $this->log( 'Legistar request', 'debug', [ 'url' => $url ] );

        $response = wp_remote_get( $url, [
            'timeout' => 30,
            'headers' => [
                'Accept' => 'application/json',
            ],
        ] );

        if ( is_wp_error( $response ) ) {
            throw new \Exception( $response->get_error_message() );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );

        if ( $code < 200 || $code >= 300 ) {
            throw new \Exception( "Legistar API error {$code}" );
        }

        $data = json_decode( $body, true );

        if ( json_last_error() !== JSON_ERROR_NONE ) {
            throw new \Exception( 'Invalid JSON from Legistar API' );
        }

        return $data;
    }

    /**
     * Fetch events with optional date filtering
     */
    public function fetch_events( array $args = [] ) {
        $defaults = [
            'start_date' => null,
            'end_date'   => null,
            'top'        => 100,
            'skip'       => 0,
        ];
        $args = wp_parse_args( $args, $defaults );

        $query = [
            '$top'  => (int) $args['top'],
            '$skip' => (int) $args['skip'],
        ];

        if ( $args['start_date'] && $args['end_date'] ) {
            $query['$filter'] = sprintf(
                "EventDate ge datetime'%s' and EventDate le datetime'%s'",
                $args['start_date'],
                $args['end_date']
            );
        }

        return $this->request( 'Events', $query );
    }

    /**
     * Fetch a single event
     */
    public function fetch_event( $event_id ) {
        return $this->request( 'Events/' . intval( $event_id ) );
    }

    /**
     * Fetch agenda / minutes items for an event
     */
    public function fetch_event_items( $event_id, array $flags = [] ) {
        $query = [
            'AgendaNote'  => ! empty( $flags['agenda_note'] ) ? 1 : 0,
            'MinutesNote' => ! empty( $flags['minutes_note'] ) ? 1 : 0,
            'Attachments' => ! empty( $flags['attachments'] ) ? 1 : 0,
        ];

        return $this->request(
            'Events/' . intval( $event_id ) . '/EventItems',
            $query
        );
    }

    /**
     * Test connectivity
     */
    public function test_connection() {
        try {
            $this->fetch_events( [ 'top' => 1 ] );
            return [
                'success' => true,
                'message' => 'Legistar API reachable',
            ];
        } catch ( \Exception $e ) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Logging shim
     */
    private function log( $message, $level = 'info', $data = null ) {
        if ( class_exists( 'LC_Logger' ) ) {
            \LC_Logger::log( 'glass-legistar-api', $message, $data, $level );
        }
    }
}
