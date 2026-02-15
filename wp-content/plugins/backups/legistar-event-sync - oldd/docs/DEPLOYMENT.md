# Legistar Event Sync - Production Deployment Guide

## 🚀 Going Live: Step-by-Step

This guide walks you through deploying to your production website.

---

## Pre-Deployment Checklist

Before touching production:

- [ ] ✅ **Tested thoroughly on staging site**
- [ ] ✅ **Completed testing checklist**
- [ ] ✅ **Have full site backup**
- [ ] ✅ **Database backup ready**
- [ ] ✅ **Know rollback procedure**
- [ ] ✅ **Scheduled during low-traffic time**

---

## Step 1: Backup Everything

### WordPress Backup

**Option A: Manual Backup**
1. Download entire `/wp-content/` folder via FTP
2. Export database via phpMyAdmin
3. Save both locally with date stamp

**Option B: Backup Plugin**
1. Use UpdraftPlus, BackupBuddy, or similar
2. Create complete backup (files + database)
3. Download backup files
4. Test restore on staging first!

### Critical Files
```
✅ wp-content/plugins/
✅ wp-content/themes/
✅ wp-content/uploads/
✅ Database export (.sql file)
```

---

## Step 2: Pre-Deployment Checks

### WordPress Health Check
Go to **Tools** → **Site Health**

Must pass:
- [ ] WordPress version: 5.8+
- [ ] PHP version: 7.4+
- [ ] Memory limit: 256MB+
- [ ] No critical issues

### The Events Calendar
- [ ] Plugin active and working
- [ ] At least version 6.0
- [ ] Test event displays correctly
- [ ] No existing TEC conflicts

### Server Environment
- [ ] Can access via FTP/SFTP
- [ ] Can upload files
- [ ] Can access phpMyAdmin (if needed)
- [ ] Know how to rollback if needed

---

## Step 3: Upload Plugin

### Via WordPress Admin (Recommended)

1. **Create plugin zip file** on your computer
   - Zip the entire `legistar-event-sync` folder
   - Name: `legistar-event-sync.zip`

2. **Upload to production:**
   - **Plugins** → **Add New** → **Upload Plugin**
   - Choose your zip file
   - Click **Install Now**
   - **Do NOT activate yet!**

### Via FTP (Alternative)

1. Connect to your site via FTP
2. Navigate to `/wp-content/plugins/`
3. Upload the `legistar-event-sync` folder
4. Verify all files uploaded (check file count)

---

## Step 4: Activation

### Safe Activation

1. **Enable WP_DEBUG temporarily** (edit `wp-config.php`):
   ```php
   define('WP_DEBUG', true);
   define('WP_DEBUG_LOG', true);
   define('WP_DEBUG_DISPLAY', false);
   ```

2. **Go to Plugins page**
   - Find "Legistar Event Sync"
   - Click **Activate**

3. **Check for errors:**
   - No fatal errors?  ✅ Good!
   - Fatal error? ❌ Deactivate immediately, check debug.log

4. **Verify plugin loaded:**
   - **Legistar Sync** menu appears
   - Click it to load Dashboard
   - No errors? ✅ Continue!

---

## Step 5: Initial Configuration

### Settings Page

1. Go to **Legistar Sync** → **Settings**

2. **Review all settings:**
   ```
   API Base URL: https://legistar.glassgovernment.org/events/
   Jurisdictions: ☑ Madison  ☑ Dane County
   Auto Sync: ☑ Enabled
   Frequency: Daily (recommended)
   Days Forward: 90
   Days Back: 0
   Skip Canceled: ☑ Yes
   Debug Logging: ☑ Yes (disable later)
   Clear Cache: ☑ Yes
   ```

3. **Test API Connection:**
   - Click **Test Connection**
   - Wait for result
   - Should show: "✅ Connection successful! (X events)"
   - If fails: Check with host about firewall/outbound connections

4. **Save Settings**

---

## Step 6: Initial Sync

### Run First Sync

1. On Dashboard, click **Run Sync Now**
2. Wait (may take 2-5 minutes)
3. Watch for completion message

### Expected Results
```
✅ Sync completed successfully!
Total: ~80-180 events
Created: ~80-180 (first run)
Updated: 0 (first run)
Duration: 60-180 seconds
```

### Verify Events

1. Go to **Events** in admin
2. Should see 80+ events
3. Check a few random events:
   - Correct dates
   - Local time (CST/CDT not UTC)
   - Venue created
   - Links work

---

## Step 7: Frontend Testing

### Check TEC Calendar

Visit: `yourdomain.com/events/`

- [ ] Events display in month view
- [ ] Dates correct
- [ ] Can click to event detail page
- [ ] No PHP errors visible

### Check Single Event

Click any event:

- [ ] Title displays
- [ ] Date/time correct
- [ ] Venue shows (if available)
- [ ] Description present
- [ ] Agenda/minutes links work

### Test Shortcode (if using)

1. Create test page
2. Add shortcode: `[legistar_events limit="5"]`
3. Publish and view
4. Events display correctly?

---

## Step 8: Disable Debug Mode

Now that everything works:

