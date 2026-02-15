<?php
/**
 * Archive Template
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

    <header class="page-header">
        <?php
        the_archive_title('<h1 class="page-title">', '</h1>');
        the_archive_description('<div class="page-description">', '</div>');
        ?>
    </header>

    <?php if (have_posts()): ?>
        <div class="card-grid">
            <?php
            while (have_posts()):
                the_post();
            ?>
                <article id="post-<?php the_ID(); ?>" <?php post_class('card glass-panel'); ?>>
                    <?php if (has_post_thumbnail()): ?>
                        <div class="card__thumbnail">
                            <a href="<?php the_permalink(); ?>" aria-label="<?php the_title_attribute(); ?>">
                                <?php the_post_thumbnail('medium'); ?>
                            </a>
                        </div>
                    <?php endif; ?>

                    <h2 class="card__title">
                        <a href="<?php the_permalink(); ?>">
                            <?php the_title(); ?>
                        </a>
                    </h2>

                    <div class="entry-meta">
                        <time datetime="<?php echo esc_attr(get_the_date('c')); ?>" class="entry-date">
                            <?php echo esc_html(get_the_date()); ?>
                        </time>
                        <?php if (has_category()): ?>
                            <span class="meta-separator">•</span>
                            <?php the_category(', '); ?>
                        <?php endif; ?>
                    </div>

                    <div class="card__content">
                        <?php the_excerpt(); ?>
                    </div>

                    <div class="card__footer">
                        <a href="<?php the_permalink(); ?>" class="btn btn--secondary">
                            <?php esc_html_e('Read More', 'kadence-child-glass'); ?>
                            <span class="sr-only">about <?php the_title(); ?></span>
                        </a>
                    </div>
                </article>
            <?php endwhile; ?>
        </div>

        <?php
        the_posts_pagination([
            'mid_size' => 2,
            'prev_text' => esc_html__('← Previous', 'kadence-child-glass'),
            'next_text' => esc_html__('Next →', 'kadence-child-glass'),
        ]);
        ?>

    <?php else: ?>
        <div class="no-results glass-panel">
            <h2><?php esc_html_e('Nothing Found', 'kadence-child-glass'); ?></h2>
            <p><?php esc_html_e('Sorry, no posts matched your criteria.', 'kadence-child-glass'); ?></p>
        </div>
    <?php endif; ?>
</div>

<?php
get_footer();
