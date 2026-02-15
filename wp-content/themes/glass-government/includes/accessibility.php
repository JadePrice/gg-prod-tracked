<?php
/**
 * Accessibility Helper Functions
 *
 * @package GlassGovernment
 * @since 2.0.0
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Render skip links for keyboard navigation
 *
 * @return void
 */
function glass_skip_links(): void {
    ?>
    <div class="skip-links">
        <a href="#main-content" class="skip-link">
            <?php esc_html_e('Skip to main content', 'kadence-child-glass'); ?>
        </a>
        <a href="#primary-navigation" class="skip-link">
            <?php esc_html_e('Skip to navigation', 'kadence-child-glass'); ?>
        </a>
    </div>
    <?php
}

/**
 * Add ARIA labels to navigation menu items
 *
 * @param string $output Menu item output
 * @param object $item Menu item object
 * @param int $depth Depth of menu item
 * @param object $args Menu args
 * @return string Modified menu item output
 */
function glass_nav_menu_aria_labels(string $output, object $item, int $depth, object $args): string {
    if (in_array('menu-item-has-children', $item->classes ?? [], true)) {
        $output = str_replace(
            '<a',
            '<a aria-haspopup="true" aria-expanded="false"',
            $output
        );
    }
    
    return $output;
}
add_filter('walker_nav_menu_start_el', 'glass_nav_menu_aria_labels', 10, 4);

/**
 * Add screen reader text to "Read More" links
 *
 * @param string $link The read more link HTML
 * @return string Modified link HTML
 */
function glass_excerpt_more_link(string $link): string {
    global $post;
    
    if (!$post) {
        return $link;
    }
    
    return sprintf(
        '<a href="%s" class="btn btn--secondary">%s <span class="sr-only">about %s</span></a>',
        esc_url(get_permalink($post->ID)),
        esc_html__('Read More', 'kadence-child-glass'),
        esc_html(get_the_title($post->ID))
    );
}
add_filter('the_content_more_link', 'glass_excerpt_more_link');

/**
 * Add language attributes to HTML tag
 *
 * @param string $output HTML output
 * @return string Modified HTML output
 */
function glass_language_attributes(string $output): string {
    return $output . ' dir="' . (is_rtl() ? 'rtl' : 'ltr') . '"';
}
add_filter('language_attributes', 'glass_language_attributes');

/**
 * Render accessible social media links
 *
 * @param array<string, string> $links Array of social media links
 * @return void
 */
function glass_social_links(array $links): void {
    if (empty($links)) {
        return;
    }
    
    $icons = [
        'facebook' => '<svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>',
        'twitter' => '<svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><path d="M23.953 4.57a10 10 0 01-2.825.775 4.958 4.958 0 002.163-2.723c-.951.555-2.005.959-3.127 1.184a4.92 4.92 0 00-8.384 4.482C7.69 8.095 4.067 6.13 1.64 3.162a4.822 4.822 0 00-.666 2.475c0 1.71.87 3.213 2.188 4.096a4.904 4.904 0 01-2.228-.616v.06a4.923 4.923 0 003.946 4.827 4.996 4.996 0 01-2.212.085 4.936 4.936 0 004.604 3.417 9.867 9.867 0 01-6.102 2.105c-.39 0-.779-.023-1.17-.067a13.995 13.995 0 007.557 2.209c9.053 0 13.998-7.496 13.998-13.985 0-.21 0-.42-.015-.63A9.935 9.935 0 0024 4.59z"/></svg>',
        'linkedin' => '<svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433c-1.144 0-2.063-.926-2.063-2.065 0-1.138.92-2.063 2.063-2.063 1.14 0 2.064.925 2.064 2.063 0 1.139-.925 2.065-2.064 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/></svg>',
    ];
    
    echo '<ul class="social-links" role="list">';
    
    foreach ($links as $platform => $url) {
        $icon = $icons[$platform] ?? '';
        $platform_name = ucfirst($platform);
        
        printf(
            '<li class="social-links__item"><a href="%s" class="social-links__link" target="_blank" rel="noopener noreferrer" aria-label="%s">%s<span class="sr-only">%s</span></a></li>',
            esc_url($url),
            esc_attr(sprintf('Visit our %s page', $platform_name)),
            wp_kses_post($icon),
            esc_html($platform_name)
        );
    }
    
    echo '</ul>';
}

/**
 * Add live region announcer for AJAX content
 *
 * @return void
 */
function glass_live_region(): void {
    echo '<div id="live-region" class="sr-only" role="status" aria-live="polite" aria-atomic="true"></div>';
}
add_action('wp_footer', 'glass_live_region');
