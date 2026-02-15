<?php
/**
 * Breadcrumb Navigation with JSON-LD
 *
 * @package GlassGovernment
 * @since 2.0.0
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Display breadcrumb navigation with JSON-LD structured data
 *
 * @param string $separator Separator between items
 * @param string $home_title Home link title
 * @return void
 */
function glass_breadcrumbs(string $separator = '/', string $home_title = 'Home'): void {
    if (is_front_page()) {
        return; // Don't show breadcrumbs on homepage
    }

    global $post;
    $breadcrumbs = []; // Track items for JSON-LD

    echo '<nav class="breadcrumbs" role="navigation" aria-label="Breadcrumb">';
    echo '<ol class="breadcrumbs__list" role="list">';

    // Home link
    echo '<li class="breadcrumbs__item">';
    $home_url = home_url('/');
    echo '<a href="' . esc_url($home_url) . '" class="breadcrumbs__link">' . esc_html($home_title) . '</a>';
    echo '</li>';
    $breadcrumbs[] = [
        '@type' => 'ListItem',
        'position' => 1,
        'name' => $home_title,
        'item' => $home_url,
    ];

    $position = 2;

    if (is_category() || is_single()) {
        $categories = get_the_category();
        if (!empty($categories)) {
            $category = $categories[0]; // Use first category
            $cat_url = get_category_link($category->term_id);
            echo '<li class="breadcrumbs__item">';
            echo '<span class="breadcrumbs__separator" aria-hidden="true">' . esc_html($separator) . '</span>';
            echo '<a href="' . esc_url($cat_url) . '" class="breadcrumbs__link">' . esc_html($category->name) . '</a>';
            echo '</li>';
            $breadcrumbs[] = [
                '@type' => 'ListItem',
                'position' => $position++,
                'name' => $category->name,
                'item' => $cat_url,
            ];
        }

        if (is_single()) {
            $title = get_the_title();
            echo '<li class="breadcrumbs__item">';
            echo '<span class="breadcrumbs__separator" aria-hidden="true">' . esc_html($separator) . '</span>';
            echo '<span class="breadcrumbs__current" aria-current="page">' . esc_html($title) . '</span>';
            echo '</li>';
            $breadcrumbs[] = [
                '@type' => 'ListItem',
                'position' => $position,
                'name' => $title,
            ];
        }
    } elseif (is_page()) {
        if (!empty($post->post_parent)) {
            $ancestors = array_reverse(get_post_ancestors($post->ID));
            foreach ($ancestors as $ancestor_id) {
                $title = get_the_title($ancestor_id);
                $url = get_permalink($ancestor_id);
                echo '<li class="breadcrumbs__item">';
                echo '<span class="breadcrumbs__separator" aria-hidden="true">' . esc_html($separator) . '</span>';
                echo '<a href="' . esc_url($url) . '" class="breadcrumbs__link">' . esc_html($title) . '</a>';
                echo '</li>';
                $breadcrumbs[] = [
                    '@type' => 'ListItem',
                    'position' => $position++,
                    'name' => $title,
                    'item' => $url,
                ];
            }
        }

        $title = get_the_title();
        echo '<li class="breadcrumbs__item">';
        echo '<span class="breadcrumbs__separator" aria-hidden="true">' . esc_html($separator) . '</span>';
        echo '<span class="breadcrumbs__current" aria-current="page">' . esc_html($title) . '</span>';
        echo '</li>';
        $breadcrumbs[] = [
            '@type' => 'ListItem',
            'position' => $position,
            'name' => $title,
        ];
    } elseif (is_search()) {
        $title = sprintf(__('Search results for: %s', 'kadence-child-glass'), get_search_query());
        echo '<li class="breadcrumbs__item">';
        echo '<span class="breadcrumbs__separator" aria-hidden="true">' . esc_html($separator) . '</span>';
        echo '<span class="breadcrumbs__current" aria-current="page">' . esc_html($title) . '</span>';
        echo '</li>';
        $breadcrumbs[] = [
            '@type' => 'ListItem',
            'position' => $position,
            'name' => $title,
        ];
    } elseif (is_404()) {
        $title = __('404 Not Found', 'kadence-child-glass');
        echo '<li class="breadcrumbs__item">';
        echo '<span class="breadcrumbs__separator" aria-hidden="true">' . esc_html($separator) . '</span>';
        echo '<span class="breadcrumbs__current" aria-current="page">' . esc_html($title) . '</span>';
        echo '</li>';
        $breadcrumbs[] = [
            '@type' => 'ListItem',
            'position' => $position,
            'name' => $title,
        ];
    }

    echo '</ol>';
    echo '</nav>';

    // Output JSON-LD structured data
    if (!empty($breadcrumbs)) {
        $json_ld = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $breadcrumbs,
        ];
        echo '<script type="application/ld+json">' . wp_json_encode($json_ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . '</script>';
    }
}
