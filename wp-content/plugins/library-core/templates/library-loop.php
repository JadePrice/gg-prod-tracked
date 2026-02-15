<?php
/**
 * Library Loop Template
 * Rendered by [library] shortcode
 */

$query = isset( $GLOBALS['library_core_query'] ) ? $GLOBALS['library_core_query'] : null;

if ( ! $query || ! $query->have_posts() ) {
    echo '<p class="library-empty">No documents found.</p>';
    return;
}
?>
<ul class="library-list" id="library-list">
<?php while ( $query->have_posts() ) : $query->the_post(); ?>
    <li class="library-item" data-title="<?php echo esc_attr( get_the_title() ); ?>" data-date="<?php echo esc_attr( get_post_time( 'c' ) ); ?>">
        <article class="library-card">
            <?php if ( has_post_thumbnail() ) : ?>
            <div class="library-thumbnail"><?php the_post_thumbnail( 'medium', array( 'loading' => 'lazy' ) ); ?></div>
            <?php endif; ?>
            <div class="library-content">
                <h3 class="library-title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
                <div class="library-meta">
                    <?php
                    $doc_type = get_post_meta( get_the_ID(), 'document_type', true );
                    $agency   = get_post_meta( get_the_ID(), 'source_agency', true );
                    $pub_date = get_post_meta( get_the_ID(), 'publication_date', true );
                    ?>
                    <?php if ( $doc_type ) : ?><span class="library-type">📄 <?php echo esc_html( $doc_type ); ?></span><?php endif; ?>
                    <?php if ( $agency ) : ?><span class="library-agency">🏛️ <?php echo esc_html( $agency ); ?></span><?php endif; ?>
                    <?php if ( $pub_date ) : ?><time class="library-date" datetime="<?php echo esc_attr( $pub_date ); ?>">📅 <?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $pub_date ) ) ); ?></time><?php endif; ?>
                </div>
                <?php if ( has_excerpt() ) : ?><div class="library-excerpt"><?php the_excerpt(); ?></div><?php endif; ?>
                <div class="library-actions">
                    <a href="<?php the_permalink(); ?>" class="library-link library-link-primary">View Details</a>
                    <?php
                    $file_url = get_post_meta( get_the_ID(), 'file_url', true );
                    if ( $file_url ) :
                        $file_ext = strtoupper( pathinfo( $file_url, PATHINFO_EXTENSION ) );
                    ?>
                        <a href="<?php echo esc_url( $file_url ); ?>" class="library-link library-link-download" download>Download <?php echo esc_html( $file_ext ); ?></a>
                    <?php endif; ?>
                </div>
            </div>
        </article>
    </li>
<?php endwhile; ?>
</ul>
<?php wp_reset_postdata(); ?>
