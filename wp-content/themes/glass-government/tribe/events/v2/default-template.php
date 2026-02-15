<?php
/**
 * The Events Calendar Override Template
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
    <div class="events-wrapper glass-panel">
        <?php echo tribe_events_template_data(); ?>
    </div>
</div>

<?php
get_footer();
