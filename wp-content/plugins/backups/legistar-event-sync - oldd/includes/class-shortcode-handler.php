<?php
/**
 * Shortcode Handler Class
 *
 * Handles the [legistar_events] shortcode
 *
 * @package Legistar_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handles shortcode rendering
 */
class Legistar_Sync_Shortcode_Handler {
    
    /**
     * Default shortcode attributes
     *
     * @var array
     */
    private $default_atts = [
        'jurisdiction' => 'both',
        'limit' => 10,
        'future_only' => 'true',
        'show_virtual' => 'true',
        'show_hybrid' => 'true',
        'show_past' => 'false',
        'order' => 'ASC',
        'layout' => 'list',
        'meeting_type' => '',
        'show_filters' => 'false',
    ];
    
    /**
     * Render the shortcode
     *
     * @param array $atts Shortcode attributes
     * @return string Rendered output
     */
    public function render( $atts ) {
        // Check if TEC is active
        $tec_compat = new Legistar_Sync_TEC_Compatibility();
        if ( ! $tec_compat->is_tec_active() ) {
            return $this->render_error( __( 'The Events Calendar plugin is required to display events.', 'legistar-sync' ) );
        }
        
        // Parse attributes
        $atts = shortcode_atts( $this->default_atts, $atts, 'legistar_events' );
        
        // Sanitize attributes
        $atts = $this->sanitize_atts( $atts );
        
        // Build query
        $events = $this->get_events( $atts );
        
        if ( empty( $events ) ) {
            return $this->render_no_events();
        }
        
        // Render based on layout
        ob_start();
        
        if ( $atts['show_filters'] === 'true' ) {
            $this->render_filters( $atts );
        }
        
        $this->render_events( $events, $atts );
        
        return ob_get_clean();
    }
    
    /**
     * Sanitize shortcode attributes
     *
     * @param array $atts Attributes to sanitize
     * @return array Sanitized attributes
     */
    private function sanitize_atts( $atts ) {
        return [
            'jurisdiction' => sanitize_key( $atts['jurisdiction'] ),
            'limit' => absint( $atts['limit'] ),
            'future_only' => sanitize_key( $atts['future_only'] ),
            'show_virtual' => sanitize_key( $atts['show_virtual'] ),
            'show_hybrid' => sanitize_key( $atts['show_hybrid'] ),
            'show_past' => sanitize_key( $atts['show_past'] ),
            'order' => sanitize_key( $atts['order'] ),
            'layout' => sanitize_key( $atts['layout'] ),
            'meeting_type' => sanitize_text_field( $atts['meeting_type'] ),
            'show_filters' => sanitize_key( $atts['show_filters'] ),
        ];
    }
    
    /**
     * Get events based on attributes
     *
     * @param array $atts Shortcode attributes
     * @return array Array of event posts
     */
    private function get_events( $atts ) {
        $meta_query = [
            'relation' => 'AND',
            [
                'key' => '_legistar_event_id',
                'compare' => 'EXISTS',
            ],
        ];
        
        // Jurisdiction filter
        if ( $atts['jurisdiction'] !== 'both' ) {
            $meta_query[] = [
                'key' => '_legistar_jurisdiction',
                'value' => $atts['jurisdiction'],
                'compare' => '=',
            ];
        }
        
        // Future/past filter
        if ( $atts['future_only'] === 'true' && $atts['show_past'] === 'false' ) {
            $meta_query[] = [
                'key' => '_EventStartDate',
                'value' => current_time( 'mysql' ),
                'compare' => '>=',
                'type' => 'DATETIME',
            ];
        } elseif ( $atts['show_past'] === 'true' && $atts['future_only'] === 'false' ) {
            $meta_query[] = [
                'key' => '_EventStartDate',
                'value' => current_time( 'mysql' ),
                'compare' => '<',
                'type' => 'DATETIME',
            ];
        }
        
        // Build tax query
        $tax_query = [];
        
        // Meeting type filter
        if ( ! empty( $atts['meeting_type'] ) && taxonomy_exists( 'legistar_meeting_type' ) ) {
            $tax_query[] = [
                'taxonomy' => 'legistar_meeting_type',
                'field' => 'name',
                'terms' => $atts['meeting_type'],
            ];
        }
        
        // Virtual/hybrid filters
        $tag_query = [];
        if ( $atts['show_virtual'] === 'false' ) {
            $tag_query[] = 'Virtual';
        }
        if ( $atts['show_hybrid'] === 'false' ) {
            $tag_query[] = 'Hybrid';
        }
        
        if ( ! empty( $tag_query ) ) {
            $tax_query[] = [
                'taxonomy' => 'post_tag',
                'field' => 'name',
                'terms' => $tag_query,
                'operator' => 'NOT IN',
            ];
        }
        
        // Build args
        $args = [
            'post_type' => 'tribe_events',
            'posts_per_page' => $atts['limit'],
            'meta_key' => '_EventStartDate',
            'orderby' => 'meta_value',
            'order' => strtoupper( $atts['order'] ),
            'meta_query' => $meta_query,
        ];
        
        if ( ! empty( $tax_query ) ) {
            $args['tax_query'] = $tax_query;
        }
        
        return get_posts( $args );
    }
    
