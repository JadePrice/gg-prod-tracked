(function() {
	'use strict';

	// Wait for DOM ready
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}

	function init() {
		// Get all library instances
		const libraries = document.querySelectorAll('.civic-library');
		if (!libraries.length) return;

		libraries.forEach(function(library, index) {
			const searchInput = library.querySelector('.library-search');
			const sortSelect = library.querySelector('.library-sort');
			const libraryList = library.querySelector('.library-list');
			const items = Array.from(library.querySelectorAll('.library-item'));

			if (!libraryList || items.length === 0) return;

			// Unique live region per instance
			const liveRegionId = 'library-live-region-' + index;
			let liveRegion = library.querySelector('#' + liveRegionId);
			if (!liveRegion) {
				liveRegion = document.createElement('div');
				liveRegion.id = liveRegionId;
				liveRegion.className = 'visually-hidden';
				liveRegion.setAttribute('role', 'status');
				liveRegion.setAttribute('aria-live', 'polite');
				liveRegion.setAttribute('aria-atomic', 'true');
				library.appendChild(liveRegion);
			}

			// Search functionality
			if (searchInput) {
				let searchTimeout;
				searchInput.addEventListener('input', function(e) {
					clearTimeout(searchTimeout);
					searchTimeout = setTimeout(function() {
						filterItems(e.target.value.toLowerCase());
					}, 300);
				});
			}

			// Sort functionality
			if (sortSelect) {
				sortSelect.addEventListener('change', function(e) {
					sortItems(e.target.value);
				});
			}

			// Filter items by search term
			function filterItems(searchTerm) {
				let visibleCount = 0;

				items.forEach(function(item) {
					const title = item.dataset.title ? item.dataset.title.toLowerCase() : '';
					const text = item.textContent.toLowerCase();

					if (searchTerm === '' || title.includes(searchTerm) || text.includes(searchTerm)) {
						item.classList.remove('hidden');
						item.removeAttribute('aria-hidden');
						visibleCount++;
					} else {
						item.classList.add('hidden');
						item.setAttribute('aria-hidden', 'true');
					}
				});

				announce(visibleCount, items.length, searchTerm);
			}

			// Sort items by selected criteria
			function sortItems(sortType) {
				if (!sortType) return;

				const sortedItems = items.slice().sort(function(a, b) {
					switch(sortType) {
						case 'title-asc':
							return compareText(a.dataset.title, b.dataset.title);
						case 'title-desc':
							return compareText(b.dataset.title, a.dataset.title);
						case 'date-asc':
							return compareDate(a.dataset.date, b.dataset.date);
						case 'date-desc':
							return compareDate(b.dataset.date, a.dataset.date);
						default:
							return 0;
					}
				});

				libraryList.innerHTML = '';
				sortedItems.forEach(function(item) {
					libraryList.appendChild(item);
				});

				const sortLabel = sortSelect.options[sortSelect.selectedIndex].text;
				announceSortChange(sortLabel);
			}

			function compareText(a, b) {
				a = a || '';
				b = b || '';
				return a.localeCompare(b);
			}

			function compareDate(a, b) {
				const dateA = a ? new Date(a) : new Date(0);
				const dateB = b ? new Date(b) : new Date(0);
				return dateA - dateB;
			}

			function announce(visible, total, term) {
				const message = term
					? visible + ' of ' + total + ' documents found for "' + term + '"'
					: total + ' documents displayed';
				liveRegion.textContent = '';
				setTimeout(function() {
					liveRegion.textContent = message;
				}, 100);
			}

			function announceSortChange(sortLabel) {
				announce('Documents sorted by ' + sortLabel);
			}
		});
	}
})();
