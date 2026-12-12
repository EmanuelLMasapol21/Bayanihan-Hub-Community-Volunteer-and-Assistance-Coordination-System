const activities = Array.isArray(window.SERVER_ACTIVITIES) ? window.SERVER_ACTIVITIES : [];
const allUsers = Array.isArray(window.SERVER_VOLUNTEERS) ? window.SERVER_VOLUNTEERS : [];

let scanner = null;
let generatedPayload = null;

function localDate() {
    if (typeof window.TODAY_DATE === "string" && /^\d{4}-\d{2}-\d{2}$/.test(window.TODAY_DATE)) {
        return window.TODAY_DATE;
    }
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
}

function escapeHTML(v) {
    return String(v ?? "").replace(/[&<>"']/g, c => ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#39;"
    }[c]));
}

function activityById(id) {
    const numId = Number(id);
    return activities.find(a => Number(a.dbId) === numId);
}

function activityByCode(rawCode) {
    const clean = String(rawCode ?? "").trim().toLowerCase();
    return activities.find(a =>
        String(a.dbId) === clean ||
        (a.displayId && a.displayId.toLowerCase() === clean) ||
        (a.qrCode && a.qrCode.toLowerCase() === clean)
    );
}

function userByCode(rawCode) {
    const clean = String(rawCode ?? "").trim().toLowerCase();
    return allUsers.find(u =>
        String(u.dbId) === clean ||
        (u.displayId && u.displayId.toLowerCase() === clean)
    );
}

function updateCheckinPreview() {
    const method = document.getElementById("checkinMethod")?.value || "Manual";
    const activity = activityById(document.getElementById("checkinActivity")?.value);
    const userId = Number(document.getElementById("checkinVolunteer")?.value || 0);
    const user = allUsers.find(u => Number(u.dbId) === userId);
    const dateVal = document.getElementById("checkinDate")?.value || "";

    const titleEl = document.getElementById("checkinModeTitle");
    const infoEl = document.getElementById("checkinModeInfo");
    if (!titleEl || !infoEl) return;

    titleEl.textContent = method === "QR Scan"
        ? "QR Scan Check-In Mode Active"
        : "Manual Check-In Ready";

    if (activity && user) {
        infoEl.textContent = `Ready to record ${user.name} (${user.displayId}) for "${activity.title}" on ${dateVal}.`;
    } else if (activity) {
        infoEl.textContent = `Activity "${activity.title}" selected. Choose a community user or scan their User QR ID.`;
    } else {
        infoEl.textContent = "Select an activity and community user (or scan a QR code). The exact check-in timestamp is saved automatically to MySQL.";
    }
}

function populateActivities() {
    const selectA = document.getElementById("activitySelect");
    const selectB = document.getElementById("checkinActivity");
    if (!selectA || !selectB) return;

    if (!activities.length) {
        const emptyOpt = '<option value="">No activities available (create one in Community Activities)</option>';
        selectA.innerHTML = emptyOpt;
        selectB.innerHTML = emptyOpt;
        return;
    }

    const options = activities.map(a =>
        `<option value="${escapeHTML(a.dbId)}">${escapeHTML(a.title)} (${escapeHTML(a.displayId)})</option>`
    ).join("");

    selectA.innerHTML = '<option value="">Select an activity</option>' + options;
    selectB.innerHTML = '<option value="">Select an activity</option>' + options;
}

function populateVolunteers() {
    const selectEl = document.getElementById("checkinVolunteer");
    if (!selectEl) return;

    if (!allUsers.length) {
        selectEl.innerHTML = '<option value="">No active community users found</option>';
        return;
    }

    const activity = activityById(document.getElementById("checkinActivity")?.value);
    const joinedIds = activity && Array.isArray(activity.participantIds)
        ? activity.participantIds.map(Number)
        : [];

    if (joinedIds.length > 0) {
        const assignedUsers = allUsers.filter(u => joinedIds.includes(Number(u.dbId)));
        const otherUsers = allUsers.filter(u => !joinedIds.includes(Number(u.dbId)));

        let html = '<option value="">Select a community user</option>';
        if (assignedUsers.length) {
            html += `<optgroup label="Assigned / Joined Users">` +
                assignedUsers.map(u => `<option value="${escapeHTML(u.dbId)}">${escapeHTML(u.name)} (${escapeHTML(u.displayId)})</option>`).join("") +
                `</optgroup>`;
        }
        if (otherUsers.length) {
            html += `<optgroup label="Other Active Community Users">` +
                otherUsers.map(u => `<option value="${escapeHTML(u.dbId)}">${escapeHTML(u.name)} (${escapeHTML(u.displayId)})</option>`).join("") +
                `</optgroup>`;
        }
        selectEl.innerHTML = html;
    } else {
        selectEl.innerHTML = '<option value="">Select a community user</option>' +
            allUsers.map(u =>
                `<option value="${escapeHTML(u.dbId)}">${escapeHTML(u.name)} (${escapeHTML(u.displayId)})</option>`
            ).join("");
    }

    updateCheckinPreview();
}

document.getElementById("activitySelect")?.addEventListener("change", function () {
    const activity = activityById(this.value);
    if (activity && activity.activityDate) {
        document.getElementById("attendanceDate").value = activity.activityDate;
    }
});

document.getElementById("checkinActivity")?.addEventListener("change", function () {
    const activity = activityById(this.value);
    if (activity && activity.activityDate) {
        document.getElementById("checkinDate").value = activity.activityDate;
    }
    populateVolunteers();
});

document.getElementById("checkinVolunteer")?.addEventListener("change", updateCheckinPreview);
document.getElementById("checkinDate")?.addEventListener("change", updateCheckinPreview);

