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

function populateActivityFilter() {
    const select = document.getElementById("activityFilter");
    select.innerHTML = '<option value="">All Activities</option>' +
        activities.map(a => `<option value="${escapeHTML(String(a.id))}">${escapeHTML(a.title)}</option>`).join("");
}

function updateStats() {
    const today = localDate();
    const todayRecords = records.filter(r => r.date === today);
    const volunteers = new Set(todayRecords.map(r => r.userId || r.volunteer));
    const activityIds = new Set(records.map(r => r.activityId));

    document.getElementById("totalAttendance").textContent = records.length;
    document.getElementById("todayAttendance").textContent = todayRecords.length;
    document.getElementById("presentVolunteers").textContent = volunteers.size;
    document.getElementById("activitiesWithAttendance").textContent = activityIds.size;
}

function renderRecords() {
    const query = document.getElementById("searchInput").value.trim().toLowerCase();
    const activityFilter = document.getElementById("activityFilter").value;
    const dateFilter = document.getElementById("dateFilter").value;

    const filtered = records
        .map((r, index) => ({ ...r, _index: index }))
        .filter(r => {
            const text = `${r.displayId} ${r.volunteer} ${r.activityTitle} ${r.activityDisplayId} ${r.status}`.toLowerCase();
            return (
                text.includes(query) &&
                (!activityFilter || String(r.activityId) === activityFilter) &&
                (!dateFilter || r.date === dateFilter)
            );
        })
        .sort((a, b) => (b.timestamp || 0) - (a.timestamp || 0));

    document.getElementById("recordsBody").innerHTML = filtered.map(r => `
        <tr>
            <td><strong>${escapeHTML(r.displayId)}</strong></td>
            <td><span class="name">${escapeHTML(r.volunteer)}</span></td>
            <td>${escapeHTML(r.activityTitle)}<span class="sub">${escapeHTML(r.activityDisplayId)}</span></td>
            <td>${escapeHTML(r.dateLabel || r.date)}</td>
            <td>${escapeHTML(r.timeLabel)}</td>
            <td><span class="pill">${escapeHTML(r.status || "Present")}</span></td>
            <td>
                <button class="action" type="button" onclick="viewRecord(${r._index})">
                    View
                </button>
                <button class="action-delete" type="button" onclick="deleteRecord(${r._index})">
                    Delete
                </button>
            </td>
        </tr>
    `).join("");

    document.getElementById("emptyState").hidden = filtered.length !== 0;
    updateStats();
}

function viewRecord(index) {
    const r = records[index];
    if (!r) {
        alert("Attendance record not found.");
        return;
    }

    document.getElementById("detailId").textContent = r.displayId;
    document.getElementById("detailStatus").textContent = r.status || "Present";
    document.getElementById("detailVolunteer").textContent = r.volunteer;
    document.getElementById("detailActivity").textContent = `${r.activityTitle} (${r.activityDisplayId})`;
    document.getElementById("detailDate").textContent = r.dateLabel || r.date;
    document.getElementById("detailTime").textContent = r.timeLabel;
    document.getElementById("detailMethod").textContent = r.method || "QR Scan";

    document.getElementById("detailsModal").classList.add("show");
}

function deleteRecord(index) {
    const record = records[index];
    if (!record) {
        alert("Attendance record not found.");
        return;
    }

    const confirmDelete = confirm(
        "Are you sure you want to permanently delete this attendance record?\n\n" +
        "Attendance ID: " + record.displayId + "\n" +
        "Volunteer: " + record.volunteer + "\n" +
        "Activity: " + record.activityTitle
    );

    if (!confirmDelete) return;

    document.getElementById("deleteAttendanceId").value = record.dbId;
    document.getElementById("deleteAttendanceForm").submit();
}

function closeModal() {
    document.getElementById("detailsModal").classList.remove("show");
}

document.getElementById("detailsModal").addEventListener("click", e => {
    if (e.target.id === "detailsModal") closeModal();
});

populateActivityFilter();
renderRecords();