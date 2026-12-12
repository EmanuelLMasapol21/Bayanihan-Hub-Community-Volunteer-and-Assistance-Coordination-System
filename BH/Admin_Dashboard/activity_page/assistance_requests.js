const requests = Array.isArray(window.SERVER_REQUESTS) ? window.SERVER_REQUESTS : [];
const assignableUsers = Array.isArray(window.ASSIGNABLE_USERS) ? window.ASSIGNABLE_USERS : [];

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
        "For Verification": "for-verification",
        "Rejected": "rejected",
        "Completed": "completed"
    };
    return classes[status] || "pending";
}

function isCompletionFlagDone(request) {
    const flag = String(request.completionFlag || "").trim().toLowerCase();
    return flag === "done" || flag === "submitted" || request.status === "For Verification" || request.status === "Completed";
}

function completionFlagBadge(request) {
    if (request.status === "Completed") {
        return `<span class="pill flag-done">Verified Done</span>`;
    }
    if (isCompletionFlagDone(request)) {
        return `<span class="pill for-verification">Done — Needs Review</span>`;
    }
    return `<span class="pill flag-pending">Still Pending</span>`;
}

function populateDynamicTypes() {
    const select = document.getElementById("typeFilter");
    if (!select) return;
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
    const totalEl = document.getElementById("totalRequests");
    const pendingEl = document.getElementById("pendingRequests");
    const verifyEl = document.getElementById("verificationRequests");
    const completedEl = document.getElementById("completedRequests");

    if (totalEl) totalEl.textContent = requests.length;

    if (pendingEl) {
        pendingEl.textContent = requests.filter(item =>
            ["Pending", "Approved", "In Progress"].includes(item.status)
        ).length;
    }

    if (verifyEl) {
        verifyEl.textContent = requests.filter(item =>
            item.status === "For Verification" || (isCompletionFlagDone(item) && item.status !== "Completed")
        ).length;
    }

    if (completedEl) {
        completedEl.textContent = requests.filter(item => item.status === "Completed").length;
    }
}

