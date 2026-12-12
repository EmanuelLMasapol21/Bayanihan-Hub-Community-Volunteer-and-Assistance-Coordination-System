const assignmentSearch = document.getElementById('assignmentSearch');
const assignmentFilter = document.getElementById('assignmentFilter');
const taskCards = document.querySelectorAll('.task-card');
const taskGrid = document.getElementById('taskGrid');
const emptyState = document.getElementById('emptyState');

function filterAssignments() {
    const query = assignmentSearch ? assignmentSearch.value.toLowerCase().trim() : '';
    const selectedStatus = assignmentFilter ? assignmentFilter.value : 'all';

    let visibleCount = 0;

    taskCards.forEach(function (card) {
        const matchesText = card.textContent.toLowerCase().includes(query);
        const matchesStatus =
            selectedStatus === 'all' ||
            (card.dataset.status || '') === selectedStatus;

        const visible = matchesText && matchesStatus;
        card.style.display = visible ? 'flex' : 'none';

        if (visible) {
            visibleCount++;
        }
    });

    if (taskGrid) {
        taskGrid.hidden = visibleCount === 0;
    }

    if (emptyState) {
        emptyState.hidden = visibleCount !== 0;
        emptyState.style.display = visibleCount === 0 ? 'block' : 'none';
    }
}

if (assignmentSearch) {
    assignmentSearch.addEventListener('input', filterAssignments);
}
if (assignmentFilter) {
    assignmentFilter.addEventListener('change', filterAssignments);
}

filterAssignments();