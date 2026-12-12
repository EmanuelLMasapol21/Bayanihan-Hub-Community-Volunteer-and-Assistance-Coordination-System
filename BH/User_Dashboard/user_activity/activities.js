(function () {
    const searchInput = document.getElementById('activitySearch');
    const categoryFilter = document.getElementById('categoryFilter');
    const cards = Array.from(document.querySelectorAll('.activity-card'));
    const activityGrid = document.getElementById('activityGrid');
    const emptyState = document.getElementById('emptyState');

    function filterActivities() {
        const keyword = searchInput ? searchInput.value.trim().toLowerCase() : '';
        const category = categoryFilter ? categoryFilter.value : 'all';
        let visibleCount = 0;

        cards.forEach(function (card) {
            const searchDataset = (card.dataset.search || '').toLowerCase();
            const matchesKeyword = searchDataset.includes(keyword) || card.textContent.toLowerCase().includes(keyword);
            const matchesCategory = category === 'all' || card.dataset.category === category;
            const visible = matchesKeyword && matchesCategory;

            card.style.display = visible ? 'flex' : 'none';
            if (visible) {
                visibleCount++;
            }
        });

        if (activityGrid) {
            activityGrid.hidden = visibleCount === 0;
        }

        if (emptyState) {
            emptyState.hidden = visibleCount !== 0;
            emptyState.style.display = visibleCount === 0 ? 'block' : 'none';
        }
    }

    if (searchInput) {
        searchInput.addEventListener('input', filterActivities);
    }
    if (categoryFilter) {
        categoryFilter.addEventListener('change', filterActivities);
    }

    filterActivities();
})();