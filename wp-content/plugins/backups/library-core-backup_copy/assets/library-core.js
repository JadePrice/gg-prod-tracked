(function() {
    'use strict';

    function initLibrary() {
        const library = document.querySelector('.civic-library');
        if (!library) return;

        const searchInput = library.querySelector('.library-search');
        const sortSelect = library.querySelector('.library-sort');
        const libraryList = library.querySelector('.library-list');
        const items = Array.from(library.querySelectorAll('.library-item'));
        if (!libraryList || items.length === 0) return;

        // Search
        if (searchInput) {
            let timeout;
            searchInput.addEventListener('input', function(e) {
                clearTimeout(timeout);
                timeout = setTimeout(function() {
                    filterItems(e.target.value.toLowerCase());
                }, 200);
            });
        }

        // Sort
        if (sortSelect) {
            sortSelect.addEventListener('change', function(e) {
                sortItems(e.target.value);
            });
        }

        function filterItems(term) {
            items.forEach(function(item) {
                const title = item.dataset.title.toLowerCase();
                const text = item.textContent.toLowerCase();
                const visible = !term || title.includes(term) || text.includes(term);
                item.classList.toggle('hidden', !visible);
                item.setAttribute('aria-hidden', visible ? 'false' : 'true');
            });
        }

        function sortItems(type) {
            if (!type) return;

            const sorted = items.slice().sort((a, b) => {
                switch(type) {
                    case 'title-asc': return a.dataset.title.localeCompare(b.dataset.title);
                    case 'title-desc': return b.dataset.title.localeCompare(a.dataset.title);
                    case 'date-asc': return new Date(a.dataset.date) - new Date(b.dataset.date);
                    case 'date-desc': return new Date(b.dataset.date) - new Date(a.dataset.date);
                    default: return 0;
                }
            });

            libraryList.innerHTML = '';
            sorted.forEach(item => libraryList.appendChild(item));
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initLibrary);
    } else {
        initLibrary();
    }
})();
