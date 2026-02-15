# Changelog
All notable changes to the Glass Government - Glassy Brutalist Theme

## [2.0.0] - 2026-01-28

### Added
- Complete theme refactor with glassy brutalist design system
- Full WCAG 2.1 AA accessibility compliance
- PHP 8.3 compatibility with modern PHP features
  - Strict type declarations throughout
  - Return type hints on all functions
  - Proper parameter type hints
- Modular CSS architecture
  - variables.css - Design token system
  - base.css - Reset and typography
  - components.css - Reusable UI components
  - navigation.css - Header and menu systems
  - layout.css - Grid and page structure
  - accessibility.css - A11y specific styles
- Enhanced keyboard navigation
  - Full mega menu keyboard support
  - Focus trap in mobile drawer
  - Escape key to close modals
  - Tab navigation through all interactive elements
- Mobile-first responsive design
  - Touch-friendly 44x44px tap targets
  - Mobile navigation drawer
  - Responsive typography with clamp()
- Security enhancements
  - Input sanitization throughout
  - Output escaping on all user-facing content
  - Security headers (X-Frame-Options, X-XSS-Protection, etc.)
  - File editing disabled in admin
  - Restricted SVG uploads to administrators
- Performance optimizations
  - No jQuery dependency
  - Efficient vanilla JavaScript
  - Conditional CSS/JS loading
  - Optimized for Core Web Vitals
- Accessibility features
  - Skip links for keyboard navigation
  - ARIA labels and landmarks
  - Screen reader announcements
  - High-contrast mode support
  - Reduced motion support
  - Focus indicators on all interactive elements
- PHP helper functions
  - glass_breadcrumbs() - Accessible breadcrumbs
  - glass_render_card() - Card components
  - glass_render_notice() - Alert/notice components
  - glass_skip_links() - Skip navigation links
- Template files
  - header.php - Site header with navigation
  - footer.php - Site footer
  - page.php - Default page template
  - single.php - Blog post template
  - archive.php - Archive/category template
  - template-home.php - Homepage template
- Custom navigation walker
  - Glass_Mega_Menu_Walker class
  - Supports nested mega menus
  - ARIA attributes for accessibility
- Documentation
  - Comprehensive README.md
  - Detailed INSTALL.md guide
  - This CHANGELOG.md
  - Inline code comments throughout

### Changed
- Updated color palette to meet WCAG AA standards
  - Primary blue: #1E40AF (8.59:1 contrast)
  - All text colors: 4.5:1 minimum contrast
- Modernized typography system
  - Fluid type scaling with clamp()
  - System font stack fallbacks
  - Optimized line heights and spacing
- Improved navigation structure
  - Sticky header with glass effect
  - Mega menu with keyboard support
  - Mobile drawer with focus management
- Enhanced grid systems
  - CSS Grid for layouts
  - Responsive card grids
  - Flexible sidebar layouts

### Security
- All user inputs sanitized with WordPress functions
- All outputs escaped appropriately
- Nonce verification on forms
- Security headers added
- File editing capability removed
- SVG uploads restricted to administrators

### Accessibility
- WCAG 2.1 AA compliant throughout
- 4.5:1 minimum contrast ratio on all text
- Keyboard navigation on all interactive elements
- Screen reader compatible
- Focus indicators visible on all interactive elements
- Semantic HTML5 throughout
- ARIA labels and roles where appropriate
- Skip links for quick navigation
- Alternative text on all images
- Form labels properly associated
- Touch targets minimum 44x44px

### Performance
- Core Web Vitals optimized
- Lazy loading images
- Efficient CSS with minimal specificity
- Modern JavaScript (no jQuery)
- Conditional asset loading
- Minification ready

### Browser Support
- Chrome/Edge: Last 2 versions
- Firefox: Last 2 versions
- Safari: Last 2 versions
- iOS Safari: Last 2 versions
- Android Chrome: Last 2 versions

## [1.0.0] - Previous Version
- Initial release (deprecated)

---

## Version Numbering
This project uses [Semantic Versioning](https://semver.org/):
- MAJOR version for incompatible changes
- MINOR version for backwards-compatible functionality
- PATCH version for backwards-compatible bug fixes

## Support Policy
- **Current Version (2.0.0)**: Full support with updates and security patches
- **Previous Versions**: Security patches only for 6 months after new release

## Reporting Issues
Found a bug or accessibility issue? Please report it:
1. Check existing issues first
2. Include WordPress version
3. Include PHP version
4. Include browser and version
5. Include steps to reproduce
6. Include expected vs actual behavior
