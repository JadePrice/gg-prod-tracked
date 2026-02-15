<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'gg_e2e_env' ) ) {
    function gg_e2e_env( string $key, $default = null ) {
        $value = getenv( $key );
        if ( $value === false || $value === '' ) {
            if ( defined( $key ) ) {
                return constant( $key );
            }
            return $default;
        }
        return $value;
    }
}

if ( ! function_exists( 'gg_e2e_to_bool' ) ) {
    function gg_e2e_to_bool( $value ): bool {
        if ( is_bool( $value ) ) {
            return $value;
        }
        $value = strtolower( trim( (string) $value ) );
        return in_array( $value, [ '1', 'true', 'yes', 'on' ], true );
    }
}

if ( ! function_exists( 'gg_e2e_get_config' ) ) {
    function gg_e2e_get_config( array $overrides = [] ): array {
        $config = [
            'max_records' => max( 1, (int) gg_e2e_env( 'GG_E2E_MAX_RECORDS', 200 ) ),
            'muckrock_base_url' => rtrim( (string) gg_e2e_env( 'GG_E2E_MUCKROCK_BASE_URL', 'https://www.muckrock.com/api_v2/' ), '/' ) . '/',
            'muckrock_token' => trim( (string) gg_e2e_env( 'GG_E2E_MUCKROCK_TOKEN', '' ) ),
            'muckrock_query' => (string) gg_e2e_env( 'GG_E2E_MUCKROCK_QUERY', 'Madison, WI' ),
            'muckrock_jurisdiction' => trim( (string) gg_e2e_env( 'GG_E2E_MUCKROCK_JURISDICTION', '' ) ),
            'datagov_base_url' => rtrim( (string) gg_e2e_env( 'GG_E2E_DATAGOV_BASE_URL', 'https://catalog.data.gov/api/3/' ), '/' ) . '/',
            'datagov_query_primary' => (string) gg_e2e_env( 'GG_E2E_DATAGOV_QUERY_PRIMARY', 'madison water quality' ),
            'datagov_query_fallback' => (string) gg_e2e_env( 'GG_E2E_DATAGOV_QUERY_FALLBACK', 'Dane County shapefile' ),
            'max_resource_bytes' => max( 0, (int) gg_e2e_env( 'GG_E2E_MAX_RESOURCE_BYTES', 5 * 1024 * 1024 ) ),
            'fetch_resource_content' => gg_e2e_to_bool( gg_e2e_env( 'GG_E2E_FETCH_RESOURCE_CONTENT', false ) ),
            'hash_version' => (int) gg_e2e_env( 'GG_E2E_HASH_VERSION', 1 ),
            'jurisdiction' => (string) gg_e2e_env( 'GG_E2E_JURISDICTION', 'us:wi:dane:madison' ),
            'trigger' => (string) gg_e2e_env( 'GG_E2E_TRIGGER', 'local-e2e' ),
        ];

        if ( ! empty( $overrides ) ) {
            $config = array_merge( $config, $overrides );
        }

        return $config;
    }
}

if ( ! function_exists( 'gg_e2e_clean_string' ) ) {
    function gg_e2e_clean_string( $value ) {
        if ( $value === null ) {
            return null;
        }
        if ( is_string( $value ) ) {
            $value = preg_replace( '/\s+/', ' ', trim( $value ) );
            return $value === '' ? null : $value;
        }
        return $value;
    }
}

if ( ! function_exists( 'gg_e2e_normalize_date' ) ) {
    function gg_e2e_normalize_date( $value ) {
        if ( empty( $value ) ) {
            return null;
        }
        $timestamp = strtotime( (string) $value );
        if ( ! $timestamp ) {
            return null;
        }
        return gmdate( 'c', $timestamp );
    }
}

if ( ! function_exists( 'gg_e2e_is_assoc' ) ) {
    function gg_e2e_is_assoc( array $array ): bool {
        $keys = array_keys( $array );
        return $keys !== range( 0, count( $array ) - 1 );
    }
}

