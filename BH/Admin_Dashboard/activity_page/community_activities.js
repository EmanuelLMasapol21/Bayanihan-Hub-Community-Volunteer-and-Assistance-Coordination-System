const activities = Array.isArray(window.SERVER_ACTIVITIES) ? window.SERVER_ACTIVITIES : [];
let originalActivityDate = "";

function escapeHTML(value) {
    return String(value ?? "").replace(/[&<>"']/g, char => ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#39;"
    }[char]));
}

function getTodayDateString() {
    if (typeof window.TODAY_DATE === "string" && /^\d{4}-\d{2}-\d{2}$/.test(window.TODAY_DATE)) {
        return window.TODAY_DATE;
    }
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, "0");
    const d = String(now.getDate()).padStart(2, "0");
    return `${y}-${m}-${d}`;
}

function getMaxDateString() {
    const today = new Date(`${getTodayDateString()}T00:00:00`);
    today.setFullYear(today.getFullYear() + 5);
    const y = today.getFullYear();
    const m = String(today.getMonth() + 1).padStart(2, "0");
    const d = String(today.getDate()).padStart(2, "0");
    return `${y}-${m}-${d}`;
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
    const totalEl = document.getElementById("totalActivities");
    const plannedEl = document.getElementById("plannedActivities");
    const ongoingEl = document.getElementById("ongoingActivities");
    const completedEl = document.getElementById("completedActivities");

    if (totalEl) totalEl.textContent = activities.length;
    if (plannedEl) plannedEl.textContent = activities.filter(item => item.status === "Planned").length;
    if (ongoingEl) ongoingEl.textContent = activities.filter(item => item.status === "Ongoing").length;
    if (completedEl) completedEl.textContent = activities.filter(item => item.status === "Completed").length;
}

