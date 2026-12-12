const users = Array.isArray(window.SERVER_USERS) ? window.SERVER_USERS : [];
const notifications = Array.isArray(window.SERVER_NOTIFICATIONS) ? window.SERVER_NOTIFICATIONS : [];
const selectedRecipients = new Set();

function escapeHTML(value) {
    return String(value ?? "").replace(/[&<>"']/g, character => ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#39;"
    }[character]));
}

function normalizeNotificationType(rawType) {
    const clean = String(rawType ?? "").trim();
    if (clean === "Assistance Request Decision") return "Assistance Request Update";
    if (clean === "Volunteer Assignment") return "Activity Assignment";
    return clean || "General Announcement";
}

function methodPillClass(method) {
    const clean = String(method ?? "").trim();
    if (clean === "Email") return "email";
    if (clean === "Both") return "both";
    return "";
}

function methodDisplayLabel(method) {
    const clean = String(method ?? "").trim();
    if (clean === "Email") return "Email Only";
    if (clean === "Both") return "Announcement & Email";
    return "Announcement Only";
}

/* RENDER RECIPIENTS */
function renderRecipients() {
    const search = (document.getElementById("recipientSearch")?.value || "").toLowerCase().trim();
    const statusFilter = document.getElementById("recipientStatus")?.value || "";

    const filtered = users.filter(user => {
        const name = (user.name || "").toLowerCase();
        const email = (user.email || "").toLowerCase();
        const displayId = (user.displayId || "").toLowerCase();

        return (
            (!search || name.includes(search) || email.includes(search) || displayId.includes(search)) &&
            (!statusFilter || (user.status || "").toLowerCase() === statusFilter.toLowerCase())
        );
    });

    const list = document.getElementById("recipientList");
    if (!list) return;

    if (!filtered.length) {
        list.innerHTML = `
            <div class="recipient-empty">
                No matching community users found. Adjust your filters or check User Management.
            </div>
        `;
    } else {
        list.innerHTML = filtered.map(user => {
            const uid = String(user.id);
            const idEsc = escapeHTML(uid);
            const nameEsc = escapeHTML(user.name || "Unnamed User");
            const displayIdEsc = escapeHTML(user.displayId || "");
            const emailEsc = escapeHTML(user.email || "");
            const checked = selectedRecipients.has(uid) ? "checked" : "";

            return `
                <label class="recipient-item">
                    <input
                        type="checkbox"
                        data-recipient-id="${idEsc}"
                        ${checked}
                        onchange="toggleRecipient(this)"
                    >

                    <span class="recipient-info">
                        <span class="recipient-name">${nameEsc} ${displayIdEsc ? `(${displayIdEsc})` : ""}</span>
                        <span class="recipient-email">${emailEsc || "No email address registered"}</span>
                    </span>

                    <span class="role-tag">User</span>
                </label>
            `;
        }).join("");
    }

    updateRecipientCount();
}

/* SELECT / DESELECT RECIPIENT */
function toggleRecipient(checkbox) {
    const id = String(checkbox.dataset.recipientId);
    if (checkbox.checked) {
        selectedRecipients.add(id);
    } else {
        selectedRecipients.delete(id);
    }
    updateRecipientCount();
}

/* SELECT ALL VISIBLE */
function selectAllVisible() {
    const search = (document.getElementById("recipientSearch")?.value || "").toLowerCase().trim();
    const statusFilter = document.getElementById("recipientStatus")?.value || "";

    users.forEach(user => {
        const name = (user.name || "").toLowerCase();
        const email = (user.email || "").toLowerCase();
        const displayId = (user.displayId || "").toLowerCase();
        const matches =
            (!search || name.includes(search) || email.includes(search) || displayId.includes(search)) &&
            (!statusFilter || (user.status || "").toLowerCase() === statusFilter.toLowerCase());

        if (matches) {
            selectedRecipients.add(String(user.id));
        }
    });

    renderRecipients();
}

/* CLEAR SELECTION */
function clearRecipients() {
    selectedRecipients.clear();
    renderRecipients();
}

/* GET SELECTED USERS */
function getSelectedUsers() {
    return users.filter(user => selectedRecipients.has(String(user.id)));
}

/* UPDATE RECIPIENT COUNT & HIDDEN FORM INPUTS */
function updateRecipientCount() {
    const selected = getSelectedUsers();
    const count = selected.length;

    const countEl = document.getElementById("selectedCount");
    const summaryEl = document.getElementById("recipientSummary");
    if (countEl) countEl.textContent = `${count} selected`;
    if (summaryEl) summaryEl.textContent = `${count} user(s) selected`;

    const hiddenContainer = document.getElementById("hiddenRecipientInputs");
    if (hiddenContainer) {
        hiddenContainer.innerHTML = selected
            .map(u => `<input type="hidden" name="recipient_ids[]" value="${escapeHTML(String(u.id))}">`)
            .join("");
    }
}