function renderRequests() {
    const query = (document.getElementById("searchInput")?.value || "").trim().toLowerCase();
    const type = document.getElementById("typeFilter")?.value || "";
    const status = document.getElementById("statusFilter")?.value || "";

    const filtered = requests
        .map((request, index) => ({ ...request, _index: index }))
        .filter(request => {
            const fullName = [request.firstName, request.middleName, request.lastName]
                .filter(Boolean)
                .join(" ");
            const assignedNames = Array.isArray(request.assignedUserNames)
                ? request.assignedUserNames.join(" ")
                : "";

            const searchable = `
                ${request.displayId || ""}
                ${fullName}
                ${request.email || ""}
                ${request.phone || ""}
                ${request.type || ""}
                ${assignedNames}
            `.toLowerCase();

            return (
                searchable.includes(query) &&
                (!type || request.type === type) &&
                (!status || request.status === status)
            );
        });

    const tableBody = document.getElementById("requestTableBody");
    if (tableBody) {
        tableBody.innerHTML = filtered.map(request => {
            const fullName = [request.firstName, request.middleName, request.lastName]
                .filter(Boolean)
                .join(" ");

            const assignedList = Array.isArray(request.assignedUserNames) && request.assignedUserNames.length > 0
                ? `<div class="assigned-list">${request.assignedUserNames.map(name => `<span class="assigned-tag">${escapeHTML(name)}</span>`).join("")}</div>`
                : `<span style="color:#7188a3;">Unassigned</span>`;

            return `
                <tr>
                    <td>
                        <span class="request-id">${escapeHTML(request.displayId)}</span>
                        <span class="request-date">${escapeHTML(request.dateLabel || request.date || "")}</span>
                    </td>

                    <td>
                        <span class="request-name">${escapeHTML(fullName)}</span>
                        <span class="request-date">${escapeHTML(request.email || "No email")}</span>
                    </td>

                    <td>${escapeHTML(request.type)}</td>

                    <td>${assignedList}</td>

                    <td>${completionFlagBadge(request)}</td>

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
                                onclick="viewAndEditRequest(${request._index})"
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

function renderAssignableChecklist(selectedIds, applicantUserId) {
    const container = document.getElementById("assignableUsersList");
    if (!container) return;

    const selectedSet = new Set((selectedIds || []).map(id => Number(id)));
    const searchInput = document.getElementById("userAssignSearch");
    if (searchInput) searchInput.value = "";

    const eligibleUsers = assignableUsers.filter(u => Number(u.id) !== Number(applicantUserId));

    if (eligibleUsers.length === 0) {
        container.innerHTML = `<div style="padding:8px; color:#7188a3; font-size:11px;">No active community users available for assignment.</div>`;
        updateAssignedCount();
        return;
    }

    container.innerHTML = eligibleUsers.map(user => {
        const uid = Number(user.id);
        const checked = selectedSet.has(uid) ? "checked" : "";
        const searchText = `${user.name} ${user.skills || ""} ${user.availability || ""}`.toLowerCase();

        return `
            <label class="assign-option" data-search="${escapeHTML(searchText)}">
                <input
                    type="checkbox"
                    name="assigned_users[]"
                    value="${uid}"
                    ${checked}
                    onchange="updateAssignedCount()"
                >
                <div class="assign-option-info">
                    <strong>${escapeHTML(user.name)}</strong>
                    <small>Skills: ${escapeHTML(user.skills || "General Support")} &bull; ${escapeHTML(user.availability || "Flexible")}</small>
                </div>
            </label>
        `;
    }).join("");

    updateAssignedCount();
}

function filterAssignableUsers() {
    const query = (document.getElementById("userAssignSearch")?.value || "").trim().toLowerCase();
    document.querySelectorAll("#assignableUsersList .assign-option").forEach(option => {
        const text = option.getAttribute("data-search") || "";
        option.style.display = text.includes(query) ? "flex" : "none";
    });
}

function updateAssignedCount() {
    const checkedCount = document.querySelectorAll('#assignableUsersList input[type="checkbox"]:checked').length;
    const hint = document.getElementById("assignedCountHint");
    if (hint) {
        hint.textContent = checkedCount === 1
            ? "1 community user assigned"
            : `${checkedCount} community users assigned`;
    }
}

function renderProofSection(request) {
    const flagEl = document.getElementById("detailCompletionFlag");
    const submittedByEl = document.getElementById("detailSubmittedBy");
    const notesEl = document.getElementById("detailCompletionNotes");
    const previewEl = document.getElementById("detailProofPreview");

    const doneFlag = isCompletionFlagDone(request);

    if (flagEl) {
        if (request.status === "Completed") {
            flagEl.className = "pill flag-done";
            flagEl.textContent = "Verified Done";
        } else if (doneFlag) {
            flagEl.className = "pill for-verification";
            flagEl.textContent = "Done — Awaiting Admin Review";
        } else {
            flagEl.className = "pill flag-pending";
            flagEl.textContent = "Still Pending";
        }
    }

    if (submittedByEl) {
        if (request.completedByName) {
            const timeLabel = request.completedAtLabel ? ` on ${request.completedAtLabel}` : "";
            submittedByEl.textContent = `Completion submitted by ${request.completedByName}${timeLabel}.`;
        } else if (doneFlag) {
            submittedByEl.textContent = "Marked done by an assigned user. Review proof below before confirming Completed.";
        } else {
            submittedByEl.textContent = "No completion proof submitted yet by assigned user.";
        }
    }

    if (notesEl) {
        const notes = (request.completionNotes || "").trim();
        if (notes !== "") {
            notesEl.hidden = false;
            notesEl.textContent = `User Completion Note: ${notes}`;
        } else {
            notesEl.hidden = true;
            notesEl.textContent = "";
        }
    }

    if (previewEl) {
        const proofPath = (request.completionProof || "").trim();
        if (proofPath !== "") {
            previewEl.hidden = false;
            const safeUrl = escapeHTML(proofPath);
            const isImage = /\.(jpg|jpeg|png|gif|webp)$/i.test(proofPath);

            previewEl.innerHTML = isImage
                ? `<img src="${safeUrl}" alt="Completion Proof"><a class="proof-link" href="${safeUrl}" target="_blank" rel="noopener">Open Full-Size Proof Image</a>`
                : `<a class="proof-link" href="${safeUrl}" target="_blank" rel="noopener">View Uploaded Completion Proof Document</a>`;
        } else {
            previewEl.hidden = true;
            previewEl.innerHTML = "";
        }
    }
}

function viewAndEditRequest(index) {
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

    renderProofSection(request);
    renderAssignableChecklist(request.assignedUserIds || [], request.userId || 0);

    document.getElementById("progressStatus").value = request.status;
    document.getElementById("adminNote").value = request.note || "";

    document.getElementById("requestModal").classList.add("show");
}

function closeModal() {
    document.getElementById("requestModal")?.classList.remove("show");
}

function confirmSaveProgress() {
    const dbId = document.getElementById("modalRequestDbId")?.value;
    if (!dbId) {
        alert("No request selected.");
        return false;
    }
    return confirm("Save the assigned users, status, and remarks for this assistance request?");
}

document.getElementById("requestModal")?.addEventListener("click", function (event) {
    if (event.target === this) {
        closeModal();
    }
});

document.addEventListener("keydown", function (event) {
    if (event.key === "Escape") {
        closeModal();
    }
});

populateDynamicTypes();
renderRequests();