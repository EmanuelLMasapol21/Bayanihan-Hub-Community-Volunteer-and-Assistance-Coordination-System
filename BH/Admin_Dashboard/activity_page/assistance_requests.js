const requests = Array.isArray(window.SERVER_REQUESTS) ? window.SERVER_REQUESTS : [];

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
        "Pending": "pending",
        "Approved": "approved",
        "In Progress": "in-progress",
        "Rejected": "rejected",
        "Completed": "completed"
    };
    return classes[status] || "pending";
}

function populateDynamicTypes() {
    const select = document.getElementById("typeFilter");
    const existingValues = new Set(Array.from(select.options).map(opt => opt.value));

    requests.forEach(req => {
        const typeVal = (req.type || "").trim();
        if (typeVal && !existingValues.has(typeVal)) {
            const option = document.createElement("option");
            option.value = typeVal;
            option.textContent = typeVal;
            select.appendChild(option);
            existingValues.add(typeVal);
        }
    });
}

function updateStatistics() {
    document.getElementById("totalRequests").textContent = requests.length;

    document.getElementById("pendingRequests").textContent =
        requests.filter(item => item.status === "Pending").length;

    document.getElementById("approvedRequests").textContent =
        requests.filter(item =>
            item.status === "Approved" || item.status === "In Progress"
        ).length;

    document.getElementById("completedRequests").textContent =
        requests.filter(item => item.status === "Completed").length;
}

function renderRequests() {
    const query = document.getElementById("searchInput").value.trim().toLowerCase();
    const type = document.getElementById("typeFilter").value;
    const status = document.getElementById("statusFilter").value;

    const filtered = requests
        .map((request, index) => ({ ...request, _index: index }))
        .filter(request => {
            const fullName = [request.firstName, request.middleName, request.lastName]
                .filter(Boolean)
                .join(" ");

            const searchable = `
                ${request.displayId}
                ${fullName}
                ${request.email}
                ${request.phone}
                ${request.type}
            `.toLowerCase();

            return (
                searchable.includes(query) &&
                (!type || request.type === type) &&
                (!status || request.status === status)
            );
        });

    const tableBody = document.getElementById("requestTableBody");

    tableBody.innerHTML = filtered.map(request => {
        const fullName = [request.firstName, request.middleName, request.lastName]
            .filter(Boolean)
            .join(" ");

        return `
            <tr>
                <td>
                    <span class="request-id">${escapeHTML(request.displayId)}</span>
                </td>

                <td>
                    <span class="request-name">
                        ${escapeHTML(fullName)}
                    </span>
                    <span class="request-date">${escapeHTML(request.email || "No email")}</span>
                </td>

                <td>${escapeHTML(request.type)}</td>

                <td>${escapeHTML(request.dateLabel || request.date)}</td>

                <td>
                    <span class="pill ${statusClass(request.status)}">
                        ${escapeHTML(request.status)}
                    </span>
                </td>

                <td>
                    <div class="actions">
                        <button
                            class="action-btn"
                            type="button"
                            onclick="viewRequest(${request._index})"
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

function viewRequest(index) {
    const request = requests[index];
    if (!request) return;

    const fullName = [request.firstName, request.middleName, request.lastName]
        .filter(Boolean)
        .join(" ");

    document.getElementById("modalRequestDbId").value = request.dbId;
    document.getElementById("detailId").textContent = request.displayId;
    document.getElementById("detailDate").textContent = request.dateLabel || request.date;
    document.getElementById("detailName").textContent = fullName;
    document.getElementById("detailPhone").textContent = request.phone || "Not provided";
    document.getElementById("detailEmail").textContent = request.email || "Not provided";
    document.getElementById("detailType").textContent = request.type;
    document.getElementById("detailStatus").textContent = request.status;
    document.getElementById("detailUrgency").textContent = request.urgency || "Medium";
    document.getElementById("detailAddress").textContent = request.address || "Not provided";
    document.getElementById("detailReason").textContent = request.reason || "No description provided.";

    document.getElementById("progressStatus").value = request.status;
    document.getElementById("adminNote").value = request.note || "";

    document.getElementById("requestModal").classList.add("show");
}

function closeModal() {
    document.getElementById("requestModal").classList.remove("show");
}

function confirmSaveProgress() {
    const dbId = document.getElementById("modalRequestDbId").value;
    if (!dbId) {
        alert("No request selected.");
        return false;
    }
    return confirm("Save the updated request status and remarks?");
}

document.getElementById("requestModal").addEventListener("click", function (event) {
    if (event.target === this) {
        closeModal();
    }
});

populateDynamicTypes();
renderRequests();