1. Edit `wp-config.php`
2. Change back to:
   ```php
   define('WP_DEBUG', false);
   ```
3. Save file

Debug logs still accessible via **Debug & Repair** page.

---

## Step 9: Schedule & Monitoring

### Verify Automatic Sync

1. Check **Dashboard** for "Next scheduled sync"
2. Should show date/time ~24 hours from now
3. Make note of this time

### Set Calendar Reminder

Add to your calendar:
- "Check Legistar sync status"
- Recurrence: Weekly
- Link: Your admin dashboard

### Monitor First Auto-Sync

After 24 hours:
1. Check Dashboard
2. "Last Sync" should update
3. New events may appear
4. Check for any errors

---

## Step 10: Final Configuration

### Add to Navigation

Add events to your site menu:

1. **Appearance** → **Menus**
2. Add custom link: `/events/`
3. Label: "Government Meetings" or "City Meetings"
4. Save menu

### Create Events Page (Optional)

If using shortcode:

1. **Pages** → **Add New**
2. Title: "Upcoming Meetings"
3. Content: `[legistar_events limit="20"]`
4. Publish
5. Add to menu

### Set Featured Image (Optional)

For better social sharing:

1. Create 1200x630px image
2. Use for TEC archive page
3. Improves Facebook/Twitter shares

---

## Post-Deployment Checklist

After going live:

- [ ] ✅ Events syncing automatically
- [ ] ✅ Public calendar accessible
- [ ] ✅ All links working
- [ ] ✅ Mobile responsive
- [ ] ✅ No errors in logs
- [ ] ✅ Backup schedule configured
- [ ] ✅ Monitoring in place

---

## Maintenance Schedule

### Daily (Automated)
- Automatic sync runs
- Events update

### Weekly (5 minutes)
- Check **Dashboard** for sync status
- Verify no errors
- Spot-check a few events

### Monthly (15 minutes)
- Check for plugin updates
- Check for TEC updates
- Review **Debug & Repair** page
- Run **Repair All Events** if needed
- Test a few event displays

### Quarterly (30 minutes)
- Full site backup
- Review all settings
- Test on mobile devices
- Check accessibility
- Update documentation

---

## Rollback Procedure

If something goes wrong:

### Quick Rollback

1. **Deactivate plugin:**
   - **Plugins** → Find "Legistar Event Sync"
   - Click **Deactivate**
   
2. **Events remain** (they're TEC events now)
   - Users can still see events
   - Just no automatic updates

### Full Rollback

1. **Deactivate plugin**
2. **Delete plugin files** (via FTP or Plugins page)
3. **Restore from backup** if database issues
4. Events created will remain unless you:
   - Delete manually, OR
   - Restore full database backup

---

## Troubleshooting Common Issues

### Events Not Syncing

**Symptoms:** Last sync time not updating

**Solutions:**
1. Check **Settings** → Auto sync enabled?
2. Check server cron: `yourdomain.com/wp-cron.php?doing_wp_cron`
3. Try manual sync
4. Contact host about WP-Cron

### Wrong Timezone

**Symptoms:** Events show wrong times

**Solutions:**
1. **Settings** → **General** → Timezone = Chicago
2. **Debug & Repair** → **Repair All Events**
3. Check a few events again

### API Connection Failed

**Symptoms:** Can't connect to Legistar

**Solutions:**
1. Check with hosting support
2. Ask about firewall rules
3. Ask about outbound HTTPS requests
4. Try from another site to verify

### Memory Errors

**Symptoms:** "Allowed memory size exhausted"

**Solutions:**
1. Increase PHP memory in `wp-config.php`:
   ```php
   define('WP_MEMORY_LIMIT', '256M');
   ```
2. Contact host to increase server limits
3. Reduce Days Forward in settings

---

## Getting Help

### Self-Service

1. **Debug & Repair** page
2. Check debug logs (WP_DEBUG)
3. Run **Verify Configuration**
4. Try **Repair All Events**

### Documentation

- Installation Guide (included)
- Testing Checklist (included)
- README.md (included)

### Support Resources

- WordPress support forums
- The Events Calendar documentation
- Your hosting provider support

---

## Success Metrics

After 1 week, you should see:

- ✅ 7 successful automatic syncs
- ✅ 80-200 active events
- ✅ Public calendar being used
- ✅ No error reports
- ✅ Events displaying correctly
- ✅ Community engagement!

---

## 🎉 Congratulations!

Your community now has automated access to local government meetings!

**You've just:**
- Increased government transparency
- Made civic engagement more accessible
- Provided a valuable community resource
- Advanced open data in your community

**This is civic tech at its best!** 🏛️✨

---

## Sharing Your Success

Consider sharing this resource:

- Link from your homepage
- Announce on social media
- Email newsletter
- Local news contacts
- Community organizations

**Civic tech works best when people know about it!**

---

## Next Steps

### Feature Ideas
- RSS feed for events
- Email notifications for new meetings
- Category filtering by department
- Meeting type taxonomy
- Custom event templates

### Community Engagement
- Gather user feedback
- Track usage analytics
- Survey community needs
- Improve based on usage

**Thank you for making democracy more accessible!** 🇺🇸