const participationData = window.SERVER_PARTICIPATION_DATA || {
    activitiesCount: 0,
    attendanceCount: 0,
    completedCount: 0,
    attendanceRecords: [],
    completedActivities: []
};

function escapeHTML(value) {
    return String(value ?? '').replace(/[&<>"']/g, char => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    }[char]));
}

function loadParticipation() {
    const attendanceRecords = Array.isArray(participationData.attendanceRecords)
        ? participationData.attendanceRecords
        : [];
    const completedActivities = Array.isArray(participationData.completedActivities)
        ? participationData.completedActivities
        : [];

    const activitiesCountEl = document.getElementById('activitiesCount');
    const attendanceCountEl = document.getElementById('attendanceCount');
    const completedCountEl = document.getElementById('completedCount');

    if (activitiesCountEl) {
        activitiesCountEl.textContent = Number(participationData.activitiesCount ?? attendanceRecords.length);
    }
    if (attendanceCountEl) {
        attendanceCountEl.textContent = Number(participationData.attendanceCount ?? attendanceRecords.length);
    }
    if (completedCountEl) {
        completedCountEl.textContent = Number(participationData.completedCount ?? completedActivities.length);
    }

    const attendanceContainer = document.getElementById('attendanceRecords');
    const completedContainer = document.getElementById('completedActivities');

    if (attendanceContainer) {
        if (attendanceRecords.length === 0) {
            attendanceContainer.innerHTML = `
            <div class="empty-state">
                <div class="empty-icon">♧</div>
                <h4>No Participation Records Yet</h4>
                <p>You have not recorded any attendance yet. Once you join an assigned community activity and successfully check in using its QR code, your participation history will appear here.</p>
                <a href="activities.php">View Community Activities</a>
            </div>`;
        } else {
            attendanceContainer.innerHTML = attendanceRecords.map(record => `
            <article class="record-card">
                <div class="record-top">
                    <h4>${escapeHTML(record.activity)}</h4>
                    <span class="status status-attended">${escapeHTML(record.status || 'Attendance Recorded')}</span>
                </div>
                <div class="record-meta">
                    <div class="meta-item"><b>Activity Code:</b> ${escapeHTML(record.code)}</div>
                    <div class="meta-item"><b>Check-in Method:</b> ${escapeHTML(record.method || 'QR Scan')}</div>
                    <div class="meta-item"><b>Check-in Date:</b> ${escapeHTML(record.date)}</div>
                    <div class="meta-item"><b>Check-in Time:</b> ${escapeHTML(record.time)}</div>
                </div>
            </article>`).join('');
        }
    }

    if (completedContainer) {
        if (completedActivities.length === 0) {
            completedContainer.innerHTML = `
            <div class="empty-state">
                <div class="empty-icon">✓</div>
                <h4>No Completed Activities Yet</h4>
                <p>Your completed activities and previous assignments will be displayed here after your attendance has been recorded.</p>
                <a href="my_assignments.php">View My Assignments</a>
            </div>`;
        } else {
            completedContainer.innerHTML = completedActivities.map(item => `
            <article class="record-card">
                <div class="record-top">
                    <h4>${escapeHTML(item.activity)}</h4>
                    <span class="status status-completed">Completed</span>
                </div>
                <div class="record-meta">
                    <div class="meta-item"><b>Reference / Code:</b> ${escapeHTML(item.code)}</div>
                    <div class="meta-item"><b>Location:</b> ${escapeHTML(item.location || 'Barangay Hall')}</div>
                    <div class="meta-item"><b>Participation Date:</b> ${escapeHTML(item.date)}</div>
                    <div class="meta-item"><b>Record Type:</b> ${escapeHTML(item.recordType || 'Community Participation')}</div>
                </div>
            </article>`).join('');
        }
    }
}

loadParticipation();