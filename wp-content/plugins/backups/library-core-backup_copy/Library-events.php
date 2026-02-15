<?php
/*
Plugin Name: Library + Events Unified
Description: Combines library items and TEC events into a calendar with modal cards.
Version: 1.0
Author: You
*/

if (!defined('ABSPATH')) exit;

// -------------------- Shortcode: [library] --------------------
add_shortcode('library', function($atts){
    $atts = shortcode_atts(['posts_per_page' => -1], $atts, 'library');

    $query = new WP_Query([
        'post_type' => 'library_item',
        'posts_per_page' => intval($atts['posts_per_page']),
    ]);

    ob_start();
    if($query->have_posts()):
        while($query->have_posts()): $query->the_post(); ?>
            <div class="library-card" data-id="<?php the_ID(); ?>">
                <?php if(has_post_thumbnail()): ?>
                    <div class="library-card-image"><?php the_post_thumbnail('medium'); ?></div>
                <?php endif; ?>
                <div class="library-card-content">
                    <h3 class="library-card-title"><?php the_title(); ?></h3>
                    <div class="library-card-description"><?php the_excerpt(); ?></div>
                    <a href="<?php the_permalink(); ?>" class="library-doc-btn">View Details</a>
                </div>
            </div>
        <?php endwhile;
        wp_reset_postdata();
    else:
        echo '<p class="library-empty">No documents found.</p>';
    endif;

    return ob_get_clean();
});

// -------------------- REST API: /wp-json/ue/v1/events --------------------
add_action('rest_api_init', function(){
    register_rest_route('ue/v1', '/events', [
        'methods' => 'GET',
        'callback' => function(){
            global $wpdb;
            $events = [];

            // --- TEC Events ---
            $tec = $wpdb->get_results("
                SELECT e.*, p.post_title, p.guid, p.post_modified_gmt
                FROM {$wpdb->prefix}tec_events e
                LEFT JOIN {$wpdb->prefix}posts p ON e.post_id = p.ID
                ORDER BY STR_TO_DATE(e.start_date, '%Y-%m-%d %H:%i:%s') ASC
            ", ARRAY_A);

            foreach($tec as $e){
                $events[] = [
                    "event_id" => strval($e['event_id']),
                    "title" => $e['post_title'] ?? "",
                    "datetime" => $e['start_date'] ?? null,
                    "end_datetime" => $e['end_date'] ?? null,
                    "details_url" => $e['details_url'] ?? $e['guid'] ?? null,
                    "type" => "tec",
                ];
            }

            // --- Library Items ---
            $lib = new WP_Query(['post_type'=>'library_item','posts_per_page'=>-1]);
            while($lib->have_posts()): $lib->the_post();
                $start = get_post_meta(get_the_ID(),'event_date',true);
                if(!$start) continue;

                $events[] = [
                    "event_id" => get_the_ID(),
                    "title" => get_the_title(),
                    "datetime" => $start,
                    "end_datetime" => null,
                    "details_url" => get_permalink(),
                    "type" => "library",
                ];
            endwhile; wp_reset_postdata();

            return $events;
        },
        'permission_callback' => '__return_true'
    ]);
});

// -------------------- Enqueue Scripts --------------------
add_action('wp_enqueue_scripts', function(){
    // FullCalendar
    wp_enqueue_script(
        'fullcalendar-global',
        'https://cdn.jsdelivr.net/npm/fullcalendar@6.1.20/index.global.min.js',
        [],
        '6.1.20',
        true
    );
    wp_enqueue_style(
        'fullcalendar-css',
        'https://cdn.jsdelivr.net/npm/fullcalendar@6.1.20/main.min.css',
        [],
        '6.1.20'
    );

    // Your calendar JS
    wp_enqueue_script(
        'ue-calendar',
        plugin_dir_url(__FILE__).'js/events.js',
        ['fullcalendar-global','jquery'],
        '1.0',
        true
    );
});