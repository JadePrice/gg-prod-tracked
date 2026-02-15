<?php
/**
 * Library Core - REST API
 */

if ( ! class_exists( 'LC_REST' ) ) {
    class LC_REST {
        public static function register() {
            register_rest_route( 'library-core/v1', '/items', array(
                'methods'  => 'GET',
                'callback' => [ __CLASS__, 'get_items' ],
            ));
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
    }
}
