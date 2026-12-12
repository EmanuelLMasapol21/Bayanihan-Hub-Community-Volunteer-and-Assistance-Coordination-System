const statusFilter = document.getElementById("statusFilter");
const requestRows = document.querySelectorAll("#requestTableBody tr");
const emptyState = document.getElementById("emptyState");
const tableScroll = document.querySelector(".table-scroll");

function filterRequests() {
    const selectedStatus = statusFilter ? statusFilter.value : "all";
    let visibleRows = 0;

    requestRows.forEach(function (row) {
        const rowStatus = row.getAttribute("data-status") || "";
        const shouldShow = selectedStatus === "all" || rowStatus === selectedStatus;

        row.style.display = shouldShow ? "" : "none";

        if (shouldShow) {
            visibleRows++;
        }
    });

    if (tableScroll) {
        tableScroll.hidden = visibleRows === 0;
    }

    if (emptyState) {
        emptyState.hidden = visibleRows !== 0;
        emptyState.style.display = visibleRows === 0 ? "block" : "none";
    }
}

if (statusFilter) {
    statusFilter.addEventListener("change", filterRequests);
}

filterRequests();