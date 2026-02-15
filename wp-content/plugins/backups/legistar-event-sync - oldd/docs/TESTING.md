# Legistar Event Sync - Testing & QA Checklist

## 🧪 Pre-Launch Testing Guide

Complete this checklist before deploying to production!

---

## 1️⃣ Environment Setup Testing

### WordPress Environment
- [ ] WordPress version 5.8 or higher
- [ ] PHP version 7.4 or higher verified in **Tools** → **Site Health**
- [ ] MySQL 5.6+ (check with hosting)
- [ ] Memory limit 256MB+ (`ini_get('memory_limit')`)
- [ ] The Events Calendar plugin installed
- [ ] WP_DEBUG enabled for testing

### Plugin Installation
- [ ] Plugin activates without errors
- [ ] No PHP warnings/notices on activation
- [ ] Admin menu appears under "Legistar Sync"
- [ ] Settings page loads correctly
- [ ] Dashboard page loads correctly
- [ ] Debug & Repair page loads correctly

---

## 2️⃣ API & Sync Testing

### API Connection
- [ ] **Settings** → **Test Connection** shows success
- [ ] Returns event count (should be 100+)
- [ ] No timeout errors
- [ ] Works for both jurisdictions

**Test Command:**
```
Settings → Test Connection → Should show "✅ Connection successful! (X events)"
```

### Manual Sync
- [ ] Click "Run Sync Now" on Dashboard
- [ ] Sync completes without errors
- [ ] Success message displays
- [ ] Events appear in WordPress **Events** menu
- [ ] Event count increases appropriately

**Expected Results:**
- Madison: ~50-100 events
- Dane County: ~30-80 events  
- Total: ~80-180 events (90 days forward)

### Verify Synced Data
Check a few random events:

- [ ] Title displays correctly
- [ ] Date and time are accurate
- [ ] Time shows in local time (CST/CDT, not UTC)
- [ ] Venue created (if location provided)
- [ ] Jurisdiction taxonomy assigned
- [ ] Agenda URL works (if available)
- [ ] Source URL links to Legistar
- [ ] Event description includes meeting details

---

## 3️⃣ Event Display Testing

### TEC Calendar Views

**Month View** (`/events/`)
- [ ] Events display in calendar grid
- [ ] Dates are correct
- [ ] Clicking event opens single page
- [ ] No missing events for current month

**List View** (`/events/list/`)
- [ ] Events display in chronological order
- [ ] Venue shows correctly
- [ ] Time displays in local timezone
- [ ] Pagination works

**Single Event Page**
- [ ] Title displays
- [ ] Date/time correct
- [ ] Venue information present
- [ ] Event description shows
- [ ] Agenda/Minutes links work (if present)
- [ ] Map displays (if venue has address)

### Shortcode Display

**Basic shortcode** (create test page):
```
[legistar_events]
```

- [ ] Shows 10 events by default
- [ ] Events in chronological order
- [ ] Cards display properly
- [ ] Links work
- [ ] No PHP errors

**Grid layout:**
```
[legistar_events layout="grid" limit="12"]
```

- [ ] Displays in grid format
- [ ] Responsive on mobile
- [ ] Cards sized correctly

**With filters:**
```
[legistar_events show_filters="true"]
```

- [ ] Jurisdiction dropdown appears
- [ ] Filtering works
- [ ] No JavaScript errors

**Jurisdiction filter:**
```
[legistar_events jurisdiction="madison"]
```

- [ ] Shows only Madison events
- [ ] No Dane County events visible

---

## 4️⃣ Settings Testing

### API Configuration
- [ ] Can modify API URL
- [ ] Test Connection button works
- [ ] Invalid URL shows error
- [ ] Save Settings persists changes

### Jurisdictions
- [ ] Can enable/disable Madison
- [ ] Can enable/disable Dane County
- [ ] Must have at least one enabled
- [ ] Changes affect next sync

### Sync Schedule
- [ ] Can enable/disable auto sync
- [ ] Frequency dropdown works
- [ ] Next sync time displays correctly
- [ ] Days forward/back save correctly
- [ ] Invalid numbers rejected (0 days, 400 days)

### Advanced Options
- [ ] Debug logging toggle works
- [ ] Clear cache toggle works
- [ ] Settings persist after save

### Quick Actions
- [ ] "Run Sync Now" redirects to Dashboard
- [ ] "Clear All Caches" works
- [ ] "Verify Configuration" shows results
- [ ] "Reset to Defaults" restores settings

