<?php
/**
 * Card Templates
 * Reusable card components for GlassGovernment
 *
 * @package GlassGovernment
 * @since 2.0.0
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Render a standard card
 *
 * @param array{
 *   icon?: string,
 *   title: string,
 *   content: string,
 *   link?: string,
 *   link_text?: string,
 *   variant?: string
 * } $args Card arguments
 * @return void
 */
function glass_render_card(array $args): void {
    $defaults = [
        'icon' => '',
        'title' => '',
        'content' => '',
        'link' => '',
        'link_text' => 'Learn More',
        'variant' => 'glass-panel'
    ];

    $args = wp_parse_args($args, $defaults);

    $classes = array_filter(['card', $args['variant']]);

    ?>
    <article class="<?php echo esc_attr(implode(' ', $classes)); ?>" 
             role="region" 
             aria-labelledby="<?php echo esc_attr(sanitize_title($args['title'])); ?>">
        
        <?php if (!empty($args['icon'])): ?>
            <div class="card__icon" aria-hidden="true">
                <?php echo wp_kses_post($args['icon']); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($args['title'])): ?>
            <h3 id="<?php echo esc_attr(sanitize_title($args['title'])); ?>" class="card__title">
                <?php if (!empty($args['link'])): ?>
                    <a href="<?php echo esc_url($args['link']); ?>">
                        <?php echo esc_html($args['title']); ?>
                    </a>
                <?php else: ?>
                    <?php echo esc_html($args['title']); ?>
                <?php endif; ?>
            </h3>
        <?php endif; ?>

        <?php if (!empty($args['content'])): ?>
            <div class="card__content">
                <?php echo wp_kses_post($args['content']); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($args['link']) && !empty($args['link_text'])): ?>
            <div class="card__footer">
                <a href="<?php echo esc_url($args['link']); ?>" 
                   class="btn btn--secondary" 
                   role="button">
                    <?php echo esc_html($args['link_text']); ?>
                </a>
            </div>
        <?php endif; ?>
    </article>
    <?php
}

/**
 * Render a grid of cards
 *
 * @param array<int, array> $cards Array of card arguments
 * @param string $grid_class Optional additional class for the grid container
 * @return void
 */
function glass_render_card_grid(array $cards, string $grid_class = ''): void {
    if (empty($cards)) {
        return;
    }

    $classes = ['card-grid', $grid_class];
    ?>
    <div class="<?php echo esc_attr(implode(' ', array_filter($classes))); ?>" role="list">
        <?php
        foreach ($cards as $card) {
            echo '<div role="listitem">';
            glass_render_card($card);
            echo '</div>';
        }
        ?>
    </div>
    <?php
}

/**
 * Render a notice/alert component
 *
 * @param string $content Notice content
 * @param string $type Notice type (info, warning, success)
 * @param string $title Optional title
 * @return void
 */
function glass_render_notice(string $content, string $type = 'info', string $title = ''): void {
    $type = in_array($type, ['info','warning','success'], true) ? $type : 'info';
    $classes = ['notice', 'notice--' . $type];

    $icons = [
        'info' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>',
        'warning' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
        'success' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>'
    ];
    ?>
    <div class="<?php echo esc_attr(implode(' ', $classes)); ?>" role="alert">
        <?php if ($title): ?>
            <div class="notice__title">
                <?php echo wp_kses_post($icons[$type]); ?>
                <strong><?php echo esc_html($title); ?></strong>
            </div>
        <?php endif; ?>
        <div class="notice__content">
            <?php echo wp_kses_post($content); ?>
        </div>
    </div>
    <?php
}
