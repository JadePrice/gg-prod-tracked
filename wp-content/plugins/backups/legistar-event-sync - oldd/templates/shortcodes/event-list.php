// ==================== templates/shortcodes/event-list.php ====================
?>
<?php
/**
 * Event List Template
 *
 * @var array    $events Array of WP_Post objects
 * @var array    $atts   Shortcode attributes
 * @package Legistar_Sync
 */

if ( ! defined( 'ABSPATH' ) ) exit;
?>

<div class="legistar-events-list" role="region" aria-label="<?php esc_attr_e( 'Government Meeting Events', 'legistar-sync' ); ?>">
    <?php foreach ( $events as $event ) : ?>
        <?php 
        // Load event card template
        $template_path = LEGISTAR_SYNC_PLUGIN_DIR . 'templates/parts/event-card.php';
        include $template_path;
        ?>
    <?php endforeach; ?>
</div>