/* FORM SUBMISSION VALIDATION */
document.getElementById("notificationForm")?.addEventListener("submit", function (event) {
    const type = document.getElementById("notificationType")?.value || "";
    const method = document.getElementById("deliveryMethod")?.value || "";
    const subject = (document.getElementById("notificationSubject")?.value || "").trim();
    const message = (document.getElementById("notificationMessage")?.value || "").trim();
    const selected = getSelectedUsers();

    if (!type || !method || !subject || !message) {
        event.preventDefault();
        alert("Please complete all required fields without blank spaces.");
        return;
    }

    if (selected.length === 0) {
        event.preventDefault();
        alert("Please select at least one community user recipient before sending.");
        return;
    }

    if (method === "Email" || method === "Both") {
        const withEmail = selected.filter(u => (u.email || "").trim() !== "");
        if (withEmail.length === 0) {
            event.preventDefault();
            alert("None of the selected recipients have a registered email address.");
            return;
        }
    }

    updateRecipientCount();
});

/* UPDATE STATISTICS */
function updateStatistics() {
    const announcementCount = notifications.filter(n =>
        n.method === "Announcement" || n.method === "Both"
    ).length;

    const emailCount = notifications.filter(n =>
        n.method === "Email" || n.method === "Both"
    ).length;

    const totalEl = document.getElementById("totalNotifications");
    const annEl = document.getElementById("totalAnnouncements");
    const emailEl = document.getElementById("totalEmails");

    if (totalEl) totalEl.textContent = notifications.length;
    if (annEl) annEl.textContent = announcementCount;
    if (emailEl) emailEl.textContent = emailCount;
}

/* RENDER NOTIFICATION HISTORY */
function renderNotifications() {
    const query = (document.getElementById("searchInput")?.value || "").toLowerCase().trim();
    const typeFilter = document.getElementById("typeFilter")?.value || "";
    const methodFilter = document.getElementById("methodFilter")?.value || "";

    const filtered = notifications
        .map((notification, index) => ({ ...notification, _index: index }))
        .filter(notification => {
            const normalizedType = normalizeNotificationType(notification.type);
            const recipientNames = (notification.recipients || [])
                .map(r => `${r.name || ""} ${r.email || ""}`)
                .join(" ");

            const searchable = `
                ${notification.displayId || ""}
                ${recipientNames}
                ${notification.title || ""}
                ${normalizedType}
            `.toLowerCase();

            return (
                searchable.includes(query) &&
                (!typeFilter || normalizedType === typeFilter) &&
                (!methodFilter || notification.method === methodFilter)
            );
        });

    const body = document.getElementById("notificationsBody");
    if (body) {
        body.innerHTML = filtered.map(notification => {
            const recipients = notification.recipients || [];
            const count = notification.recipientCount || recipients.length || 0;
            const normalizedType = normalizeNotificationType(notification.type);

            return `
                <tr>
                    <td><strong>${escapeHTML(notification.displayId)}</strong></td>

                    <td>
                        <span class="name">${count} user(s)</span>
                        <span class="sub">
                            ${escapeHTML(recipients.slice(0, 2).map(r => r.name).join(", "))}
                            ${count > 2 ? " and more..." : ""}
                        </span>
                    </td>

                    <td>${escapeHTML(notification.title)}</td>
                    <td>${escapeHTML(normalizedType)}</td>

                    <td>
                        <span class="pill ${methodPillClass(notification.method)}">
                            ${escapeHTML(methodDisplayLabel(notification.method))}
                        </span>
                    </td>

                    <td>${escapeHTML(notification.dateLabel)}</td>

                    <td>
                        <button class="action" type="button" onclick="viewNotification(${notification._index})">
                            View
                        </button>
                    </td>
                </tr>
            `;
        }).join("");
    }

    const emptyEl = document.getElementById("emptyState");
    if (emptyEl) emptyEl.hidden = filtered.length !== 0;

    updateStatistics();
}

/* VIEW NOTIFICATION */
function viewNotification(index) {
    const notification = notifications[index];
    if (!notification) {
        alert("Notification not found.");
        return;
    }

    const recipients = notification.recipients || [];
    const recipientText = recipients.map((recipient, idx) =>
        `${idx + 1}. ${recipient.name}${recipient.email ? ` (${recipient.email})` : ""} — User`
    ).join("\n");

    document.getElementById("detailId").textContent = notification.displayId;
    document.getElementById("detailRecipients").textContent = recipientText || "No recipients";
    document.getElementById("detailSubject").textContent = notification.title;
    document.getElementById("detailType").textContent = normalizeNotificationType(notification.type);
    document.getElementById("detailMethod").textContent = methodDisplayLabel(notification.method);
    document.getElementById("detailMessage").textContent = notification.message;
    document.getElementById("detailDate").textContent = `${notification.dateLabel} — ${notification.timeLabel}`;

    document.getElementById("detailsModal")?.classList.add("show");
}

/* CLOSE MODAL */
function closeModal() {
    document.getElementById("detailsModal")?.classList.remove("show");
}

document.getElementById("detailsModal")?.addEventListener("click", function (event) {
    if (event.target === this) closeModal();
});

document.addEventListener("keydown", function (event) {
    if (event.key === "Escape") closeModal();
});

/* INITIALIZE */
renderRecipients();
renderNotifications();