const assignmentSearch = document.getElementById('assignmentSearch');
const assignmentFilter = document.getElementById('assignmentFilter');
const taskCards = document.querySelectorAll('.task-card');
const emptyState = document.getElementById('emptyState');

function filterAssignments() {
    const query = assignmentSearch ? assignmentSearch.value.toLowerCase().trim() : '';
    const selectedStatus = assignmentFilter ? assignmentFilter.value : 'all';

    let visibleCount = 0;

    taskCards.forEach(card => {
        const matchesText = card.textContent.toLowerCase().includes(query);
        const matchesStatus =
            selectedStatus === 'all' ||
            card.dataset.status === selectedStatus;

        const visible = matchesText && matchesStatus;
        card.style.display = visible ? '' : 'none';

        if (visible) {
            visibleCount++;
        }
    });

    if (emptyState) {
        emptyState.style.display = visibleCount === 0 ? 'block' : 'none';
    }
}

if (assignmentSearch) {
    assignmentSearch.addEventListener('input', filterAssignments);
}
if (assignmentFilter) {
    assignmentFilter.addEventListener('change', filterAssignments);
}

// Run on page load so empty state shows immediately if the user has 0 assignments
filterAssignments();