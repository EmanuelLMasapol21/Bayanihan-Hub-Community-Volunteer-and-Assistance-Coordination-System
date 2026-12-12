const notifications = Array.isArray(window.SERVER_USER_NOTIFICATIONS)
    ? window.SERVER_USER_NOTIFICATIONS
    : [];

let currentFilter = "all";

/* Update summary cards */
function updateSummary() {
    const total = notifications.length;
    const unread = notifications.filter(notification => !notification.read).length;
    const read = total - unread;

    const totalEl = document.getElementById("totalCount");
    const unreadEl = document.getElementById("unreadCount");
    const readEl = document.getElementById("readCount");
    const markAllBtn = document.querySelector(".mark-all-btn");

    if (totalEl) totalEl.textContent = total;
    if (unreadEl) unreadEl.textContent = unread;
    if (readEl) readEl.textContent = read;
    if (markAllBtn) {
        markAllBtn.disabled = unread === 0;
        markAllBtn.style.opacity = unread === 0 ? "0.55" : "1";
        markAllBtn.style.cursor = unread === 0 ? "not-allowed" : "pointer";
    }
}

/* Prevent HTML injection */
function escapeHTML(value) {
    return String(value ?? "").replace(/[&<>"']/g, character => ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#039;"
    }[character]));
}

/* Display notifications */
function displayNotifications() {
    updateSummary();

    const container = document.getElementById("notificationList");
    if (!container) return;

    let filtered = notifications;

    if (currentFilter === "unread") {
        filtered = notifications.filter(item => !item.read);
    }

    if (currentFilter === "read") {
        filtered = notifications.filter(item => item.read);
    }

    if (filtered.length === 0) {
        container.innerHTML = `
            <div class="empty-state">
                <div class="empty-icon">🔔</div>
                <h4>No Notifications Found</h4>
                <p>
                    There are currently no notifications under this category.
                    New updates will appear here when available.
                </p>
            </div>
        `;
        return;
    }

    container.innerHTML = filtered.map(notification => {
        const nid = Number(notification.id);
        const status = notification.read
            ? `<span class="read-label">READ</span>`
            : `<span class="unread-label">UNREAD</span>`;

        const markReadBtn = notification.read
            ? ""
            : `
                <button
                    class="action-btn"
                    type="button"
                    onclick="markAsRead(${nid})">
                    Mark as Read
                </button>
            `;

        const deleteBtn = `
            <button
                class="action-btn delete-btn"
                type="button"
                onclick="deleteNotification(${nid})">
                Delete
            </button>
        `;

        return `
            <article class="notification-item ${notification.read ? "" : "unread"}">

                <div class="notification-icon">
                    ${escapeHTML(notification.icon || "📢")}
                </div>

                <div class="notification-body">

                    <div class="notification-top">
                        <h4>${escapeHTML(notification.title)}</h4>
                        ${status}
                    </div>

                    <p style="white-space:pre-line;">
                        ${escapeHTML(notification.message)}
                    </p>

                    <span class="notification-date">
                        ${escapeHTML(notification.date)}
                        &bull;
                        ${escapeHTML(notification.time)}
                    </span>

                    <div class="notification-actions">
                        ${markReadBtn}
                        ${deleteBtn}
                    </div>

                </div>

            </article>
        `;
    }).join("");
}

/* Mark one notification as read in MySQL */
function markAsRead(id) {
    if (!id) return;
    const input = document.getElementById("markReadIdInput");
    const form = document.getElementById("markReadForm");
    if (input && form) {
        input.value = id;
        form.submit();
    }
}

/* Delete one notification in MySQL */
function deleteNotification(id) {
    if (!id) return;
    if (!confirm("Delete this notification?")) return;
    const input = document.getElementById("deleteNotifIdInput");
    const form = document.getElementById("deleteNotifForm");
    if (input && form) {
        input.value = id;
        form.submit();
    }
}

/* Mark all notifications as read in MySQL */
function markAllAsRead() {
    const hasUnread = notifications.some(n => !n.read);
    if (!hasUnread) return;
    const form = document.getElementById("markAllReadForm");
    if (form) form.submit();
}

/* Filter notifications */
function setFilter(filter, button) {
    currentFilter = filter;

    document.querySelectorAll(".filter-btn").forEach(btn => {
        btn.classList.remove("active");
    });

    if (button) button.classList.add("active");
    displayNotifications();
}

/* Initial display */
displayNotifications();