const activities = Array.isArray(window.SERVER_ACTIVITIES) ? window.SERVER_ACTIVITIES : [];
const allVolunteers = Array.isArray(window.SERVER_VOLUNTEERS) ? window.SERVER_VOLUNTEERS : [];

let scanner = null;
let generatedPayload = null;

function localDate() {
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
    const clean = String(rawCode ?? "").trim();
    return activities.find(a =>
        String(a.dbId) === clean ||
        a.displayId.toLowerCase() === clean.toLowerCase() ||
        (a.qrCode && a.qrCode.toLowerCase() === clean.toLowerCase())
    );
}

function populateActivities() {
    if (!activities.length) {
        const emptyOpt = '<option value="">No activities available (create one in Community Activities)</option>';
        document.getElementById("activitySelect").innerHTML = emptyOpt;
        document.getElementById("checkinActivity").innerHTML = emptyOpt;
        return;
    }

    const options = activities.map(a =>
        `<option value="${escapeHTML(a.dbId)}">${escapeHTML(a.title)} (${escapeHTML(a.displayId)})</option>`
    ).join("");

    document.getElementById("activitySelect").innerHTML = '<option value="">Select an activity</option>' + options;
    document.getElementById("checkinActivity").innerHTML = '<option value="">Select an activity</option>' + options;
}

function populateVolunteers() {
    const selectEl = document.getElementById("checkinVolunteer");
    if (!allVolunteers.length) {
        selectEl.innerHTML = '<option value="">No active volunteers/users found</option>';
        return;
    }

    const activity = activityById(document.getElementById("checkinActivity").value);
    const joinedIds = activity && Array.isArray(activity.participantIds)
        ? activity.participantIds.map(Number)
        : [];

    if (joinedIds.length > 0) {
        const joinedVols = allVolunteers.filter(v => joinedIds.includes(Number(v.dbId)));
        const otherVols = allVolunteers.filter(v => !joinedIds.includes(Number(v.dbId)));

        let html = '<option value="">Select a volunteer</option>';
        if (joinedVols.length) {
            html += `<optgroup label="Joined / Assigned Volunteers">` +
                joinedVols.map(v => `<option value="${escapeHTML(v.dbId)}">${escapeHTML(v.name)} (${escapeHTML(v.displayId)})</option>`).join("") +
                `</optgroup>`;
        }
        if (otherVols.length) {
            html += `<optgroup label="Other Registered Volunteers / Users">` +
                otherVols.map(v => `<option value="${escapeHTML(v.dbId)}">${escapeHTML(v.name)} - ${escapeHTML(v.accountType)}</option>`).join("") +
                `</optgroup>`;
        }
        selectEl.innerHTML = html;
    } else {
        selectEl.innerHTML = '<option value="">Select a volunteer</option>' +
            allVolunteers.map(v =>
                `<option value="${escapeHTML(v.dbId)}">${escapeHTML(v.name)} (${escapeHTML(v.accountType)})</option>`
            ).join("");
    }
}

document.getElementById("activitySelect").addEventListener("change", function () {
    const activity = activityById(this.value);
    if (activity && activity.activityDate) {
        document.getElementById("attendanceDate").value = activity.activityDate;
    }
});

document.getElementById("checkinActivity").addEventListener("change", function () {
    const activity = activityById(this.value);
    if (activity && activity.activityDate) {
        document.getElementById("checkinDate").value = activity.activityDate;
    }
    populateVolunteers();
});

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

    // Pre-fill the Volunteer Check-In form below
    document.getElementById("checkinActivity").value = String(activity.dbId);
    document.getElementById("checkinDate").value = date;
    document.getElementById("checkinMethod").value = "QR Scan";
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
        document.getElementById("scannerMessage").textContent = "Camera is active. Point it at an activity QR code.";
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
    document.getElementById("scannerBox").classList.remove("show");
}

async function handleScan(text) {
    const parts = String(text ?? "").trim().split("|");
    let activity = null;
    let scannedDate = localDate();

    if (parts.length === 3 && parts[0] === "BH-ATTENDANCE") {
        activity = activityByCode(parts[1]);
        if (parts[2]) scannedDate = parts[2];
    } else {
        activity = activityByCode(text);
    }

    if (!activity) {
        alert("Invalid or unrecognized Bayanihan Hub activity QR code.");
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
    alert(`QR code scanned!\nActivity: ${activity.title}\nDate: ${scannedDate}\n\nSelect the volunteer and click Record Check-In.`);
}

function validateCheckinForm() {
    const activityId = document.getElementById("checkinActivity").value;
    const volunteerId = document.getElementById("checkinVolunteer").value;
    const date = document.getElementById("checkinDate").value;

    if (!activityId || !volunteerId || !date) {
        alert("Please complete all check-in fields.");
        return false;
    }
    return true;
}

document.getElementById("attendanceDate").value = localDate();
document.getElementById("checkinDate").value = localDate();
populateActivities();
populateVolunteers();