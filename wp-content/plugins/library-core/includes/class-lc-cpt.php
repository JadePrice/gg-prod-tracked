<?php
/**
 * Library Core - Custom Post Type
 */

if ( ! function_exists( 'lc_register_event_cpt' ) ) {
    function lc_register_event_cpt() {
        $labels = array(
            'name'               => 'Library Items',
            'singular_name'      => 'Library Item',
            'menu_name'          => 'Library Items',
            'name_admin_bar'     => 'Library Item',
        );

        $args = array(
            'labels'             => $labels,
            'public'             => true,
            'show_in_menu'       => true,
            'supports'           => array( 'title', 'editor', 'excerpt', 'thumbnail', 'custom-fields' ),
            'has_archive'        => true,
            'show_in_rest'       => true,
        );

        register_post_type( 'library_item', $args );
    }
}
add_action( 'init', 'lc_register_event_cpt' );
