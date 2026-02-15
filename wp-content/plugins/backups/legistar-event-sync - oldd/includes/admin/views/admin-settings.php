<?php
/**
 * Admin Settings View
 *
 * @package Legistar_Sync
 * @var array $settings Current settings
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>

<div class="wrap legistar-sync-settings">
    <h1>
        <span class="dashicons dashicons-admin-settings"></span>
        <?php esc_html_e( 'Legistar Sync Settings', 'legistar-sync' ); ?>
    </h1>
    
    <form method="post" action="" id="legistar-settings-form">
        <?php wp_nonce_field( 'legistar_settings_action' ); ?>
        <input type="hidden" name="legistar_save_settings" value="1">
        
        <!-- API Configuration -->
        <div class="legistar-card">
            <h2><?php esc_html_e( 'API Configuration', 'legistar-sync' ); ?></h2>
            
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row">
                            <label for="api_base_url">
                                <?php esc_html_e( 'API Base URL', 'legistar-sync' ); ?>
                            </label>
                        </th>
                        <td>
                            <input type="url" 
                                   id="api_base_url" 
                                   name="api_base_url" 
                                   value="<?php echo esc_attr( $settings['api_base_url'] ); ?>" 
                                   class="regular-text"
                                   required
                                   aria-describedby="api-url-description">
                            <p class="description" id="api-url-description">
                                <?php esc_html_e( 'The base URL for the Legistar API endpoint.', 'legistar-sync' ); ?>
                            </p>
                            
                            <p>
                                <button type="button" 
                                        class="button button-secondary" 
                                        onclick="testAPIConnection()"
                                        aria-label="<?php esc_attr_e( 'Test API connection to verify URL is correct', 'legistar-sync' ); ?>">
                                    🔌 <?php esc_html_e( 'Test Connection', 'legistar-sync' ); ?>
                                </button>
                                <span id="api-test-result" role="status" aria-live="polite"></span>
                            </p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        
        <!-- Jurisdictions -->
        <div class="legistar-card">
            <h2><?php esc_html_e( 'Jurisdictions', 'legistar-sync' ); ?></h2>
            <p><?php esc_html_e( 'Select which jurisdictions to sync events from:', 'legistar-sync' ); ?></p>
            
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row">
                            <?php esc_html_e( 'Enabled Jurisdictions', 'legistar-sync' ); ?>
                        </th>
                        <td>
                            <fieldset>
                                <legend class="screen-reader-text">
                                    <?php esc_html_e( 'Select jurisdictions to sync', 'legistar-sync' ); ?>
                                </legend>
                                
                                <label>
                                    <input type="checkbox" 
                                           name="enabled_jurisdictions[]" 
                                           value="madison"
                                           <?php checked( in_array( 'madison', $settings['enabled_jurisdictions'] ) ); ?>>
                                    <?php esc_html_e( 'City of Madison', 'legistar-sync' ); ?>
                                </label>
                                <br>
                                
                                <label>
                                    <input type="checkbox" 
                                           name="enabled_jurisdictions[]" 
                                           value="dane"
                                           <?php checked( in_array( 'dane', $settings['enabled_jurisdictions'] ) ); ?>>
                                    <?php esc_html_e( 'Dane County', 'legistar-sync' ); ?>
                                </label>
                                
                                <p class="description">
                                    <?php esc_html_e( 'At least one jurisdiction must be enabled.', 'legistar-sync' ); ?>
                                </p>
                            </fieldset>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        
        <!-- Sync Schedule -->
        <div class="legistar-card">
            <h2><?php esc_html_e( 'Sync Schedule', 'legistar-sync' ); ?></h2>
            
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row">
                            <label for="auto_sync_enabled">
                                <?php esc_html_e( 'Automatic Sync', 'legistar-sync' ); ?>
                            </label>
                        </th>
                        <td>
                            <label>
                                <input type="checkbox" 
                                       id="auto_sync_enabled" 
                                       name="auto_sync_enabled" 
                                       value="1"
                                       <?php checked( $settings['auto_sync_enabled'] ); ?>
                                       onchange="toggleSyncSchedule(this.checked)">
                                <?php esc_html_e( 'Enable automatic syncing', 'legistar-sync' ); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e( 'When enabled, events will sync automatically on the schedule below.', 'legistar-sync' ); ?>
                            </p>
                        </td>
                    </tr>
                    
                    <tr id="sync-frequency-row">
                        <th scope="row">
                            <label for="sync_frequency">
                                <?php esc_html_e( 'Sync Frequency', 'legistar-sync' ); ?>
                            </label>
                        </th>
                        <td>
                            <select id="sync_frequency" 
                                    name="sync_frequency"
                                    <?php disabled( ! $settings['auto_sync_enabled'] ); ?>
                                    aria-describedby="sync-frequency-description">
                                <option value="hourly" <?php selected( $settings['sync_frequency'], 'hourly' ); ?>>
                                    <?php esc_html_e( 'Hourly', 'legistar-sync' ); ?>
                                </option>
                                <option value="twicedaily" <?php selected( $settings['sync_frequency'], 'twicedaily' ); ?>>
                                    <?php esc_html_e( 'Twice Daily', 'legistar-sync' ); ?>
                                </option>
                                <option value="daily" <?php selected( $settings['sync_frequency'], 'daily' ); ?>>
                                    <?php esc_html_e( 'Daily (Recommended)', 'legistar-sync' ); ?>
                                </option>
                            </select>
                            <p class="description" id="sync-frequency-description">
                                <?php esc_html_e( 'How often to automatically sync events.', 'legistar-sync' ); ?>
                            </p>
                            
                            <?php
                            $next_sync = wp_next_scheduled( 'legistar_daily_sync' );
                            if ( $next_sync ) :
                            ?>
                                <p class="legistar-next-sync">
                                    <strong><?php esc_html_e( 'Next scheduled sync:', 'legistar-sync' ); ?></strong>
                                    <?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next_sync ) ); ?>
                                    <span class="description">
                                        (<?php echo esc_html( human_time_diff( $next_sync ) ); ?>)
                                    </span>
                                </p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="days_forward">
                                <?php esc_html_e( 'Days Forward', 'legistar-sync' ); ?>
                            </label>
                        </th>
                        <td>
                            <input type="number" 
                                   id="days_forward" 
                                   name="days_forward" 
                                   value="<?php echo esc_attr( $settings['days_forward'] ); ?>" 
                                   min="1" 
                                   max="365" 
                                   step="1"
                                   class="small-text"
                                   required
                                   aria-describedby="days-forward-description">
                            <?php esc_html_e( 'days', 'legistar-sync' ); ?>
                            <p class="description" id="days-forward-description">
                                <?php esc_html_e( 'How many days into the future to sync events. Recommended: 90 days.', 'legistar-sync' ); ?>
                            </p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="days_back">
                                <?php esc_html_e( 'Days Back', 'legistar-sync' ); ?>
                            </label>
                        </th>
                        <td>
                            <input type="number" 
                                   id="days_back" 
                                   name="days_back" 
                                   value="<?php echo esc_attr( $settings['days_back'] ); ?>" 
                                   min="0" 
                                   max="365" 
                                   step="1"
                                   class="small-text"
                                   aria-describedby="days-back-description">
                            <?php esc_html_e( 'days', 'legistar-sync' ); ?>
                            <p class="description" id="days-back-description">
                                <?php esc_html_e( 'How many days in the past to sync events. Set to 0 to only sync future events.', 'legistar-sync' ); ?>
                            </p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        
        <!-- Event Management -->
        <div class="legistar-card">
            <h2><?php esc_html_e( 'Event Management', 'legistar-sync' ); ?></h2>
            
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row">
                            <label for="skip_canceled">
                                <?php esc_html_e( 'Canceled Events', 'legistar-sync' ); ?>
                            </label>
                        </th>
                        <td>
                            <label>
                                <input type="checkbox" 
                                       id="skip_canceled" 
                                       name="skip_canceled" 
                                       value="1"
                                       <?php checked( $settings['skip_canceled'] ?? true ); ?>>
                                <?php esc_html_e( 'Skip canceled events', 'legistar-sync' ); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e( 'When enabled, canceled events will not be synced.', 'legistar-sync' ); ?>
                            </p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="default_event_duration">
                                <?php esc_html_e( 'Default Duration', 'legistar-sync' ); ?>
                            </label>
                        </th>
                        <td>
                            <input type="number" 
                                   id="default_event_duration" 
                                   name="default_event_duration" 
                                   value="<?php echo esc_attr( $settings['default_event_duration'] ?? 2 ); ?>" 
                                   min="0.5" 
                                   max="12" 
                                   step="0.5"
                                   class="small-text"
                                   aria-describedby="duration-description">
                            <?php esc_html_e( 'hours', 'legistar-sync' ); ?>
                            <p class="description" id="duration-description">
                                <?php esc_html_e( 'Default duration for events when end time is not specified.', 'legistar-sync' ); ?>
                            </p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        
        <!-- Advanced Options -->
        <div class="legistar-card">
            <h2><?php esc_html_e( 'Advanced Options', 'legistar-sync' ); ?></h2>
            
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row">
                            <label for="enable_debug_logging">
                                <?php esc_html_e( 'Debug Logging', 'legistar-sync' ); ?>
                            </label>
                        </th>
                        <td>
                            <label>
                                <input type="checkbox" 
                                       id="enable_debug_logging" 
                                       name="enable_debug_logging" 
                                       value="1"
                                       <?php checked( $settings['enable_debug_logging'] ?? true ); ?>>
                                <?php esc_html_e( 'Enable detailed debug logging', 'legistar-sync' ); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e( 'Requires WP_DEBUG to be enabled in wp-config.php. Logs are stored in the database and can be viewed on the Debug & Repair page.', 'legistar-sync' ); ?>
                            </p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="clear_cache_on_sync">
                                <?php esc_html_e( 'Clear Cache', 'legistar-sync' ); ?>
                            </label>
                        </th>
                        <td>
                            <label>
                                <input type="checkbox" 
                                       id="clear_cache_on_sync" 
                                       name="clear_cache_on_sync" 
                                       value="1"
                                       <?php checked( $settings['clear_cache_on_sync'] ?? true ); ?>>
                                <?php esc_html_e( 'Clear TEC cache after each sync', 'legistar-sync' ); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e( 'Ensures events appear immediately in calendar views. Recommended: enabled.', 'legistar-sync' ); ?>
                            </p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        
        <!-- Save Button -->
        <p class="submit">
            <button type="submit" class="button button-primary button-large">
                💾 <?php esc_html_e( 'Save Settings', 'legistar-sync' ); ?>
            </button>
            
            <button type="button" 
                    class="button button-secondary" 
                    onclick="resetToDefaults()"
                    aria-label="<?php esc_attr_e( 'Reset all settings to default values', 'legistar-sync' ); ?>">
                🔄 <?php esc_html_e( 'Reset to Defaults', 'legistar-sync' ); ?>
            </button>
        </p>
    </form>
    
    <!-- Quick Actions -->
    <div class="legistar-card">
        <h2><?php esc_html_e( 'Quick Actions', 'legistar-sync' ); ?></h2>
        
        <p>
            <button type="button" 
                    class="button button-secondary" 
                    onclick="triggerManualSync()">
                🚀 <?php esc_html_e( 'Run Sync Now', 'legistar-sync' ); ?>
            </button>
            
            <button type="button" 
                    class="button button-secondary" 
                    onclick="clearAllCaches()">
                🗑️ <?php esc_html_e( 'Clear All Caches', 'legistar-sync' ); ?>
            </button>
            
            <button type="button" 
                    class="button button-secondary" 
                    onclick="verifyConfiguration()">
                ✓ <?php esc_html_e( 'Verify Configuration', 'legistar-sync' ); ?>
            </button>
        </p>
        
        <div id="quick-action-results" class="hidden" role="status" aria-live="polite"></div>
    </div>
</div>

<style>
.legistar-sync-settings .legistar-card {
    background: #fff;
    padding: 20px;
    border: 1px solid #ccd0d4;
    margin: 20px 0;
    border-radius: 4px;
    box-shadow: 0 1px 1px rgba(0,0,0,.04);
}

.legistar-sync-settings .legistar-card h2 {
    margin-top: 0;
    border-bottom: 1px solid #eee;
    padding-bottom: 10px;
}

.legistar-sync-settings .form-table th {
    font-weight: 600;
    padding: 20px 10px 20px 0;
}

.legistar-sync-settings .form-table td {
    padding: 15px 10px;
}

.legistar-sync-settings fieldset label {
    display: block;
    margin: 8px 0;
}

.legistar-next-sync {
    margin-top: 10px;
    padding: 10px;
    background: #f0f0f0;
    border-left: 4px solid #2271b1;
}

#api-test-result {
    margin-left: 10px;
}

#api-test-result.success {
    color: #46b450;
    font-weight: 600;
}

#api-test-result.error {
    color: #d63638;
    font-weight: 600;
}

@media screen and (max-width: 782px) {
    .legistar-sync-settings .form-table th,
    .legistar-sync-settings .form-table td {
        display: block;
        width: 100%;
        padding: 10px 0;
    }
    
    .legistar-sync-settings .form-table th {
        border-bottom: none;
    }
}
</style>

<script>
function toggleSyncSchedule(enabled) {
    const row = document.getElementById('sync-frequency-row');
    const select = document.getElementById('sync_frequency');
    
    if (enabled) {
        row.style.opacity = '1';
        select.disabled = false;
    } else {
        row.style.opacity = '0.5';
        select.disabled = true;
    }
}

function testAPIConnection() {
    const url = document.getElementById('api_base_url').value;
    const resultSpan = document.getElementById('api-test-result');
    
    if (!url) {
        resultSpan.textContent = '<?php esc_html_e( 'Please enter an API URL', 'legistar-sync' ); ?>';
        resultSpan.className = 'error';
        return;
    }
    
    resultSpan.textContent = '<?php esc_html_e( 'Testing...', 'legistar-sync' ); ?>';
    resultSpan.className = '';
    
    jQuery.post(ajaxurl, {
        action: 'legistar_test_api',
        jurisdiction: 'madison',
        nonce: legistarSync.nonces.test_api
    }, function(response) {
        if (response.success) {
            resultSpan.textContent = '✅ ' + '<?php esc_html_e( 'Connection successful!', 'legistar-sync' ); ?>' + 
                                     ' (' + response.data.count + ' events)';
            resultSpan.className = 'success';
        } else {
            resultSpan.textContent = '❌ ' + (response.data?.error || '<?php esc_html_e( 'Connection failed', 'legistar-sync' ); ?>');
            resultSpan.className = 'error';
        }
    }).fail(function() {
        resultSpan.textContent = '❌ <?php esc_html_e( 'Request failed', 'legistar-sync' ); ?>';
        resultSpan.className = 'error';
    });
}

function resetToDefaults() {
    if (!confirm('<?php esc_html_e( 'Reset all settings to default values?', 'legistar-sync' ); ?>')) {
        return;
    }
    
    document.getElementById('api_base_url').value = 'https://legistar.glassgovernment.org/events/';
    document.getElementById('sync_frequency').value = 'daily';
    document.getElementById('days_forward').value = '90';
    document.getElementById('days_back').value = '0';
    document.getElementById('auto_sync_enabled').checked = true;
    document.getElementById('skip_canceled').checked = true;
    document.getElementById('default_event_duration').value = '2';
    document.getElementById('enable_debug_logging').checked = true;
    document.getElementById('clear_cache_on_sync').checked = true;
    
    // Check all jurisdictions
    document.querySelectorAll('input[name="enabled_jurisdictions[]"]').forEach(function(checkbox) {
        checkbox.checked = true;
    });
    
    toggleSyncSchedule(true);
}

function triggerManualSync() {
    if (!confirm('<?php esc_html_e( 'Run a full sync now? This may take several minutes.', 'legistar-sync' ); ?>')) {
        return;
    }
    
    const resultDiv = document.getElementById('quick-action-results');
    resultDiv.innerHTML = '<div class="notice notice-info"><p><?php esc_html_e( 'Starting sync...', 'legistar-sync' ); ?></p></div>';
    resultDiv.classList.remove('hidden');
    
    window.location.href = '<?php echo esc_url( admin_url( 'admin.php?page=legistar-sync' ) ); ?>';
}

function clearAllCaches() {
    if (!confirm('<?php esc_html_e( 'Clear all caches and logs?', 'legistar-sync' ); ?>')) {
        return;
    }
    
    const resultDiv = document.getElementById('quick-action-results');
    resultDiv.innerHTML = '<div class="notice notice-info"><p><?php esc_html_e( 'Clearing caches...', 'legistar-sync' ); ?></p></div>';
    resultDiv.classList.remove('hidden');
    
    jQuery.post(ajaxurl, {
        action: 'legistar_clear_cache',
        nonce: legistarSync.nonces.clear_cache
    }, function(response) {
        if (response.success) {
            resultDiv.innerHTML = '<div class="notice notice-success"><p><?php esc_html_e( 'Caches cleared successfully!', 'legistar-sync' ); ?></p></div>';
        } else {
            resultDiv.innerHTML = '<div class="notice notice-error"><p><?php esc_html_e( 'Failed to clear caches', 'legistar-sync' ); ?></p></div>';
        }
    });
}

function verifyConfiguration() {
    const resultDiv = document.getElementById('quick-action-results');
    resultDiv.innerHTML = '<div class="notice notice-info"><p><?php esc_html_e( 'Verifying configuration...', 'legistar-sync' ); ?></p></div>';
    resultDiv.classList.remove('hidden');
    
    jQuery.post(ajaxurl, {
        action: 'legistar_verify_config',
        nonce: legistarSync.nonces.repair
    }, function(response) {
        if (response.success && response.data.is_valid) {
            resultDiv.innerHTML = '<div class="notice notice-success"><p><strong><?php esc_html_e( '✅ Configuration is valid!', 'legistar-sync' ); ?></strong></p></div>';
        } else {
            let html = '<div class="notice notice-warning"><p><strong><?php esc_html_e( '⚠️ Configuration Issues:', 'legistar-sync' ); ?></strong></p><ul>';
            
            if (response.data.issues && response.data.issues.length > 0) {
                response.data.issues.forEach(function(issue) {
                    html += '<li>' + issue + '</li>';
                });
            }
            
            if (response.data.warnings && response.data.warnings.length > 0) {
                response.data.warnings.forEach(function(warning) {
                    html += '<li>' + warning + '</li>';
                });
            }
            
            html += '</ul></div>';
            resultDiv.innerHTML = html;
        }
    });
}

// Initialize on page load
document.addEventListener('DOMContentLoaded', function() {
    toggleSyncSchedule(document.getElementById('auto_sync_enabled').checked);
});
</script>