    /**
     * Render events
     *
     * @param array $events Array of event posts
     * @param array $atts   Shortcode attributes
     */
    private function render_events( $events, $atts ) {
        $template_path = LEGISTAR_SYNC_PLUGIN_DIR . 'templates/shortcodes/';
        
        if ( $atts['layout'] === 'grid' ) {
            $template = $template_path . 'event-grid.php';
        } else {
            $template = $template_path . 'event-list.php';
        }
        
        if ( file_exists( $template ) ) {
            include $template;
        } else {
            // Fallback to inline rendering
            echo '<div class="legistar-events-' . esc_attr( $atts['layout'] ) . '">';
            foreach ( $events as $event ) {
                $this->render_event_card( $event, $atts['layout'] );
            }
            echo '</div>';
        }
    }
    
    /**
     * Render single event card
     *
     * @param WP_Post $event  Event post object
     * @param string  $layout Layout type
     */
    private function render_event_card( $event, $layout = 'list' ) {
        $template_path = LEGISTAR_SYNC_PLUGIN_DIR . 'templates/parts/event-card.php';
        
        if ( file_exists( $template_path ) ) {
            include $template_path;
        } else {
            // Fallback inline card
            $this->render_inline_card( $event, $layout );
        }
    }
    
    /**
     * Render inline event card (fallback)
     *
     * @param WP_Post $event  Event post
     * @param string  $layout Layout type
     */
    private function render_inline_card( $event, $layout ) {
        $start_date = get_post_meta( $event->ID, '_EventStartDate', true );
        $venue_id = get_post_meta( $event->ID, '_EventVenueID', true );
        $venue = $venue_id ? get_the_title( $venue_id ) : '';
        $source_url = get_post_meta( $event->ID, '_legistar_source_url', true );
        $agenda_url = get_post_meta( $event->ID, '_legistar_agenda_url', true );
        $jurisdiction = get_post_meta( $event->ID, '_legistar_jurisdiction', true );
        
        ?>
        <article class="legistar-event-card legistar-layout-<?php echo esc_attr( $layout ); ?>">
            <header class="legistar-event-header">
                <h3 class="legistar-event-title">
                    <a href="<?php echo esc_url( get_permalink( $event->ID ) ); ?>">
                        <?php echo esc_html( $event->post_title ); ?>
                    </a>
                </h3>
                <?php if ( $jurisdiction ) : ?>
                    <span class="legistar-jurisdiction-badge">
                        <?php echo esc_html( ucfirst( $jurisdiction ) ); ?>
                    </span>
                <?php endif; ?>
            </header>
            
            <div class="legistar-event-meta">
                <?php if ( $start_date ) : ?>
                    <div class="legistar-event-date">
                        <span class="dashicons dashicons-calendar" aria-hidden="true"></span>
                        <time datetime="<?php echo esc_attr( $start_date ); ?>">
                            <?php echo esc_html( date_i18n( 'l, F j, Y @ g:i A', strtotime( $start_date ) ) ); ?>
                        </time>
                    </div>
                <?php endif; ?>
                
                <?php if ( $venue ) : ?>
                    <div class="legistar-event-venue">
                        <span class="dashicons dashicons-location" aria-hidden="true"></span>
                        <?php echo esc_html( $venue ); ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <footer class="legistar-event-actions">
                <a href="<?php echo esc_url( get_permalink( $event->ID ) ); ?>" 
                   class="legistar-button legistar-button-primary">
                    <?php esc_html_e( 'View Details', 'legistar-sync' ); ?>
                </a>
                
                <?php if ( $agenda_url ) : ?>
                    <a href="<?php echo esc_url( $agenda_url ); ?>" 
                       class="legistar-button legistar-button-secondary"
                       target="_blank"
                       rel="noopener noreferrer">
                        <?php esc_html_e( 'View Agenda', 'legistar-sync' ); ?>
                    </a>
                <?php endif; ?>
                
                <?php if ( $source_url ) : ?>
                    <a href="<?php echo esc_url( $source_url ); ?>" 
                       class="legistar-button legistar-button-link"
                       target="_blank"
                       rel="noopener noreferrer">
                        <?php esc_html_e( 'Legistar', 'legistar-sync' ); ?>
                    </a>
                <?php endif; ?>
            </footer>
        </article>
        <?php
    }
    
    /**
     * Render filters
     *
     * @param array $atts Shortcode attributes
     */
    private function render_filters( $atts ) {
        ?>
        <div class="legistar-filters">
            <form method="get" class="legistar-filter-form">
                <label for="legistar-jurisdiction-filter">
                    <?php esc_html_e( 'Jurisdiction:', 'legistar-sync' ); ?>
                </label>
                <select id="legistar-jurisdiction-filter" name="jurisdiction">
                    <option value="both"><?php esc_html_e( 'All', 'legistar-sync' ); ?></option>
                    <option value="madison"><?php esc_html_e( 'Madison', 'legistar-sync' ); ?></option>
                    <option value="dane"><?php esc_html_e( 'Dane County', 'legistar-sync' ); ?></option>
                </select>
                
                <button type="submit" class="legistar-button legistar-button-secondary">
                    <?php esc_html_e( 'Filter', 'legistar-sync' ); ?>
                </button>
            </form>
        </div>
        <?php
    }
    
    /**
     * Render error message
     *
     * @param string $message Error message
     * @return string HTML output
     */
    private function render_error( $message ) {
        return sprintf(
            '<div class="legistar-error" role="alert"><p>%s</p></div>',
            esc_html( $message )
        );
    }
    
    /**
     * Render no events message
     *
     * @return string HTML output
     */
    private function render_no_events() {
        return sprintf(
            '<div class="legistar-no-events"><p>%s</p></div>',
            esc_html__( 'No events found matching your criteria.', 'legistar-sync' )
        );
    }
}