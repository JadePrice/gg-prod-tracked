<?php
/**
 * Single Post Template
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

    <div class="content-grid">
        <article id="post-<?php the_ID(); ?>" <?php post_class('content-article glass-panel'); ?>>
            <header class="entry-header">
                <h1 class="entry-title"><?php the_title(); ?></h1>
                
                <div class="entry-meta">
                    <time datetime="<?php echo esc_attr(get_the_date('c')); ?>" class="entry-date">
                        <?php echo esc_html(get_the_date()); ?>
                    </time>
                    <span class="meta-separator">•</span>
                    <span class="entry-author">
                        <?php esc_html_e('By', 'kadence-child-glass'); ?> 
                        <?php the_author(); ?>
                    </span>
                    <?php if (has_category()): ?>
                        <span class="meta-separator">•</span>
                        <span class="entry-categories">
                            <?php the_category(', '); ?>
                        </span>
                    <?php endif; ?>
                </div>
            </header>

            <?php if (has_post_thumbnail()): ?>
                <div class="entry-thumbnail">
                    <?php the_post_thumbnail('large'); ?>
                </div>
            <?php endif; ?>

            <div class="entry-content">
                <?php
                the_content();

                wp_link_pages([
                    'before' => '<div class="page-links"><span class="page-links-title">' . esc_html__('Pages:', 'kadence-child-glass') . '</span>',
                    'after' => '</div>',
                    'link_before' => '<span>',
                    'link_after' => '</span>',
                ]);
                ?>
            </div>

            <?php if (has_tag()): ?>
                <footer class="entry-footer">
                    <div class="entry-tags">
                        <?php the_tags('<strong>' . esc_html__('Tags:', 'kadence-child-glass') . '</strong> ', ', ', ''); ?>
                    </div>
                </footer>
            <?php endif; ?>

            <?php
            the_post_navigation([
                'prev_text' => '<span class="nav-subtitle">' . esc_html__('Previous:', 'kadence-child-glass') . '</span> <span class="nav-title">%title</span>',
                'next_text' => '<span class="nav-subtitle">' . esc_html__('Next:', 'kadence-child-glass') . '</span> <span class="nav-title">%title</span>',
            ]);
            ?>

            <?php if (comments_open() || get_comments_number()): ?>
                <div class="comments-section">
                    <?php comments_template(); ?>
                </div>
            <?php endif; ?>
        </article>

        <aside class="sidebar glass-panel" role="complementary" aria-label="<?php esc_attr_e('Sidebar', 'kadence-child-glass'); ?>">
            <?php if (is_active_sidebar('sidebar-1')): ?>
                <?php dynamic_sidebar('sidebar-1'); ?>
            <?php else: ?>
                <div class="widget">
                    <h3 class="widget-title"><?php esc_html_e('Recent Posts', 'kadence-child-glass'); ?></h3>
                    <ul role="list">
                        <?php
                        $recent_posts = wp_get_recent_posts([
                            'numberposts' => 5,
                            'post_status' => 'publish'
                        ]);
                        
                        foreach ($recent_posts as $recent):
                        ?>
                            <li>
                                <a href="<?php echo esc_url(get_permalink($recent['ID'])); ?>">
                                    <?php echo esc_html($recent['post_title']); ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </aside>
    </div>
</div>

<?php
get_footer();
