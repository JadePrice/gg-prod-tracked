<?php
/**
 * Library Core - REST API
 */

if ( ! class_exists( 'LC_REST' ) ) {
    class LC_REST {
        public static function register_routes() {
            self::register();
            self::register_health();

            if ( class_exists( 'LC_REST_Controller' ) && method_exists( 'LC_REST_Controller', 'register_routes' ) ) {
                LC_REST_Controller::register_routes();
            }
        }

        public static function register() {
            register_rest_route( 'library-core/v1', '/items', array(
                'methods'  => 'GET',
                'callback' => [ __CLASS__, 'get_items' ],
                'permission_callback' => '__return_true',
            ));
        }

        public static function register_health() {
            register_rest_route( 'glass-gov/v1', '/health', array(
                'methods'             => 'GET',
                'callback'            => [ __CLASS__, 'get_health' ],
                'permission_callback' => '__return_true',
            ) );
        }

        public static function get_items() {
            $query = new WP_Query([
                'post_type'      => 'library_item',
                'posts_per_page' => -1
            ]);

            $items = [];
            if ( $query->have_posts() ) {
                while ( $query->have_posts() ) {
                    $query->the_post();
                    $items[] = [
                        'id'    => get_the_ID(),
                        'title' => get_the_title(),
                        'link'  => get_permalink(),
                        'date'  => get_the_date(),
                    ];
                }
                wp_reset_postdata();
            }

            return $items;
        }

        public static function get_health() {
            $storage_available = class_exists( 'LC_Storage' ) && method_exists( 'LC_Storage', 'query_events' );
            $lc_events_exist = false;

            if ( $storage_available ) {
                try {
                    $lc_events = ( new LC_Storage() )->query_events( [ 'per_page' => 1 ] );
                    $lc_events_exist = ! empty( $lc_events['events'] );
                } catch ( Throwable $e ) {
                    $storage_available = false;
                }
            }

            $last_sync = (int) get_option( 'glc_last_sync_time', 0 );
            $last_sync_ago = time() - $last_sync;

            $next_sync = wp_next_scheduled( 'glc_sync_events' );
            $next_sync_in = $next_sync ? ( $next_sync - time() ) : null;

            $status = 'ok';
            if ( ! $storage_available ) {
                $status = 'error';
            } elseif ( $last_sync_ago > 172800 ) {
                $status = 'degraded';
            }

            $gg_status = null;
            if ( class_exists( 'LC_GG_REST' ) && method_exists( 'LC_GG_REST', 'get_status' ) ) {
                try {
                    $gg_status = LC_GG_REST::get_status( null );
                } catch ( Throwable $e ) {
                    $gg_status = null;
                }
            }

            return [
                'status'          => $status,
                'lc_events_exist' => $lc_events_exist,
                'last_sync_ago'   => $last_sync_ago,
                'next_sync_in'    => $next_sync_in,
                'timestamp'       => time(),
                'deprecated'      => [
                    'message' => 'Use /wp-json/gg/v1/health for canonical health checks.',
                    'sunset'  => '2026-06-30',
                ],
                'gg_status'       => $gg_status,
            ];
        }
    }
}
