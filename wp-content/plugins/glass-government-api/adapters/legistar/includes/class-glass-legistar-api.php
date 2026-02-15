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
        $this->base_url = rtrim( (string) $base_url, '/' );
    }

    /**
     * Get client slug
     */
    public function get_client() {
        return $this->client;
    }

    /**
     * Build full endpoint URL
     */
    private function endpoint( $path ) {
        $base = $this->base_url;

        if ( strpos( $base, '{client-slug}' ) !== false ) {
            $base = str_replace( '{client-slug}', rawurlencode( $this->client ), $base );
        } elseif ( $this->client !== '' && preg_match( '#/v1$#i', $base ) ) {
            // Backward compatibility for base URLs that end at /v1.
            $base = $base . '/' . rawurlencode( $this->client );
        }

        return rtrim( $base, '/' ) . '/' . ltrim( $path, '/' );
    }

    /**
     * Perform API request
     */
    private function request( $path, array $query = [] ) {
        if ( function_exists( 'lc_gg_upstream_enabled' ) && ! lc_gg_upstream_enabled() ) {
            throw new \Exception( 'Upstream Legistar fetches are disabled in this environment.' );
        }

        $url = $this->endpoint( $path );

        if ( ! empty( $query ) ) {
            $url = add_query_arg( $query, $url );
        }

        update_option( 'glc_last_legistar_request_url', $this->redact_url( $url ), false );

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
     * Redact sensitive query params before storing URLs for diagnostics.
     */
    private function redact_url( string $url ): string {
        $parts = wp_parse_url( $url );
        if ( ! is_array( $parts ) ) {
            return $url;
        }

        $query = [];
        if ( ! empty( $parts['query'] ) ) {
            parse_str( (string) $parts['query'], $query );
        }

        foreach ( $query as $key => $value ) {
            $k = strtolower( (string) $key );
            if ( false !== strpos( $k, 'token' ) || false !== strpos( $k, 'key' ) || false !== strpos( $k, 'secret' ) ) {
                $query[ $key ] = 'REDACTED';
            }
        }

        $base = '';
        if ( ! empty( $parts['scheme'] ) ) {
            $base .= $parts['scheme'] . '://';
        }
        if ( ! empty( $parts['host'] ) ) {
            $base .= $parts['host'];
        }
        if ( ! empty( $parts['port'] ) ) {
            $base .= ':' . $parts['port'];
        }
        $base .= $parts['path'] ?? '';

        if ( ! empty( $query ) ) {
            $base .= '?' . http_build_query( $query );
        }

        return $base;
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
