# Implementation Guide

This guide shows exactly where to add your Legistar-specific implementation details.

## Critical Implementation Points

### 1. API Authentication

**File**: `includes/class-glass-legistar-api.php`
**Method**: `Glass_Legistar_API::authenticate()`
**Line**: ~95

```php
private function authenticate() {
    // @TODO: IMPLEMENT ACTUAL LEGISTAR AUTHENTICATION HERE
    
    // Current placeholder uses OAuth2 client_credentials flow
    // Update with actual Legistar authentication mechanism
    
    // Possible authentication methods:
    // 1. OAuth2 with client credentials
    // 2. API key in headers
    // 3. Basic authentication
    // 4. Custom token exchange
    
    // Example OAuth2 implementation:
    $auth_url = $this->base_url . '/oauth/token'; // UPDATE THIS URL
    
    $response = wp_remote_post( $auth_url, [
        'body' => [
            'client_id'     => $this->client_id,
            'client_secret' => $this->client_secret,
            'grant_type'    => 'client_credentials', // UPDATE IF DIFFERENT
            // Add any other required parameters
        ],
    ] );
    
    // Parse response and extract access_token
    // Set $this->access_token and $this->token_expires
}
```

**What you need**:
- Actual Legistar authentication endpoint URL
- Required authentication parameters
- Token format and expiration handling

---

### 2. API Endpoints

**File**: `includes/class-glass-legistar-api.php`

#### Fetch Events Endpoint

**Method**: `fetch_events()`
**Line**: ~180

```php
public function fetch_events( $params = [] ) {
    // @TODO: UPDATE ENDPOINT PATH
    $endpoint = '/events'; // REPLACE WITH ACTUAL LEGISTAR PATH
    
    // @TODO: UPDATE QUERY PARAMETERS
    // Current parameters are placeholders
    $response = $this->request( $endpoint, [
        'query' => [
            'StartDate' => $params['start_date'], // VERIFY PARAMETER NAME
            'EndDate'   => $params['end_date'],   // VERIFY PARAMETER NAME
            'Top'       => $params['limit'],      // VERIFY PARAMETER NAME (pagination)
            'Skip'      => $params['offset'],     // VERIFY PARAMETER NAME (pagination)
            // Add any other required parameters
        ],
    ] );
}
```

**What you need**:
- Actual endpoint path for fetching events
- Correct parameter names (Legistar may use different conventions)
- Pagination method (Top/Skip, limit/offset, page numbers, etc.)
- Any required filters or additional parameters

#### Fetch Single Event

**Method**: `fetch_event()`
**Line**: ~210

```php
public function fetch_event( $event_id ) {
    // @TODO: UPDATE ENDPOINT PATH
    $endpoint = sprintf( '/events/%d', $event_id );
}
```

#### Fetch Attachments

**Method**: `fetch_event_attachments()`
**Line**: ~230

```php
public function fetch_event_attachments( $event_id ) {
    // @TODO: UPDATE ENDPOINT PATH
    $endpoint = sprintf( '/events/%d/attachments', $event_id );
}
```

#### Fetch Attendees

**Method**: `fetch_event_attendees()`
**Line**: ~250

```php
public function fetch_event_attendees( $event_id ) {
    // @TODO: UPDATE ENDPOINT PATH
    $endpoint = sprintf( '/events/%d/attendees', $event_id );
}
```

---

### 3. Event Normalization

**File**: `includes/class-glass-legistar-sync.php`
**Method**: `normalize_event()`
**Line**: ~165

