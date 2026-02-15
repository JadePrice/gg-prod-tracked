# FullCalendar Events for WordPress v2.0

A production-ready, accessible, and secure FullCalendar 6.1.20 integration for WordPress with modern glassmorphism design, perfect for government and civic websites.

## 🎨 Design Philosophy

**Version 2.0** features a complete redesign with modern glassmorphism aesthetics specifically crafted for government transparency, civic engagement, and community organization websites. The design emphasizes:

- **Authority & Trust**: Deep blue government color palette conveys professionalism and reliability
- **Transparency**: Frosted glass effects with backdrop blur for modern, layered interfaces
- **Accessibility First**: WCAG 2.1 AA+ compliant with enhanced contrast and screen reader support
- **Civic Engagement**: Visual hierarchy that guides users to democratic participation opportunities

### Glass Government Design System

Inspired by modern civic tech platforms, the calendar features:
- Translucent glass-morphic panels with backdrop blur
- Professional government blue (#1e40af) primary palette
- Subtle gradients and depth effects
- Responsive glassmorphism that adapts to all screen sizes
- Dark mode support with adjusted opacity and contrast

## Features

✅ **FullCalendar 6.1.20** - Latest stable version with all modern features
✅ **Glassmorphism UI** - Modern frosted glass design language
✅ **Government Color Palette** - Professional blues, greens, and authority colors
✅ **Custom Post Type** - Dedicated "Events" post type with full WordPress admin support
✅ **REST API Integration** - Dynamic event loading via WordPress REST API
✅ **Accessibility First** - WCAG 2.1 AA compliant with keyboard navigation and screen reader support
✅ **Responsive Design** - Mobile-friendly and adapts to all screen sizes
✅ **Security Hardened** - Nonce verification, capability checks, and input sanitization
✅ **Easy Integration** - Simple shortcode, no theme modification required
✅ **Professional Styling** - Clean, modern design that fits civic/community websites
✅ **SEO Friendly** - Proper structured data and semantic HTML

## Installation

### Method 1: Plugin Installation (Recommended)

1. Download or clone this repository
2. Upload the `fullcalendar-events` folder to `/wp-content/plugins/`
3. Activate the plugin through the 'Plugins' menu in WordPress
4. Add the shortcode `[fullcalendar]` to any page or post

### Method 2: Child Theme Functions.php

If you prefer not to use a plugin, you can add this to your child theme:

1. Copy the contents of `fullcalendar-events.php` into your child theme's `functions.php`
2. Create an `assets/js/` folder in your child theme
3. Copy `calendar-init.js` to `wp-content/themes/your-child-theme/assets/js/`
4. Create an `assets/css/` folder in your child theme
5. Copy `calendar.css` to `wp-content/themes/your-child-theme/assets/css/`
6. Update file paths in the enqueue functions to point to your child theme directory

## Usage

### Basic Shortcode

Add the calendar to any page or post:

```
[fullcalendar]
```

### Shortcode Attributes

Customize the calendar display:

```
[fullcalendar view="dayGridMonth" height="auto"]
```

**Available attributes:**
- `view` - Initial calendar view: `dayGridMonth`, `timeGridWeek`, or `timeGridDay` (default: `dayGridMonth`)
- `height` - Calendar height: `auto`, `500px`, etc. (default: `auto`)

### Creating Events

1. Go to **Events** > **Add New** in your WordPress admin
2. Enter the event title and description
3. Fill in the Event Details:
   - **Start Date & Time** (required)
   - **End Date & Time** (optional)
   - **All Day Event** (checkbox)
   - **Location** (optional)
   - **Event Color** (color picker)
4. Publish the event

### Event Custom Fields

The plugin adds the following custom fields to events:

- `_event_start_date` - Start date/time (datetime-local format)
- `_event_end_date` - End date/time (datetime-local format)
- `_event_all_day` - Boolean for all-day events
- `_event_location` - Text field for location
- `_event_color` - Hex color code for calendar display

## REST API Endpoint

Events are accessible via the WordPress REST API:

```
GET /wp-json/wp/v2/events
```

### Example Response

```json
{
  "id": 123,
  "title": {
    "rendered": "Community Town Hall"
  },
  "excerpt": {
    "rendered": "Join us for our monthly town hall meeting..."
  },
  "link": "https://yoursite.com/events/community-town-hall/",
  "event_meta": {
    "start_date": "2026-02-15T19:00:00",
    "end_date": "2026-02-15T21:00:00",
    "all_day": false,
    "location": "City Hall, Room 101",
    "color": "#3788d8"
  }
}
```

## Accessibility Features

This plugin is built with accessibility as a top priority:

- ✅ Full keyboard navigation support
- ✅ ARIA labels and landmarks for screen readers
- ✅ Focus indicators for all interactive elements
- ✅ Color contrast meeting WCAG 2.1 AA standards
- ✅ Skip links and navigation instructions
- ✅ Reduced motion support for users with vestibular disorders
- ✅ High contrast mode support

### Keyboard Navigation

- **Tab/Shift+Tab** - Navigate between calendar controls
- **Arrow Keys** - Navigate between dates
- **Enter/Space** - Select date or event
- **Escape** - Close popovers

## Security Features

- ✅ Nonce verification on all form submissions
- ✅ Capability checks for admin functions
- ✅ Input sanitization and validation
- ✅ Output escaping for XSS prevention
- ✅ No direct file access allowed
- ✅ SQL injection protection via WordPress APIs

## Customization

### Styling with CSS Variables

Version 2.0 uses CSS variables for easy customization. Override colors in your theme's CSS:

```css
:root {
    /* Change primary government blue */
    --fce-primary: #0369a1;        /* Lighter blue */
    --fce-primary-light: #0284c7;
    --fce-primary-dark: #075985;
    
    /* Adjust glass effect intensity */
    --fce-glass-blur: 16px;        /* More blur */
    --fce-glass-bg: rgba(255, 255, 255, 0.9); /* More opaque */
    
    /* Change secondary colors */
    --fce-secondary: #047857;      /* Different green */
    --fce-accent: #ea580c;         /* Orange accent */
}
```

### Remove Glassmorphism (Solid Design)

For a more traditional solid design, add to your theme CSS:

```css
#fullcalendar {
    backdrop-filter: none !important;
    background: #ffffff !important;
    border: 2px solid #e5e7eb !important;
}

.fc .fc-button {
    backdrop-filter: none !important;
    background: #1e40af !important;
    color: white !important;
}
```

### Change Calendar Background

```css
/* Add gradient background */
.fullcalendar-events-container::before {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    opacity: 0.1;
}
```

### Customize Event Colors

```css
/* Make all events use glass effect */
.fc-event {
    backdrop-filter: blur(8px) !important;
    background: rgba(30, 64, 175, 0.15) !important;
    border-left-width: 4px !important;
}
```

### JavaScript Customization

Filter events or modify calendar behavior by editing `calendar-init.js` or adding your own script:

```javascript
// Example: Filter events by category
document.addEventListener('DOMContentLoaded', function() {
    // Add custom filtering logic here
});
```

### PHP Hooks

The plugin provides several hooks for customization:

```php
// Modify event query parameters
add_filter('fce_event_query_args', function($args) {
    // Modify query args
    return $args;
});

// Add custom meta fields
add_action('fce_after_event_meta_box', function($post) {
    // Add additional fields
});
```

## WordPress Hooks Used

This plugin follows WordPress best practices and uses these hooks:

- `init` - Register custom post type
- `add_meta_boxes` - Add event details meta box
- `save_post_event` - Save event meta data
- `wp_enqueue_scripts` - Enqueue CSS and JavaScript
- `rest_api_init` - Register REST API fields
- `manage_event_posts_columns` - Add custom admin columns
- `plugins_loaded` - Initialize plugin

## Requirements

- WordPress 5.8 or higher
- PHP 7.4 or higher
- Modern browser with JavaScript enabled

## Browser Support

- ✅ Chrome (latest)
- ✅ Firefox (latest)
- ✅ Safari (latest)
- ✅ Edge (latest)
- ✅ Mobile browsers (iOS Safari, Chrome Mobile)

## File Structure

```
fullcalendar-events/
├── fullcalendar-events.php    # Main plugin file
├── assets/
│   ├── js/
│   │   └── calendar-init.js   # FullCalendar initialization
│   └── css/
│       └── calendar.css       # Custom styles
├── README.md                   # This file
└── LICENSE.txt                # GPL v2 license
```

## Troubleshooting

### Calendar not displaying

1. Check that the plugin is activated
2. Verify the shortcode is added correctly: `[fullcalendar]`
3. Check browser console for JavaScript errors
4. Ensure WordPress REST API is accessible

### Events not loading

1. Verify events are published (not drafts)
2. Check that start date is set for all events
3. Test REST API endpoint: `/wp-json/wp/v2/events`
4. Check browser console for fetch errors
5. Verify nonce is valid (try logging out and back in)

### Styling issues

1. Clear browser cache
2. Check for theme CSS conflicts
3. Verify CSS file is loading (check Network tab)
4. Try adding `!important` to your custom CSS rules

## Performance Optimization

The plugin is optimized for performance:

- Assets only load on pages with the shortcode
- Events cached by WordPress REST API
- Minimal JavaScript footprint
- CSS minification recommended for production

### Recommended Optimizations

1. Use a caching plugin (W3 Total Cache, WP Super Cache)
2. Enable Gzip compression
3. Use a CDN for static assets
4. Limit events per page (default: 100)

## Contributing

This is a production-ready plugin for WordPress. Feel free to:

- Report bugs
- Suggest features
- Submit pull requests
- Share improvements

## Support

For support:

1. Check this README
2. Review WordPress Codex for REST API documentation
3. Check FullCalendar documentation: https://fullcalendar.io/docs
4. Search WordPress.org support forums

## License

This plugin is licensed under GPL v2 or later.

## Credits

- **FullCalendar** - https://fullcalendar.io/
- **WordPress** - https://wordpress.org/

## Changelog

### Version 2.0.0
- Updated to FullCalendar 6.1.20 (latest stable)
- Complete UI redesign with glassmorphism design language
- Government/civic tech inspired color palette
- Enhanced accessibility with improved focus states
- CSS variables for easy customization
- Better dark mode support with glass effects
- Improved responsive behavior on mobile devices
- Performance optimizations for backdrop-filter

### Version 1.0.0
- Initial release
- Custom post type for events
- REST API integration
- FullCalendar 6.x support
- Accessibility features
- Responsive design
- Security hardening

## Future Enhancements

Potential features for future versions:

- [ ] Recurring events support
- [ ] Event categories and tags
- [ ] Calendar export (iCal format)
- [ ] Front-end event submission
- [ ] Google Calendar integration
- [ ] Event registration/RSVP
- [ ] Email notifications
- [ ] Multiple calendars support

---

**Made for community and civic websites with accessibility and security in mind.**