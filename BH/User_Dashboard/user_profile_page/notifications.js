const notifications = Array.isArray(window.SERVER_USER_NOTIFICATIONS)
    ? window.SERVER_USER_NOTIFICATIONS
    : [];

let currentFilter = "all";

/* Update summary cards */
function updateSummary() {
    const total = notifications.length;
    const unread = notifications.filter(notification => !notification.read).length;
    const read = total - unread;

    document.getElementById("totalCount").textContent = total;
    document.getElementById("unreadCount").textContent = unread;
    document.getElementById("readCount").textContent = read;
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
        const status = notification.read
            ? `<span class="read-label">READ</span>`
            : `<span class="unread-label">UNREAD</span>`;

        const action = notification.read
            ? ""
            : `
                <button
                    class="action-btn"
                    type="button"
                    onclick="markAsRead(${Number(notification.id)})">
                    Mark as Read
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
                        ${action}
                    </div>

                </div>

            </article>
        `;
    }).join("");
}

/* Mark one notification as read in MySQL */
function markAsRead(id) {
    if (!id) return;
    document.getElementById("markReadIdInput").value = id;
    document.getElementById("markReadForm").submit();
}

/* Mark all notifications as read in MySQL */
function markAllAsRead() {
    const hasUnread = notifications.some(n => !n.read);
    if (!hasUnread) {
        alert("All notifications are already marked as read.");
        return;
    }
    document.getElementById("markAllReadForm").submit();
}

/* Filter notifications */
function setFilter(filter, button) {
    currentFilter = filter;

    document.querySelectorAll(".filter-btn").forEach(btn => {
        btn.classList.remove("active");
    });

    button.classList.add("active");
    displayNotifications();
}

/* Initial display */
displayNotifications();