```php
private function normalize_event( $raw_event ) {
    // @TODO: MAP ACTUAL LEGISTAR FIELDS TO GLASS CORE SCHEMA
    
    // This is the most important customization point.
    // You need to map Legistar's field names to Glass Core's expected format.
    
    // Example Legistar response might look like:
    // {
    //   "EventId": 12345,
    //   "EventBodyName": "City Council",
    //   "EventDate": "2025-02-15T00:00:00",
    //   "EventTime": "18:00:00",
    //   "EventLocation": "City Hall, Room 201",
    //   ...
    // }
    
    $normalized = [
        // REQUIRED FIELDS - Update with actual Legistar field names
        'source'         => 'legistar',
        'source_id'      => $raw_event['EventId'] ?? '',              // UPDATE KEY
        'title'          => $raw_event['EventBodyName'] ?? '',        // UPDATE KEY
        'description'    => $raw_event['EventAgendaFile'] ?? '',      // UPDATE KEY
        'event_date'     => $this->parse_date( $raw_event['EventDate'] ?? '' ),  // UPDATE KEY
        'event_time'     => $this->parse_time( $raw_event['EventTime'] ?? '' ),  // UPDATE KEY
        'location'       => $raw_event['EventLocation'] ?? '',        // UPDATE KEY
        'status'         => $this->normalize_status( $raw_event['EventAgendaStatusName'] ?? '' ), // UPDATE KEY
        
        // OPTIONAL FIELDS - Add based on available Legistar data
        'end_date'       => $this->parse_date( $raw_event['EventEndDate'] ?? '' ),     // UPDATE KEY
        'end_time'       => $this->parse_time( $raw_event['EventEndTime'] ?? '' ),     // UPDATE KEY
        'body_name'      => $raw_event['EventBodyName'] ?? '',        // UPDATE KEY
        'body_id'        => $raw_event['EventBodyId'] ?? '',          // UPDATE KEY
        'agenda_url'     => $raw_event['EventAgendaFile'] ?? '',      // UPDATE KEY
        'minutes_url'    => $raw_event['EventMinutesFile'] ?? '',     // UPDATE KEY
        'video_url'      => $raw_event['EventVideoPath'] ?? '',       // UPDATE KEY
        
        // Add any additional custom fields your implementation needs
        'meeting_type'   => $raw_event['EventType'] ?? '',            // EXAMPLE
        'committee'      => $raw_event['EventCommittee'] ?? '',       // EXAMPLE
        
        // Always include raw data for debugging and future reference
        'raw_data'       => $raw_event,
        'last_modified'  => $raw_event['EventLastModifiedUtc'] ?? current_time( 'mysql' ),
        'imported_at'    => current_time( 'mysql' ),
    ];
    
    return $normalized;
}
```

**What you need**:
- Complete list of fields in Legistar API response
- Mapping between Legistar fields and Glass Core schema
- Decision on which optional fields to include
- Date/time format from Legistar (update parse methods if needed)

---

### 4. Status Mapping

**File**: `includes/class-glass-legistar-sync.php`
**Method**: `normalize_status()`
**Line**: ~310

```php
private function normalize_status( $legistar_status ) {
    // @TODO: UPDATE STATUS MAPPING
    
    // Map Legistar status values to Glass Core status values.
    // Glass Core typically uses: published, draft, cancelled, postponed
    
    $status_map = [
        'Final'     => 'published',  // UPDATE THESE
        'Draft'     => 'draft',      // BASED ON ACTUAL
        'Canceled'  => 'cancelled',  // LEGISTAR STATUS
        'Cancelled' => 'cancelled',  // VALUES
        // Add more mappings as needed
    ];
    
    return $status_map[ $legistar_status ] ?? 'published';
}
```

**What you need**:
- List of all possible status values from Legistar
- Desired Glass Core status for each Legistar status

---

### 5. Date/Time Parsing

**File**: `includes/class-glass-legistar-sync.php`

If Legistar uses non-standard date formats, update these methods:

**Method**: `parse_date()` - Line ~285
**Method**: `parse_time()` - Line ~300

```php
private function parse_date( $date_string ) {
    // Current implementation uses strtotime()
    // Update if Legistar uses special date format
    
    // Example for ISO8601:
    // return date( 'Y-m-d', strtotime( $date_string ) );
    
    // Example for custom format:
    // $dt = DateTime::createFromFormat( 'n/j/Y', $date_string );
    // return $dt ? $dt->format( 'Y-m-d' ) : null;
}
```