---

## 5️⃣ Repair Tools Testing

### Access Debug & Repair Page
- [ ] Page loads without errors
- [ ] TEC compatibility check shows correct status
- [ ] Database verification runs
- [ ] System information displays

### Event Repair
Click **Repair All Legistar Events:**

- [ ] Repair completes successfully
- [ ] Shows statistics (total, fixed, skipped)
- [ ] Displays issues found (if any)
- [ ] Displays fixes applied
- [ ] No errors in results

**Expected Results:**
- If events are healthy: "0 fixed, X skipped"
- If first run: May fix TEC table entries

### Event Debugging
- [ ] Enter a Legistar event ID (format: madison-12345)
- [ ] Debug results display
- [ ] Shows all metadata
- [ ] Indicates TEC table status

### TEC Compatibility
- [ ] Click "Run Full Compatibility Check"
- [ ] Shows TEC version
- [ ] Lists available features
- [ ] Shows any issues

---

## 6️⃣ Accessibility Testing

### Keyboard Navigation
- [ ] Tab through all admin pages
- [ ] All buttons reachable via keyboard
- [ ] Focus visible on all interactive elements
- [ ] Enter/Space activates buttons
- [ ] Can close modals with Escape

### Screen Reader Testing
Test with NVDA (Windows) or VoiceOver (Mac):

- [ ] Admin menu announced correctly
- [ ] Form labels read properly
- [ ] Buttons have clear labels
- [ ] ARIA live regions work (status updates)
- [ ] Error messages announced
- [ ] Success messages announced

### Frontend Accessibility
- [ ] Event cards have semantic HTML
- [ ] Headings in correct hierarchy (h3 for titles)
- [ ] Links have descriptive text
- [ ] Images have alt text (if any)
- [ ] Color contrast passes WCAG AA
- [ ] Focus indicators visible

### Color Contrast
Use WebAIM Contrast Checker:

- [ ] Text on backgrounds: 4.5:1 minimum
- [ ] Large text: 3:1 minimum
- [ ] Button text: 4.5:1 minimum
- [ ] Badge text: 4.5:1 minimum

---

## 7️⃣ Security Testing

### Admin Access
- [ ] Non-admin cannot access settings
- [ ] Non-admin cannot trigger sync
- [ ] Non-admin cannot see debug tools
- [ ] Proper capability checks (`manage_options`)

### Nonce Verification
- [ ] Settings form has nonce
- [ ] AJAX requests verify nonces
- [ ] Manual sync verifies nonce
- [ ] Repair tools verify nonce

### Input Sanitization
- [ ] API URL sanitized with `esc_url_raw()`
- [ ] Numbers sanitized with `absint()`
- [ ] Text sanitized with `sanitize_text_field()`
- [ ] Arrays sanitized properly

### Output Escaping
Check several pages for proper escaping:

- [ ] Event titles: `esc_html()`
- [ ] URLs: `esc_url()`
- [ ] Attributes: `esc_attr()`
- [ ] HTML content: `wp_kses_post()`

### SQL Safety
- [ ] All queries use `$wpdb->prepare()`
- [ ] No direct SQL injections possible
- [ ] Prepared statements for all lookups

---

## 8️⃣ Performance Testing

### Page Load Times
- [ ] Admin Dashboard: < 2 seconds
- [ ] Settings Page: < 1 second
- [ ] Debug Page: < 3 seconds
- [ ] Frontend events: < 2 seconds

### Sync Performance
- [ ] Initial sync (100 events): < 3 minutes
- [ ] Daily sync (updates): < 30 seconds
- [ ] Single event sync: < 5 seconds

### Database Queries
Enable Query Monitor plugin:

- [ ] Admin pages: < 50 queries
- [ ] Frontend shortcode: < 30 queries
- [ ] No duplicate queries
- [ ] Proper query caching

### Memory Usage
- [ ] Plugin activation: < 50MB
- [ ] Manual sync: < 150MB
- [ ] Admin pages: < 30MB
- [ ] No memory leaks

---

## 9️⃣ Compatibility Testing

### WordPress Versions
Test on at least 2 versions:

- [ ] WordPress 5.8 (minimum)
- [ ] WordPress 6.0+
- [ ] Latest WordPress version

### PHP Versions
Test on:

- [ ] PHP 7.4 (minimum)
- [ ] PHP 8.0
- [ ] PHP 8.1 or 8.2 (latest)

