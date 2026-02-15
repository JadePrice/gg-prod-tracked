(function() {
    'use strict';

    document.addEventListener('click', function(e) {
        if (e.target && e.target.classList.contains('lc-copy-hash-btn')) {
            var hash = e.target.getAttribute('data-hash');
            if (!hash || !navigator.clipboard) return;

            var btn = e.target;
            var originalText = btn.textContent;

            navigator.clipboard.writeText(hash).then(function() {
                btn.textContent = 'COPIED';
                
                // Accessibility: Announce via aria-live
                var status = document.getElementById('lc-card-status');
                if (status) {
                    status.textContent = 'Hash copied to clipboard';
                }

                setTimeout(function() {
                    btn.textContent = originalText;
                    if (status) status.textContent = '';
                }, 2000);
            }).catch(function(err) {
                console.error('Could not copy hash: ', err);
            });
        }
    });
})();
