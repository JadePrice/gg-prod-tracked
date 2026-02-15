<?php
/**
 * Template Name: Home Page
 * Template Post Type: page
 *
 * @package GlassGovernment
 * @since 2.0.0
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

get_header();
?>

<div class="container">
    <?php glass_breadcrumbs(); ?>

    <!-- HERO SECTION -->
    <section class="hero-section content-section" aria-labelledby="hero-section-title">
        <div class="section-header">
            <h1 id="hero-section-title" class="section-title">
                <?php the_title(); ?>
            </h1>

            <?php if (has_excerpt()) : ?>
                <div class="section-subtitle">
                    <?php the_excerpt(); ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="page-content">
            <?php
            while (have_posts()) :
                the_post();
                the_content();
            endwhile;
            ?>
        </div>
    </section>

    <!-- FEATURES / CARDS GRID -->
    <section class="features-section content-section" aria-labelledby="features-section-title">
        <div class="section-header">
            <h2 id="features-section-title" class="section-title">
                <?php esc_html_e('Our Mission', 'kadence-child-glass'); ?>
            </h2>
            <p class="section-subtitle">
                <?php esc_html_e(
                    'Connecting citizens to their government through transparency and accessibility',
                    'kadence-child-glass'
                ); ?>
            </p>
        </div>

        <?php
        $cards = [
            [
                'icon' => '📊',
                'title' => __('Data Portal', 'kadence-child-glass'),
                'content' => __('Access public records, datasets, and meeting minutes in one centralized location.', 'kadence-child-glass'),
                'link' => '/data-portal/',
                'link_text' => __('Explore', 'kadence-child-glass'),
                'variant' => 'glass-panel glass-light glass-elevated',
            ],
            [
                'icon' => '📁',
                'title' => __('Records Requests', 'kadence-child-glass'),
                'content' => __('Submit and track public records requests with ease.', 'kadence-child-glass'),
                'link' => '/records-requests/',
                'link_text' => __('Submit Request', 'kadence-child-glass'),
                'variant' => 'glass-panel glass-medium glass-elevated',
            ],
            [
                'icon' => '📅',
                'title' => __('Calendar', 'kadence-child-glass'),
                'content' => __('Stay informed about upcoming meetings, events, and public hearings.', 'kadence-child-glass'),
                'link' => '/calendar/',
                'link_text' => __('View Calendar', 'kadence-child-glass'),
                'variant' => 'glass-panel glass-strong glass-elevated',
            ],
        ];

        if (function_exists('glass_render_card_grid')) {
            glass_render_card_grid($cards);
        }
        ?>
    </section>

    <!-- RECENT UPDATES -->
    <section class="recent-updates-section content-section" aria-labelledby="recent-updates-title">
        <div class="section-header">
            <h2 id="recent-updates-title" class="section-title">
                <?php esc_html_e('Recent Updates', 'kadence-child-glass'); ?>
            </h2>
        </div>

        <?php
        $recent_posts = new WP_Query([
            'posts_per_page' => 3,
            'post_status'    => 'publish',
            'orderby'        => 'date',
            'order'          => 'DESC',
        ]);

        if ($recent_posts->have_posts()) :
        ?>
            <div class="glass-panel-grid">
                <?php
                while ($recent_posts->have_posts()) :
                    $recent_posts->the_post();
                ?>
                    <article
                        id="post-<?php the_ID(); ?>"
                        <?php post_class('card glass-panel glass-light glass-elevated'); ?>
                        aria-labelledby="post-<?php the_ID(); ?>-title"
                    >
                        <?php if (has_post_thumbnail()) : ?>
                            <div class="card__thumbnail">
                                <?php the_post_thumbnail('medium'); ?>
                            </div>
                        <?php endif; ?>

                        <h3 id="post-<?php the_ID(); ?>-title" class="card__title">
                            <a href="<?php the_permalink(); ?>">
                                <?php the_title(); ?>
                            </a>
                        </h3>

                        <div class="card__content">
                            <?php the_excerpt(); ?>
                        </div>

                        <div class="card__footer">
                            <a href="<?php the_permalink(); ?>" class="glass-btn btn-secondary">
                                <?php esc_html_e('Read More', 'kadence-child-glass'); ?>
                            </a>
                        </div>
                    </article>
                <?php endwhile; ?>
            </div>
        <?php
        endif;
        wp_reset_postdata();
        ?>
    </section>
</div>

<?php get_footer(); ?>
