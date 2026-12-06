<?php
session_start();
date_default_timezone_set('Asia/Manila');
require_once '../../db_connect.php';

// 1. SECURITY & ROLE GUARD: Only 'admin' can access this page
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role'])) {
    header("Location: ../../Login_Register/login.php");
    exit;
}

if ($_SESSION['user_role'] !== 'admin') {
    header("Location: ../../User_Dashboard/user_profile_page/userdashboard.php");
    exit;
}

$currentAdminId = (int)$_SESSION['user_id'];
$adminName = $_SESSION['user_name'] ?? 'Administrator';
$adminInitial = strtoupper(substr(trim($adminName), 0, 1)) ?: 'A';

$flashMessage = '';
$flashType = '';

function recordAttendanceLog($conn, $adminId, $action, $details) {
    try {
        $stmt = $conn->prepare("INSERT INTO activity_logs (user_id, action, details) VALUES (?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("iss", $adminId, $action, $details);
            $stmt->execute();
            $stmt->close();
        }
    } catch (Throwable $e) {
        // Ignore if activity_logs table is not yet created
    }
}

// 2. HANDLE VOLUNTEER CHECK-IN SUBMISSION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'record_checkin') {
    $activityId  = (int)($_POST['activity_id'] ?? 0);
    $volunteerId = (int)($_POST['user_id'] ?? 0);
    $checkinDate = trim($_POST['checkin_date'] ?? date('Y-m-d'));
    $method      = trim($_POST['checkin_method'] ?? 'Manual');
    $status      = trim($_POST['attendance_status'] ?? 'Present');

    if (!in_array($method, ['QR Scan', 'Manual'], true)) {
        $method = 'Manual';
    }
    if (!in_array($status, ['Present', 'Late'], true)) {
        $status = 'Present';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $checkinDate)) {
        $checkinDate = date('Y-m-d');
    }

    if ($activityId <= 0 || $volunteerId <= 0) {
        $flashMessage = 'Please select both a community activity and a volunteer before recording check-in.';
        $flashType = 'error';
    } else {
        try {
            // Check for duplicate check-in
            $dupStmt = $conn->prepare("SELECT id FROM attendance_records WHERE activity_id = ? AND user_id = ? LIMIT 1");
            $dupStmt->bind_param("ii", $activityId, $volunteerId);
            $dupStmt->execute();
            $dupRes = $dupStmt->get_result();
            $alreadyCheckedIn = ($dupRes && $dupRes->num_rows > 0);
            $dupStmt->close();

            if ($alreadyCheckedIn) {
                $flashMessage = 'Duplicate attendance blocked! This volunteer has already checked in for this activity.';
                $flashType = 'error';
            } else {
                // Fetch activity title and qr_code_token first
                $actTitle = "Activity #{$activityId}";
                $actQrToken = null;
                $actStmt = $conn->prepare("SELECT title, qr_code_token FROM activities WHERE id = ? LIMIT 1");
                $actStmt->bind_param("i", $activityId);
                $actStmt->execute();
                if ($actRow = $actStmt->get_result()->fetch_assoc()) {
                    $actTitle = $actRow['title'];
                    $actQrToken = $actRow['qr_code_token'];
                }
                $actStmt->close();

                $checkInDateTime = $checkinDate . ' ' . date('H:i:s');

                $insStmt = $conn->prepare(
                    "INSERT INTO attendance_records (activity_id, user_id, qr_token, scan_method, time_in, status, verified_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                );
                $insStmt->bind_param("iissssi", $activityId, $volunteerId, $actQrToken, $method, $checkInDateTime, $status, $currentAdminId);

                if ($insStmt->execute()) {
                    $insStmt->close();

                    $volName = "User #{$volunteerId}";
                    $volStmt = $conn->prepare("SELECT first_name, middle_name, last_name FROM users WHERE id = ? LIMIT 1");
                    $volStmt->bind_param("i", $volunteerId);
                    $volStmt->execute();
                    if ($volRow = $volStmt->get_result()->fetch_assoc()) {
                        $volName = trim(implode(' ', array_filter([
                            $volRow['first_name'],
                            $volRow['middle_name'],
                            $volRow['last_name']
                        ])));
                    }
                    $volStmt->close();

                    recordAttendanceLog(
                        $conn,
                        $currentAdminId,
                        'Recorded volunteer attendance',
                        "Checked in {$volName} for {$actTitle} ({$method} - {$status})"
                    );

                    header("Location: qr_attendance.php?msg=checked_in&vol=" . urlencode($volName) . "&act=" . urlencode($actTitle));
                    exit;
                } else {
                    $flashMessage = 'Unable to save attendance record. Please try again.';
                    $flashType = 'error';
                    $insStmt->close();
                }
            }
        } catch (Throwable $e) {
            $flashMessage = 'Database error while recording attendance. Ensure the activities and attendance_records tables exist.';
            $flashType = 'error';
        }
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'checked_in') {
    $volLabel = trim($_GET['vol'] ?? 'Volunteer');
    $actLabel = trim($_GET['act'] ?? 'Community Activity');
    $flashMessage = "Attendance recorded successfully for {$volLabel} in \"{$actLabel}\"!";
    $flashType = 'success';
}

// 3. FETCH PARTICIPANT MAPPINGS PER ACTIVITY
$activityParticipantsMap = [];
try {
    $partRes = $conn->query("SELECT activity_id, user_id FROM activity_participants WHERE status != 'Cancelled'");
    if ($partRes) {
        while ($pRow = $partRes->fetch_assoc()) {
            $aid = (int)$pRow['activity_id'];
            $uid = (int)$pRow['user_id'];
            if (!isset($activityParticipantsMap[$aid])) {
                $activityParticipantsMap[$aid] = [];
            }
            $activityParticipantsMap[$aid][] = $uid;
        }
    }
} catch (Throwable $e) {
    $activityParticipantsMap = [];
}

// 4. FETCH COMMUNITY ACTIVITIES FROM MYSQL
$activitiesList = [];
try {
    $actRes = $conn->query(
        "SELECT id, title, activity_date, qr_code_token, status
         FROM activities
         WHERE status != 'Cancelled'
         ORDER BY activity_date DESC, id DESC"
    );
    if ($actRes) {
        while ($row = $actRes->fetch_assoc()) {
            $aid = (int)$row['id'];
            $activitiesList[] = [
                'dbId'           => $aid,
                'displayId'      => 'BH-CA' . str_pad((string)$aid, 3, '0', STR_PAD_LEFT),
                'title'          => $row['title'] ?? 'Untitled Activity',
                'activityDate'   => $row['activity_date'] ?? date('Y-m-d'),
                'qrCode'         => $row['qr_code_token'] ?? '',
                'status'         => $row['status'] ?? 'Planned',
                'participantIds' => $activityParticipantsMap[$aid] ?? []
            ];
        }
    }
} catch (Throwable $e) {
    $activitiesList = [];
}

// 5. FETCH ACTIVE REGISTERED VOLUNTEERS / USERS FROM MYSQL
$volunteersList = [];
try {
    $volRes = $conn->query(
        "SELECT id, first_name, middle_name, last_name, account_type
         FROM users
         WHERE role = 'user' AND status = 'active'
         ORDER BY FIELD(account_type, 'Volunteer', 'Both', 'Resident'), first_name ASC, last_name ASC"
    );
    if ($volRes) {
        while ($row = $volRes->fetch_assoc()) {
            $fullName = trim(implode(' ', array_filter([
                $row['first_name'] ?? '',
                $row['middle_name'] ?? '',
                $row['last_name'] ?? ''
            ])));
            $volunteersList[] = [
                'dbId'        => (int)$row['id'],
                'displayId'   => 'BH-U' . str_pad((string)$row['id'], 3, '0', STR_PAD_LEFT),
                'name'        => $fullName,
                'accountType' => $row['account_type'] ?? 'Volunteer'
            ];
        }
    }
} catch (Throwable $e) {
    $volunteersList = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>QR Code Attendance | Bayanihan Hub</title>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script src="https://unpkg.com/html5-qrcode"></script>
<link rel="stylesheet" href="qr_attendance.css">
</head>

<body>
<div class="page">
<header class="header">
    <img src="../../Logo.png" alt="Bayanihan Hub Logo" class="logo">
    <div class="brand">
        <h1>Bayanihan Hub</h1>
        <p>Community Volunteer and Assistance Coordination System</p>
    </div>
    <div class="admin">
        <div class="avatar"><?php echo htmlspecialchars($adminInitial); ?></div>
        <div>
            <strong><?php echo htmlspecialchars($adminName); ?></strong>
            <small>System Admin</small>
        </div>
    </div>
</header>

<div class="layout">
<aside class="sidebar">
    <h2>Admin Dashboard</h2>
    <p class="sidebar-description">Manage community assistance and volunteer coordination.</p>
    <div class="menu-heading">MAIN MENU</div>
    <nav class="menu">
        <a class="menu-item" href="../dashboard_profile/admindashboard.php"><span class="menu-icon">⌂</span>Dashboard</a>
        <a class="menu-item" href="user_management.php"><span class="menu-icon">♙</span>User Management</a>
        <a class="menu-item" href="assistance_requests.php"><span class="menu-icon">▤</span>Assistance Requests</a>
        <a class="menu-item" href="community_activities.php"><span class="menu-icon">✚</span>Community Activities and Assignments</a>
        <a class="menu-item active" href="qr_attendance.php"><span class="menu-icon">▦</span>QR Code Attendance</a>
        <a class="menu-item" href="attendance_records.php"><span class="menu-icon">▧</span>Attendance Records</a>
        <a class="menu-item" href="notifications_email.php"><span class="menu-icon">✉</span>Notifications and Email</a>
        <a class="menu-item" href="reports.php"><span class="menu-icon">▥</span>Reports and Records</a>
        <a class="menu-item" href="../dashboard_profile/admin_profile.php"><span class="menu-icon">⚙</span>My Profile</a>
        <a class="menu-item" href="../dashboard_profile/admin_logs.php"><span class="menu-icon">◷</span><span>My Activity Logs</span></a>
        <a class="menu-item logout-item" href="../dashboard_profile/admin_logout.php"><span class="menu-icon">↪</span>Logout</a>
    </nav>
</aside>

<main class="content">
    <div class="heading">
        <h2>QR Code Attendance</h2>
        <p>Generate activity QR codes and record volunteer check-ins directly into the database.</p>
    </div>

    <?php if ($flashMessage !== ''): ?>
        <div style="padding:12px 16px; border-radius:8px; margin-bottom:16px; <?php echo $flashType === 'success'
            ? 'background:#e8f6ee; border-left:4px solid #2e7d32; color:#1b5e20;'
            : 'background:#fdecea; border-left:4px solid #c62828; color:#b71c1c;'; ?>">
            <?php echo htmlspecialchars($flashMessage); ?>
        </div>
    <?php endif; ?>

    <section class="panel">
        <h3>Generate Activity QR Code</h3>
        <p class="desc">Select a community activity and attendance date to generate its QR code.</p>
        <div class="notice">Each QR code identifies a specific activity and date. Scan the code to prepare the volunteer check-in form.</div>

        <div class="grid">
            <div>
                <div class="form-group">
                    <label for="activitySelect">Select Community Activity</label>
                    <select id="activitySelect"><option value="">Select an activity</option></select>
                </div>
                <div class="form-group">
                    <label for="attendanceDate">Attendance Date</label>
                    <input type="date" id="attendanceDate">
                </div>
                <button class="btn" type="button" onclick="generateQR()">Generate QR Code</button>
                <button class="btn btn-blue" type="button" onclick="startScanner()">Scan QR Code</button>

                <div class="scanner-box" id="scannerBox">
                    <strong style="font-size:12px;color:#084783">QR Code Scanner</strong>
                    <p class="message" id="scannerMessage">Allow camera access to scan an activity QR code.</p>
                    <div id="reader"></div>
                    <button class="btn btn-light" type="button" onclick="stopScanner()">Stop Scanner</button>
                </div>
            </div>

            <div class="qr-preview">
                <strong style="color:#084783;font-size:13px">Activity QR Code</strong>
                <div id="qrcode"><div class="qr-placeholder">Your generated QR code will appear here.</div></div>
                <div class="qr-info" id="qrInfo">No activity selected.</div>
                <button class="btn btn-blue" id="downloadQR" type="button" onclick="downloadQR()" disabled style="margin-top:12px">Download QR Code</button>
            </div>
        </div>
    </section>

    <section class="panel">
        <h3>Volunteer Check-In</h3>
        <p class="desc">Record attendance after scanning the activity QR code or selecting manually.</p>
        <div class="notice">Duplicate check-ins for the same volunteer and activity are automatically blocked in the database.</div>

        <div class="grid">
            <form id="checkinForm" method="POST" action="qr_attendance.php" onsubmit="return validateCheckinForm();">
                <input type="hidden" name="form_action" value="record_checkin">
                <input type="hidden" name="checkin_method" id="checkinMethod" value="Manual">

                <div class="form-group">
                    <label for="checkinActivity">Community Activity</label>
                    <select id="checkinActivity" name="activity_id" required><option value="">Select an activity</option></select>
                </div>
                <div class="form-group">
                    <label for="checkinVolunteer">Volunteer Name</label>
                    <select id="checkinVolunteer" name="user_id" required><option value="">Select a volunteer</option></select>
                </div>
                <div class="form-group">
                    <label for="checkinDate">Check-In Date</label>
                    <input type="date" id="checkinDate" name="checkin_date" required>
                </div>
                <div class="form-group">
                    <label for="attendanceStatus">Attendance Status</label>
                    <select id="attendanceStatus" name="attendance_status">
                        <option value="Present" selected>Present</option>
                        <option value="Late">Late</option>
                    </select>
                </div>
                <button class="btn" type="submit">✓ Record Check-In</button>
                <a href="attendance_records.php" class="btn btn-blue">View Attendance Records</a>
            </form>
            <div class="qr-preview">
                <div style="font-size:35px;color:#07965e">✓</div>
                <strong style="color:#084783;font-size:13px">Attendance Check-In</strong>
                <p class="qr-info">Select an activity and volunteer. The current check-in time will be saved automatically to MySQL.</p>
            </div>
        </div>
    </section>
</main>
</div>

<footer class="footer">
    <strong>Bayanihan Hub: Community Volunteer and Assistance Coordination System</strong>
    <p>Together in service, united in helping the community.</p>
    <p>&copy; <?php echo date("Y"); ?> Bayanihan Hub. All rights reserved.</p>
</footer>
</div>

<script>
window.SERVER_ACTIVITIES = <?php echo json_encode($activitiesList, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
window.SERVER_VOLUNTEERS = <?php echo json_encode($volunteersList, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="qr_attendance.js"></script>
</body>
</html>