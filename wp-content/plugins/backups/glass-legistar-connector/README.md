# Glass Legistar Connector

WordPress plugin that connects Legistar Calendar Suite to Glass Core (Library Core) for event synchronization and display.

## Overview

This plugin fetches events from Legistar's REST API, normalizes them to Glass Core's event format, and stores them for display and integration with other Glass Government modules.

## Requirements

- WordPress 6.0+
- PHP 7.4+
- **Glass Core (Library Core) plugin** - REQUIRED dependency
- Legistar API credentials (Client ID and Secret)

## Installation

1. Install and activate **Glass Core (Library Core)** plugin first
2. Upload `glass-legistar-connector` folder to `/wp-content/plugins/`
3. Activate the plugin through WordPress admin
4. Navigate to **Library Core → Legistar** to configure

## File Structure

```
glass-legistar-connector/
├── glass-legistar-connector.php       # Main plugin file
├── uninstall.php                      # Cleanup on uninstall
├── includes/
│   ├── class-glass-legistar-connector.php  # Main coordinator class
│   ├── class-glass-legistar-api.php        # API handler
│   └── class-glass-legistar-sync.php       # Sync/normalization logic
├── admin/
│   └── class-glass-legistar-admin.php      # Admin interface
├── assets/
│   └── admin.css                           # Admin styles (create if needed)
└── languages/
    └── (translation files)
```

## Configuration

### 1. API Credentials

Navigate to **Library Core → Legistar → Settings**

Configure:
- **API Base URL**: Your Legistar API endpoint (e.g., `https://webapi.legistar.com/v1/CLIENT`)
- **Client ID**: API client ID from Legistar
- **Client Secret**: API client secret from Legistar

### 2. Sync Settings

- **Enable Automatic Sync**: Toggle scheduled syncs
- **Sync Interval**: How often to sync (hourly, twice daily, daily)
- **Days to Fetch**: Number of days in the future to fetch events

### 3. Test Connection

Use the "Test Connection" button to verify your API credentials work.

## Usage

### Automatic Sync

When enabled, events sync automatically on the configured schedule using WordPress cron.

### Manual Sync

Navigate to **Library Core → Legistar → Sync Status** and click "Run Sync Now"

### REST API Endpoints

**Trigger Manual Sync** (requires `manage_options`)
```
POST /wp-json/glass-legistar/v1/sync
```

**Get Sync Status**
```
GET /wp-json/glass-legistar/v1/status
```

### Programmatic Access

```php
// Get connector instance
$connector = \GlassGov\LegistarConnector\Connector::get_instance();

// Trigger sync programmatically
$result = $connector->trigger_sync([
    'days' => 90,
    'fetch_attachments' => false,
    'fetch_attendees' => false,
]);

// Access API handler
$api = $connector->get_api();
$events = $api->fetch_events([
    'start_date' => '2025-01-01',
    'end_date' => '2025-12-31',
]);

// Access sync handler
$sync = $connector->get_sync();
$stats = $sync->get_sync_stats();
```

## Hooks and Filters

### Actions

**After connector initialization**
```php
add_action('glc_connector_initialized', function($connector) {
    // Your code
});
```

**After sync completes**
```php
add_action('glc_sync_completed', function($results) {
    // Results contain: fetched, stored, errors, duration
});
```

**When sync fails**
```php
add_action('glc_sync_failed', function($exception) {
    // Handle sync failure
});
```

**After event created**
```php
add_action('glc_event_created', function($event_id, $normalized, $raw) {
    // Process newly created event
}, 10, 3);
```

**After event updated**
```php
add_action('glc_event_updated', function($event_id, $normalized, $raw) {
    // Process updated event
}, 10, 3);
```

**After attachments synced**
```php
add_action('glc_attachments_synced', function($event_id, $attachments) {
    // Process attachments
}, 10, 2);
```

**After attendees synced**
```php
add_action('glc_attendees_synced', function($event_id, $attendees) {
    // Process attendees
}, 10, 2);
```

### Filters

