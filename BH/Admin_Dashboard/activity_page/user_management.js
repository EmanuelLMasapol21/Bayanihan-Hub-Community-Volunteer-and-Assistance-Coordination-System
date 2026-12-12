const users = Array.isArray(window.SERVER_USERS) ? window.SERVER_USERS : [];

function escapeHTML(value) {
    return String(value ?? "").replace(/[&<>"']/g, char => ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#39;"
    }[char]));
}

function normalizeRole(user) {
    const rawRole = String(user.role || user.accountType || "User").trim().toLowerCase();
    return rawRole === "admin" ? "Admin" : "User";
}

function statusClass(status) {
    const normalized = String(status || "").trim().toLowerCase();
    if (normalized === "active") return "active-status";
    if (normalized === "suspended") return "suspended-status";
    return "inactive-status";
}

function renderUsers() {
    const query = (document.getElementById("searchInput")?.value || "").trim().toLowerCase();
    const roleFilter = document.getElementById("roleFilter")?.value || "";
    const statusFilter = document.getElementById("statusFilter")?.value || "";

    const filtered = users
        .map((user, index) => ({ ...user, _index: index }))
        .filter(user => {
            const fullName = `${user.firstName || ""} ${user.middleName || ""} ${user.lastName || ""}`.trim();
            const displayRole = normalizeRole(user);
            const searchable = `${user.displayId || ""} ${fullName} ${user.email || ""} ${user.phone || ""} ${user.skills || ""}`.toLowerCase();

            return (
                searchable.includes(query) &&
                (!roleFilter || displayRole === roleFilter) &&
                (!statusFilter || String(user.status || "").toLowerCase() === statusFilter.toLowerCase())
            );
        });

    const tbody = document.getElementById("userTableBody");
    if (tbody) {
        tbody.innerHTML = filtered.map(user => {
            const fullName = [user.firstName, user.middleName, user.lastName].filter(Boolean).join(" ");
            const displayRole = normalizeRole(user);
            const isAdmin = displayRole === "Admin";
            const pillClass = isAdmin ? "admin-pill" : "role-pill";

            return `
            <tr>
                <td>${escapeHTML(user.displayId)}</td>
                <td>
                    <span class="user-name">${escapeHTML(fullName)}${user.isCurrentUser ? " (You)" : ""}</span>
                    <span class="user-email">${escapeHTML(user.email)}</span>
                </td>
                <td>${escapeHTML(user.phone || "—")}</td>
                <td><span class="pill ${pillClass}">${escapeHTML(displayRole)}</span></td>
                <td>${escapeHTML(!isAdmin ? (user.skills || "Not provided") : "—")}</td>
                <td>${escapeHTML(!isAdmin ? (user.availability || "Flexible") : "—")}</td>
                <td>${escapeHTML(user.participation || "—")}</td>
                <td><span class="pill ${statusClass(user.status)}">${escapeHTML(user.status)}</span></td>
                <td>
                    <div class="actions">
                        <button class="action-btn" type="button" onclick="viewUser(${user._index})">View</button>
                        <button class="action-btn" type="button" onclick="editUser(${user._index})">Edit</button>
                    </div>
                </td>
            </tr>`;
        }).join("");
    }

    const emptyState = document.getElementById("emptyState");
    if (emptyState) emptyState.hidden = filtered.length !== 0;

    const totalEl = document.getElementById("totalUsers");
    if (totalEl) totalEl.textContent = users.length;

    const activeEl = document.getElementById("activeUsers");
    if (activeEl) activeEl.textContent = users.filter(u => String(u.status || "").toLowerCase() === "active").length;

    const regularEl = document.getElementById("regularUsers");
    if (regularEl) regularEl.textContent = users.filter(u => normalizeRole(u) === "User").length;

    const participatingEl = document.getElementById("participatingUsers");
    if (participatingEl) {
        participatingEl.textContent = users.filter(u => ["Participating", "Completed Activity"].includes(u.participation)).length;
    }
}

function viewUser(index) {
    const user = users[index];
    if (!user) return;

    const fullName = [user.firstName, user.middleName, user.lastName].filter(Boolean).join(" ");
    const displayRole = normalizeRole(user);
    const isAdmin = displayRole === "Admin";

    const fields = [
        ["User ID", user.displayId],
        ["Full Name", fullName],
        ["Email Address", user.email],
        ["Contact Number", user.phone || "Not provided"],
        ["Birth Date", user.birthDate || "Not provided"],
        ["Gender", user.gender || "Prefer not to say"],
        ["Complete Address", user.address || "Not provided"],
        ["Role", displayRole],
        ["Account Status", user.status],
        ["Skills", !isAdmin ? (user.skills || "Not provided") : "Not applicable"],
        ["Availability", !isAdmin ? (user.availability || "Flexible") : "Not applicable"],
        ["Participation Status", user.participation || "—"],
        ["Date Registered", user.createdAt || "—"]
    ];

    const detailsContainer = document.getElementById("userDetails");
    if (detailsContainer) {
        detailsContainer.innerHTML = fields.map(([label, value]) =>
            `<div class="detail-item"><span>${escapeHTML(label)}</span><strong>${escapeHTML(value)}</strong></div>`
        ).join("");
    }

    document.getElementById("detailsModal")?.classList.add("show");
}

function closeDetails() {
    document.getElementById("detailsModal")?.classList.remove("show");
}

function editUser(index) {
    const user = users[index];
    if (!user) return;

    const fullName = [user.firstName, user.middleName, user.lastName].filter(Boolean).join(" ");

    const idEl = document.getElementById("editUserId");
    const nameEl = document.getElementById("editUserName");
    const emailEl = document.getElementById("editUserEmail");
    const skillsEl = document.getElementById("skills");
    const availEl = document.getElementById("availability");
    const statusEl = document.getElementById("status");
    const titleEl = document.getElementById("modalTitle");
    const modalEl = document.getElementById("userModal");

    if (idEl) idEl.value = user.dbId;
    if (nameEl) nameEl.textContent = fullName + (user.isCurrentUser ? " (You)" : "");
    if (emailEl) emailEl.textContent = user.email || "";
    if (skillsEl) skillsEl.value = user.skills || "";
    if (availEl) availEl.value = user.availability || "Flexible";
    if (statusEl) statusEl.value = String(user.status || "active").toLowerCase();
    if (titleEl) titleEl.textContent = "Edit User Status & Skills";
    if (modalEl) modalEl.classList.add("show");
}

function closeModal() {
    document.getElementById("userModal")?.classList.remove("show");
}

document.getElementById("userModal")?.addEventListener("click", function (event) {
    if (event.target === this) closeModal();
});

document.getElementById("detailsModal")?.addEventListener("click", function (event) {
    if (event.target === this) closeDetails();
});

document.addEventListener("keydown", function (event) {
    if (event.key === "Escape") {
        closeModal();
        closeDetails();
    }
});

renderUsers();