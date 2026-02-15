# Legistar Event Sync - Installation & Setup Guide

## 📦 Installation

### Requirements Check

Before installing, verify your server meets these requirements:

- **WordPress:** 5.8 or higher
- **PHP:** 7.4 or higher  
- **MySQL:** 5.6 or higher
- **Memory Limit:** 256MB recommended
- **Required Plugin:** The Events Calendar (free version)

### Step 1: Install The Events Calendar

1. Go to **Plugins** → **Add New**
2. Search for "The Events Calendar"
3. Click **Install Now** on the official plugin by The Events Team
4. Click **Activate**

### Step 2: Install Legistar Event Sync

**Option A: Upload via WordPress Admin**

1. Download the `legistar-event-sync.zip` file
2. Go to **Plugins** → **Add New** → **Upload Plugin**
3. Click **Choose File** and select the zip file
4. Click **Install Now**
5. Click **Activate Plugin**

**Option B: Manual Upload via FTP**

1. Extract the `legistar-event-sync.zip` file
2. Upload the `legistar-event-sync` folder to `/wp-content/plugins/`
3. Go to **Plugins** in WordPress admin
4. Find "Legistar Event Sync" and click **Activate**

### Step 3: Initial Configuration

1. Go to **Legistar Sync** → **Settings**
2. Review the default settings:
   - API URL: Pre-configured (no changes needed)
   - Jurisdictions: Both Madison and Dane County enabled
   - Sync Frequency: Daily (recommended)
   - Days Forward: 90 days
   - Days Back: 0 days (future events only)

3. Click **Test Connection** to verify API connectivity
   - You should see "✅ Connection successful!" with event count

4. Click **Save Settings**

### Step 4: Initial Sync

1. Click the **Run Sync Now** button
2. Wait for the sync to complete (may take 1-2 minutes)
3. You'll see a success message with sync statistics

### Step 5: Verify Installation

1. Go to **Events** in WordPress admin
2. You should see Legistar events listed
3. Check a few events to verify:
   - Correct dates and times
   - Proper timezone (CST/CDT)
   - Venue information
   - Agenda/minutes links

---

## ⚙️ WordPress Settings

### Timezone Configuration

**Critical:** Set your WordPress timezone correctly:

1. Go to **Settings** → **General**
2. Set **Timezone** to "Chicago" or "America/Chicago"
3. Click **Save Changes**

Wrong timezone = events display at incorrect times!

### Permalink Structure

For best event URLs:

1. Go to **Settings** → **Permalinks**
2. Select **Post name** or **Custom Structure**
3. Click **Save Changes**

### WP_DEBUG (Optional but Recommended)

Enable debug logging for troubleshooting:

1. Edit `wp-config.php` via FTP/File Manager
2. Find the line: `define('WP_DEBUG', false);`
3. Change to: `define('WP_DEBUG', true);`
4. Save the file

This enables detailed logging visible in **Debug & Repair** page.

---

## 🎨 Display Events on Your Site

### Method 1: Default Calendar Views

Events automatically appear in The Events Calendar's built-in views:

- **Month View:** `/events/`
- **List View:** `/events/list/`
- **Single Event:** `/event/event-name/`

Just add links to these pages in your navigation!

### Method 2: Shortcode

Display events anywhere on your site:

**Basic shortcode** (shows 10 upcoming events):
```
[legistar_events]
```

**Madison only:**
```
[legistar_events jurisdiction="madison"]
```

**Grid layout:**
```
[legistar_events layout="grid" limit="12"]
```

**With filters:**
```
[legistar_events show_filters="true"]
```

### Creating an Events Page

1. Go to **Pages** → **Add New**
2. Title: "Government Meetings" (or whatever you prefer)
3. Add the shortcode in a Shortcode block:
   ```
   [legistar_events jurisdiction="both" limit="20"]
   ```
4. Publish the page
5. Add to your main navigation

---

## 🔧 Common Setup Tasks

### Exclude from Search Engines (Development)

While testing on a staging site:

1. Go to **Settings** → **Reading**
2. Check **Discourage search engines from indexing this site**
3. Click **Save Changes**

**Remember to uncheck this when going live!**

### Set Up Automatic Backups

Before syncing runs automatically, ensure you have backups:

1. Install a backup plugin (UpdraftPlus, BackupBuddy, etc.)
2. Schedule daily backups
3. Include database in backups

### Email Notifications

Get notified when sync runs:

Set up using a monitoring plugin or add to `functions.php`:

```php
add_action('legistar_sync_after_sync', function($results) {
    wp_mail(
        get_option('admin_email'),
        'Legistar Sync Completed',
        sprintf('Synced %d events', $results['total'] ?? 0)
    );
});
```

---

## 🚨 Troubleshooting Setup

### "The Events Calendar is not active"

**Solution:**
1. Go to **Plugins**
2. Verify "The Events Calendar" is installed AND activated
3. Try deactivating and reactivating both plugins

### "API Connection Failed"

**Solution:**
1. Check your server can make external HTTP requests
2. Contact your host if you see firewall errors
3. Try the **Test Connection** button again
4. Check **Debug & Repair** page for detailed error

### "Events not appearing"

**Solution:**
1. Go to **Legistar Sync** → **Debug & Repair**
2. Click **Repair All Legistar Events**
3. Go to **Events** → **Settings** in TEC
4. Click **Save Settings** (regenerates TEC data)
5. Clear site cache if using caching plugin

### Wrong Times Showing

**Solution:**
1. **Settings** → **General** → Set timezone to Chicago
2. **Debug & Repair** → **Repair All Legistar Events**
3. Wait 1-2 minutes for repair to complete

### Memory Limit Errors

**Solution:**
Add to `wp-config.php` (before "That's all, stop editing"):
```php
define('WP_MEMORY_LIMIT', '256M');
```

### Sync Takes Too Long

**Solution:**
1. **Legistar Sync** → **Settings**
2. Reduce **Days Forward** to 30 or 60
3. Set **Days Back** to 0
4. This syncs fewer events but faster

---

## ✅ Post-Installation Checklist

- [ ] The Events Calendar installed and activated
- [ ] Legistar Event Sync installed and activated
- [ ] WordPress timezone set to Chicago
- [ ] API connection tested successfully
- [ ] Initial sync completed
- [ ] Events visible in WordPress admin
- [ ] Events display correctly on frontend
- [ ] Shortcode tested (if using)
- [ ] Automatic sync scheduled (check Dashboard)
- [ ] WP_DEBUG enabled (optional)
- [ ] Backup plugin configured
- [ ] Site added to navigation

---

## 🎉 You're All Set!

Your site is now automatically syncing government meetings from Legistar!

**Next Steps:**
- Monitor the **Dashboard** for sync status
- Check **Debug & Repair** if issues arise
- Customize display with shortcode attributes
- Add events to your navigation menu

**Need Help?**
- Check the full **README** for advanced features
- Review **Debug & Repair** page for diagnostics
- Enable WP_DEBUG for detailed logs

---

## 🔄 Staying Updated

### Update Plugin

When updates are available:

1. **Backup your site first!**
2. Go to **Plugins**
3. Click **Update** next to Legistar Event Sync
4. After update, go to **Debug & Repair**
5. Click **Repair All Legistar Events** to fix any issues

### Update The Events Calendar

1. **Backup your site first!**
2. Go to **Plugins** 
3. Update The Events Calendar
4. Go to **Events** → **Settings**
5. Click **Save Settings**
6. Run **Repair All Legistar Events** if needed

---

**Installation complete! Your community now has automated access to local government meetings.** 🏛️