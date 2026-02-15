<?php
/**
 * TEC Taxonomies Class
 *
 * Registers custom taxonomies for Legistar events
 *
 * @package Legistar_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handles custom taxonomy registration
 */
class Legistar_Sync_TEC_Taxonomies {
    
    /**
     * Register all custom taxonomies
     */
    public function register_taxonomies() {
        $this->register_meeting_type_taxonomy();
        $this->register_jurisdiction_taxonomy();
    }
    
    /**
     * Register meeting type taxonomy
     */
    private function register_meeting_type_taxonomy() {
        $labels = [
            'name'              => _x( 'Meeting Types', 'taxonomy general name', 'legistar-sync' ),
            'singular_name'     => _x( 'Meeting Type', 'taxonomy singular name', 'legistar-sync' ),
            'search_items'      => __( 'Search Meeting Types', 'legistar-sync' ),
            'all_items'         => __( 'All Meeting Types', 'legistar-sync' ),
            'parent_item'       => __( 'Parent Meeting Type', 'legistar-sync' ),
            'parent_item_colon' => __( 'Parent Meeting Type:', 'legistar-sync' ),
            'edit_item'         => __( 'Edit Meeting Type', 'legistar-sync' ),
            'update_item'       => __( 'Update Meeting Type', 'legistar-sync' ),
            'add_new_item'      => __( 'Add New Meeting Type', 'legistar-sync' ),
            'new_item_name'     => __( 'New Meeting Type Name', 'legistar-sync' ),
            'menu_name'         => __( 'Meeting Types', 'legistar-sync' ),
        ];
        
        $args = [
            'labels'            => $labels,
            'description'       => __( 'Type of government meeting', 'legistar-sync' ),
            'public'            => true,
            'publicly_queryable' => true,
            'hierarchical'      => false,
            'show_ui'           => true,
            'show_in_menu'      => true,
            'show_in_nav_menus' => true,
            'show_in_rest'      => true,
            'show_tagcloud'     => true,
            'show_admin_column' => true,
            'rewrite'           => [
                'slug' => 'meeting-type',
                'with_front' => false,
            ],
            'capabilities'      => [
                'manage_terms' => 'manage_categories',
                'edit_terms'   => 'manage_categories',
                'delete_terms' => 'manage_categories',
                'assign_terms' => 'edit_posts',
            ],
        ];
        
        register_taxonomy( 'legistar_meeting_type', 'tribe_events', $args );
        
        Legistar_Sync_Logger::info( 'Registered legistar_meeting_type taxonomy' );
    }
    
    /**
     * Register jurisdiction taxonomy
     */
    private function register_jurisdiction_taxonomy() {
        $labels = [
            'name'              => _x( 'Jurisdictions', 'taxonomy general name', 'legistar-sync' ),
            'singular_name'     => _x( 'Jurisdiction', 'taxonomy singular name', 'legistar-sync' ),
            'search_items'      => __( 'Search Jurisdictions', 'legistar-sync' ),
            'all_items'         => __( 'All Jurisdictions', 'legistar-sync' ),
            'edit_item'         => __( 'Edit Jurisdiction', 'legistar-sync' ),
            'update_item'       => __( 'Update Jurisdiction', 'legistar-sync' ),
            'add_new_item'      => __( 'Add New Jurisdiction', 'legistar-sync' ),
            'new_item_name'     => __( 'New Jurisdiction Name', 'legistar-sync' ),
            'menu_name'         => __( 'Jurisdictions', 'legistar-sync' ),
        ];
        
        $args = [
            'labels'            => $labels,
            'description'       => __( 'Government jurisdiction (Madison or Dane County)', 'legistar-sync' ),
            'public'            => true,
            'publicly_queryable' => true,
            'hierarchical'      => false,
            'show_ui'           => true,
            'show_in_menu'      => true,
            'show_in_nav_menus' => true,
            'show_in_rest'      => true,
            'show_tagcloud'     => false,
            'show_admin_column' => true,
            'rewrite'           => [
                'slug' => 'jurisdiction',
                'with_front' => false,
            ],
            'capabilities'      => [
                'manage_terms' => 'manage_categories',
                'edit_terms'   => 'manage_categories',
                'delete_terms' => 'manage_categories',
                'assign_terms' => 'edit_posts',
            ],
        ];
        
        register_taxonomy( 'legistar_jurisdiction', 'tribe_events', $args );
        
        // Create default jurisdiction terms
        $this->create_default_jurisdiction_terms();
        
        Legistar_Sync_Logger::info( 'Registered legistar_jurisdiction taxonomy' );
    }
    
    /**
     * Create default jurisdiction terms
     */
    private function create_default_jurisdiction_terms() {
        $jurisdictions = [
            'madison' => [
                'name' => 'Madison',
                'description' => 'City of Madison government meetings',
            ],
            'dane' => [
                'name' => 'Dane County',
                'description' => 'Dane County government meetings',
            ],
        ];
        
        foreach ( $jurisdictions as $slug => $data ) {
            if ( ! term_exists( $slug, 'legistar_jurisdiction' ) ) {
                wp_insert_term(
                    $data['name'],
                    'legistar_jurisdiction',
                    [
                        'slug' => $slug,
                        'description' => $data['description'],
                    ]
                );
            }
        }
    }
    
    /**
     * Get all registered meeting types
     *
     * @return array Array of term objects
     */
    public function get_meeting_types() {
        if ( ! taxonomy_exists( 'legistar_meeting_type' ) ) {
            return [];
        }
        
        $terms = get_terms( [
            'taxonomy' => 'legistar_meeting_type',
            'hide_empty' => false,
        ] );
        
        return is_array( $terms ) ? $terms : [];
    }
    
    /**
     * Get all jurisdictions
     *
     * @return array Array of term objects
     */
    public function get_jurisdictions() {
        if ( ! taxonomy_exists( 'legistar_jurisdiction' ) ) {
            return [];
        }
        
        $terms = get_terms( [
            'taxonomy' => 'legistar_jurisdiction',
            'hide_empty' => false,
        ] );
        
        return is_array( $terms ) ? $terms : [];
    }
}