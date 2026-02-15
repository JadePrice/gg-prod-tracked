<?php
/**
 * Plugin Name: FullCalendar x Universal Events Integration
 * Plugin URI: h
 * Description: A production-ready FullCalendar integration for WordPress with custom post type support, REST API integration, and full accessibility compliance.
 * Version: 2.0.0
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: Glass Government
 * Author URI:
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: fullcalendar-events
 * Domain Path: /languages
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('FCE_VERSION', '2.0.0');
define('FCE_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('FCE_PLUGIN_URL', plugin_dir_url(__FILE__));

/**
 * Main plugin class
 */
class FullCalendar_Events {
    
    /**
     * Instance of this class
     */
    private static $instance = null;
    
    /**
     * Get singleton instance
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor - initialize plugin
     */
    private function __construct() {
        // Register custom post type
        add_action('init', array($this, 'register_event_post_type'));
        
        // Add custom fields meta box
        add_action('add_meta_boxes', array($this, 'add_event_meta_boxes'));
        add_action('save_post_event', array($this, 'save_event_meta'), 10, 2);
        
        // Enqueue scripts and styles
        add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'));
        
        // Register shortcode
        add_shortcode('fullcalendar', array($this, 'calendar_shortcode'));
        
        // Add REST API fields
        add_action('rest_api_init', array($this, 'register_rest_fields'));
        
        // Add admin columns
        add_filter('manage_event_posts_columns', array($this, 'event_columns'));
        add_action('manage_event_posts_custom_column', array($this, 'event_column_content'), 10, 2);
    }
    
    /**
     * Register the Event custom post type
     */
    public function register_event_post_type() {
        $labels = array(
            'name'                  => _x('Events', 'Post type general name', 'fullcalendar-events'),
            'singular_name'         => _x('Event', 'Post type singular name', 'fullcalendar-events'),
            'menu_name'             => _x('Events', 'Admin Menu text', 'fullcalendar-events'),
            'name_admin_bar'        => _x('Event', 'Add New on Toolbar', 'fullcalendar-events'),
            'add_new'               => __('Add New', 'fullcalendar-events'),
            'add_new_item'          => __('Add New Event', 'fullcalendar-events'),
            'new_item'              => __('New Event', 'fullcalendar-events'),
            'edit_item'             => __('Edit Event', 'fullcalendar-events'),
            'view_item'             => __('View Event', 'fullcalendar-events'),
            'all_items'             => __('All Events', 'fullcalendar-events'),
            'search_items'          => __('Search Events', 'fullcalendar-events'),
            'parent_item_colon'     => __('Parent Events:', 'fullcalendar-events'),
            'not_found'             => __('No events found.', 'fullcalendar-events'),
            'not_found_in_trash'    => __('No events found in Trash.', 'fullcalendar-events'),
            'featured_image'        => _x('Event Image', 'Overrides the "Featured Image" phrase', 'fullcalendar-events'),
            'set_featured_image'    => _x('Set event image', 'Overrides the "Set featured image" phrase', 'fullcalendar-events'),
            'remove_featured_image' => _x('Remove event image', 'Overrides the "Remove featured image" phrase', 'fullcalendar-events'),
            'use_featured_image'    => _x('Use as event image', 'Overrides the "Use as featured image" phrase', 'fullcalendar-events'),
            'archives'              => _x('Event archives', 'The post type archive label', 'fullcalendar-events'),
            'insert_into_item'      => _x('Insert into event', 'Overrides the "Insert into post" phrase', 'fullcalendar-events'),
            'uploaded_to_this_item' => _x('Uploaded to this event', 'Overrides the "Uploaded to this post" phrase', 'fullcalendar-events'),
            'filter_items_list'     => _x('Filter events list', 'Screen reader text for the filter links', 'fullcalendar-events'),
            'items_list_navigation' => _x('Events list navigation', 'Screen reader text for the pagination', 'fullcalendar-events'),
            'items_list'            => _x('Events list', 'Screen reader text for the items list', 'fullcalendar-events'),
        );
        
        $args = array(
            'labels'             => $labels,
            'public'             => true,
            'publicly_queryable' => true,
            'show_ui'            => true,
            'show_in_menu'       => true,
            'show_in_rest'       => true, // Enable REST API support
            'rest_base'          => 'events',
            'query_var'          => true,
            'rewrite'            => array('slug' => 'events'),
            'capability_type'    => 'post',
            'has_archive'        => true,
            'hierarchical'       => false,
            'menu_position'      => 5,
            'menu_icon'          => 'dashicons-calendar-alt',
            'supports'           => array('title', 'editor', 'excerpt', 'thumbnail'),
        );
        
        register_post_type('event', $args);
    }
    
    /**
     * Add meta boxes for event details
     */
    public function add_event_meta_boxes() {
        add_meta_box(
            'event_details',
            __('Event Details', 'fullcalendar-events'),
            array($this, 'render_event_meta_box'),
            'event',
            'normal',
            'high'
        );
    }
    
