const serverData = window.SERVER_REPORTS_DATA || {};

function getUsers() {
    return Array.isArray(serverData.users) ? serverData.users : [];
}

function getRequests() {
    return Array.isArray(serverData.requests) ? serverData.requests : [];
}

function getAttendance() {
    return Array.isArray(serverData.attendance) ? serverData.attendance : [];
}

function getParticipation() {
    return Array.isArray(serverData.participation) ? serverData.participation : [];
}

function getActivities() {
    return Array.isArray(serverData.activities) ? serverData.activities : [];
}

function displayDate(value) {
    if (!value || value === "N/A") return "N/A";
    const parts = String(value).slice(0, 10).split("-");
    if (parts.length !== 3) return String(value);
    const date = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
    return Number.isNaN(date.getTime())
        ? String(value)
        : date.toLocaleDateString("en-US", { month: "short", day: "2-digit", year: "numeric" });
}

function safe(value) {
    return String(value ?? "").replace(/[&<>"']/g, char => ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#039;"
    }[char]));
}

function isCompleted(record) {
    const status = String(record?.status || "").trim().toLowerCase();
    return ["completed", "complete", "finished", "done"].includes(status);
}

function updateSummary() {
    const usersEl = document.getElementById("totalUsers");
    const reqEl = document.getElementById("totalRequests");
    const attEl = document.getElementById("totalAttendance");
    const actEl = document.getElementById("totalActivities");

    if (usersEl) usersEl.textContent = getUsers().length;
    if (reqEl) reqEl.textContent = getRequests().length;
    if (attEl) attEl.textContent = getAttendance().length;
    if (actEl) actEl.textContent = getActivities().filter(isCompleted).length;
}

const reports = {
    users: {
        title: "Registered Users Report",
        headers: ["User ID", "Full Name", "Email", "Contact Number", "Account Type", "Status"],
        source: getUsers,
        row: r => [
            r.id || "N/A",
            r.name || "N/A",
            r.email || "N/A",
            r.phone || "N/A",
            r.role || "User",
            r.status || "Active"
        ],
        search: r => [r.id, r.name, r.email, r.phone, r.role, r.status]
    },
    requests: {
        title: "Assistance Requests Report",
        headers: ["Request ID", "Applicant", "Request Type", "Date", "Status"],
        source: getRequests,
        row: r => [
            r.id || "N/A",
            r.applicant || "N/A",
            r.requestType || "N/A",
            displayDate(r.date),
            r.status || "Pending"
        ],
        search: r => [r.id, r.applicant, r.requestType, r.status]
    },
    attendance: {
        title: "User Attendance Report",
        headers: ["Attendance ID", "Community User", "Activity", "Date", "Time", "Method", "Status"],
        source: getAttendance,
        row: r => [
            r.id || "N/A",
            r.volunteer || "N/A",
            r.activityName || "N/A",
            displayDate(r.date),
            r.time || "N/A",
            r.method || "QR Scan",
            r.status || "Present"
        ],
        search: r => [r.id, r.volunteer, r.activityName, r.method, r.status]
    },
    participation: {
        title: "User Participation Report",
        headers: ["Record ID", "Community User", "Activity", "Date", "Category", "Status"],
        source: getParticipation,
        row: r => [
            r.id || "N/A",
            r.volunteer || "N/A",
            r.activityName || "N/A",
            displayDate(r.date),
            r.assignment || "Community Service",
            r.status || "Joined"
        ],
        search: r => [r.id, r.volunteer, r.activityName, r.assignment, r.status]
    },
    activities: {
        title: "Completed Community Activities Report",
        headers: ["Activity ID", "Activity Name", "Date", "Location", "Description", "Status"],
        source: () => getActivities().filter(isCompleted),
        row: r => [
            r.id || "N/A",
            r.title || "N/A",
            displayDate(r.date),
            r.location || "N/A",
            r.description || "N/A",
            r.status || "Completed"
        ],
        search: r => [r.id, r.title, r.location, r.description, r.status]
    }
};

let currentHeaders = [];
let currentRows = [];

function withinDateRange(record) {
    const start = document.getElementById("startDate")?.value || "";
    const end = document.getElementById("endDate")?.value || "";
    if (!start && !end) return true;

    const rawDate = String(record?.date || "").slice(0, 10);
    if (!rawDate) return false;

    if (start && rawDate < start) return false;
    if (end && rawDate > end) return false;
    return true;
}