function generateQR() {
    if (typeof QRCode === "undefined") {
        alert("QR Code library could not load. Check your internet connection.");
        return;
    }

    const id = document.getElementById("activitySelect").value;
    const date = document.getElementById("attendanceDate").value;
    const activity = activityById(id);

    if (!activity || !date) {
        alert("Please select an activity and attendance date.");
        return;
    }

    generatedPayload = `BH-ATTENDANCE|${activity.dbId}|${date}`;
    const box = document.getElementById("qrcode");
    box.innerHTML = "";
    new QRCode(box, {
        text: generatedPayload,
        width: 180,
        height: 180,
        colorDark: "#073b70",
        colorLight: "#ffffff",
        correctLevel: QRCode.CorrectLevel.H
    });

    document.getElementById("qrInfo").textContent = `${activity.title} | ${date} | ${activity.displayId}`;
    document.getElementById("downloadQR").disabled = false;

    // Sync the check-in form below
    document.getElementById("checkinActivity").value = String(activity.dbId);
    document.getElementById("checkinDate").value = date;
    populateVolunteers();
}

function downloadQR() {
    if (!generatedPayload) {
        alert("Generate a QR code first.");
        return;
    }
    const box = document.getElementById("qrcode");
    const canvas = box.querySelector("canvas");
    const img = box.querySelector("img");
    const url = canvas ? canvas.toDataURL("image/png") : (img ? img.src : null);

    if (!url) {
        alert("QR image is not ready.");
        return;
    }

    const a = document.createElement("a");
    a.href = url;
    a.download = "BayanihanHub-Activity-QR.png";
    a.click();
}

async function startScanner() {
    if (typeof Html5Qrcode === "undefined") {
        alert("QR scanner library could not load. Check your internet connection.");
        return;
    }
    if (scanner) return;

    document.getElementById("scannerBox").classList.add("show");
    document.getElementById("scannerMessage").textContent = "Starting camera...";
    scanner = new Html5Qrcode("reader");

    try {
        await scanner.start(
            { facingMode: "environment" },
            { fps: 10, qrbox: { width: 220, height: 220 } },
            handleScan,
            () => {}
        );
        document.getElementById("scannerMessage").textContent = "Camera active. Scan an Activity QR code or a User ID QR code.";
    } catch (e) {
        scanner = null;
        document.getElementById("scannerMessage").textContent = "Camera access failed. Allow camera permission and use HTTPS or localhost.";
    }
}

async function stopScanner() {
    if (scanner) {
        try {
            await scanner.stop();
            scanner.clear();
        } catch (e) {}
        scanner = null;
    }
    document.getElementById("scannerBox")?.classList.remove("show");
}

async function handleScan(text) {
    const raw = String(text ?? "").trim();
    const parts = raw.split("|");

    // Case 1: User QR Code (BH-USER|<id> or BH-U002)
    if ((parts.length === 2 && parts[0] === "BH-USER") || /^BH-U\d+$/i.test(raw)) {
        const userCode = parts.length === 2 ? parts[1] : raw;
        const matchedUser = userByCode(userCode);
        if (!matchedUser) {
            alert("Unrecognized Bayanihan Hub User QR code.");
            return;
        }

        await stopScanner();
        document.getElementById("checkinMethod").value = "QR Scan";
        document.getElementById("checkinVolunteer").value = String(matchedUser.dbId);
        updateCheckinPreview();

        const selectedActId = document.getElementById("checkinActivity").value;
        if (selectedActId) {
            if (confirm(`Scanned User: ${matchedUser.name} (${matchedUser.displayId})\n\nRecord check-in now for the selected activity?`)) {
                document.getElementById("checkinForm").submit();
            }
        } else {
            document.getElementById("checkinActivity").scrollIntoView({ behavior: "smooth", block: "center" });
            alert(`User QR scanned: ${matchedUser.name} (${matchedUser.displayId}).\nNow select the Community Activity and click Record Check-In.`);
        }
        return;
    }

    // Case 2: Activity QR Code (BH-ATTENDANCE|<id>|<date> or BH-CA001)
    let activity = null;
    let scannedDate = localDate();

    if (parts.length === 3 && parts[0] === "BH-ATTENDANCE") {
        activity = activityByCode(parts[1]);
        if (parts[2] && /^\d{4}-\d{2}-\d{2}$/.test(parts[2])) {
            scannedDate = parts[2];
        }
    } else {
        activity = activityByCode(raw);
    }

    if (!activity) {
        alert("Invalid or unrecognized Bayanihan Hub QR code.");
        return;
    }

    document.getElementById("activitySelect").value = String(activity.dbId);
    document.getElementById("attendanceDate").value = scannedDate;
    document.getElementById("checkinActivity").value = String(activity.dbId);
    document.getElementById("checkinDate").value = scannedDate;
    document.getElementById("checkinMethod").value = "QR Scan";
    populateVolunteers();

    await stopScanner();
    document.getElementById("checkinActivity").scrollIntoView({ behavior: "smooth", block: "center" });
    alert(`Activity QR scanned!\nActivity: ${activity.title}\nDate: ${scannedDate}\n\nSelect the community user (or scan their User QR) and click Record Check-In.`);
}

function validateCheckinForm() {
    const activityId = document.getElementById("checkinActivity").value;
    const userId = document.getElementById("checkinVolunteer").value;
    const date = document.getElementById("checkinDate").value;

    if (!activityId || !userId || !date) {
        alert("Please select an activity, community user, and check-in date.");
        return false;
    }

    if (!/^\d{4}-\d{2}-\d{2}$/.test(date)) {
        alert("Please enter a valid check-in date.");
        return false;
    }

    return true;
}

document.getElementById("attendanceDate").value = localDate();
document.getElementById("checkinDate").value = localDate();
populateActivities();
populateVolunteers();
updateCheckinPreview();