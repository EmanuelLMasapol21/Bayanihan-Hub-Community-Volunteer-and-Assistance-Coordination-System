const activities = Array.isArray(window.SERVER_ATTENDANCE_ACTIVITIES) ? window.SERVER_ATTENDANCE_ACTIVITIES : [];
const records = Array.isArray(window.SERVER_ATTENDANCE_RECORDS) ? window.SERVER_ATTENDANCE_RECORDS : [];

function localDate() {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
}

function escapeHTML(v) {
    return String(v ?? "").replace(/[&<>"']/g, c => ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#39;"
    }[c]));
}

function statusPillClass(status) {
    const clean = String(status ?? "Present").trim().toLowerCase();
    if (clean === "late") return "late";
    if (clean === "excused") return "excused";
    return "present";
}

function populateActivityFilter() {
    const select = document.getElementById("activityFilter");
    if (!select) return;

    select.innerHTML = '<option value="">All Activities</option>' +
        activities.map(a => `<option value="${escapeHTML(String(a.id))}">${escapeHTML(a.title)}</option>`).join("");
}

function updateStats() {
    const today = localDate();
    const todayRecords = records.filter(r => r.date === today);
    const presentUsers = new Set(todayRecords.map(r => r.userId || r.volunteer));
    const activityIds = new Set(records.map(r => r.activityId));

    const totalEl = document.getElementById("totalAttendance");
    const todayEl = document.getElementById("todayAttendance");
    const presentEl = document.getElementById("presentVolunteers");
    const actsEl = document.getElementById("activitiesWithAttendance");

    if (totalEl) totalEl.textContent = records.length;
    if (todayEl) todayEl.textContent = todayRecords.length;
    if (presentEl) presentEl.textContent = presentUsers.size;
    if (actsEl) actsEl.textContent = activityIds.size;
}

function renderRecords() {
    const query = (document.getElementById("searchInput")?.value || "").trim().toLowerCase();
    const activityFilter = document.getElementById("activityFilter")?.value || "";
    const dateFilter = document.getElementById("dateFilter")?.value || "";

    const filtered = records
        .map((r, index) => ({ ...r, _index: index }))
        .filter(r => {
            const text = `
                ${r.displayId || ""}
                ${r.userDisplayId || ""}
                ${r.volunteer || ""}
                ${r.activityTitle || ""}
                ${r.activityDisplayId || ""}
                ${r.status || ""}
            `.toLowerCase();

            return (
                text.includes(query) &&
                (!activityFilter || String(r.activityId) === activityFilter) &&
                (!dateFilter || r.date === dateFilter)
            );
        })
        .sort((a, b) => (b.timestamp || 0) - (a.timestamp || 0));

    const tbody = document.getElementById("recordsBody");
    if (tbody) {
        tbody.innerHTML = filtered.map(r => {
            const statusText = r.status || "Present";
            return `
                <tr>
                    <td><strong>${escapeHTML(r.displayId)}</strong></td>
                    <td>
                        <span class="name">${escapeHTML(r.volunteer)}</span>
                        <span class="sub">${escapeHTML(r.userDisplayId || "")}</span>
                    </td>
                    <td>
                        ${escapeHTML(r.activityTitle)}
                        <span class="sub">${escapeHTML(r.activityDisplayId)}</span>
                    </td>
                    <td>${escapeHTML(r.dateLabel || r.date)}</td>
                    <td>${escapeHTML(r.timeLabel)}</td>
                    <td><span class="pill ${statusPillClass(statusText)}">${escapeHTML(statusText)}</span></td>
                    <td>
                        <button class="action" type="button" onclick="viewAndEditRecord(${r._index})">
                            View &amp; Edit
                        </button>
                    </td>
                </tr>
            `;
        }).join("");
    }

    const emptyEl = document.getElementById("emptyState");
    if (emptyEl) emptyEl.hidden = filtered.length !== 0;

    updateStats();
}

function viewAndEditRecord(index) {
    const r = records[index];
    if (!r) {
        alert("Attendance record not found.");
        return;
    }

    const currentStatus = r.status || "Present";
    const userLabel = r.userDisplayId ? `${r.volunteer} (${r.userDisplayId})` : r.volunteer;

    document.getElementById("editAttendanceId").value = r.dbId;
    document.getElementById("detailId").textContent = r.displayId;
    document.getElementById("detailStatus").textContent = currentStatus;
    document.getElementById("detailVolunteer").textContent = userLabel;
    document.getElementById("detailActivity").textContent = `${r.activityTitle} (${r.activityDisplayId})`;
    document.getElementById("detailDate").textContent = r.dateLabel || r.date;
    document.getElementById("detailTime").textContent = r.timeLabel;
    document.getElementById("detailMethod").textContent = r.method || "QR Scan";

    const statusSelect = document.getElementById("editAttendanceStatus");
    if (statusSelect) {
        statusSelect.value = ["Present", "Late", "Excused"].includes(currentStatus) ? currentStatus : "Present";
    }

    document.getElementById("detailsModal")?.classList.add("show");
}

function closeModal() {
    document.getElementById("detailsModal")?.classList.remove("show");
}

document.getElementById("detailsModal")?.addEventListener("click", e => {
    if (e.target.id === "detailsModal") closeModal();
});

document.addEventListener("keydown", e => {
    if (e.key === "Escape") closeModal();
});

populateActivityFilter();
renderRecords();