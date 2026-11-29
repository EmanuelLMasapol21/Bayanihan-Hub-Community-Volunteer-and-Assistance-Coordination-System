const users = Array.isArray(window.SERVER_USERS) ? window.SERVER_USERS : [];
const notifications = Array.isArray(window.SERVER_NOTIFICATIONS) ? window.SERVER_NOTIFICATIONS : [];
const selectedRecipients = new Set();

let activeModalNotification = null;

function escapeHTML(value) {
    return String(value ?? "").replace(/[&<>"']/g, character => ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#39;"
    }[character]));
}

function matchesRoleFilter(userAccountType, filterValue) {
    if (!filterValue) return true;
    if (filterValue === "Resident") {
        return userAccountType === "Resident" || userAccountType === "Both";
    }
    if (filterValue === "Volunteer") {
        return userAccountType === "Volunteer" || userAccountType === "Both";
    }
    return userAccountType === filterValue;
}

/* RENDER RECIPIENTS */
function renderRecipients() {
    const search = document.getElementById("recipientSearch").value.toLowerCase().trim();
    const roleFilter = document.getElementById("recipientRole").value;
    const statusFilter = document.getElementById("recipientStatus").value;

    const filtered = users.filter(user => {
        const name = (user.name || "").toLowerCase();
        const email = (user.email || "").toLowerCase();
        const uid = String(user.id);

        return (
            (!search || name.includes(search) || email.includes(search)) &&
            matchesRoleFilter(user.accountType, roleFilter) &&
            (!statusFilter || (user.status || "").toLowerCase() === statusFilter.toLowerCase())
        );
    });

    const list = document.getElementById("recipientList");

    if (!filtered.length) {
        list.innerHTML = `
            <div class="recipient-empty">
                No matching accounts found. Adjust your filters or add users in User Management.
            </div>
        `;
    } else {
        list.innerHTML = filtered.map(user => {
            const uid = String(user.id);
            const idEsc = escapeHTML(uid);
            const nameEsc = escapeHTML(user.name || "Unnamed User");
            const emailEsc = escapeHTML(user.email || "");
            const roleEsc = escapeHTML(user.accountType || "Resident");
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
                        <span class="recipient-name">${nameEsc}</span>
                        <span class="recipient-email">${emailEsc || "No email address registered"}</span>
                    </span>

                    <span class="role-tag">${roleEsc}</span>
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
    const search = document.getElementById("recipientSearch").value.toLowerCase().trim();
    const roleFilter = document.getElementById("recipientRole").value;
    const statusFilter = document.getElementById("recipientStatus").value;

    users.forEach(user => {
        const name = (user.name || "").toLowerCase();
        const email = (user.email || "").toLowerCase();
        const matches =
            (!search || name.includes(search) || email.includes(search)) &&
            matchesRoleFilter(user.accountType, roleFilter) &&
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

    document.getElementById("selectedCount").textContent = count + " selected";
    document.getElementById("recipientSummary").textContent = count + " recipient(s) selected";

    const hiddenContainer = document.getElementById("hiddenRecipientInputs");
    hiddenContainer.innerHTML = selected
        .map(u => `<input type="hidden" name="recipient_ids[]" value="${escapeHTML(String(u.id))}">`)
        .join("");
}

/* FORM SUBMISSION VALIDATION */
document.getElementById("notificationForm").addEventListener("submit", function (event) {
    const type = document.getElementById("notificationType").value;
    const method = document.getElementById("deliveryMethod").value;
    const subject = document.getElementById("notificationSubject").value.trim();
    const message = document.getElementById("notificationMessage").value.trim();
    const selected = getSelectedUsers();

    if (!type || !method || !subject || !message) {
        event.preventDefault();
        alert("Please complete all required fields.");
        return;
    }

    if (selected.length === 0) {
        event.preventDefault();
        alert("Please select at least one recipient before sending.");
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

    document.getElementById("totalNotifications").textContent = notifications.length;
    document.getElementById("totalAnnouncements").textContent = announcementCount;
    document.getElementById("totalEmails").textContent = emailCount;
}

/* RENDER NOTIFICATION HISTORY */
function renderNotifications() {
    const query = document.getElementById("searchInput").value.toLowerCase().trim();
    const typeFilter = document.getElementById("typeFilter").value;
    const methodFilter = document.getElementById("methodFilter").value;

    const filtered = notifications
        .map((notification, index) => ({ ...notification, _index: index }))
        .filter(notification => {
            const recipientNames = (notification.recipients || [])
                .map(r => (r.name || "") + " " + (r.email || ""))
                .join(" ");

            const searchable = `
                ${notification.displayId}
                ${recipientNames}
                ${notification.title}
                ${notification.type}
            `.toLowerCase();

            return (
                searchable.includes(query) &&
                (!typeFilter || notification.type === typeFilter) &&
                (!methodFilter || notification.method === methodFilter)
            );
        });

    const body = document.getElementById("notificationsBody");

    body.innerHTML = filtered.map(notification => {
        const recipients = notification.recipients || [];
        const count = notification.recipientCount || recipients.length || 0;

        return `
            <tr>
                <td><strong>${escapeHTML(notification.displayId)}</strong></td>

                <td>
                    <span class="name">${count} recipient(s)</span>
                    <span class="sub">
                        ${escapeHTML(recipients.slice(0, 2).map(r => r.name).join(", "))}
                        ${count > 2 ? " and more..." : ""}
                    </span>
                </td>

                <td>${escapeHTML(notification.title)}</td>
                <td>${escapeHTML(notification.type)}</td>

                <td>
                    <span class="pill ${notification.method === "Email" ? "email" : ""}">
                        ${escapeHTML(notification.method)}
                    </span>
                </td>

                <td>${escapeHTML(notification.dateLabel)}</td>

                <td>
                    <button class="action" type="button" onclick="viewNotification(${notification._index})">
                        View
                    </button>

                    <button class="action-delete" type="button" onclick="deleteNotification(${notification._index})">
                        Delete
                    </button>
                </td>
            </tr>
        `;
    }).join("");

    document.getElementById("emptyState").hidden = filtered.length !== 0;
    updateStatistics();
}

/* VIEW NOTIFICATION */
function viewNotification(index) {
    const notification = notifications[index];
    if (!notification) {
        alert("Notification not found.");
        return;
    }

    activeModalNotification = notification;
    const recipients = notification.recipients || [];

    const recipientText = recipients.map((recipient, idx) =>
        (idx + 1) + ". " + recipient.name +
        (recipient.email ? " (" + recipient.email + ")" : "") +
        " - " + recipient.role
    ).join("\n");

    document.getElementById("detailId").textContent = notification.displayId;
    document.getElementById("detailRecipients").textContent = recipientText || "No recipients";
    document.getElementById("detailSubject").textContent = notification.title;
    document.getElementById("detailType").textContent = notification.type;
    document.getElementById("detailMethod").textContent = notification.method;
    document.getElementById("detailMessage").textContent = notification.message;
    document.getElementById("detailDate").textContent = notification.dateLabel + " - " + notification.timeLabel;

    const emailBtn = document.getElementById("modalEmailBtn");
    const hasEmailRecipients = recipients.some(r => (r.email || "").trim() !== "");
    emailBtn.style.display = hasEmailRecipients ? "inline-block" : "none";

    document.getElementById("detailsModal").classList.add("show");
}

function buildMailtoLink(notification) {
    const emails = (notification.recipients || [])
        .map(r => (r.email || "").trim())
        .filter(Boolean);

    if (!emails.length) return null;

    return (
        "mailto:?bcc=" + encodeURIComponent(emails.join(",")) +
        "&subject=" + encodeURIComponent(notification.title) +
        "&body=" + encodeURIComponent(
            "Hello,\n\n" +
            notification.message +
            "\n\nRegards,\nBayanihan Hub Administration"
        )
    );
}

function openBatchEmail() {
    if (!activeModalNotification) return;
    const mailto = buildMailtoLink(activeModalNotification);
    if (!mailto) {
        alert("No valid recipient email addresses found.");
        return;
    }
    window.location.href = mailto;
}

/* CLOSE MODAL */
function closeModal() {
    document.getElementById("detailsModal").classList.remove("show");
    activeModalNotification = null;
}

/* DELETE NOTIFICATION */
function deleteNotification(index) {
    const notification = notifications[index];
    if (!notification) {
        alert("Notification not found.");
        return;
    }

    const confirmDelete = confirm(
        "Are you sure you want to permanently delete this notification?\n\n" +
        "Notification ID: " + notification.displayId + "\n" +
        "Subject: " + notification.title
    );

    if (!confirmDelete) return;

    document.getElementById("delTitleInput").value = notification.title;
    document.getElementById("delMessageInput").value = notification.message;
    document.getElementById("delCreatedAtInput").value = notification.rawCreatedAt;
    document.getElementById("deleteNotifForm").submit();
}

/* CLOSE MODAL WHEN CLICKING OUTSIDE */
document.getElementById("detailsModal").addEventListener("click", function (event) {
    if (event.target === this) closeModal();
});

/* INITIALIZE */
renderRecipients();
renderNotifications();

// Automatically trigger BCC email client if just sent with Email or Both
if (window.OPEN_EMAIL_BATCH) {
    const justSent = notifications.find(n => n.batchKey === window.OPEN_EMAIL_BATCH);
    if (justSent) {
        const mailto = buildMailtoLink(justSent);
        if (mailto) {
            setTimeout(() => {
                window.location.href = mailto;
            }, 300);
        }
    }
}