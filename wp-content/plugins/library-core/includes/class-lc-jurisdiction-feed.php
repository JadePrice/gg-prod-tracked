<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'LC_Jurisdiction_Feed' ) ) {
    class LC_Jurisdiction_Feed {
        public static function init() {
            add_shortcode( 'glass_gov_jurisdiction_feed', [ __CLASS__, 'render_shortcode' ] );
        }

        public static function render_shortcode( $atts ) {
            $atts = shortcode_atts( [
                'city' => '',
                'limit' => 20,
                'api_base' => '',
            ], $atts, 'glass_gov_jurisdiction_feed' );

            $city_id = sanitize_key( $atts['city'] );
            $limit = max( 1, min( 200, absint( $atts['limit'] ) ) );

            if ( $city_id === '' ) {
                return '<div class="lc-jf-error">City is required.</div>';
            }

            $api_base = self::resolve_api_base( $atts['api_base'] );
            if ( $api_base === '' ) {
                return '<div class="lc-jf-error">Data API not configured.</div>';
            }

            $health = self::fetch_json( $api_base . '/v1/' . rawurlencode( $city_id ) . '/health' );
            if ( ! $health['ok'] ) {
                return '<div class="lc-jf-error">Data unavailable. ' . esc_html( $health['error'] ) . '</div>';
            }

            $meetings = self::fetch_json( $api_base . '/v1/' . rawurlencode( $city_id ) . '/meetings' );
            $legislation = self::fetch_json( $api_base . '/v1/' . rawurlencode( $city_id ) . '/legislation' );

            if ( ! $meetings['ok'] && ! $legislation['ok'] ) {
                return '<div class="lc-jf-error">Data unavailable. ' . esc_html( $meetings['error'] ?: $legislation['error'] ) . '</div>';
            }

            self::enqueue_assets();

            $unique_id = 'lc-jf-' . wp_rand( 1000, 999999 );
            $title = ucwords( str_replace( '_', ' ', $city_id ) );

            $health_data = $health['data'] ?? [];
            $status = $health_data['status'] ?? 'unknown';
            $status_label = self::format_status_label( $status );
            $updated = self::format_datetime( $health_data['last_successful_ingest'] ?? '' );

            $meetings_data = $meetings['data']['records'] ?? [];
            $legislation_data = $legislation['data']['records'] ?? [];

            $meetings_html = self::render_meetings( $meetings_data, $limit );
            $legislation_html = self::render_legislation( $legislation_data, $limit );

            $health_line = 'Data health: ' . $status_label;
            if ( $updated ) {
                $health_line .= ' · Updated ' . $updated;
            }

            $output  = '<div class="lc-jurisdiction-feed" id="' . esc_attr( $unique_id ) . '" data-city="' . esc_attr( $city_id ) . '">';
            $output .= '<div class="lc-jf-header">';
            $output .= '<h3 class="lc-jf-title">' . esc_html( $title ) . '</h3>';
            $output .= '<div class="lc-jf-health lc-jf-health--' . esc_attr( $status ) . '">' . esc_html( $health_line ) . '</div>';
            $output .= '</div>';
            $output .= '<div class="lc-jf-tabs" role="tablist">';
            $output .= '<button class="lc-jf-tab is-active" role="tab" aria-selected="true" aria-controls="' . esc_attr( $unique_id ) . '-meetings" data-tab="meetings">Meetings</button>';
            $output .= '<button class="lc-jf-tab" role="tab" aria-selected="false" aria-controls="' . esc_attr( $unique_id ) . '-legislation" data-tab="legislation">Legislation</button>';
            $output .= '</div>';
            $output .= '<div class="lc-jf-panel is-active" id="' . esc_attr( $unique_id ) . '-meetings" role="tabpanel" data-panel="meetings">';
            $output .= $meetings_html;
            $output .= '</div>';
            $output .= '<div class="lc-jf-panel" id="' . esc_attr( $unique_id ) . '-legislation" role="tabpanel" data-panel="legislation">';
            $output .= $legislation_html;
            $output .= '</div>';
            $output .= '</div>';

            return $output;
        }

        private static function enqueue_assets() {
            wp_enqueue_style(
                'lc-jurisdiction-feed',
                LC_URL . 'assets/css/jurisdiction-feed.css',
                [],
                LC_VERSION
            );
            wp_enqueue_script(
                'lc-jurisdiction-feed',
                LC_URL . 'assets/js/jurisdiction-feed.js',
                [],
                LC_VERSION,
                true
            );
        }

        private static function resolve_api_base( $override ) {
            $override = trim( (string) $override );
            if ( $override !== '' ) {
                return self::sanitize_base_url( $override );
            }
            if ( defined( 'GLASS_CORE_BACKEND_BASE_URL' ) && GLASS_CORE_BACKEND_BASE_URL ) {
                return self::sanitize_base_url( GLASS_CORE_BACKEND_BASE_URL );
            }
            $option = get_option( 'glass_gov_api_base_url', '' );
            $option = trim( (string) $option );
            if ( $option !== '' ) {
                return self::sanitize_base_url( $option );
            }
            return '';
        }

        private static function sanitize_base_url( $url ) {
            $url = esc_url_raw( (string) $url );
            if ( ! $url || ! wp_http_validate_url( $url ) ) {
                return '';
            }
            $scheme = wp_parse_url( $url, PHP_URL_SCHEME );
            if ( ! in_array( $scheme, [ 'http', 'https' ], true ) ) {
                return '';
            }
            return untrailingslashit( $url );
        }

        private static function fetch_json( $url ) {
            $response = wp_remote_get( $url, [
                'timeout' => 15,
                'headers' => [
                    'Accept' => 'application/json',
                ],
            ] );

            if ( is_wp_error( $response ) ) {
                return [ 'ok' => false, 'error' => $response->get_error_message() ];
            }

            $status = (int) wp_remote_retrieve_response_code( $response );
            if ( $status < 200 || $status >= 300 ) {
                return [ 'ok' => false, 'error' => 'Upstream returned ' . $status ];
            }

            $body = wp_remote_retrieve_body( $response );
            $data = json_decode( $body, true );
            if ( json_last_error() !== JSON_ERROR_NONE ) {
                return [ 'ok' => false, 'error' => 'Invalid JSON response' ];
            }

            return [ 'ok' => true, 'data' => $data ];
        }

        private static function format_status_label( $status ) {
            switch ( $status ) {
                case 'healthy':
                    return 'Fresh';
                case 'degraded':
                    return 'Degraded';
                case 'stale':
                    return 'Stale';
                case 'failing':
                    return 'Failing';
                default:
                    return 'Unknown';
            }
        }

        private static function format_datetime( $value ) {
            if ( ! $value ) {
                return '';
            }
            $timestamp = strtotime( $value );
            if ( ! $timestamp ) {
                return '';
            }
            return date_i18n( 'M j, Y g:i a', $timestamp );
        }

        private static function safe_url( $url ) {
            $url = esc_url_raw( (string) $url );
            if ( ! $url || ! wp_http_validate_url( $url ) ) {
                return '';
            }
            $scheme = wp_parse_url( $url, PHP_URL_SCHEME );
            if ( ! in_array( $scheme, [ 'http', 'https' ], true ) ) {
                return '';
            }
            return esc_url( $url );
        }

        private static function render_meetings( $records, $limit ) {
            $records = is_array( $records ) ? array_slice( $records, 0, $limit ) : [];
            if ( empty( $records ) ) {
                return '<div class="lc-jf-empty">No meetings found.</div>';
            }

            $items = '';
            foreach ( $records as $record ) {
                $data = $record['data'] ?? [];
                $title = $data['body_name'] ?? 'Meeting';
                $when = self::format_datetime( $data['start_at'] ?? '' );
                $location = $data['location'] ?? '';

                $links = [];
                $details = self::safe_url( $data['meeting_details_url'] ?? '' );
                $agenda = self::safe_url( $data['agenda_url'] ?? '' );
                $minutes = self::safe_url( $data['minutes_url'] ?? '' );
                $watch = self::safe_url( $data['watch_url'] ?? '' );
                $ics = self::safe_url( $data['ics_url'] ?? '' );

                if ( $details ) {
                    $links[] = '<a href="' . esc_url( $details ) . '" target="_blank" rel="noopener">Details</a>';
                }
                if ( $agenda ) {
                    $links[] = '<a href="' . esc_url( $agenda ) . '" target="_blank" rel="noopener">Agenda</a>';
                }
                if ( $minutes ) {
                    $links[] = '<a href="' . esc_url( $minutes ) . '" target="_blank" rel="noopener">Minutes</a>';
                }
                if ( $watch ) {
                    $links[] = '<a href="' . esc_url( $watch ) . '" target="_blank" rel="noopener">Watch</a>';
                }
                if ( $ics ) {
                    $links[] = '<a href="' . esc_url( $ics ) . '" target="_blank" rel="noopener">ICS</a>';
                }

                $items .= '<li class="lc-jf-item">';
                $items .= '<div class="lc-jf-item-title">' . esc_html( $title ) . '</div>';
                if ( $when ) {
                    $items .= '<div class="lc-jf-item-meta">' . esc_html( $when ) . '</div>';
                }
                if ( $location ) {
                    $items .= '<div class="lc-jf-item-meta">' . esc_html( $location ) . '</div>';
                }
                if ( ! empty( $links ) ) {
                    $items .= '<div class="lc-jf-links">' . implode( '', $links ) . '</div>';
                }
                $items .= '</li>';
            }

            return '<ul class="lc-jf-list">' . $items . '</ul>';
        }

        private static function render_legislation( $records, $limit ) {
            $records = is_array( $records ) ? array_slice( $records, 0, $limit ) : [];
            if ( empty( $records ) ) {
                return '<div class="lc-jf-empty">No legislation found.</div>';
            }

            $items = '';
            foreach ( $records as $record ) {
                $data = $record['data'] ?? [];
                $title = $data['title'] ?? 'Legislation';
                $when = self::format_datetime( $data['date'] ?? '' );
                $type = $data['type'] ?? '';
                $status = $data['status'] ?? '';
                $details = self::safe_url( $data['detail_url'] ?? '' );

                $meta = array_filter( [ $type, $status, $when ] );

                $items .= '<li class="lc-jf-item">';
                $items .= '<div class="lc-jf-item-title">' . esc_html( $title ) . '</div>';
                if ( ! empty( $meta ) ) {
                    $items .= '<div class="lc-jf-item-meta">' . esc_html( implode( ' · ', $meta ) ) . '</div>';
                }
                if ( $details ) {
                    $items .= '<div class="lc-jf-links"><a href="' . esc_url( $details ) . '" target="_blank" rel="noopener">Details</a></div>';
                }
                $items .= '</li>';
            }

            return '<ul class="lc-jf-list">' . $items . '</ul>';
        }
    }
}