function generateReport() {
    const type = document.getElementById("reportType")?.value || "users";
    const definition = reports[type] || reports.users;
    const query = (document.getElementById("searchReport")?.value || "").trim().toLowerCase();

    const records = definition.source().filter(record => {
        if (!withinDateRange(record)) return false;
        if (!query) return true;
        return definition.search(record).some(value =>
            String(value ?? "").toLowerCase().includes(query)
        );
    });

    currentHeaders = definition.headers;
    currentRows = records.map(definition.row);

    const titleEl = document.getElementById("reportTitle");
    const countEl = document.getElementById("recordCount");
    const headEl = document.getElementById("reportHead");
    const body = document.getElementById("reportBody");

    if (titleEl) titleEl.textContent = definition.title;
    if (countEl) {
        countEl.textContent = records.length + (records.length === 1 ? " record found" : " records found");
    }

    if (headEl) {
        headEl.innerHTML = "<tr>" + currentHeaders.map(item => `<th>${safe(item)}</th>`).join("") + "</tr>";
    }

    if (!body) return;

    if (!currentRows.length) {
        body.innerHTML = `<tr><td colspan="${currentHeaders.length}" class="empty-message">
            No matching records found for the selected report category and filters.
        </td></tr>`;
        return;
    }

    body.innerHTML = currentRows.map(row =>
        "<tr>" + row.map((cell, index) => {
            const value = safe(cell);
            if (index === row.length - 1) {
                return `<td><span class="status review">${value}</span></td>`;
            }
            return `<td>${value}</td>`;
        }).join("") + "</tr>"
    ).join("");
}

function exportCSV() {
    if (!currentRows.length) {
        alert("There are no records to export. Generate a report first.");
        return;
    }

    const csvRows = [currentHeaders, ...currentRows];
    const csv = csvRows.map(row => row.map(value =>
        '"' + String(value ?? "").replace(/"/g, '""') + '"'
    ).join(",")).join("\r\n");

    const blob = new Blob(["\uFEFF" + csv], { type: "text/csv;charset=utf-8;" });
    const url = URL.createObjectURL(blob);
    const link = document.createElement("a");
    link.href = url;
    link.download = (document.getElementById("reportType")?.value || "bayanihan") + "_report.csv";
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
}

function printReport() {
    if (!currentRows.length) {
        alert("There are no records to print. Generate a report first.");
        return;
    }

    const printWindow = window.open("", "_blank");
    if (!printWindow) {
        alert("Please allow pop-ups to print the report.");
        return;
    }

    const title = document.getElementById("reportTitle")?.textContent || "Bayanihan Hub Report";
    const headings = currentHeaders.map(value => `<th>${safe(value)}</th>`).join("");
    const rows = currentRows.map(row =>
        "<tr>" + row.map(value => `<td>${safe(value)}</td>`).join("") + "</tr>"
    ).join("");

    printWindow.document.write(`<!DOCTYPE html>
    <html><head><title>${safe(title)}</title>
    <style>
        body{font-family:Arial,sans-serif;padding:25px;color:#123b68}
        h2{color:#07539b;margin-bottom:6px}
        p{font-size:12px;margin-bottom:18px}
        table{width:100%;border-collapse:collapse}
        th,td{border:1px solid #d9eaf4;padding:9px;text-align:left;font-size:11px}
        th{background:#edf6fb;color:#084783}
    </style></head><body>
    <h2>Bayanihan Hub</h2>
    <p>Community Volunteer and Assistance Coordination System</p>
    <h3>${safe(title)}</h3>
    <p>Generated on: ${new Date().toLocaleString()}</p>
    <table><thead><tr>${headings}</tr></thead><tbody>${rows}</tbody></table>
    </body></html>`);

    printWindow.document.close();
    printWindow.focus();
    printWindow.print();
}

function resetFilters() {
    const typeEl = document.getElementById("reportType");
    const searchEl = document.getElementById("searchReport");
    const startEl = document.getElementById("startDate");
    const endEl = document.getElementById("endDate");

    if (typeEl) typeEl.value = "users";
    if (searchEl) searchEl.value = "";
    if (startEl) startEl.value = "";
    if (endEl) endEl.value = "";
    generateReport();
}

document.addEventListener("DOMContentLoaded", function () {
    updateSummary();
    generateReport();
});