function renderActivities() {
    const query = (document.getElementById("searchInput")?.value || "").trim().toLowerCase();
    const status = document.getElementById("statusFilter")?.value || "";

    const filtered = activities
        .map((activity, index) => ({ ...activity, _index: index }))
        .filter(activity => {
            const volunteers = (activity.volunteers || []).join(" ");
            const searchable = `
                ${activity.displayId || ""}
                ${activity.title || ""}
                ${activity.location || ""}
                ${activity.description || ""}
                ${volunteers}
            `.toLowerCase();

            return searchable.includes(query) && (!status || activity.status === status);
        });

    const tableBody = document.getElementById("activityTableBody");
    if (tableBody) {
        tableBody.innerHTML = filtered.map(activity => {
            const volunteerList = Array.isArray(activity.volunteers) && activity.volunteers.length > 0
                ? `<div class="assigned-list">${activity.volunteers.map(name => `<span class="assigned-tag">${escapeHTML(name)}</span>`).join("")}</div>`
                : `<span style="color:#7188a3;">No users assigned</span>`;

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

                    <td>${volunteerList}</td>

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
                                onclick="viewAndEditActivity(${activity._index})"
                            >
                                View &amp; Edit
                            </button>
                        </div>
                    </td>
                </tr>
            `;
        }).join("");
    }

    const emptyState = document.getElementById("emptyState");
    if (emptyState) emptyState.hidden = filtered.length !== 0;

    updateStatistics();
}

function setSelectedVolunteerCheckboxes(volunteerIds) {
    const selectedSet = new Set((volunteerIds || []).map(id => String(id)));
    const searchInput = document.getElementById("volunteerSearchInput");
    if (searchInput) searchInput.value = "";

    document.querySelectorAll('#volunteerChecklist .assign-option').forEach(option => {
        option.style.display = "flex";
        const cb = option.querySelector('input[type="checkbox"]');
        if (cb) {
            cb.checked = selectedSet.has(String(cb.value));
        }
    });

    updateSelectedVolunteerCount();
}

function filterVolunteerCheckboxes() {
    const query = (document.getElementById("volunteerSearchInput")?.value || "").trim().toLowerCase();
    document.querySelectorAll('#volunteerChecklist .assign-option').forEach(option => {
        const text = option.getAttribute("data-search") || "";
        option.style.display = text.includes(query) ? "flex" : "none";
    });
}

function updateSelectedVolunteerCount() {
    const checkedCount = document.querySelectorAll('#volunteerChecklist input[type="checkbox"]:checked').length;
    const countEl = document.getElementById("selectedVolunteerCount");
    if (countEl) {
        countEl.textContent = checkedCount === 1
            ? "1 user selected"
            : `${checkedCount} users selected`;
    }
}

function openAddModal() {
    const form = document.getElementById("activityForm");
    if (form) form.reset();

    originalActivityDate = "";
    const todayStr = getTodayDateString();
    const maxStr = getMaxDateString();

    const dateInput = document.getElementById("activityDate");
    if (dateInput) {
        dateInput.min = todayStr;
        dateInput.max = maxStr;
        dateInput.value = todayStr;
    }

    document.getElementById("formAction").value = "create_activity";
    document.getElementById("editActivityId").value = "";
    document.getElementById("formModalTitle").textContent = "Create New Activity";
    document.getElementById("activityCategory").value = "Community Service";
    document.getElementById("activityStatus").value = "Planned";
    setSelectedVolunteerCheckboxes([]);

    document.getElementById("activityFormModal")?.classList.add("show");
}

function viewAndEditActivity(index) {
    const activity = activities[index];
    if (!activity) return;

    const todayStr = getTodayDateString();
    const maxStr = getMaxDateString();
    originalActivityDate = activity.date || "";

    const dateInput = document.getElementById("activityDate");
    if (dateInput) {
        // Enforce today or future unless preserving an existing already-scheduled past date
        dateInput.min = (originalActivityDate && originalActivityDate < todayStr) ? originalActivityDate : todayStr;
        dateInput.max = maxStr;
        dateInput.value = originalActivityDate;
    }

    document.getElementById("formAction").value = "update_activity";
    document.getElementById("editActivityId").value = activity.dbId;
    document.getElementById("activityTitle").value = activity.title || "";
    document.getElementById("activityTime").value = activity.time || "";
    document.getElementById("activityLocation").value = activity.location || "";
    document.getElementById("activityDescription").value = activity.description || "";
    document.getElementById("activityCategory").value = activity.category || "Community Service";
    document.getElementById("activityStatus").value = activity.status || "Planned";

    setSelectedVolunteerCheckboxes(activity.volunteerIds || []);

    document.getElementById("formModalTitle").textContent = `View & Edit Activity (${activity.displayId})`;
    document.getElementById("activityFormModal")?.classList.add("show");
}

function closeFormModal() {
    document.getElementById("activityFormModal")?.classList.remove("show");
}

document.getElementById("activityForm")?.addEventListener("submit", function (event) {
    const action = document.getElementById("formAction")?.value || "create_activity";
    const title = (document.getElementById("activityTitle")?.value || "").trim();
    const date = (document.getElementById("activityDate")?.value || "").trim();
    const time = (document.getElementById("activityTime")?.value || "").trim();
    const location = (document.getElementById("activityLocation")?.value || "").trim();
    const description = (document.getElementById("activityDescription")?.value || "").trim();

    if (!title || !date || !time || !location || !description) {
        event.preventDefault();
        alert("Please complete all required fields without leaving blank spaces.");
        return;
    }

    const todayStr = getTodayDateString();
    const maxStr = getMaxDateString();

    if (!/^\d{4}-\d{2}-\d{2}$/.test(date) || date > maxStr) {
        event.preventDefault();
        alert(`Please choose a valid activity date up to ${maxStr}.`);
        return;
    }

    // Block past/historical dates (e.g., 1800s/1900s or yesterday) when creating or rescheduling
    if ((action === "create_activity" || date !== originalActivityDate) && date < todayStr) {
        event.preventDefault();
        alert(`Activity date cannot be in the past. Please select ${todayStr} or a future date.`);
    }
});

document.getElementById("activityFormModal")?.addEventListener("click", function (event) {
    if (event.target === this) {
        closeFormModal();
    }
});

document.addEventListener("keydown", function (event) {
    if (event.key === "Escape") {
        closeFormModal();
    }
});

renderActivities();