    /**
     * Render event meta box
     */
    public function render_event_meta_box($post) {
        // Add nonce for security
        wp_nonce_field('event_details_nonce', 'event_details_nonce');
        
        // Retrieve existing values
        $start_date = get_post_meta($post->ID, '_event_start_date', true);
        $end_date = get_post_meta($post->ID, '_event_end_date', true);
        $all_day = get_post_meta($post->ID, '_event_all_day', true);
        $location = get_post_meta($post->ID, '_event_location', true);
        $color = get_post_meta($post->ID, '_event_color', true) ?: '#3788d8';
        ?>
        <table class="form-table">
            <tr>
                <th scope="row">
                    <label for="event_start_date"><?php _e('Start Date & Time', 'fullcalendar-events'); ?></label>
                </th>
                <td>
                    <input type="datetime-local" 
                           id="event_start_date" 
                           name="event_start_date" 
                           value="<?php echo esc_attr($start_date); ?>"
                           class="regular-text"
                           required
                           aria-required="true">
                    <p class="description"><?php _e('Required. The start date and time of the event.', 'fullcalendar-events'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="event_end_date"><?php _e('End Date & Time', 'fullcalendar-events'); ?></label>
                </th>
                <td>
                    <input type="datetime-local" 
                           id="event_end_date" 
                           name="event_end_date" 
                           value="<?php echo esc_attr($end_date); ?>"
                           class="regular-text">
                    <p class="description"><?php _e('Optional. Leave empty for single-time events.', 'fullcalendar-events'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="event_all_day"><?php _e('All Day Event', 'fullcalendar-events'); ?></label>
                </th>
                <td>
                    <input type="checkbox" 
                           id="event_all_day" 
                           name="event_all_day" 
                           value="1"
                           <?php checked($all_day, '1'); ?>>
                    <label for="event_all_day"><?php _e('This is an all-day event', 'fullcalendar-events'); ?></label>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="event_location"><?php _e('Location', 'fullcalendar-events'); ?></label>
                </th>
                <td>
                    <input type="text" 
                           id="event_location" 
                           name="event_location" 
                           value="<?php echo esc_attr($location); ?>"
                           class="regular-text">
                    <p class="description"><?php _e('Optional. Physical or virtual location of the event.', 'fullcalendar-events'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="event_color"><?php _e('Event Color', 'fullcalendar-events'); ?></label>
                </th>
                <td>
                    <input type="color" 
                           id="event_color" 
                           name="event_color" 
                           value="<?php echo esc_attr($color); ?>">
                    <p class="description"><?php _e('Choose a color for this event on the calendar.', 'fullcalendar-events'); ?></p>
                </td>
            </tr>
        </table>
        <?php
    }
    
    /**
     * Save event meta data
     */
    public function save_event_meta($post_id, $post) {
        // Security checks
        if (!isset($_POST['event_details_nonce']) || !wp_verify_nonce($_POST['event_details_nonce'], 'event_details_nonce')) {
            return;
        }
        
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
        
        // Sanitize and save data
        if (isset($_POST['event_start_date'])) {
            update_post_meta($post_id, '_event_start_date', sanitize_text_field($_POST['event_start_date']));
        }
        
        if (isset($_POST['event_end_date'])) {
            update_post_meta($post_id, '_event_end_date', sanitize_text_field($_POST['event_end_date']));
        }
        
        // Checkbox handling
        $all_day = isset($_POST['event_all_day']) ? '1' : '0';
        update_post_meta($post_id, '_event_all_day', $all_day);
        
        if (isset($_POST['event_location'])) {
            update_post_meta($post_id, '_event_location', sanitize_text_field($_POST['event_location']));
        }
        
        if (isset($_POST['event_color'])) {
            update_post_meta($post_id, '_event_color', sanitize_hex_color($_POST['event_color']));
        }
    }
    
    /**
     * Register REST API fields for event meta
     */
    public function register_rest_fields() {
        register_rest_field('event', 'event_meta', array(
            'get_callback' => array($this, 'get_event_meta_for_api'),
            'schema'       => array(
                'description' => __('Event metadata', 'fullcalendar-events'),
                'type'        => 'object',
            ),
        ));
    }
    
    /**
     * Get event meta for REST API
     */
    public function get_event_meta_for_api($object) {
        $post_id = $object['id'];
        
        $start_date = get_post_meta($post_id, '_event_start_date', true);
        $end_date = get_post_meta($post_id, '_event_end_date', true);
        $all_day = get_post_meta($post_id, '_event_all_day', true);
        $location = get_post_meta($post_id, '_event_location', true);
        $color = get_post_meta($post_id, '_event_color', true);
        
        return array(
            'start_date' => $start_date ? $this->format_datetime_for_fullcalendar($start_date, $all_day) : '',
            'end_date'   => $end_date ? $this->format_datetime_for_fullcalendar($end_date, $all_day) : '',
            'all_day'    => (bool) $all_day,
            'location'   => $location,
            'color'      => $color,
        );
    }
    
    /**
     * Format datetime for FullCalendar
     */
    private function format_datetime_for_fullcalendar($datetime, $all_day = false) {
        if (empty($datetime)) {
            return '';
        }
        
        // Convert to ISO 8601 format
        $dt = new DateTime($datetime);
        
        if ($all_day) {
            return $dt->format('Y-m-d');
        }
        
        return $dt->format('c'); // ISO 8601
    }
    
    /**
     * Enqueue scripts and styles
     */
    public function enqueue_assets() {
        // Only enqueue on pages with the shortcode or where calendar is active
        if (!is_singular() && !is_page() && !is_home()) {
            return;
        }
        
        global $post;
        if (is_a($post, 'WP_Post') && !has_shortcode($post->post_content, 'fullcalendar')) {
            return;
        }
        
        // Enqueue FullCalendar CSS (v6 auto-injects styles, but CDN version still needs CSS)
        wp_enqueue_style(
            'fullcalendar',
            'https://cdn.jsdelivr.net/npm/fullcalendar@6.1.20/index.global.min.css',
            array(),
            '6.1.20'
        );
        
        // Enqueue custom CSS
        wp_enqueue_style(
            'fullcalendar-events-custom',
            FCE_PLUGIN_URL . 'assets/css/calendar.css',
            array('fullcalendar'),
            FCE_VERSION
        );
        
        // Enqueue FullCalendar JS
        wp_enqueue_script(
            'fullcalendar',
            'https://cdn.jsdelivr.net/npm/fullcalendar@6.1.20/index.global.min.js',
            array(),
            '6.1.20',
            true
        );
        
        // Enqueue custom JS
        wp_enqueue_script(
            'fullcalendar-events-init',
            FCE_PLUGIN_URL . 'assets/js/calendar-init.js',
            array('fullcalendar'),
            FCE_VERSION,
            true
        );
        
        // Localize script with REST API endpoint
        wp_localize_script('fullcalendar-events-init', 'fceData', array(
        'restUrl'   => rest_url('legistar/v1/events'), // <- change to Legistar API
        'nonce'     => wp_create_nonce('wp_rest'),
        'locale'    => get_locale(),
        'timeFormat' => get_option('time_format'),
        ));
    }
    
    /**
     * Calendar shortcode
     */
    public function calendar_shortcode($atts) {
        $atts = shortcode_atts(array(
            'view' => 'dayGridMonth',
            'height' => 'auto',
        ), $atts, 'fullcalendar');
        
        ob_start();
        ?>
        <div class="fullcalendar-events-container">
            <div id="fullcalendar" 
                 data-view="<?php echo esc_attr($atts['view']); ?>"
                 data-height="<?php echo esc_attr($atts['height']); ?>"
                 role="application"
                 aria-label="<?php esc_attr_e('Event Calendar', 'fullcalendar-events'); ?>">
                <div class="fc-loading" role="status" aria-live="polite">
                    <?php _e('Loading events...', 'fullcalendar-events'); ?>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Add custom columns to event list
     */
    public function event_columns($columns) {
        $new_columns = array();
        foreach ($columns as $key => $value) {
            $new_columns[$key] = $value;
            if ($key === 'title') {
                $new_columns['event_date'] = __('Start Date', 'fullcalendar-events');
                $new_columns['event_location'] = __('Location', 'fullcalendar-events');
            }
        }
        return $new_columns;
    }
    
    /**
     * Display custom column content
     */
    public function event_column_content($column, $post_id) {
        switch ($column) {
            case 'event_date':
                $start_date = get_post_meta($post_id, '_event_start_date', true);
                if ($start_date) {
                    $dt = new DateTime($start_date);
                    echo esc_html($dt->format('M j, Y g:i A'));
                } else {
                    echo '—';
                }
                break;
                
            case 'event_location':
                $location = get_post_meta($post_id, '_event_location', true);
                echo $location ? esc_html($location) : '—';
                break;
        }
    }
}

// Initialize the plugin
function fullcalendar_events_init() {
    return FullCalendar_Events::get_instance();
}
add_action('plugins_loaded', 'fullcalendar_events_init');

// Activation hook - flush rewrite rules
register_activation_hook(__FILE__, 'fullcalendar_events_activate');
function fullcalendar_events_activate() {
    // Register post type
    $instance = FullCalendar_Events::get_instance();
    $instance->register_event_post_type();
    
    // Flush rewrite rules
    flush_rewrite_rules();
}

// Deactivation hook
register_deactivation_hook(__FILE__, 'fullcalendar_events_deactivate');
function fullcalendar_events_deactivate() {
    flush_rewrite_rules();
}