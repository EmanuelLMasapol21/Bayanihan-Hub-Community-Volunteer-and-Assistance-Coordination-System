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

        const totalEl = document.getElementById("totalLogs");
        const todayEl = document.getElementById("todayLogs");
        const moduleEl = document.getElementById("moduleCount");

        if (totalEl) totalEl.textContent = sortedLogs.length;
        if (todayEl) todayEl.textContent = todayCount;
        if (moduleEl) {
            moduleEl.textContent = new Set(sortedLogs.map(log => log.module || "General")).size;
        }

        populateModules(sortedLogs);

        const searchInput = document.getElementById("searchLogs");
        const moduleSelect = document.getElementById("filterModule");
        const dateSelect = document.getElementById("filterDate");
        const tbody = document.getElementById("logsTableBody");

        if (!tbody) return;

        const search = searchInput ? searchInput.value.trim().toLowerCase() : "";
        const moduleFilter = moduleSelect ? moduleSelect.value : "all";
        const dateFilter = dateSelect ? dateSelect.value : "all";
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

    const searchEl = document.getElementById("searchLogs");
    const moduleFilterEl = document.getElementById("filterModule");
    const dateFilterEl = document.getElementById("filterDate");

    if (searchEl) searchEl.addEventListener("input", renderLogs);
    if (moduleFilterEl) moduleFilterEl.addEventListener("change", renderLogs);
    if (dateFilterEl) dateFilterEl.addEventListener("change", renderLogs);

    renderLogs();
})();