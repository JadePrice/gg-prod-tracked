/**
 * Library Core Dashboard JavaScript
 */

(function($) {
    'use strict';
    
    $(document).ready(function() {
        
        // Refresh stats button
        $('#lc-refresh-stats').on('click', function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var originalText = $button.text();
            var $icon = $button.find('.dashicons');
            
            // Add loading state
            $button.prop('disabled', true);
            $icon.removeClass('dashicons-update').addClass('dashicons-update-alt lc-spin');
            $button.html($icon[0].outerHTML + ' ' + libraryCore.refreshing);
            
            // Simulate refresh (in a real implementation, this would be AJAX)
            setTimeout(function() {
                // Remove loading state
                $button.prop('disabled', false);
                $icon.removeClass('dashicons-update-alt lc-spin').addClass('dashicons-update');
                $button.html($icon[0].outerHTML + ' ' + originalText);
                
                // Show success message
                var notice = $('<div class="notice notice-success is-dismissible"><p>' + libraryCore.refreshed + '</p></div>');
                $('.wrap h1').after(notice);
                
                // Auto-dismiss after 3 seconds
                setTimeout(function() {
                    notice.fadeOut(400, function() {
                        $(this).remove();
                    });
                }, 3000);
                
            }, 1000);
        });
        
    });
    
    // Spin animation for refresh icon
    $('head').append('<style>.lc-spin { animation: lc-spin 1s linear infinite; } @keyframes lc-spin { 100% { transform: rotate(360deg); } }</style>');
    
})(jQuery);