**Modify raw API response**
```php
add_filter('glc_api_events_response', function($response, $params) {
    // Modify API response before processing
    return $response;
}, 10, 2);
```

**Modify normalized event before storage**
```php
add_filter('glc_normalize_event', function($normalized, $raw_event) {
    // Add custom fields or modify data
    $normalized['custom_field'] = 'custom_value';
    return $normalized;
}, 10, 2);
```

**Skip event storage conditionally**
```php
add_filter('glc_before_store_event', function($normalized, $raw) {
    // Return false to skip storing this event
    if ($normalized['status'] === 'cancelled') {
        return false;
    }
    return $normalized;
}, 10, 2);
```

## Customization Points

### API Authentication

The API class has a placeholder authentication method. Update `Glass_Legistar_API::authenticate()` with actual Legistar OAuth flow.

**File**: `includes/class-glass-legistar-api.php`
**Method**: `authenticate()`

### Event Normalization

Map Legistar fields to Glass Core schema in the normalization method.

**File**: `includes/class-glass-legistar-sync.php`
**Method**: `normalize_event()`

Example:
```php
private function normalize_event($raw_event) {
    return [
        'source' => 'legistar',
        'source_id' => $raw_event['EventId'],
        'title' => $raw_event['EventBodyName'],
        // Map additional fields based on actual Legistar response
    ];
}
```

### Status Mapping

Define how Legistar status values map to Glass Core statuses.

**File**: `includes/class-glass-legistar-sync.php`
**Method**: `normalize_status()`

### API Endpoints

Update API endpoint paths based on actual Legistar documentation.

**File**: `includes/class-glass-legistar-api.php`
**Methods**: `fetch_events()`, `fetch_event()`, `fetch_event_attachments()`, `fetch_event_attendees()`

## TODO: Implementation Checklist

### High Priority

- [ ] **Implement actual Legistar OAuth authentication** in `class-glass-legistar-api.php`
- [ ] **Map Legistar API fields** to Glass Core schema in `class-glass-legistar-sync.php`
- [ ] **Update API endpoints** with actual Legistar paths
- [ ] **Test with real Legistar credentials** and verify data flow

### Medium Priority

- [ ] Implement attachment fetching and storage
- [ ] Implement attendee fetching and storage
- [ ] Add error recovery for partial sync failures
- [ ] Add bulk delete/cleanup for old events
- [ ] Create admin CSS file for styling

### Low Priority

- [ ] Add detailed logging dashboard
- [ ] Add event preview before storing
- [ ] Add selective sync by event type or body
- [ ] Add webhook support for real-time updates
- [ ] Add data transformation presets for common Legistar configs

## Logging

The plugin logs all operations using Glass Core's logger if available.

View logs:
- Glass Core admin interface
- Log files in `wp-content/uploads/library-core/logs/`
- Categories: `glass-legistar`, `glass-legistar-api`, `glass-legistar-sync`

## Troubleshooting

### Sync Not Running

1. Check if automatic sync is enabled in settings
2. Verify WP Cron is working: `wp cron event list` (WP-CLI)
3. Check Glass Core dependency is active
4. Review logs for errors

### API Connection Fails

1. Verify API credentials are correct
2. Test connection using admin interface
3. Check if Legistar API endpoint is accessible from server
4. Review firewall/security settings

### Events Not Appearing

1. Check if Glass Core storage is available (not a stub)
2. Verify event normalization is producing valid data
3. Check for errors in sync logs
4. Verify date range includes events

### Performance Issues

1. Reduce `days_to_fetch` setting
2. Increase sync interval
3. Implement pagination for large event sets
4. Add caching layer for API responses

## Security

- API credentials stored in WordPress options (encrypted recommended)
- All admin pages require `manage_options` capability
- REST endpoints use WordPress nonce verification
- All input sanitized, all output escaped
- No direct file access allowed

## Support

For issues related to:
- **Plugin functionality**: Check logs and enable debugging
- **Glass Core integration**: Refer to Glass Core documentation
- **Legistar API**: Consult Legistar API documentation

## License

GPL v2 or later

## Credits

Developed by Glass Government for civic transparency and accessibility.