if ( ! function_exists( 'gg_e2e_canonicalize' ) ) {
    function gg_e2e_canonicalize( $value ) {
        if ( is_array( $value ) ) {
            if ( gg_e2e_is_assoc( $value ) ) {
                $normalized = [];
                foreach ( $value as $key => $item ) {
                    $normalized[ (string) $key ] = gg_e2e_canonicalize( $item );
                }
                ksort( $normalized );
                return $normalized;
            }
            $list = [];
            foreach ( $value as $item ) {
                $list[] = gg_e2e_canonicalize( $item );
            }
            return $list;
        }
        if ( is_object( $value ) ) {
            return gg_e2e_canonicalize( (array) $value );
        }
        if ( is_string( $value ) ) {
            return gg_e2e_clean_string( $value );
        }
        return $value;
    }
}

if ( ! function_exists( 'gg_e2e_encode_canonical' ) ) {
    function gg_e2e_encode_canonical( array $record ): array {
        $canonical = gg_e2e_canonicalize( $record );
        $json = wp_json_encode( $canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        return [ $canonical, $json ];
    }
}

if ( ! function_exists( 'gg_e2e_hash' ) ) {
    function gg_e2e_hash( string $payload ): string {
        return hash( 'sha256', $payload );
    }
}

if ( ! function_exists( 'gg_e2e_array_get' ) ) {
    function gg_e2e_array_get( $array, string $key, $default = null ) {
        if ( ! is_array( $array ) ) {
            return $default;
        }
        if ( array_key_exists( $key, $array ) ) {
            return $array[ $key ];
        }
        $segments = explode( '.', $key );
        foreach ( $segments as $segment ) {
            if ( is_array( $array ) && array_key_exists( $segment, $array ) ) {
                $array = $array[ $segment ];
            } else {
                return $default;
            }
        }
        return $array;
    }
}

if ( ! function_exists( 'gg_e2e_http_get_json' ) ) {
    function gg_e2e_http_get_json( string $url, array $headers = [], int $timeout = 20 ): array {
        $response = wp_remote_get( $url, [
            'timeout' => $timeout,
            'headers' => $headers,
        ] );

        if ( is_wp_error( $response ) ) {
            return [ 'ok' => false, 'error' => $response->get_error_message() ];
        }

        $status = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );

        if ( $status < 200 || $status >= 300 ) {
            return [ 'ok' => false, 'error' => 'HTTP ' . $status, 'status' => $status, 'body' => $body ];
        }

        $data = json_decode( $body, true );
        if ( json_last_error() !== JSON_ERROR_NONE ) {
            return [ 'ok' => false, 'error' => 'Invalid JSON response', 'body' => $body ];
        }

        return [ 'ok' => true, 'data' => $data, 'status' => $status ];
    }
}

if ( ! function_exists( 'gg_e2e_http_get_bytes' ) ) {
    function gg_e2e_http_get_bytes( string $url, array $headers = [], int $timeout = 20 ): array {
        $response = wp_remote_get( $url, [
            'timeout' => $timeout,
            'headers' => $headers,
        ] );

        if ( is_wp_error( $response ) ) {
            return [ 'ok' => false, 'error' => $response->get_error_message() ];
        }

        $status = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );

        if ( $status < 200 || $status >= 300 ) {
            return [ 'ok' => false, 'error' => 'HTTP ' . $status, 'status' => $status ];
        }

        return [ 'ok' => true, 'body' => $body, 'bytes' => strlen( (string) $body ), 'status' => $status ];
    }
}

if ( ! function_exists( 'gg_e2e_make_run_id' ) ) {
    function gg_e2e_make_run_id(): string {
        return gmdate( 'Ymd_His' ) . '_' . substr( md5( uniqid( '', true ) ), 0, 6 );
    }
}
