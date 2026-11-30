(function () {
    const logs = Array.isArray(window.SERVER_USER_ACTIVITY_LOGS)
        ? [...window.SERVER_USER_ACTIVITY_LOGS]
        : [];

    function escapeHTML(value) {
        return String(value ?? "").replace(/[&<>"']/g, function (character) {
            return {
                "&": "&amp;",
                "<": "&lt;",
                ">": "&gt;",
                '"': "&quot;",
                "'": "&#039;"
            }[character];
        });
    }

    function isToday(date) {
        const now = new Date();
        return date.getFullYear() === now.getFullYear()
            && date.getMonth() === now.getMonth()
            && date.getDate() === now.getDate();
    }

    function populateModules(records) {
        const select = document.getElementById("filterModule");
        if (!select) return;

        const current = select.value;
        const modules = [...new Set(records.map(log => log.module || "General"))]
            .sort((a, b) => a.localeCompare(b));

        select.innerHTML = '<option value="all">All Modules</option>' +
            modules.map(module =>
                '<option value="' + escapeHTML(module) + '">' +
                escapeHTML(module) + '</option>'
            ).join("");

        if (modules.includes(current)) {
            select.value = current;
        }
    }

    function renderLogs() {
        const sortedLogs = [...logs].sort((a, b) => {
            const timeA = a.timestamp ? new Date(a.timestamp).getTime() : 0;
            const timeB = b.timestamp ? new Date(b.timestamp).getTime() : 0;
            return timeB - timeA;
        });

        const todayCount = sortedLogs.filter(log => {
            if (!log.timestamp) return false;
            const date = new Date(log.timestamp);
            return !isNaN(date) && isToday(date);
        }).length;

        document.getElementById("totalLogs").textContent = sortedLogs.length;
        document.getElementById("todayLogs").textContent = todayCount;
        document.getElementById("moduleCount").textContent =
            new Set(sortedLogs.map(log => log.module || "General")).size;

        populateModules(sortedLogs);

        const search = document.getElementById("searchLogs").value.trim().toLowerCase();
        const moduleFilter = document.getElementById("filterModule").value;
        const dateFilter = document.getElementById("filterDate").value;
        const now = new Date();

        const filtered = sortedLogs.filter(log => {
            const description = String(log.description || "");
            const moduleName = String(log.module || "General");
            const date = log.timestamp ? new Date(log.timestamp) : null;
            const validDate = date && !isNaN(date);

            const matchesSearch = (description + " " + moduleName)
                .toLowerCase().includes(search);
            const matchesModule = moduleFilter === "all" || moduleName === moduleFilter;

            let matchesDate = true;
            if (dateFilter === "today") {
                matchesDate = validDate && isToday(date);
            } else if (dateFilter === "7days") {
                matchesDate = validDate && (now - date) <= 7 * 24 * 60 * 60 * 1000;
            } else if (dateFilter === "30days") {
                matchesDate = validDate && (now - date) <= 30 * 24 * 60 * 60 * 1000;
            }

            return matchesSearch && matchesModule && matchesDate;
        });

        const tbody = document.getElementById("logsTableBody");

        if (filtered.length === 0) {
            const hasLogs = sortedLogs.length > 0;
            tbody.innerHTML = '<tr><td colspan="4" class="log-empty">' +
                '<strong>' + (hasLogs ? 'No matching activity found' : 'No activity records yet') + '</strong>' +
                (hasLogs ? 'Try changing your search or filters.' : 'Your activity history will appear here.') +
                '</td></tr>';
            return;
        }

        tbody.innerHTML = filtered.map(log => {
            let dateText = log.dateLabel || "Unknown";
            let timeText = log.timeLabel || "Unknown";

            if ((!log.dateLabel || !log.timeLabel) && log.timestamp) {
                const date = new Date(log.timestamp);
                if (!isNaN(date)) {
                    dateText = date.toLocaleDateString();
                    timeText = date.toLocaleTimeString([], {
                        hour: "2-digit",
                        minute: "2-digit"
                    });
                }
            }

            return '<tr>' +
                '<td>' + escapeHTML(log.description || "Activity recorded") + '</td>' +
                '<td><span class="log-module">' + escapeHTML(log.module || "General") + '</span></td>' +
                '<td>' + escapeHTML(dateText) + '</td>' +
                '<td>' + escapeHTML(timeText) + '</td>' +
                '</tr>';
        }).join("");
    }

    document.getElementById("searchLogs").addEventListener("input", renderLogs);
    document.getElementById("filterModule").addEventListener("change", renderLogs);
    document.getElementById("filterDate").addEventListener("change", renderLogs);

    document.getElementById("clearLogs").addEventListener("click", function () {
        if (logs.length === 0) {
            alert("You do not have any activity logs to clear.");
            return;
        }
        if (!confirm("Are you sure you want to clear all your activity logs from the database?")) {
            return;
        }
        document.getElementById("clearLogsForm").submit();
    });

    renderLogs();
})();