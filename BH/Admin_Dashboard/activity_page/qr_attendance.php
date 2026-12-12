<?php
session_start();
date_default_timezone_set('Asia/Manila');
require_once '../../db_connect.php';

// 1. SECURITY & ROLE GUARD: Only 'admin' can access this page
$sessionRole = $_SESSION['user_role'] ?? ($_SESSION['role'] ?? '');
if (!isset($_SESSION['user_id']) || $sessionRole === '') {
    header("Location: ../../Login_Register/login.php");
    exit;
}

if (strtolower(trim((string)$sessionRole)) !== 'admin') {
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

function isValidCheckinDate($dateStr) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
        return false;
    }
    $dt = DateTime::createFromFormat('Y-m-d', $dateStr);
    if (!$dt || $dt->format('Y-m-d') !== $dateStr) {
        return false;
    }
    $minDate = date('Y-m-d', strtotime('-1 year'));
    $maxDate = date('Y-m-d', strtotime('+5 years'));
    return ($dateStr >= $minDate && $dateStr <= $maxDate);
}

// 2. HANDLE COMMUNITY USER CHECK-IN SUBMISSION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'record_checkin') {
    $activityId  = (int)($_POST['activity_id'] ?? 0);
    $userId      = (int)($_POST['user_id'] ?? 0);
    $checkinDate = trim($_POST['checkin_date'] ?? date('Y-m-d'));
    $method      = trim($_POST['checkin_method'] ?? 'Manual');
    $status      = trim($_POST['attendance_status'] ?? 'Present');

    if (!in_array($method, ['QR Scan', 'Manual'], true)) {
        $method = 'Manual';
    }
    if (!in_array($status, ['Present', 'Late'], true)) {
        $status = 'Present';
    }

    if ($activityId <= 0 || $userId <= 0) {
        $flashMessage = 'Please select both a community activity and a community user before recording check-in.';
        $flashType = 'error';
    } elseif (!isValidCheckinDate($checkinDate)) {
        $flashMessage = 'Please enter a valid check-in date within the allowed schedule window.';
        $flashType = 'error';
    } else {
        try {
            // Verify activity exists and is not cancelled
            $actStmt = $conn->prepare("SELECT title, qr_code_token, status FROM activities WHERE id = ? LIMIT 1");
            $actStmt->bind_param("i", $activityId);
            $actStmt->execute();
            $actRow = $actStmt->get_result()->fetch_assoc();
            $actStmt->close();

            // Verify user exists and is an active non-admin user
            $userStmt = $conn->prepare(
                "SELECT first_name, middle_name, last_name
                 FROM users
                 WHERE id = ? AND LOWER(role) != 'admin' AND LOWER(account_type) != 'admin' AND LOWER(status) = 'active'
                 LIMIT 1"
            );
            $userStmt->bind_param("i", $userId);
            $userStmt->execute();
            $userRow = $userStmt->get_result()->fetch_assoc();
            $userStmt->close();

            if (!$actRow || strtolower(trim((string)$actRow['status'])) === 'cancelled') {
                $flashMessage = 'Selected activity is invalid or has been cancelled.';
                $flashType = 'error';
            } elseif (!$userRow) {
                $flashMessage = 'Selected user account is inactive or does not exist.';
                $flashType = 'error';
            } else {
                // Check for duplicate check-in
                $dupStmt = $conn->prepare("SELECT id FROM attendance_records WHERE activity_id = ? AND user_id = ? LIMIT 1");
                $dupStmt->bind_param("ii", $activityId, $userId);
                $dupStmt->execute();
                $dupRes = $dupStmt->get_result();
                $alreadyCheckedIn = ($dupRes && $dupRes->num_rows > 0);
                $dupStmt->close();

                if ($alreadyCheckedIn) {
                    $flashMessage = 'Duplicate attendance blocked! This user has already checked in for this activity.';
                    $flashType = 'error';
                } else {
                    $actTitle = $actRow['title'] ?? "Activity #{$activityId}";
                    $actQrToken = $actRow['qr_code_token'] ?? null;
                    $userName = trim(implode(' ', array_filter([
                        $userRow['first_name'] ?? '',
                        $userRow['middle_name'] ?? '',
                        $userRow['last_name'] ?? ''
                    ])));
                    if ($userName === '') {
                        $userName = "User #{$userId}";
                    }

                    $checkInDateTime = $checkinDate . ' ' . date('H:i:s');

                    $insStmt = $conn->prepare(
                        "INSERT INTO attendance_records (activity_id, user_id, qr_token, scan_method, time_in, status, verified_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?)"
                    );
                    $insStmt->bind_param("iissssi", $activityId, $userId, $actQrToken, $method, $checkInDateTime, $status, $currentAdminId);

                    if ($insStmt->execute()) {
                        $insStmt->close();

                        // Ensure user is recorded in activity_participants if not already present
                        try {
                            $syncPart = $conn->prepare(
                                "INSERT IGNORE INTO activity_participants (activity_id, user_id, status) VALUES (?, ?, 'Joined')"
                            );
                            if ($syncPart) {
                                $syncPart->bind_param("ii", $activityId, $userId);
                                $syncPart->execute();
                                $syncPart->close();
                            }
                        } catch (Throwable $e) {
                            // Ignore if table not present
                        }

                        recordAttendanceLog(
                            $conn,
                            $currentAdminId,
                            'Recorded user attendance',
                            "Checked in {$userName} for {$actTitle} ({$method} - {$status})"
                        );

                        header("Location: qr_attendance.php?msg=checked_in&vol=" . urlencode($userName) . "&act=" . urlencode($actTitle));
                        exit;
                    } else {
                        $flashMessage = 'Unable to save attendance record. Please try again.';
                        $flashType = 'error';
                        $insStmt->close();
                    }
                }
            }
        } catch (Throwable $e) {
            $flashMessage = 'Database error while recording attendance. Please check your database tables.';
            $flashType = 'error';
        }
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'checked_in') {
    $volLabel = trim($_GET['vol'] ?? 'User');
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

// 5. FETCH ACTIVE REGISTERED COMMUNITY USERS FROM MYSQL
$volunteersList = [];
try {
    $volRes = $conn->query(
        "SELECT id, first_name, middle_name, last_name
         FROM users
         WHERE LOWER(role) != 'admin' AND LOWER(account_type) != 'admin' AND LOWER(status) = 'active'
         ORDER BY first_name ASC, last_name ASC"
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
                'name'        => $fullName !== '' ? $fullName : 'User #' . (int)$row['id'],
                'accountType' => 'User'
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
<link rel="stylesheet" href="qr_attendance.css?v=2">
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
        <p>Generate event QR codes for community activities and record user attendance check-ins directly into the database.</p>
    </div>

    <?php if ($flashMessage !== ''): ?>
        <div role="alert" style="padding:12px 16px; border-radius:8px; margin-bottom:16px; <?php echo $flashType === 'success'
            ? 'background:#e8f6ee; border-left:4px solid #2e7d32; color:#1b5e20;'
            : 'background:#fdecea; border-left:4px solid #c62828; color:#b71c1c;'; ?>">
            <?php echo htmlspecialchars($flashMessage); ?>
        </div>
    <?php endif; ?>

    <!-- STEP 1: GENERATE OR SCAN QR CODE -->
    <section class="panel">
        <h3>1. Activity QR Code Generator &amp; Scanner</h3>
        <p class="desc">Generate a printable QR code for an activity, or open the camera scanner to scan an Activity QR / User ID QR.</p>
        <div class="notice">
            <strong>How it works:</strong> Generate and download the Activity QR code for event check-in, or click <strong>Scan QR Code</strong> to auto-fill the activity/user check-in form below.
        </div>

        <div class="grid">
            <div>
                <div class="form-group">
                    <label for="activitySelect">Select Community Activity *</label>
                    <select id="activitySelect"><option value="">Select an activity</option></select>
                </div>
                <div class="form-group">
                    <label for="attendanceDate">Attendance Date *</label>
                    <input
                        type="date"
                        id="attendanceDate"
                        min="<?php echo date('Y-m-d', strtotime('-1 year')); ?>"
                        max="<?php echo date('Y-m-d', strtotime('+5 years')); ?>"
                    >
                </div>
                <button class="btn" type="button" onclick="generateQR()">Generate QR Code</button>
                <button class="btn btn-blue" type="button" onclick="startScanner()">Scan QR Code</button>

                <div class="scanner-box" id="scannerBox">
                    <strong style="font-size:12px;color:#084783">Live QR Code Scanner</strong>
                    <p class="message" id="scannerMessage">Allow camera access to scan an Activity QR code or User QR ID.</p>
                    <div id="reader"></div>
                    <button class="btn btn-light" type="button" onclick="stopScanner()">Stop Scanner</button>
                </div>
            </div>

            <div class="qr-preview">
                <strong style="color:#084783;font-size:13px">Activity QR Code</strong>
                <div id="qrcode"><div class="qr-placeholder">Select an activity and click "Generate QR Code".</div></div>
                <div class="qr-info" id="qrInfo">No activity selected.</div>
                <button class="btn btn-blue" id="downloadQR" type="button" onclick="downloadQR()" disabled style="margin-top:12px">Download QR Code</button>
            </div>
        </div>
    </section>

    <!-- STEP 2: USER CHECK-IN FORM -->
    <section class="panel">
        <h3>2. Community User Attendance Check-In</h3>
        <p class="desc">Record attendance after scanning a QR code or by selecting the activity and user manually.</p>
        <div class="notice">
            Assigned users for the selected activity appear at the top of the list. Duplicate check-ins for the same user and activity are automatically blocked.
        </div>

        <div class="grid">
            <form id="checkinForm" method="POST" action="qr_attendance.php" onsubmit="return validateCheckinForm();">
                <input type="hidden" name="form_action" value="record_checkin">
                <input type="hidden" name="checkin_method" id="checkinMethod" value="Manual">

                <div class="form-group">
                    <label for="checkinActivity">Community Activity *</label>
                    <select id="checkinActivity" name="activity_id" required><option value="">Select an activity</option></select>
                </div>
                <div class="form-group">
                    <label for="checkinVolunteer">Community User *</label>
                    <select id="checkinVolunteer" name="user_id" required><option value="">Select a user</option></select>
                </div>
                <div class="form-group">
                    <label for="checkinDate">Check-In Date *</label>
                    <input
                        type="date"
                        id="checkinDate"
                        name="checkin_date"
                        min="<?php echo date('Y-m-d', strtotime('-1 year')); ?>"
                        max="<?php echo date('Y-m-d', strtotime('+5 years')); ?>"
                        required
                    >
                </div>
                <div class="form-group">
                    <label for="attendanceStatus">Attendance Status *</label>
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
                <strong style="color:#084783;font-size:13px" id="checkinModeTitle">Manual / QR Check-In Ready</strong>
                <p class="qr-info" id="checkinModeInfo">Select an activity and user (or scan a QR code). The exact check-in timestamp is saved automatically to MySQL.</p>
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
window.TODAY_DATE = <?php echo json_encode(date('Y-m-d')); ?>;
</script>
<script src="qr_attendance.js?v=2"></script>
</body>
</html>