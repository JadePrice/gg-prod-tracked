/**
 * Legistar Sync Admin JavaScript
 *
 * @package Legistar_Sync
 */

(function($) {
    'use strict';
    
    /**
     * Test API connection
     *
     * @param {string} jurisdiction - Jurisdiction to test (madison or dane)
     */
    window.legistarTestAPI = function(jurisdiction) {
        const $results = $('#action-results');
        
        $results.html('<div class="notice notice-info"><p>Testing API connection...</p></div>').show();
        
        $.post(legistarSync.ajaxUrl, {
            action: 'legistar_test_api',
            jurisdiction: jurisdiction,
            nonce: legistarSync.nonces.test_api
        })
        .done(function(response) {
            if (response.success) {
                $results.html(
                    '<div class="notice notice-success"><p>' +
                    '<strong>✅ API Test Successful</strong><br>' +
                    'Jurisdiction: ' + response.data.jurisdiction + '<br>' +
                    'Events Fetched: ' + response.data.count + '<br>' +
                    'Status: Connected successfully' +
                    '</p></div>'
                );
            } else {
                $results.html(
                    '<div class="notice notice-error"><p>' +
                    '<strong>❌ API Test Failed</strong><br>' +
                    'Error: ' + (response.data?.error || 'Unknown error') +
                    '</p></div>'
                );
            }
        })
        .fail(function() {
            $results.html(
                '<div class="notice notice-error"><p>' +
                'Request failed. Check browser console for details.' +
                '</p></div>'
            );
        });
    };
    
    /**
     * Clear cache and logs
     */
    window.legistarClearCache = function() {
        if (!confirm(legistarSync.i18n.confirmClear)) {
            return;
        }
        
        $.post(legistarSync.ajaxUrl, {
            action: 'legistar_clear_cache',
            nonce: legistarSync.nonces.clear_cache
        })
        .done(function(response) {
            if (response.success) {
                alert('Cache cleared successfully. Page will reload.');
                location.reload();
            } else {
                alert('Error: ' + (response.data?.message || 'Unknown error'));
            }
        })
        .fail(function() {
            alert('Request failed. Please try again.');
        });
    };
    
    /**
     * Validate universal format
     */
    window.legistarValidateFormat = function() {
        const $results = $('#action-results');
        
        $results.html('<div class="notice notice-info"><p>Validating universal format...</p></div>').show();
        
        const sampleEvent = {
            event_id: 'madison-12345',
            title: 'Test Event',
            datetime: '2024-01-15T14:30:00-06:00',
            location: 'City Hall - Room 201',
            jurisdiction: 'madison',
            source_url: 'https://madison.legistar.com/MeetingDetail.aspx?ID=12345',
            agenda_url: 'https://madison.legistar.com/View.ashx?M=A&ID=12345',
            minutes_url: 'https://madison.legistar.com/View.ashx?M=M&ID=12345',
            virtual: false,
            hybrid: false,
            canceled: false,
            version: 1,
            first_seen: '2024-01-01T00:00:00Z',
            last_updated: '2024-01-01T00:00:00Z',
            scraped_year: 2024
        };
        
        $.post(legistarSync.ajaxUrl, {
            action: 'legistar_validate_format',
            event: sampleEvent,
            nonce: legistarSync.nonces.validate_format
        })
        .done(function(response) {
            if (response.success) {
                $results.html(
                    '<div class="notice notice-success"><p>' +
                    '<strong>✅ Universal Format Valid</strong><br>' +
                    'All required fields present and correctly formatted.<br>' +
                    'Event ID pattern: jurisdiction-numeric<br>' +
                    'Datetime: ISO 8601 format<br>' +
                    'URLs: Valid URL format' +
                    '</p></div>'
                );
            } else {
                $results.html(
                    '<div class="notice notice-error"><p>' +
                    '<strong>❌ Format Validation Failed</strong><br>' +
                    'Error: ' + (response.data?.error || 'Unknown error') +
                    '</p></div>'
                );
            }
        })
        .fail(function() {
            $results.html(
                '<div class="notice notice-error"><p>' +
                'Request failed. Please try again.' +
                '</p></div>'
            );
        });
    };
    
    /**
     * Debug specific event
     *
     * @param {string} eventId - Event ID to debug
     */
    window.legistarDebugEvent = function(eventId) {
        const $results = $('#debug-results');
        
        if (!eventId) {
            $results.html('<div class="notice notice-error"><p>Please enter an event ID</p></div>').show();
            return;
        }
        
        $results.html('<div class="notice notice-info"><p>Looking up event...</p></div>').show();
        
        // First find the WordPress post ID
        $.post(legistarSync.ajaxUrl, {
            action: 'legistar_find_event',
            event_id: eventId,
            nonce: legistarSync.nonces.debug
        })
        .done(function(response) {
            if (response.success && response.data && response.data.post_id) {
                // Now debug that post
                legistarDebugPost(response.data.post_id);
            } else {
                $results.html(
                    '<div class="notice notice-error"><p>Event not found: ' + eventId + '</p></div>'
                );
            }
        })
        .fail(function() {
            $results.html(
                '<div class="notice notice-error"><p>Request failed</p></div>'
            );
        });
    };
    
    /**
     * Debug post by WordPress ID
     *
     * @param {number} postId - WordPress post ID
     */
    function legistarDebugPost(postId) {
        const $results = $('#debug-results');
        
        $.post(legistarSync.ajaxUrl, {
            action: 'legistar_debug_event',
            post_id: postId,
            nonce: legistarSync.nonces.debug
        })
        .done(function(response) {
            if (response.success) {
                let html = '<div class="notice notice-success">' +
                          '<h4>Debug Results for Post ID: ' + postId + '</h4>' +
                          '<pre style="background: #f5f5f5; padding: 10px; overflow-x: auto;">';
                
                for (let key in response.data) {
                    html += '<strong>' + key + ':</strong> ' + response.data[key] + '\n';
                }
                
                html += '</pre></div>';
                $results.html(html);
            } else {
                $results.html(
                    '<div class="notice notice-error"><p>Debug failed: ' + 
                    (response.data?.error || 'Unknown error') + '</p></div>'
                );
            }
        })
        .fail(function() {
            $results.html(
                '<div class="notice notice-error"><p>Request failed</p></div>'
            );
        });
    }
    
    /**
     * Repair events
     */
    window.legistarRepairEvents = function() {
        if (!confirm(legistarSync.i18n.confirmRepair)) {
            return;
        }
        
        const $results = $('#repair-results');
        $results.html('<div class="notice notice-info"><p>Repairing events... This may take a moment.</p></div>').show();
        
        $.post(legistarSync.ajaxUrl, {
            action: 'legistar_repair_events',
            nonce: legistarSync.nonces.repair
        })
        .done(function(response) {
            if (response.success) {
                let html = '<div class="notice notice-success"><h4>Repair Results</h4>';
                html += '<p><strong>Total Events:</strong> ' + response.data.total_events + '</p>';
                html += '<p><strong>Fixed Events:</strong> ' + response.data.fixed_events + '</p>';
                html += '<p><strong>Skipped Events:</strong> ' + response.data.skipped_events + '</p>';
                
                if (response.data.details && response.data.details.length > 0) {
                    html += '<p><strong>Repair Details:</strong></p>';
                    response.data.details.forEach(function(detail) {
                        html += '<div style="margin: 10px 0; padding: 10px; background: #f5f5f5; border-left: 4px solid #2271b1;">';
                        html += '<strong>' + detail.title + '</strong> (ID: ' + detail.event_id + ')<br>';
                        
                        if (detail.issues && detail.issues.length > 0) {
                            html += '<span style="color: #d63638;">Issues: ' + detail.issues.join(', ') + '</span><br>';
                        }
                        
                        if (detail.fixes && detail.fixes.length > 0) {
                            html += '<span style="color: #46b450;">Fixes: ' + detail.fixes.join(', ') + '</span>';
                        }
                        
                        html += '</div>';
                    });
                }
                
                html += '</div>';
                $results.html(html);
            } else {
                $results.html(
                    '<div class="notice notice-error"><p>Repair failed: ' + 
                    (response.data?.error || 'Unknown error') + '</p></div>'
                );
            }
        })
        .fail(function() {
            $results.html(
                '<div class="notice notice-error"><p>Request failed</p></div>'
            );
        });
    };
    
    /**
     * Initialize on document ready
     */
    $(document).ready(function() {
        // Add ARIA attributes dynamically
        $('.button[onclick*="toggle"]').each(function() {
            $(this).attr('aria-expanded', 'false');
        });
        
        // Handle debug log toggle
        $('[onclick*="debug-log"]').on('click', function() {
            const isHidden = $('#debug-log').hasClass('hidden');
            $(this).attr('aria-expanded', !isHidden);
        });
        
        // Add loading state to sync button
        $('.legistar-sync-form').on('submit', function() {
            const $button = $(this).find('button[type="submit"]');
            $button.prop('disabled', true).text('⏳ Syncing...');
        });
    });
    
})(jQuery);