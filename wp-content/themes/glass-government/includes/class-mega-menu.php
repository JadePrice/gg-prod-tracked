<?php
/**
 * Mega Menu Walker Class
 * Custom navigation menu walker for mega menus
 *
 * @package GlassGovernment
 * @since 2.0.0
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Custom Walker for Mega Menu
 *
 * @extends Walker_Nav_Menu
 */
class Glass_Mega_Menu_Walker extends Walker_Nav_Menu {
    
    public function start_lvl(&$output, $depth = 0, $args = null): void {
        $t = "\t";
        $n = "\n";
        $indent = str_repeat($t, $depth);

        if ($depth === 0) {
            $output .= "{$n}{$indent}<div class=\"mega-menu\" role=\"menu\">{$n}";
            $output .= "{$indent}{$t}<div class=\"mega-menu__grid\">{$n}";
        } else {
            $output .= "{$n}{$indent}<ul class=\"mega-menu__list\" role=\"list\">{$n}";
        }
    }
    
    public function end_lvl(&$output, $depth = 0, $args = null): void {
        $t = "\t";
        $n = "\n";
        $indent = str_repeat($t, $depth);

        if ($depth === 0) {
            $output .= "{$indent}{$t}</div>{$n}";
            $output .= "{$indent}</div>{$n}";
        } else {
            $output .= "{$indent}</ul>{$n}";
        }
    }
    
    public function start_el(&$output, $item, $depth = 0, $args = null, $id = 0): void {
        $t = "\t";
        $n = "\n";
        $indent = ($depth) ? str_repeat($t, $depth) : '';

        $classes = empty($item->classes) ? [] : (array) $item->classes;
        $classes[] = 'menu-item-' . $item->ID;

        if (in_array('menu-item-has-children', $classes, true) && $depth === 0) {
            $classes[] = 'primary-nav__item--has-mega';
        }

        $class_names = implode(' ', apply_filters('nav_menu_css_class', array_filter($classes), $item, $args, $depth));
        $class_attr = $class_names ? ' class="' . esc_attr($class_names) . '"' : '';

        // Depth 1: section headers
        if ($depth === 1) {
            $output .= $indent . '<li class="mega-menu__section" role="presentation">' . $n;
            $output .= $indent . $t . '<span class="mega-menu__title">' . esc_html($item->title) . '</span>' . $n;
            return;
        }

        // Depth 2: normal list item
        $output .= $indent . '<li' . $class_attr . ' role="presentation">' . $n;

        $atts = [
            'title'        => $item->attr_title ?? '',
            'target'       => $item->target ?? '',
            'rel'          => $item->xfn ?? '',
            'href'         => $item->url ?? '',
            'aria-current' => $item->current ? 'page' : '',
        ];

        if (in_array('menu-item-has-children', $classes, true) && $depth === 0) {
            $atts['aria-haspopup'] = 'true';
            $atts['aria-expanded'] = 'false';
        }

        $atts = apply_filters('nav_menu_link_attributes', $atts, $item, $args, $depth);

        $attributes = '';
        foreach ($atts as $attr => $value) {
            if (is_scalar($value) && '' !== $value && false !== $value) {
                $value = ('href' === $attr) ? esc_url($value) : esc_attr($value);
                $attributes .= ' ' . $attr . '="' . $value . '"';
            }
        }

        $link_class = $depth === 0 ? 'primary-nav__link' : 'mega-menu__link';
        if ($item->current && $depth === 0) {
            $link_class .= ' primary-nav__link--active';
        }

        $title = apply_filters('the_title', $item->title, $item->ID);

        $item_output = ($args->before ?? '') .
            '<a class="' . esc_attr($link_class) . '" role="menuitem"' . $attributes . '>' .
            ($args->link_before ?? '') . $title . ($args->link_after ?? '') .
            '</a>' . ($args->after ?? '');

        $output .= apply_filters('walker_nav_menu_start_el', $item_output, $item, $depth, $args);
    }
}
