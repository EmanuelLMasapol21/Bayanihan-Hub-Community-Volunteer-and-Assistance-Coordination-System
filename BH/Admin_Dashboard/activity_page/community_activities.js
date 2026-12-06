const activities = Array.isArray(window.SERVER_ACTIVITIES) ? window.SERVER_ACTIVITIES : [];
let selectedActivityIndex = null;

function escapeHTML(value) {
    return String(value ?? "").replace(/[&<>"']/g, char => ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#39;"
    }[char]));
}

function statusClass(status) {
    const classes = {
        "Planned": "planned",
        "Ongoing": "ongoing",
        "Completed": "completed",
        "Cancelled": "cancelled"
    };
    return classes[status] || "planned";
}

function updateStatistics() {
    document.getElementById("totalActivities").textContent = activities.length;

    document.getElementById("plannedActivities").textContent =
        activities.filter(item => item.status === "Planned").length;

    document.getElementById("ongoingActivities").textContent =
        activities.filter(item => item.status === "Ongoing").length;

    document.getElementById("completedActivities").textContent =
        activities.filter(item => item.status === "Completed").length;
}

function renderActivities() {
    const query = document.getElementById("searchInput").value.trim().toLowerCase();
    const status = document.getElementById("statusFilter").value;

    const filtered = activities
        .map((activity, index) => ({ ...activity, _index: index }))
        .filter(activity => {
            const volunteers = (activity.volunteers || []).join(" ");
            const searchable = `
                ${activity.displayId}
                ${activity.title}
                ${activity.location}
                ${activity.description}
                ${volunteers}
            `.toLowerCase();

            return searchable.includes(query) && (!status || activity.status === status);
        });

    const tableBody = document.getElementById("activityTableBody");

    tableBody.innerHTML = filtered.map(activity => {
        const volunteerNames = (activity.volunteers || []).length
            ? activity.volunteers.map(escapeHTML).join(", ")
            : "No volunteers assigned";

        return `
            <tr>
                <td>
                    <span class="activity-name">${escapeHTML(activity.title)}</span>
                    <span class="activity-sub">${escapeHTML(activity.displayId)}</span>
                </td>

                <td>
                    ${escapeHTML(activity.dateLabel || activity.date)}
                    <span class="activity-sub">${escapeHTML(activity.timeLabel || activity.time)}</span>
                </td>

                <td>${escapeHTML(activity.location)}</td>

                <td>${volunteerNames}</td>

                <td>
                    <span class="pill ${statusClass(activity.status)}">
                        ${escapeHTML(activity.status)}
                    </span>
                </td>

                <td>
                    <div class="actions">
                        <button
                            class="action-btn"
                            type="button"
                            onclick="viewActivity(${activity._index})"
                        >
                            View
                        </button>
                    </div>
                </td>
            </tr>
        `;
    }).join("");

    document.getElementById("emptyState").hidden = filtered.length !== 0;
    updateStatistics();
}

function setSelectedVolunteers(volunteerIds) {
    const select = document.getElementById("volunteerSelect");
    const selectedSet = new Set((volunteerIds || []).map(String));

    Array.from(select.options).forEach(option => {
        option.selected = selectedSet.has(String(option.value));
    });
}

function openAddModal() {
    document.getElementById("activityForm").reset();
    document.getElementById("formAction").value = "create_activity";
    document.getElementById("editActivityId").value = "";
    document.getElementById("formModalTitle").textContent = "Create New Activity";
    document.getElementById("activityCategory").value = "Community Service";
    document.getElementById("activityStatus").value = "Planned";
    setSelectedVolunteers([]);

    document.getElementById("activityFormModal").classList.add("show");
}

function closeFormModal() {
    document.getElementById("activityFormModal").classList.remove("show");
}

document.getElementById("activityForm").addEventListener("submit", function (event) {
    const title = document.getElementById("activityTitle").value.trim();
    const date = document.getElementById("activityDate").value;
    const time = document.getElementById("activityTime").value;
    const location = document.getElementById("activityLocation").value.trim();
    const description = document.getElementById("activityDescription").value.trim();

    if (!title || !date || !time || !location || !description) {
        event.preventDefault();
        alert("Please complete all required fields.");
    }
});

function viewActivity(index) {
    const activity = activities[index];
    if (!activity) return;

    selectedActivityIndex = index;

    document.getElementById("detailId").textContent = activity.displayId;
    document.getElementById("detailTitle").textContent = activity.title;
    document.getElementById("detailDate").textContent = activity.dateLabel || activity.date;
    document.getElementById("detailTime").textContent = activity.timeLabel || activity.time;
    document.getElementById("detailLocation").textContent = activity.location;
    document.getElementById("detailDescription").textContent = activity.description;
    document.getElementById("detailVolunteers").textContent =
        activity.volunteers && activity.volunteers.length
            ? activity.volunteers.join(", ")
            : "No volunteers assigned";
    document.getElementById("detailStatus").textContent = activity.status;

    document.getElementById("activityDetailsModal").classList.add("show");
}

function closeDetailsModal() {
    document.getElementById("activityDetailsModal").classList.remove("show");
    selectedActivityIndex = null;
}

function editSelectedActivity() {
    if (selectedActivityIndex === null) return;
    const activity = activities[selectedActivityIndex];
    if (!activity) return;

    document.getElementById("formAction").value = "update_activity";
    document.getElementById("editActivityId").value = activity.dbId;
    document.getElementById("activityTitle").value = activity.title;
    document.getElementById("activityDate").value = activity.date;
    document.getElementById("activityTime").value = activity.time;
    document.getElementById("activityLocation").value = activity.location;
    document.getElementById("activityDescription").value = activity.description;
    document.getElementById("activityCategory").value = activity.category || "Community Service";
    document.getElementById("activityStatus").value = activity.status;

    setSelectedVolunteers(activity.volunteerIds || []);

    document.getElementById("formModalTitle").textContent = "Edit Activity";

    closeDetailsModal();
    document.getElementById("activityFormModal").classList.add("show");
}

function deleteSelectedActivity() {
    if (selectedActivityIndex === null) return;
    const activity = activities[selectedActivityIndex];
    if (!activity) return;

    if (!confirm(`Are you sure you want to permanently delete "${activity.title}"?`)) {
        return;
    }

    document.getElementById("deleteActivityId").value = activity.dbId;
    document.getElementById("deleteActivityForm").submit();
}

document.getElementById("activityFormModal").addEventListener("click", function (event) {
    if (event.target === this) {
        closeFormModal();
    }
});

document.getElementById("activityDetailsModal").addEventListener("click", function (event) {
    if (event.target === this) {
        closeDetailsModal();
    }
});

renderActivities();