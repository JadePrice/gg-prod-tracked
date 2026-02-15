<?php
/**
 * Library Core Shortcode - Self-contained version
 * File: includes/lc-shortcode.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;

function library_core_library_shortcode( $atts ) {
    $atts = shortcode_atts( array(
        'posts_per_page' => -1,
    ), $atts, 'library' );

    $args = array(
        'post_type'      => 'library_item', // your CPT
        'posts_per_page' => intval( $atts['posts_per_page'] ),
        'orderby'        => 'date',
        'order'          => 'DESC',
    );

    $query = new WP_Query( $args );

    ob_start();

    if ( $query->have_posts() ) {

        echo '<div class="library-container" role="list">';
        echo '<h2 class="library-section-title">Document Library</h2>';

        while ( $query->have_posts() ) {
            $query->the_post();

            // Get custom fields / metadata if needed
            $docs = get_post_meta( get_the_ID(), 'library_documents', true ); // array of doc URLs

            echo '<article class="library-card" role="listitem">';
            
            // Featured image
            if ( has_post_thumbnail() ) {
                echo '<div class="library-card-image">' . get_the_post_thumbnail( get_the_ID(), 'medium' ) . '</div>';
            }

            // Content
            echo '<div class="library-card-content">';
            echo '<h3 class="library-card-title">' . get_the_title() . '</h3>';
            echo '<div class="library-card-description">' . get_the_excerpt() . '</div>';

            // Documents
            if ( ! empty( $docs ) && is_array( $docs ) ) {
                echo '<div class="library-card-documents">';
                foreach ( $docs as $doc ) {
                    echo '<a class="library-doc-btn" href="' . esc_url($doc['url']) . '">';
                    echo isset($doc['icon']) ? '<span class="library-doc-icon" aria-hidden="true">' . esc_html($doc['icon']) . '</span>' : '';
                    echo esc_html($doc['label']);
                    echo '</a>';
                }
                echo '</div>';
            }

            echo '</div>'; // .library-card-content
            echo '</article>'; // .library-card
        }

        echo '</div>'; // .library-container

        wp_reset_postdata();

    } else {
        echo '<p class="library-empty">No documents found.</p>';
    }

    return ob_get_clean();
}

add_shortcode( 'library', 'library_core_library_shortcode' );
