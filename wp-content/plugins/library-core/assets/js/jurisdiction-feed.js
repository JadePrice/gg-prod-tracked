document.addEventListener('DOMContentLoaded', function() {
    var feeds = document.querySelectorAll('.lc-jurisdiction-feed');
    feeds.forEach(function(feed) {
        var tabs = feed.querySelectorAll('.lc-jf-tab');
        var panels = feed.querySelectorAll('.lc-jf-panel');

        function activate(tabName) {
            tabs.forEach(function(tab) {
                var isActive = tab.getAttribute('data-tab') === tabName;
                tab.classList.toggle('is-active', isActive);
                tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
            });
            panels.forEach(function(panel) {
                var isActive = panel.getAttribute('data-panel') === tabName;
                panel.classList.toggle('is-active', isActive);
            });
        }

        tabs.forEach(function(tab) {
            tab.addEventListener('click', function() {
                activate(tab.getAttribute('data-tab'));
            });
        });
    });
});
