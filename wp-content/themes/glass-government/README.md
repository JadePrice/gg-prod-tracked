# Glass Government - Glassy Brutalist Theme

A modern, accessible WordPress child theme for the Kadence theme featuring a glassy brutalist design system optimized for civic and government websites.

## Version Information
- **Version:** 2.0.0
- **Tested with:** WordPress 6.4+, Kadence Theme 1.2+
- **PHP Requirement:** 8.1 or higher
- **License:** GNU General Public License v2 or later

## Features

### Design
✅ **Glassy Brutalist Aesthetic** - Translucent panels with sharp, bold edges
✅ **Professional Color System** - Government-trust blue palette
✅ **Fluid Typography** - Responsive text sizing across all devices
✅ **Modern CSS Architecture** - Modular, maintainable stylesheets

### Accessibility (WCAG 2.1 AA)
✅ **High Contrast Colors** - All text meets 4.5:1 contrast ratio minimum
✅ **Keyboard Navigation** - Full keyboard support for all interactive elements
✅ **Screen Reader Optimized** - Proper ARIA labels and semantic HTML
✅ **Focus Indicators** - High-visibility focus states
✅ **Skip Links** - Quick navigation for keyboard users
✅ **Touch-Friendly** - 44x44px minimum tap targets

### Performance
✅ **Optimized Loading** - Efficient CSS/JS bundling
✅ **Core Web Vitals** - Optimized for Google's performance metrics
✅ **No jQuery Dependency** - Modern vanilla JavaScript
✅ **Conditional Loading** - CSS/JS only loaded when needed

### Security
✅ **PHP 8.3 Compatible** - Modern PHP with type declarations
✅ **Input Sanitization** - All user inputs properly sanitized
✅ **Output Escaping** - All outputs properly escaped
✅ **Security Headers** - XSS, clickjacking, and content-type protection
✅ **File Edit Disabled** - Prevents theme/plugin editing from admin

## Installation

1. **Download & Extract**
   - Extract the theme ZIP file

2. **Upload to WordPress**
   - Upload the `kadence-child` folder to `/wp-content/themes/`
   - Or use WordPress Admin → Appearance → Themes → Add New → Upload

3. **Activate Parent Theme First**
   - Install and activate the Kadence theme
   - Then activate "Glass Government - Glassy Brutalist"

4. **Configure Menus**
   - Go to Appearance → Menus
   - Create menus for "Primary Navigation" and "Footer Navigation"

## File Structure

```
kadence-child/
├── style.css                 # Main stylesheet (imports all CSS)
├── functions.php             # Theme setup and enqueuing
├── header.php                # Site header template
├── footer.php                # Site footer template
├── page.php                  # Default page template
├── single.php                # Single post template
├── archive.php               # Archive/category template
├── template-home.php         # Homepage template
├── README.md                 # This file
├── assets/
│   ├── css/
│   │   ├── variables.css     # Design tokens (colors, spacing, etc.)
│   │   ├── base.css          # Reset, typography, utilities
│   │   ├── components.css    # Cards, buttons, badges
│   │   ├── navigation.css    # Header, menus, mobile drawer
│   │   ├── layout.css        # Grid systems, page structure
│   │   └── accessibility.css # Focus states, a11y features
│   └── js/
│       ├── navigation.js     # Mega menu keyboard support
│       ├── mobile-menu.js    # Mobile navigation drawer
│       └── accessibility.js  # A11y enhancements
├── includes/
│   ├── breadcrumbs.php       # Breadcrumb navigation
│   ├── card-templates.php    # Reusable card components
│   ├── accessibility.php     # A11y helper functions
│   └── class-mega-menu.php   # Custom navigation walker
└── tribe/
    └── events/v2/            # The Events Calendar overrides
        └── default-template.php
```

## Customization

### Colors
Edit `assets/css/variables.css` to change the color palette. All colors are defined as CSS custom properties:

```css
--color-primary: #1E40AF;
--color-primary-dark: #1E3A8A;
--color-text-primary: #0F172A;
```

### Typography
Fonts are defined in `assets/css/variables.css`:

```css
--font-primary: 'Inter', sans-serif;
--font-display: 'Space Grotesk', sans-serif;
--font-mono: 'JetBrains Mono', monospace;
```

### Spacing
Uses an 8px grid system:

```css
--space-4: 1rem;      /* 16px */
--space-8: 2rem;      /* 32px */
--space-16: 4rem;     /* 64px */
```

## Using Components

### Cards
```php
glass_render_card([
    'title' => 'Card Title',
    'content' => 'Card content goes here',
    'link' => 'https://example.com',
    'link_text' => 'Learn More',
    'variant' => 'glass-panel' // or 'card--brutal'
]);
```

### Notices
```php
glass_render_notice(
    'This is important information',
    'info', // 'info', 'warning', 'success'
    'Notice Title'
);
```

### Breadcrumbs
```php
glass_breadcrumbs('/', 'Home');
```

## Browser Support
- Chrome/Edge: Last 2 versions
- Firefox: Last 2 versions
- Safari: Last 2 versions
- iOS Safari: Last 2 versions
- Android Chrome: Last 2 versions

## Accessibility Features

### Keyboard Navigation
- Tab through all interactive elements
- Enter/Space to activate buttons
- Arrow keys in menus
- Escape to close modals/menus

### Screen Reader Support
- Semantic HTML5 landmarks
- ARIA labels and roles
- Skip links for quick navigation
- Live regions for dynamic content
- Descriptive link text

### Visual Accessibility
- 4.5:1 minimum contrast ratio (WCAG AA)
- High-contrast mode support
- Reduced motion support
- Focus indicators on all interactive elements
- No color-only information

## PHP 8.3 Compatibility

This theme uses modern PHP features:
- Strict type declarations
- Type hints for function parameters
- Return type declarations
- Null coalescing operators
- Array destructuring

## Security Features

- Input sanitization using `esc_html()`, `esc_attr()`, `esc_url()`
- Output escaping with `wp_kses_post()`
- Nonce verification for forms
- Security headers (X-Frame-Options, X-XSS-Protection, etc.)
- File editing disabled in admin
- SVG upload only for administrators

## Support & Documentation

### WordPress Documentation
- [Template Hierarchy](https://developer.wordpress.org/themes/basics/template-hierarchy/)
- [Theme Handbook](https://developer.wordpress.org/themes/)

### Kadence Theme
- [Kadence Documentation](https://www.kadencewp.com/docs/)
- [Kadence Support](https://www.kadencewp.com/support/)

### Accessibility Resources
- [WCAG 2.1 Guidelines](https://www.w3.org/WAI/WCAG21/quickref/)
- [WebAIM Resources](https://webaim.org/resources/)

## Changelog

### 2.0.0 - 2026-01-28
- Complete theme refactor with glassy brutalist design
- Full WCAG 2.1 AA accessibility compliance
- PHP 8.3 compatibility with modern PHP standards
- Modular CSS architecture
- Enhanced keyboard navigation
- Mobile-first responsive design
- Security enhancements
- Performance optimizations

## Credits

- Design System: Glass Government Team
- Base Theme: [Kadence Theme](https://www.kadencewp.com/)
- Icons: Heroicons (MIT License)
- Fonts: Inter, Space Grotesk (SIL Open Font License)

## License

GNU General Public License v2 or later
http://www.gnu.org/licenses/gpl-2.0.html

This theme is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 2 of the License, or (at your option) any later version.

This theme is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