### TEC Versions
- [ ] TEC 6.0 (minimum)
- [ ] Latest TEC version
- [ ] TEC Pro (if available)

### Browser Testing
Test frontend display on:

- [ ] Chrome (latest)
- [ ] Firefox (latest)
- [ ] Safari (latest)
- [ ] Edge (latest)
- [ ] Mobile Safari (iOS)
- [ ] Mobile Chrome (Android)

### Theme Compatibility
Test with:

- [ ] Twenty Twenty-Three (block theme)
- [ ] Twenty Twenty-Two
- [ ] Your actual site theme

---

## 🔟 Edge Cases & Error Handling

### Network Failures
- [ ] Disconnect internet → Test sync → Shows error
- [ ] Reconnect → Sync works again
- [ ] Error logged to debug log

### Empty Results
- [ ] Set days_forward to 1 day
- [ ] Sync with no events → Shows "0 events found"
- [ ] No errors thrown

### Invalid Data
- [ ] Malformed API response → Logged, skipped
- [ ] Missing required fields → Event skipped
- [ ] Invalid dates → Event skipped, logged

### Concurrent Syncs
- [ ] Trigger sync manually
- [ ] Trigger another sync immediately
- [ ] Second sync blocked with "already in progress"

### Database Failures
- [ ] Simulate DB connection issue
- [ ] Plugin degrades gracefully
- [ ] Error logged, not fatal

---

## 1️⃣1️⃣ Cron & Automation Testing

### Cron Setup
- [ ] Auto sync enabled in settings
- [ ] Cron event scheduled: `wp_next_scheduled('legistar_daily_sync')`
- [ ] Next run time displays on Dashboard
- [ ] Frequency matches setting

### Manual Cron Trigger
Via WP-CLI (if available):
```bash
wp cron event run legistar_daily_sync
```

Or visit: `yourdomain.com/wp-cron.php?doing_wp_cron`

- [ ] Sync runs successfully
- [ ] Events updated
- [ ] No errors

### Verify Automatic Running
- [ ] Wait 24 hours (or change system time)
- [ ] Check Dashboard for last sync time
- [ ] Verify new/updated events appeared

---

## 1️⃣2️⃣ Update & Uninstall Testing

### Plugin Update Simulation
1. Make a minor code change
2. Update version number
3. Deactivate and reactivate

- [ ] Settings preserved
- [ ] Events remain intact
- [ ] No data loss
- [ ] Database intact

### Clean Uninstall (On Test Site Only!)
1. Deactivate plugin
2. Delete plugin

- [ ] Scheduled cron removed
- [ ] No fatal errors
- [ ] Events remain (TEC data)
- [ ] Settings remain (intentional)

**Note:** Events are NOT deleted on uninstall - this is intentional! They're TEC events now.

---

## ✅ Final Pre-Launch Checklist

### Code Quality
- [ ] No PHP warnings with WP_DEBUG
- [ ] No JavaScript console errors
- [ ] No broken links
- [ ] All functions documented
- [ ] Security audit passed

### User Experience
- [ ] Clear error messages
- [ ] Helpful success messages
- [ ] Intuitive interface
- [ ] Accessible to all users
- [ ] Mobile responsive

### Documentation
- [ ] README complete
- [ ] Installation guide ready
- [ ] Testing checklist done (this!)
- [ ] Support instructions clear

### Production Readiness
- [ ] Tested on staging site
- [ ] All major bugs fixed
- [ ] Performance acceptable
- [ ] Accessibility verified
- [ ] Security hardened

---

## 🚀 Launch Day Checklist

### Final Setup
- [ ] Disable WP_DEBUG on production
- [ ] Set proper timezone
- [ ] Configure auto-sync schedule
- [ ] Run initial sync
- [ ] Verify events display

### Monitoring
- [ ] Check Dashboard after 24 hours
- [ ] Verify automatic sync ran
- [ ] Monitor for errors
- [ ] Review debug logs
- [ ] Test public event pages

### Backup & Safety
- [ ] Full site backup before launch
- [ ] Database backup
- [ ] Test restore process
- [ ] Document rollback procedure

---

## 🎉 You're Ready to Launch!

If you've checked all these boxes, your plugin is production-ready!

**Ongoing Maintenance:**
- Monitor Dashboard weekly
- Check for plugin updates monthly
- Review debug logs if issues arise
- Run repair tools if events look wrong

**Congratulations on deploying civic tech that helps connect people to democracy!** 🏛️✨