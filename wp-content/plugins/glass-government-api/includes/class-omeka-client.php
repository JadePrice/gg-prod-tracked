<?php
/**
 * Omeka S REST API client with cache-first + last-known-good fallback.
 *
 * @package GlassGovernmentAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class GG_Omeka_Client {

    /** @var string Omeka S base URL (e.g. https://library.glassgovernment.org) */
    private $base_url;

    /** @var string|null Omeka S key_identity for authenticated requests */
    private $key_identity;

    /** @var string|null Omeka S key_credential for authenticated requests */
    private $key_credential;

    /** @var int Cache TTL in seconds */
    private $cache_ttl;

    /** @var int Last-known-good TTL in seconds (much longer than cache) */
    private $lkg_ttl;

    /** @var int HTTP timeout in seconds */
    private $timeout;

    /** @var string|null Last error message */
    private $last_error;

    /** @var string|null Last error context */
    private $last_error_context;

    /**
     * @param array $config {
     *     @type string $base_url        Omeka S base URL.
     *     @type string $key_identity    Optional key identity.
     *     @type string $key_credential  Optional key credential.
     *     @type int    $cache_ttl       Cache TTL in seconds (default 300).
     *     @type int    $lkg_ttl         Last-known-good TTL in seconds (default 86400).
     *     @type int    $timeout         HTTP timeout in seconds (default 10).
     * }
     */
    public function __construct( array $config = [] ) {
        $this->base_url       = untrailingslashit( trim( $config['base_url'] ?? '' ) );
        $this->key_identity   = $config['key_identity'] ?? null;
        $this->key_credential = $config['key_credential'] ?? null;
        $this->cache_ttl      = absint( $config['cache_ttl'] ?? 300 );
        $this->lkg_ttl        = absint( $config['lkg_ttl'] ?? 86400 );
        $this->timeout        = absint( $config['timeout'] ?? 10 );
        $this->last_error     = null;
        $this->last_error_context = null;

        if ( $this->cache_ttl < 30 ) {
            $this->cache_ttl = 30;
        }
    }

    /**
     * Fetch items from Omeka S.
     *
     * @param array $params Query parameters (per_page, page, item_set_id, etc.).
     * @return array{ok: bool, data: array, source: string, error: string|null}
     */
    public function get_items( array $params = [] ): array {
        return $this->fetch( '/api/items', $params );
    }

    /**
     * Fetch a single item by ID.
     *
     * @param int $id Item ID.
     * @return array{ok: bool, data: array, source: string, error: string|null}
     */
    public function get_item( int $id ): array {
        return $this->fetch( '/api/items/' . $id );
    }

    /**
     * Fetch item sets from Omeka S.
     *
     * @param array $params Query parameters.
     * @return array{ok: bool, data: array, source: string, error: string|null}
     */
    public function get_item_sets( array $params = [] ): array {
        return $this->fetch( '/api/item_sets', $params );
    }

    /**
     * Fetch a single item set by ID.
     *
     * @param int $id Item set ID.
     * @return array{ok: bool, data: array, source: string, error: string|null}
     */
    public function get_item_set( int $id ): array {
        return $this->fetch( '/api/item_sets/' . $id );
    }

    /**
     * Test connectivity to the Omeka S instance.
     *
     * @return array{ok: bool, http_status: int|null, message: string, api_version: string|null}
     */
    public function test_connection(): array {
        if ( $this->base_url === '' ) {
            return [
                'ok'          => false,
                'http_status' => null,
                'message'     => 'Omeka S base URL is not configured.',
                'api_version' => null,
            ];
        }

        $url = $this->base_url . '/api';
        $args = $this->build_request_args();
        $response = wp_remote_get( $url, $args );

        if ( is_wp_error( $response ) ) {
            return [
                'ok'          => false,
                'http_status' => null,
                'message'     => 'Connection failed: ' . $response->get_error_message(),
                'api_version' => null,
            ];
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );

        if ( $code >= 200 && $code < 300 ) {
            return [
                'ok'          => true,
                'http_status' => $code,
                'message'     => 'Connected successfully.',
                'api_version' => $this->extract_api_version( $body ),
            ];
        }

        return [
            'ok'          => false,
            'http_status' => $code,
            'message'     => 'HTTP ' . $code . ' response from Omeka S API.',
            'api_version' => null,
        ];
    }

    /**
     * Get last error message.
     *
     * @return string|null
     */
    public function get_last_error(): ?string {
        return $this->last_error;
    }

    /**
     * Get last error context.
     *
     * @return string|null
     */
    public function get_last_error_context(): ?string {
        return $this->last_error_context;
    }

    /**
     * Core fetch with cache-first + last-known-good fallback.
     *
     * @param string $endpoint API endpoint path (e.g. /api/items).
     * @param array  $params   Query parameters.
     * @return array{ok: bool, data: mixed, source: string, error: string|null}
     */
    private function fetch( string $endpoint, array $params = [] ): array {
        $this->last_error = null;
        $this->last_error_context = null;

        if ( $this->base_url === '' ) {
            $this->last_error = 'Omeka S base URL is not configured.';
            $this->last_error_context = 'config';
            return [
                'ok'     => false,
                'data'   => [],
                'source' => 'none',
                'error'  => $this->last_error,
            ];
        }

        $cache_key = $this->cache_key( $endpoint, $params );
        $lkg_key   = $cache_key . '_lkg';

        // 1. Check cache first.
        $cached = get_transient( $cache_key );
        if ( $cached !== false ) {
            return [
                'ok'     => true,
                'data'   => $cached,
                'source' => 'cache',
                'error'  => null,
            ];
        }

        // 2. Live fetch.
        $url = $this->build_url( $endpoint, $params );
        $args = $this->build_request_args();
        $response = wp_remote_get( $url, $args );

        if ( is_wp_error( $response ) ) {
            $this->last_error = 'Fetch failed: ' . $response->get_error_message();
            $this->last_error_context = $endpoint;
            return $this->fallback_to_lkg( $lkg_key );
        }

        $code = wp_remote_retrieve_response_code( $response );

        if ( $code < 200 || $code >= 300 ) {
            $this->last_error = 'HTTP ' . $code . ' from Omeka S.';
            $this->last_error_context = $endpoint;
            return $this->fallback_to_lkg( $lkg_key );
        }

        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );

        if ( json_last_error() !== JSON_ERROR_NONE ) {
            $this->last_error = 'Invalid JSON: ' . json_last_error_msg();
            $this->last_error_context = $endpoint;
            return $this->fallback_to_lkg( $lkg_key );
        }

        // 3. Store in cache + update LKG.
        set_transient( $cache_key, $data, $this->cache_ttl );
        set_transient( $lkg_key, [
            'data'      => $data,
            'timestamp' => gmdate( 'c' ),
        ], $this->lkg_ttl );

        // Update global LKG timestamp for diagnostics.
        update_option( 'gg_omeka_last_successful_fetch', gmdate( 'c' ), false );

        return [
            'ok'     => true,
            'data'   => $data,
            'source' => 'live',
            'error'  => null,
        ];
    }

    /**
     * Fall back to last-known-good data.
     *
     * @param string $lkg_key Transient key for LKG data.
     * @return array{ok: bool, data: mixed, source: string, error: string|null}
     */
    private function fallback_to_lkg( string $lkg_key ): array {
        // Record error for diagnostics.
        update_option( 'gg_omeka_last_error', [
            'message'   => $this->last_error,
            'context'   => $this->last_error_context,
            'timestamp' => gmdate( 'c' ),
        ], false );

        $lkg = get_transient( $lkg_key );
        if ( $lkg !== false && isset( $lkg['data'] ) ) {
            return [
                'ok'     => true,
                'data'   => $lkg['data'],
                'source' => 'last_known_good',
                'error'  => $this->last_error,
            ];
        }

        return [
            'ok'     => false,
            'data'   => [],
            'source' => 'none',
            'error'  => $this->last_error,
        ];
    }

    /**
     * Build the full URL for an API request.
     */
    private function build_url( string $endpoint, array $params = [] ): string {
        $url = $this->base_url . $endpoint;

        // Add API keys as query parameters if they exist.
        if ( ! empty( $this->key_identity ) ) {
            $params['key_identity'] = $this->key_identity;
        }
        if ( ! empty( $this->key_credential ) ) {
            $params['key_credential'] = $this->key_credential;
        }

        if ( ! empty( $params ) ) {
            $url = add_query_arg( $params, $url );
        }
        return $url;
    }

    /**
     * Build wp_remote_get args including auth if configured.
     */
    private function build_request_args(): array {
        $args = [
            'timeout'    => $this->timeout,
            'user-agent' => 'GlassGovernmentAPI/1.0',
            'headers'    => [
                'Accept' => 'application/json',
            ],
        ];

        // Omeka S uses key_identity + key_credential as query params,
        // but we can also pass them as headers or query args. Query args
        // are the standard Omeka S method.
        return $args;
    }

    /**
     * Build URL with auth query params if needed.
     * Called by build_url to append auth params.
     *
     * Note: Omeka S auth uses query params: ?key_identity=X&key_credential=Y
     * We add these in build_url if credentials are set.
     */

    /**
     * Generate a cache key for a request.
     */
    private function cache_key( string $endpoint, array $params = [] ): string {
        $identity = md5( $this->base_url . $endpoint . wp_json_encode( $params ) );
        return 'gg_omeka_' . $identity;
    }

    /**
     * Try to extract API version from the /api response.
     */
    private function extract_api_version( string $body ): ?string {
        $data = json_decode( $body, true );
        if ( is_array( $data ) && isset( $data['version'] ) ) {
            return (string) $data['version'];
        }
        return null;
    }

    /**
     * Create a client from WP settings.
     *
     * @return self
     */
    public static function from_settings(): self {
        $settings = function_exists( 'gg_api_get_settings' )
            ? gg_api_get_settings()
            : get_option( 'gg_api_settings', [] );

        if ( ! is_array( $settings ) ) {
            $settings = [];
        }

        return new self( [
            'base_url'       => $settings['omeka_base_url'] ?? '',
            'key_identity'   => $settings['omeka_key_identity'] ?? '',
            'key_credential' => $settings['omeka_key_credential'] ?? '',
            'cache_ttl'      => absint( $settings['omeka_cache_ttl'] ?? 300 ),
        ] );
    }
}