---

## Testing Checklist

Once you've implemented the above:

### 1. Test API Connection

1. Configure credentials in admin
2. Click "Test Connection" button
3. Verify successful authentication
4. Check logs for any authentication errors

### 2. Test Event Fetching

```php
// Add to functions.php temporarily
add_action('init', function() {
    if (!isset($_GET['test_legistar'])) return;
    
    $connector = \GlassGov\LegistarConnector\Connector::get_instance();
    $api = $connector->get_api();
    
    try {
        $events = $api->fetch_events([
            'start_date' => date('Y-m-d'),
            'end_date' => date('Y-m-d', strtotime('+30 days')),
            'limit' => 5,
        ]);
        
        echo '<pre>';
        print_r($events);
        echo '</pre>';
    } catch (Exception $e) {
        echo 'Error: ' . $e->getMessage();
    }
    
    die();
});

// Visit: yoursite.com/?test_legistar
```

### 3. Test Event Normalization

```php
// Add to functions.php temporarily
add_action('init', function() {
    if (!isset($_GET['test_normalize'])) return;
    
    // Use sample Legistar event data
    $sample_event = [ /* paste actual Legistar response here */ ];
    
    $connector = \GlassGov\LegistarConnector\Connector::get_instance();
    $sync = $connector->get_sync();
    
    // Use reflection to access private method (for testing only)
    $reflection = new ReflectionClass($sync);
    $method = $reflection->getMethod('normalize_event');
    $method->setAccessible(true);
    
    $normalized = $method->invoke($sync, $sample_event);
    
    echo '<pre>';
    print_r($normalized);
    echo '</pre>';
    
    die();
});
```

### 4. Test Full Sync

1. Enable sync in admin settings
2. Set days to fetch = 7 (small test)
3. Click "Run Sync Now"
4. Check sync results
5. Verify events appear in Glass Core
6. Check logs for any errors

### 5. Test Scheduled Sync

1. Enable automatic sync
2. Set interval to hourly
3. Wait for cron to run (or trigger manually with WP-CLI)
4. Verify events are syncing on schedule

```bash
# Trigger cron manually
wp cron event run glc_sync_events
```

---

## Common Issues and Solutions

### Authentication Fails

**Problem**: 401 or 403 errors
**Solution**: 
- Verify credentials are correct
- Check if API endpoint URL is correct
- Ensure authentication method matches Legistar's requirements
- Check if IP whitelisting is required

### Empty Response

**Problem**: API returns empty array
**Solution**:
- Verify date range includes events
- Check query parameters are correct
- Test endpoint directly with cURL/Postman
- Verify pagination parameters

### Events Not Storing

**Problem**: Events fetch but don't appear in Glass Core
**Solution**:
- Check if Glass Core storage is available (not a stub)
- Verify normalized data matches Glass Core schema
- Check for validation errors in logs
- Ensure source_id is unique and valid

### Date/Time Parsing Fails

**Problem**: Dates are null or incorrect
**Solution**:
- Print raw date strings to see format
- Update parse_date() and parse_time() methods
- Handle timezone differences if needed
- Verify Legistar's date format

---

## Getting Help

1. **Check logs first**: `wp-content/uploads/library-core/logs/`
2. **Enable debug mode**: Add to `wp-config.php`:
   ```php
   define('WP_DEBUG', true);
   define('WP_DEBUG_LOG', true);
   ```
3. **Test endpoints manually**: Use cURL or Postman to verify Legistar API
4. **Review Glass Core documentation**: For event schema and storage requirements

---

## Next Steps After Implementation

1. Test with production credentials
2. Configure automatic sync schedule
3. Monitor sync performance and errors
4. Implement attachment syncing if needed
5. Implement attendee syncing if needed
6. Add custom filters for your specific needs
7. Create shortcodes or display templates
8. Document any customizations made
