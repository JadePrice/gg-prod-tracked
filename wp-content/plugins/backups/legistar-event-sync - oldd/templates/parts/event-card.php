
<?php
// ==================== templates/parts/event-card.php ====================
?>
<?php
/**
 * Event Card Template
 *
 * @var WP_Post  $event  Event post object
 * @var string   $layout Layout type (list or grid)
 * @package Legistar_Sync
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// Get event metadata
$start_date = get_post_meta( $event->ID, '_EventStartDate', true );
$end_date = get_post_meta( $event->ID, '_EventEndDate', true );
$venue_id = get_post_meta( $event->ID, '_EventVenueID', true );
$venue = $venue_id ? get_the_title( $venue_id ) : '';
$source_url = get_post_meta( $event->ID, '_legistar_source_url', true );
$agenda_url = get_post_meta( $event->ID, '_legistar_agenda_url', true );
$minutes_url = get_post_meta( $event->ID, '_legistar_minutes_url', true );
$video_url = get_post_meta( $event->ID, '_legistar_video_url', true );
$jurisdiction = get_post_meta( $event->ID, '_legistar_jurisdiction', true );

// Get meeting type
$meeting_type_terms = wp_get_post_terms( $event->ID, 'legistar_meeting_type' );
$meeting_type = ! empty( $meeting_type_terms ) ? $meeting_type_terms[0]->name : '';

// Check for virtual/hybrid tags
$is_virtual = has_term( 'Virtual', 'post_tag', $event->ID );
$is_hybrid = has_term( 'Hybrid', 'post_tag', $event->ID );

// Format dates
$start_formatted = $start_date ? date_i18n( get_option( 'date_format' ), strtotime( $start_date ) ) : '';
$start_time = $start_date ? date_i18n( get_option( 'time_format' ), strtotime( $start_date ) ) : '';
$end_time = $end_date ? date_i18n( get_option( 'time_format' ), strtotime( $end_date ) ) : '';
?>

<article class="legistar-event-card <?php echo $is_virtual ? 'legistar-virtual' : ''; ?> <?php echo $is_hybrid ? 'legistar-hybrid' : ''; ?>" 
         itemscope 
         itemtype="https://schema.org/Event">
    
    <header class="legistar-event-header">
        <h3 class="legistar-event-title" itemprop="name">
            <a href="<?php echo esc_url( get_permalink( $event->ID ) ); ?>" itemprop="url">
                <?php echo esc_html( $event->post_title ); ?>
            </a>
        </h3>
        
        <div class="legistar-event-badges">
            <?php if ( $meeting_type ) : ?>
                <span class="legistar-badge legistar-meeting-type-badge">
                    <?php echo esc_html( $meeting_type ); ?>
                </span>
            <?php endif; ?>
            
            <?php if ( $jurisdiction ) : ?>
                <span class="legistar-badge legistar-jurisdiction-badge legistar-jurisdiction-<?php echo esc_attr( $jurisdiction ); ?>">
                    <?php echo esc_html( ucfirst( $jurisdiction ) ); ?>
                </span>
            <?php endif; ?>
            
            <?php if ( $is_virtual && ! $is_hybrid ) : ?>
                <span class="legistar-badge legistar-virtual-badge">
                    <?php esc_html_e( 'Virtual', 'legistar-sync' ); ?>
                </span>
            <?php endif; ?>
            
            <?php if ( $is_hybrid ) : ?>
                <span class="legistar-badge legistar-hybrid-badge">
                    <?php esc_html_e( 'Hybrid', 'legistar-sync' ); ?>
                </span>
            <?php endif; ?>
        </div>
    </header>
    
    <div class="legistar-event-meta">
        <?php if ( $start_formatted ) : ?>
            <div class="legistar-event-date" itemprop="startDate" content="<?php echo esc_attr( $start_date ); ?>">
                <span class="dashicons dashicons-calendar" aria-hidden="true"></span>
                <span class="legistar-meta-label"><?php esc_html_e( 'Date:', 'legistar-sync' ); ?></span>
                <time datetime="<?php echo esc_attr( $start_date ); ?>">
                    <?php echo esc_html( $start_formatted ); ?>
                </time>
            </div>
        <?php endif; ?>
        
        <?php if ( $start_time ) : ?>
            <div class="legistar-event-time">
                <span class="dashicons dashicons-clock" aria-hidden="true"></span>
                <span class="legistar-meta-label"><?php esc_html_e( 'Time:', 'legistar-sync' ); ?></span>
                <?php echo esc_html( $start_time ); ?>
                <?php if ( $end_time && $end_time !== $start_time ) : ?>
                    - <?php echo esc_html( $end_time ); ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        
        <?php if ( $venue ) : ?>
            <div class="legistar-event-venue" itemprop="location" itemscope itemtype="https://schema.org/Place">
                <span class="dashicons dashicons-location" aria-hidden="true"></span>
                <span class="legistar-meta-label"><?php esc_html_e( 'Location:', 'legistar-sync' ); ?></span>
                <span itemprop="name"><?php echo esc_html( $venue ); ?></span>
            </div>
        <?php endif; ?>
    </div>
    
    <?php if ( $event->post_excerpt ) : ?>
        <div class="legistar-event-excerpt" itemprop="description">
            <?php echo wp_kses_post( wpautop( $event->post_excerpt ) ); ?>
        </div>
    <?php endif; ?>
    
    <footer class="legistar-event-actions">
        <a href="<?php echo esc_url( get_permalink( $event->ID ) ); ?>" 
           class="legistar-button legistar-button-primary"
           aria-label="<?php echo esc_attr( sprintf( __( 'View details for %s', 'legistar-sync' ), $event->post_title ) ); ?>">
            <span class="dashicons dashicons-info" aria-hidden="true"></span>
            <?php esc_html_e( 'Details', 'legistar-sync' ); ?>
        </a>
        
        <?php if ( $agenda_url ) : ?>
            <a href="<?php echo esc_url( $agenda_url ); ?>" 
               class="legistar-button legistar-button-secondary"
               target="_blank"
               rel="noopener noreferrer"
               aria-label="<?php esc_attr_e( 'View agenda (opens in new tab)', 'legistar-sync' ); ?>">
                <span class="dashicons dashicons-media-document" aria-hidden="true"></span>
                <?php esc_html_e( 'Agenda', 'legistar-sync' ); ?>
            </a>
        <?php endif; ?>
        
        <?php if ( $minutes_url ) : ?>
            <a href="<?php echo esc_url( $minutes_url ); ?>" 
               class="legistar-button legistar-button-secondary"
               target="_blank"
               rel="noopener noreferrer"
               aria-label="<?php esc_attr_e( 'View minutes (opens in new tab)', 'legistar-sync' ); ?>">
                <span class="dashicons dashicons-edit" aria-hidden="true"></span>
                <?php esc_html_e( 'Minutes', 'legistar-sync' ); ?>
            </a>
        <?php endif; ?>
        
        <?php if ( $video_url ) : ?>
            <a href="<?php echo esc_url( $video_url ); ?>" 
               class="legistar-button legistar-button-secondary"
               target="_blank"
               rel="noopener noreferrer"
               aria-label="<?php esc_attr_e( 'Watch video (opens in new tab)', 'legistar-sync' ); ?>">
                <span class="dashicons dashicons-video-alt3" aria-hidden="true"></span>
                <?php esc_html_e( 'Video', 'legistar-sync' ); ?>
            </a>
        <?php endif; ?>
        
        <?php if ( $source_url ) : ?>
            <a href="<?php echo esc_url( $source_url ); ?>" 
               class="legistar-button legistar-button-link"
               target="_blank"
               rel="noopener noreferrer"
               aria-label="<?php esc_attr_e( 'View on Legistar (opens in new tab)', 'legistar-sync' ); ?>">
                <span class="dashicons dashicons-external" aria-hidden="true"></span>
                <?php esc_html_e( 'Legistar', 'legistar-sync' ); ?>
            </a>
        <?php endif; ?>
    </footer>
</article>