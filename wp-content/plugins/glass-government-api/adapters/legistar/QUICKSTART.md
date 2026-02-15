# Glass Legistar Connector - Quick Start

## Installation

1. **Prerequisites**
   - Install and activate **Glass Core (Library Core)** plugin first
   - Obtain Legistar API credentials (Client ID and Secret)

2. **Upload Plugin**
   ```bash
   # Upload the entire glass-legistar-connector folder to:
   /wp-content/plugins/glass-legistar-connector/
   ```

3. **Activate**
   - Go to WordPress Admin → Plugins
   - Activate "Glass Legistar Connector"

## Initial Configuration

### Step 1: Configure API Credentials

Navigate to: **Library Core → Legistar → Settings**

Fill in:
- **API Base URL**: `https://webapi.legistar.com/v1/YOURCLIENT`
- **Client ID**: Your Legistar API client ID
- **Client Secret**: Your Legistar API client secret

Click **Save Changes**

### Step 2: Test Connection

Click the **Test Connection** button on the settings page.

You should see: ✅ "Successfully connected to Legistar API"

If connection fails, check:
- Credentials are correct
- API endpoint URL is correct
- Server can reach Legistar API (no firewall blocking)

### Step 3: Configure Sync Settings

On the same settings page:

- **Enable Automatic Sync**: ✓ Check this box
- **Sync Interval**: Choose "Hourly" (or your preference)
- **Days to Fetch**: Enter `90` (fetch 90 days of future events)

Click **Save Changes**

### Step 4: Run First Sync

Navigate to: **Library Core → Legistar → Sync Status**

Click **Run Sync Now**

Watch the sync complete. You should see:
- Events Fetched: [number]
- Events Stored: [number]
- Errors: 0

## Before Production Use

⚠️ **IMPORTANT**: This plugin is a scaffold with placeholders.

You MUST complete these implementation steps (see IMPLEMENTATION.md):

1. **Implement actual Legistar authentication**
   - File: `includes/class-glass-legistar-api.php`
   - Method: `authenticate()`
   - Update with real Legistar OAuth flow

2. **Map Legistar API fields**
   - File: `includes/class-glass-legistar-sync.php`
   - Method: `normalize_event()`
   - Map actual Legistar field names to Glass Core schema

3. **Update API endpoints**
   - File: `includes/class-glass-legistar-api.php`
   - Methods: `fetch_events()`, `fetch_event()`, etc.
   - Replace placeholder paths with actual Legistar endpoints

4. **Test with real data**
   - Run test sync with small date range
   - Verify events appear correctly in Glass Core
   - Check logs for any errors

## File Structure

```
glass-legistar-connector/
├── glass-legistar-connector.php          # Main plugin file
├── uninstall.php                          # Cleanup on uninstall
├── README.md                              # Full documentation
├── IMPLEMENTATION.md                      # Implementation guide
├── includes/
│   ├── class-glass-legistar-connector.php   # Main coordinator
│   ├── class-glass-legistar-api.php         # API handler
│   └── class-glass-legistar-sync.php        # Sync logic
├── admin/
│   └── class-glass-legistar-admin.php       # Admin interface
└── assets/
    └── admin.css                            # Admin styles
```

## Next Steps

1. Read **IMPLEMENTATION.md** for detailed implementation instructions
2. Update authentication and field mappings
3. Test thoroughly with development credentials
4. Configure production settings
5. Enable automatic sync
6. Monitor sync logs

## Troubleshooting

**Plugin won't activate**
- Check if Glass Core is installed and active
- Check PHP version is 7.4+

**Can't see menu**
- Make sure you're logged in as admin
- Glass Core must be active

**Sync fails**
- Check credentials are correct
- Review logs at: `wp-content/uploads/library-core/logs/`
- Enable WP_DEBUG to see detailed errors

**Events don't appear**
- Verify Glass Core storage is available
- Check field mappings are correct
- Review sync logs for errors

## Support

- Check logs first: `wp-content/uploads/library-core/logs/`
- Review IMPLEMENTATION.md for common issues
- Enable debug mode for detailed error messages

## Security Note

API credentials are stored in WordPress options table. For production:
- Use environment variables or secret manager
- Restrict wp-admin access
- Use HTTPS only
- Keep WordPress and plugins updated
