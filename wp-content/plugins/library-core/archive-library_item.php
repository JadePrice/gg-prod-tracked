<?php
$query = new WP_Query([
    'post_type'      => 'library_item',
    'posts_per_page' => 20,
    'post_status'    => 'publish',
]);

if ($query->have_posts()) : ?>
    <div class="library-grid">
        <?php while ($query->have_posts()) : $query->the_post(); ?>
            <article class="library-card">
                <h3>
                    <a href="<?php the_permalink(); ?>">
                        <?php the_title(); ?>
                    </a>
                </h3>

                <?php if (has_post_thumbnail()) : ?>
                    <div class="library-thumb">
                        <?php the_post_thumbnail('medium'); ?>
                    </div>
                <?php endif; ?>

                <div class="library-excerpt">
                    <?php the_excerpt(); ?>
                </div>
            </article>
        <?php endwhile; ?>
    </div>
<?php
    wp_reset_postdata();
else :
    echo '<p>No library items found.</p>';
endif;
