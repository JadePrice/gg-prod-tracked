<?php
function lc_register_event_cpt() {
    $labels = [
        'name' => 'Events',
        'singular_name' => 'Event',
    ];
    register_post_type('wp_events', [
        'labels' => $labels,
        'public' => true,
        'has_archive' => true,
        'show_in_rest' => true,
        'supports' => ['title','editor','custom-fields'],
    ]);
}
