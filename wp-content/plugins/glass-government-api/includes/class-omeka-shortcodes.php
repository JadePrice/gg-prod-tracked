<?php
/**
 * Omeka S shortcodes for Glass Government API.
 *
 * [omeka_items] - Render a list/grid of Omeka S items.
 * [omeka_item]  - Render a single Omeka S item by ID.
 *
 * @package GlassGovernmentAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class GG_Omeka_Shortcodes {

    /**
     * Register shortcodes.
     */
    public static function register(): void {
        add_shortcode( 'omeka_items', [ __CLASS__, 'render_items' ] );
        add_shortcode( 'omeka_item', [ __CLASS__, 'render_item' ] );
    }

    /**
     * [omeka_items] - Display a list or grid of items from Omeka S.
     *
     * Attributes:
     *   base_url  - Override the configured Omeka S base URL.
     *   item_set  - Filter by item set ID.
     *   limit     - Max items to display (default 12).
     *   template  - Display template: list|grid|table (default list).
     *   class     - Additional CSS class for the wrapper.
     *
     * @param array|string $atts Shortcode attributes.
     * @return string HTML output.
     */
    public static function render_items( $atts ): string {
        $atts = shortcode_atts( [
            'base_url'  => '',
            'item_set'  => '',
            'limit'     => 12,
            'template'  => 'list',
            'class'     => '',
        ], $atts, 'omeka_items' );

        $client = self::build_client( $atts['base_url'] );
        if ( ! $client ) {
            return self::render_notice( 'Omeka S is not configured.' );
        }

        $params = [
            'per_page' => absint( $atts['limit'] ) ?: 12,
        ];

        $item_set_id = absint( $atts['item_set'] );
        if ( $item_set_id > 0 ) {
            $params['item_set_id'] = $item_set_id;
        }

        $result = $client->get_items( $params );

        if ( ! $result['ok'] ) {
            return self::render_notice(
                'Unable to load items.' .
                ( $result['error'] ? ' (' . esc_html( $result['error'] ) . ')' : '' )
            );
        }

        $items = $result['data'];
        if ( ! is_array( $items ) || empty( $items ) ) {
            return self::render_notice( 'No items found.' );
        }

        $template = in_array( $atts['template'], [ 'list', 'grid', 'table' ], true )
            ? $atts['template']
            : 'list';

        $css_class = 'gg-omeka-items gg-omeka-' . $template;
        if ( $atts['class'] !== '' ) {
            $css_class .= ' ' . sanitize_html_class( $atts['class'] );
        }

        $source_label = '';
        if ( $result['source'] === 'last_known_good' ) {
            $source_label = '<p class="gg-omeka-stale-notice"><em>Showing cached data. Live data temporarily unavailable.</em></p>';
        }

        $html = '<div class="' . esc_attr( $css_class ) . '" role="region" aria-label="Omeka S items">';
        $html .= $source_label;

        if ( $template === 'table' ) {
            $html .= self::render_items_table( $items );
        } elseif ( $template === 'grid' ) {
            $html .= self::render_items_grid( $items );
        } else {
            $html .= self::render_items_list( $items );
        }

        $html .= '</div>';
        return $html;
    }

    /**
     * [omeka_item] - Display a single item from Omeka S.
     *
     * Attributes:
     *   base_url  - Override the configured Omeka S base URL.
     *   id        - Required. The item ID.
     *   template  - Display template: detail|card (default detail).
     *   class     - Additional CSS class for the wrapper.
     *
     * @param array|string $atts Shortcode attributes.
     * @return string HTML output.
     */
    public static function render_item( $atts ): string {
        $atts = shortcode_atts( [
            'base_url'  => '',
            'id'        => 0,
            'template'  => 'detail',
            'class'     => '',
        ], $atts, 'omeka_item' );

        $id = absint( $atts['id'] );
        if ( $id <= 0 ) {
            return self::render_notice( 'Please specify an item ID: [omeka_item id="123"]' );
        }

        $client = self::build_client( $atts['base_url'] );
        if ( ! $client ) {
            return self::render_notice( 'Omeka S is not configured.' );
        }

        $result = $client->get_item( $id );

        if ( ! $result['ok'] ) {
            return self::render_notice(
                'Unable to load item #' . $id . '.' .
                ( $result['error'] ? ' (' . esc_html( $result['error'] ) . ')' : '' )
            );
        }

        $item = $result['data'];
        if ( ! is_array( $item ) || empty( $item ) ) {
            return self::render_notice( 'Item #' . $id . ' not found.' );
        }

        $template = in_array( $atts['template'], [ 'detail', 'card' ], true )
            ? $atts['template']
            : 'detail';

        $css_class = 'gg-omeka-item gg-omeka-' . $template;
        if ( $atts['class'] !== '' ) {
            $css_class .= ' ' . sanitize_html_class( $atts['class'] );
        }

        $source_label = '';
        if ( $result['source'] === 'last_known_good' ) {
            $source_label = '<p class="gg-omeka-stale-notice"><em>Showing cached data. Live data temporarily unavailable.</em></p>';
        }

        $html = '<div class="' . esc_attr( $css_class ) . '" role="article">';
        $html .= $source_label;

        if ( $template === 'card' ) {
            $html .= self::render_item_card( $item );
        } else {
            $html .= self::render_item_detail( $item );
        }

        $html .= '</div>';
        return $html;
    }

    // ---- Rendering helpers ----

    /**
     * Extract the display title from an Omeka S resource.
     */
    private static function get_title( array $resource ): string {
        // Omeka S stores title in dcterms:title
        if ( isset( $resource['dcterms:title'] ) && is_array( $resource['dcterms:title'] ) ) {
            $first = reset( $resource['dcterms:title'] );
            if ( isset( $first['@value'] ) ) {
                return (string) $first['@value'];
            }
        }
        if ( isset( $resource['o:title'] ) ) {
            return (string) $resource['o:title'];
        }
        return '(Untitled)';
    }

    /**
     * Extract the description from an Omeka S resource.
     */
    private static function get_description( array $resource ): string {
        if ( isset( $resource['dcterms:description'] ) && is_array( $resource['dcterms:description'] ) ) {
            $first = reset( $resource['dcterms:description'] );
            if ( isset( $first['@value'] ) ) {
                return (string) $first['@value'];
            }
        }
        return '';
    }

    /**
     * Extract thumbnail URL from an Omeka S resource.
     */
    private static function get_thumbnail( array $resource ): string {
        if ( isset( $resource['thumbnail_display_urls']['medium'] ) ) {
            return (string) $resource['thumbnail_display_urls']['medium'];
        }
        if ( isset( $resource['thumbnail_display_urls']['square'] ) ) {
            return (string) $resource['thumbnail_display_urls']['square'];
        }
        if ( isset( $resource['o:thumbnail']['o:asset_url'] ) ) {
            return (string) $resource['o:thumbnail']['o:asset_url'];
        }
        return '';
    }

    /**
     * Extract the Omeka S public URL for an item.
     */
    private static function get_url( array $resource ): string {
        if ( isset( $resource['o:site'][ 0 ]['o:slug'] ) && isset( $resource['o:id'] ) ) {
            // Build site URL: not reliable without base URL context.
        }
        // Fall back to API URL.
        return $resource['@id'] ?? '';
    }

    /**
     * Render items as an unordered list.
     */
    private static function render_items_list( array $items ): string {
        $html = '<ul class="gg-omeka-list">';
        foreach ( $items as $item ) {
            $title = esc_html( self::get_title( $item ) );
            $desc  = self::get_description( $item );
            $thumb = self::get_thumbnail( $item );

            $html .= '<li class="gg-omeka-list-item">';
            if ( $thumb ) {
                $html .= '<img src="' . esc_url( $thumb ) . '" alt="" class="gg-omeka-thumb" loading="lazy" />';
            }
            $html .= '<strong>' . $title . '</strong>';
            if ( $desc ) {
                $html .= '<p>' . esc_html( wp_trim_words( $desc, 30 ) ) . '</p>';
            }
            $html .= '</li>';
        }
        $html .= '</ul>';
        return $html;
    }

    /**
     * Render items as a CSS grid.
     */
    private static function render_items_grid( array $items ): string {
        $html = '<div class="gg-omeka-grid">';
        foreach ( $items as $item ) {
            $title = esc_html( self::get_title( $item ) );
            $desc  = self::get_description( $item );
            $thumb = self::get_thumbnail( $item );

            $html .= '<div class="gg-omeka-grid-card">';
            if ( $thumb ) {
                $html .= '<img src="' . esc_url( $thumb ) . '" alt="" class="gg-omeka-thumb" loading="lazy" />';
            }
            $html .= '<h3>' . $title . '</h3>';
            if ( $desc ) {
                $html .= '<p>' . esc_html( wp_trim_words( $desc, 20 ) ) . '</p>';
            }
            $html .= '</div>';
        }
        $html .= '</div>';
        return $html;
    }

    /**
     * Render items as a table.
     */
    private static function render_items_table( array $items ): string {
        $html = '<table class="widefat gg-omeka-table">';
        $html .= '<thead><tr><th>Title</th><th>Description</th></tr></thead>';
        $html .= '<tbody>';
        foreach ( $items as $item ) {
            $title = esc_html( self::get_title( $item ) );
            $desc  = esc_html( wp_trim_words( self::get_description( $item ), 30 ) );
            $html .= '<tr><td>' . $title . '</td><td>' . $desc . '</td></tr>';
        }
        $html .= '</tbody></table>';
        return $html;
    }

    /**
     * Render a single item in detail view.
     */
    private static function render_item_detail( array $item ): string {
        $title = esc_html( self::get_title( $item ) );
        $desc  = self::get_description( $item );
        $thumb = self::get_thumbnail( $item );

        $html = '';
        $html .= '<h2 class="gg-omeka-item-title">' . $title . '</h2>';
        if ( $thumb ) {
            $html .= '<img src="' . esc_url( $thumb ) . '" alt="" class="gg-omeka-item-image" loading="lazy" />';
        }
        if ( $desc ) {
            $html .= '<div class="gg-omeka-item-description">' . wp_kses_post( $desc ) . '</div>';
        }

        // Render all Dublin Core properties.
        $html .= self::render_metadata( $item );

        return $html;
    }

    /**
     * Render a single item as a compact card.
     */
    private static function render_item_card( array $item ): string {
        $title = esc_html( self::get_title( $item ) );
        $desc  = self::get_description( $item );
        $thumb = self::get_thumbnail( $item );

        $html = '<div class="gg-omeka-card-inner">';
        if ( $thumb ) {
            $html .= '<img src="' . esc_url( $thumb ) . '" alt="" class="gg-omeka-thumb" loading="lazy" />';
        }
        $html .= '<h3>' . $title . '</h3>';
        if ( $desc ) {
            $html .= '<p>' . esc_html( wp_trim_words( $desc, 30 ) ) . '</p>';
        }
        $html .= '</div>';
        return $html;
    }

    /**
     * Render Dublin Core metadata properties from an Omeka S resource.
     */
    private static function render_metadata( array $item ): string {
        $dc_properties = [
            'dcterms:creator'   => 'Creator',
            'dcterms:date'      => 'Date',
            'dcterms:subject'   => 'Subject',
            'dcterms:type'      => 'Type',
            'dcterms:format'    => 'Format',
            'dcterms:source'    => 'Source',
            'dcterms:rights'    => 'Rights',
            'dcterms:publisher' => 'Publisher',
            'dcterms:language'  => 'Language',
            'dcterms:relation'  => 'Relation',
            'dcterms:coverage'  => 'Coverage',
            'dcterms:identifier' => 'Identifier',
        ];

        $rows = [];
        foreach ( $dc_properties as $key => $label ) {
            if ( ! isset( $item[ $key ] ) || ! is_array( $item[ $key ] ) ) {
                continue;
            }
            $values = [];
            foreach ( $item[ $key ] as $val ) {
                if ( isset( $val['@value'] ) ) {
                    $values[] = esc_html( (string) $val['@value'] );
                }
            }
            if ( ! empty( $values ) ) {
                $rows[] = '<dt>' . esc_html( $label ) . '</dt><dd>' . implode( ', ', $values ) . '</dd>';
            }
        }

        if ( empty( $rows ) ) {
            return '';
        }

        return '<dl class="gg-omeka-metadata">' . implode( '', $rows ) . '</dl>';
    }

    /**
     * Render a user-friendly notice (no fatals).
     */
    private static function render_notice( string $message ): string {
        return '<div class="gg-omeka-notice" role="status"><p>' . esc_html( $message ) . '</p></div>';
    }

    /**
     * Build a client, optionally with a base_url override.
     */
    private static function build_client( string $base_url_override = '' ): ?GG_Omeka_Client {
        if ( ! class_exists( 'GG_Omeka_Client' ) ) {
            return null;
        }

        $client = GG_Omeka_Client::from_settings();

        if ( $base_url_override !== '' ) {
            $settings = function_exists( 'gg_api_get_settings' )
                ? gg_api_get_settings()
                : get_option( 'gg_api_settings', [] );
            if ( ! is_array( $settings ) ) {
                $settings = [];
            }

            $client = new GG_Omeka_Client( [
                'base_url'       => $base_url_override,
                'key_identity'   => $settings['omeka_key_identity'] ?? '',
                'key_credential' => $settings['omeka_key_credential'] ?? '',
                'cache_ttl'      => absint( $settings['omeka_cache_ttl'] ?? 300 ),
            ] );
        }

        return $client;
    }
}