# Installation Guide
## Glass Government - Glassy Brutalist Theme

### Prerequisites
- WordPress 6.4 or higher
- PHP 8.1 or higher (PHP 8.3 recommended)
- Kadence Theme (parent theme) installed and activated

### Step-by-Step Installation

#### 1. Install Parent Theme (Kadence)
```
WordPress Admin → Appearance → Themes → Add New
Search for "Kadence"
Click "Install" then "Activate"
```

#### 2. Upload Child Theme
**Option A: Via WordPress Admin**
```
1. Download glass-government-theme.zip
2. WordPress Admin → Appearance → Themes → Add New
3. Click "Upload Theme"
4. Choose the ZIP file
5. Click "Install Now"
6. Click "Activate"
```

**Option B: Via FTP/SFTP**
```
1. Extract glass-government-theme.zip
2. Upload the 'kadence-child' folder to /wp-content/themes/
3. WordPress Admin → Appearance → Themes
4. Find "Glass Government - Glassy Brutalist"
5. Click "Activate"
```

#### 3. Configure Menus
```
1. WordPress Admin → Appearance → Menus
2. Create a new menu called "Primary Menu"
3. Add pages to the menu
4. Assign to "Primary Navigation" location
5. Create another menu for "Footer Navigation" (optional)
6. Save
```

#### 4. Set Homepage (Optional)
```
1. WordPress Admin → Settings → Reading
2. Select "A static page"
3. Choose your homepage for "Homepage"
4. Optionally select a "Posts page"
5. Save Changes
```

#### 5. Verify Installation
Check these items after activation:
- [ ] Theme is active in Appearance → Themes
- [ ] Homepage displays correctly
- [ ] Navigation menu appears in header
- [ ] Mobile menu works (test on small screen)
- [ ] No PHP errors in debug.log

### PHP Version Check
Run this in WordPress Admin → Tools → Site Health:
```
Look for "PHP Version" - should be 8.1 or higher
```

If your server has an older PHP version, contact your hosting provider to upgrade.

### Common Issues & Solutions

#### Issue: Theme doesn't activate
**Solution:** Ensure Kadence parent theme is installed and activated first

#### Issue: Styles don't load
**Solution:** 
1. Clear browser cache
2. WordPress Admin → Settings → Permalinks → Save (flush rewrite rules)
3. Check file permissions on assets folder (should be 755)

#### Issue: Mobile menu doesn't work
**Solution:**
1. Check browser console for JavaScript errors
2. Ensure jQuery is not conflicting
3. Clear all caches (browser, WordPress, hosting)

#### Issue: PHP errors about type declarations
**Solution:** Upgrade PHP to 8.1+ (contact your hosting provider)

### Post-Installation Configuration

#### Recommended Plugins
- **Yoast SEO** - SEO optimization
- **Wordfence** - Security
- **WP Super Cache** - Performance
- **Contact Form 7** - Forms
- **The Events Calendar** - (if using events)

#### Accessibility Testing
After installation, test accessibility:
1. Tab through page with keyboard only
2. Test with screen reader (NVDA, JAWS, VoiceOver)
3. Use automated tools:
   - WAVE (wave.webaim.org)
   - axe DevTools (browser extension)
   - Lighthouse (Chrome DevTools)

#### Performance Optimization
1. Enable caching plugin
2. Optimize images (use WebP format)
3. Enable Gzip compression
4. Use a CDN for assets
5. Minify CSS/JS (via optimization plugin)

### Security Checklist
- [ ] Update WordPress to latest version
- [ ] Update Kadence theme to latest version
- [ ] Install security plugin (Wordfence recommended)
- [ ] Use strong admin passwords
- [ ] Enable two-factor authentication
- [ ] Regular backups (use UpdraftPlus or similar)
- [ ] Keep plugins updated

### Support Resources
- Theme Documentation: README.md
- WordPress Codex: codex.wordpress.org
- Kadence Documentation: kadencewp.com/docs
- Accessibility: webaim.org/resources

### Need Help?
1. Check README.md for detailed documentation
2. Review WordPress support forums
3. Check Kadence theme support
4. Contact your web developer
