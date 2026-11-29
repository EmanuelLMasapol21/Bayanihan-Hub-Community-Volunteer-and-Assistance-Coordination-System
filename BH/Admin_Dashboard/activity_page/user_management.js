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

function statusClass(status) {
    if (status === "Active") return "active-status";
    if (status === "Suspended") return "suspended-status";
    return "inactive-status";
}

function renderUsers() {
    const query = document.getElementById("searchInput").value.trim().toLowerCase();
    const roleFilter = document.getElementById("roleFilter").value;
    const statusFilter = document.getElementById("statusFilter").value;

    const filtered = users
        .map((user, index) => ({ ...user, _index: index }))
        .filter(user => {
            const fullName = `${user.firstName} ${user.middleName} ${user.lastName}`.trim();
            const searchable = `${user.displayId} ${fullName} ${user.email} ${user.phone}`.toLowerCase();
            return (
                searchable.includes(query) &&
                (!roleFilter || user.accountType === roleFilter) &&
                (!statusFilter || user.status === statusFilter)
            );
        });

    document.getElementById("userTableBody").innerHTML = filtered.map(user => {
        const fullName = [user.firstName, user.middleName, user.lastName].filter(Boolean).join(" ");
        const isVolunteerType = user.accountType === "Volunteer" || user.accountType === "Both";
        const pillClass = isVolunteerType ? "volunteer-pill" : "role-pill";

        const promoteBtn = user.accountType !== "Admin"
            ? `<button class="action-btn" type="button" onclick="promoteToAdmin(${user._index})">Make Admin</button>`
            : "";

        const deleteBtn = !user.isCurrentUser
            ? `<button class="action-btn delete" type="button" onclick="deleteUser(${user._index})">Delete</button>`
            : "";

        return `
        <tr>
            <td>${escapeHTML(user.displayId)}</td>
            <td>
                <span class="user-name">${escapeHTML(fullName)}${user.isCurrentUser ? " (You)" : ""}</span>
                <span class="user-email">${escapeHTML(user.email)}</span>
            </td>
            <td>${escapeHTML(user.phone || "—")}</td>
            <td><span class="pill ${pillClass}">${escapeHTML(user.accountType)}</span></td>
            <td>${escapeHTML(isVolunteerType ? (user.skills || "Not provided") : "—")}</td>
            <td>${escapeHTML(isVolunteerType ? (user.availability || "Flexible") : "—")}</td>
            <td>${escapeHTML(user.participation)}</td>
            <td><span class="pill ${statusClass(user.status)}">${escapeHTML(user.status)}</span></td>
            <td>
                <div class="actions">
                    <button class="action-btn" type="button" onclick="viewUser(${user._index})">View</button>
                    <button class="action-btn" type="button" onclick="editUser(${user._index})">Edit</button>
                    ${promoteBtn}
                    ${deleteBtn}
                </div>
            </td>
        </tr>`;
    }).join("");

    document.getElementById("emptyState").hidden = filtered.length !== 0;
    document.getElementById("totalUsers").textContent = users.length;
    document.getElementById("activeUsers").textContent = users.filter(u => u.status === "Active").length;
    document.getElementById("volunteerUsers").textContent = users.filter(u => u.accountType === "Volunteer" || u.accountType === "Both").length;
    document.getElementById("participatingUsers").textContent = users.filter(u => ["Participating", "Completed Activity"].includes(u.participation)).length;
}

