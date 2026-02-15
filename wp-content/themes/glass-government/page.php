<?php
/**
 * Page Template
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
    
    <!-- Breadcrumbs for navigation -->
    <?php if (function_exists('glass_breadcrumbs')): ?>
        <nav class="breadcrumbs" aria-label="<?php esc_attr_e('Breadcrumbs', 'kadence-child-glass'); ?>">
            <?php glass_breadcrumbs(); ?>
        </nav>
    <?php endif; ?>

    <!-- Page Article -->
    <article id="post-<?php the_ID(); ?>" <?php post_class('content-article'); ?> role="article">
        
        <!-- Page Header -->
        <header class="page-header">
            <h1 class="page-title"><?php the_title(); ?></h1>
            <?php if (has_excerpt()): ?>
                <p class="page-description">
                    <?php the_excerpt(); ?>
                </p>
            <?php endif; ?>
        </header>

        <!-- Page Content -->
        <div class="page-content">
            <?php
            while (have_posts()):
                the_post();

                // Output content
                the_content();

                // Paginated content links
                wp_link_pages([
                    'before'      => '<nav class="page-links" aria-label="' . esc_attr__('Page navigation', 'kadence-child-glass') . '"><span class="page-links-title">' . esc_html__('Pages:', 'kadence-child-glass') . '</span>',
                    'after'       => '</nav>',
                    'link_before' => '<span>',
                    'link_after'  => '</span>',
                    'pagelink'    => '<span class="screen-reader-text">' . esc_html__('Page', 'kadence-child-glass') . ' </span>%',
                ]);
            endwhile;
            ?>
        </div>

        <!-- Comments Section -->
        <?php if (comments_open() || get_comments_number()): ?>
            <section class="comments-section" aria-label="<?php esc_attr_e('Comments', 'kadence-child-glass'); ?>">
                <?php comments_template(); ?>
            </section>
        <?php endif; ?>

    </article>
</div>

<?php
get_footer();