function viewUser(index) {
    const user = users[index];
    if (!user) return;

    const fullName = [user.firstName, user.middleName, user.lastName].filter(Boolean).join(" ");
    const isVolunteerType = user.accountType === "Volunteer" || user.accountType === "Both";

    const fields = [
        ["User ID", user.displayId],
        ["Full Name", fullName],
        ["Email Address", user.email],
        ["Contact Number", user.phone || "Not provided"],
        ["Birth Date", user.birthDate || "Not provided"],
        ["Gender", user.gender || "Prefer not to say"],
        ["Complete Address", user.address || "Not provided"],
        ["Account Type", user.accountType],
        ["System Role", user.role.toUpperCase()],
        ["Account Status", user.status],
        ["Volunteer Skills", isVolunteerType ? (user.skills || "Not provided") : "Not applicable"],
        ["Availability", isVolunteerType ? (user.availability || "Flexible") : "Not applicable"],
        ["Participation Status", user.participation],
        ["Date Registered", user.createdAt]
    ];

    document.getElementById("userDetails").innerHTML = fields.map(([label, value]) =>
        `<div class="detail-item"><span>${escapeHTML(label)}</span><strong>${escapeHTML(value)}</strong></div>`
    ).join("");

    document.getElementById("detailsModal").classList.add("show");
}

function closeDetails() {
    document.getElementById("detailsModal").classList.remove("show");
}

function openAddModal() {
    document.getElementById("userForm").reset();
    document.getElementById("formAction").value = "create_user";
    document.getElementById("editUserId").value = "";
    document.getElementById("birthDate").value = "2000-01-01";
    document.getElementById("gender").value = "Prefer not to say";
    document.getElementById("accountType").value = "Resident";
    document.getElementById("status").value = "active";

    const pwdInput = document.getElementById("password");
    pwdInput.required = true;
    pwdInput.placeholder = "Minimum 8 characters (required for new account)";
    document.getElementById("passwordLabel").textContent = "Password *";

    document.getElementById("modalTitle").textContent = "Add New User / Admin";
    document.getElementById("userModal").classList.add("show");
    document.getElementById("firstName").focus();
}

function editUser(index) {
    const user = users[index];
    if (!user) return;

    document.getElementById("formAction").value = "update_user";
    document.getElementById("editUserId").value = user.dbId;
    document.getElementById("firstName").value = user.firstName;
    document.getElementById("middleName").value = user.middleName || "";
    document.getElementById("lastName").value = user.lastName;
    document.getElementById("email").value = user.email;
    document.getElementById("phone").value = user.phone || "";
    document.getElementById("birthDate").value = user.birthDate || "2000-01-01";
    document.getElementById("gender").value = user.gender || "Prefer not to say";
    document.getElementById("address").value = user.address || "";
    document.getElementById("skills").value = user.skills || "";
    document.getElementById("availability").value = user.availability || "Flexible";
    document.getElementById("accountType").value = user.accountType;
    document.getElementById("status").value = user.status.toLowerCase();

    const pwdInput = document.getElementById("password");
    pwdInput.value = "";
    pwdInput.required = false;
    pwdInput.placeholder = "Leave blank to keep current password";
    document.getElementById("passwordLabel").textContent = "New Password (Optional)";

    document.getElementById("modalTitle").textContent = "Edit User Account";
    document.getElementById("userModal").classList.add("show");
}

function closeModal() {
    document.getElementById("userModal").classList.remove("show");
}

function promoteToAdmin(index) {
    const user = users[index];
    if (!user) return;

    const fullName = [user.firstName, user.lastName].filter(Boolean).join(" ");
    if (confirm(`Promote ${fullName} (${user.email}) to System Admin? They will be able to access the Admin Dashboard.`)) {
        document.getElementById("promoteUserId").value = user.dbId;
        document.getElementById("promoteForm").submit();
    }
}

function deleteUser(index) {
    const user = users[index];
    if (!user) return;

    const fullName = [user.firstName, user.lastName].filter(Boolean).join(" ");
    if (confirm(`Are you sure you want to permanently delete ${fullName}?`)) {
        document.getElementById("deleteUserId").value = user.dbId;
        document.getElementById("deleteForm").submit();
    }
}

document.getElementById("userModal").addEventListener("click", function(event) {
    if (event.target === this) closeModal();
});

document.getElementById("detailsModal").addEventListener("click", function(event) {
    if (event.target === this) closeDetails();
});

document.addEventListener("keydown", function(event) {
    if (event.key === "Escape") {
        closeModal();
        closeDetails();
    }
});

renderUsers();