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

function recordAttendanceRecordsLog($conn, $adminId, $action, $details) {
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

// 2. HANDLE DELETE ATTENDANCE RECORD
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'delete_attendance') {
    $deleteId = (int)($_POST['attendance_id'] ?? 0);

    if ($deleteId > 0) {
        try {
            $infoSql = "SELECT att.id, u.first_name, u.last_name, a.title AS activity_title
                        FROM attendance_records att
                        LEFT JOIN users u ON att.user_id = u.id
                        LEFT JOIN activities a ON att.activity_id = a.id
                        WHERE att.id = ? LIMIT 1";
            $infoStmt = $conn->prepare($infoSql);
            $volLabel = "Record #{$deleteId}";
            $actLabel = "Activity";

            if ($infoStmt) {
                $infoStmt->bind_param("i", $deleteId);
                $infoStmt->execute();
                if ($infoRow = $infoStmt->get_result()->fetch_assoc()) {
                    $fullName = trim(($infoRow['first_name'] ?? '') . ' ' . ($infoRow['last_name'] ?? ''));
                    if ($fullName !== '') {
                        $volLabel = $fullName;
                    }
                    if (!empty($infoRow['activity_title'])) {
                        $actLabel = $infoRow['activity_title'];
                    }
                }
                $infoStmt->close();
            }

            $delStmt = $conn->prepare("DELETE FROM attendance_records WHERE id = ?");
            $delStmt->bind_param("i", $deleteId);
            if ($delStmt->execute()) {
                $delStmt->close();
                recordAttendanceRecordsLog(
                    $conn,
                    $currentAdminId,
                    'Deleted attendance record',
                    "Deleted attendance record for {$volLabel} in \"{$actLabel}\""
                );
                header("Location: attendance_records.php?msg=deleted");
                exit;
            }
            $delStmt->close();
        } catch (Throwable $e) {
            $flashMessage = 'Unable to delete attendance record right now.';
            $flashType = 'error';
        }
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'deleted') {
    $flashMessage = 'Attendance record has been permanently deleted from the database.';
    $flashType = 'success';
}

// 3. FETCH ACTIVITIES FOR FILTER DROPDOWN
$activitiesList = [];
try {
    $actRes = $conn->query("SELECT id, title FROM activities ORDER BY activity_date DESC, title ASC");
    if ($actRes) {
        while ($row = $actRes->fetch_assoc()) {
            $activitiesList[] = [
                'id'    => (int)$row['id'],
                'title' => $row['title'] ?? 'Untitled Activity'
            ];
        }
    }
} catch (Throwable $e) {
    $activitiesList = [];
}

// 4. FETCH LIVE ATTENDANCE RECORDS FROM MYSQL
$attendanceRecords = [];
try {
    $sql = "SELECT att.id, att.activity_id, att.user_id, att.check_in_time, att.method, att.status,
                   u.first_name, u.middle_name, u.last_name,
                   a.title AS activity_title
            FROM attendance_records att
            LEFT JOIN users u ON att.user_id = u.id
            LEFT JOIN activities a ON att.activity_id = a.id
            ORDER BY att.check_in_time DESC, att.id DESC";
    $res = $conn->query($sql);

    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $attId = (int)$row['id'];
            $actId = (int)$row['activity_id'];
            $usrId = (int)$row['user_id'];

            $volName = trim(implode(' ', array_filter([
                $row['first_name'] ?? '',
                $row['middle_name'] ?? '',
                $row['last_name'] ?? ''
            ])));
            if ($volName === '') {
                $volName = 'Volunteer #' . $usrId;
            }

            $checkIn = $row['check_in_time'] ?? '';
            $ts = $checkIn !== '' ? strtotime($checkIn) : false;

            $attendanceRecords[] = [
                'dbId'              => $attId,
                'displayId'         => 'BH-AT' . str_pad((string)$attId, 3, '0', STR_PAD_LEFT),
                'activityId'        => $actId,
                'activityDisplayId' => 'BH-CA' . str_pad((string)$actId, 3, '0', STR_PAD_LEFT),
                'activityTitle'     => $row['activity_title'] ?? ('Activity #' . $actId),
                'userId'            => $usrId,
                'volunteer'         => $volName,
                'date'              => $ts ? date('Y-m-d', $ts) : '',
                'dateLabel'         => $ts ? date('M d, Y', $ts) : '—',
                'timeLabel'         => $ts ? date('h:i:s A', $ts) : '—',
                'method'            => $row['method'] ?? 'QR Scan',
                'status'            => $row['status'] ?? 'Present',
                'timestamp'         => $ts ? ($ts * 1000) : 0
            ];
        }
    }
} catch (Throwable $e) {
    $attendanceRecords = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Attendance Records | Bayanihan Hub</title>
<link rel="stylesheet" href="attendance_records.css">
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
        <a class="menu-item" href="qr_attendance.php"><span class="menu-icon">▦</span>QR Code Attendance</a>
        <a class="menu-item active" href="attendance_records.php"><span class="menu-icon">▧</span>Attendance Records</a>
        <a class="menu-item" href="notifications_email.php"><span class="menu-icon">✉</span>Notifications and Email</a>
        <a class="menu-item" href="reports.php"><span class="menu-icon">▥</span>Reports and Records</a>
        <a class="menu-item" href="../dashboard_profile/admin_profile.php"><span class="menu-icon">⚙</span>My Profile</a>
        <a class="menu-item" href="../dashboard_profile/admin_logs.php"><span class="menu-icon">◷</span><span>My Activity Logs</span></a>
        <a class="menu-item logout-item" href="../dashboard_profile/admin_logout.php"><span class="menu-icon">↪</span>Logout</a>
    </nav>
</aside>

<main class="content">
    <div class="heading">
        <h2>Attendance Records</h2>
        <p>View and monitor volunteer attendance, including check-in dates and times.</p>
    </div>

    <?php if ($flashMessage !== ''): ?>
        <div style="padding:12px 16px; border-radius:8px; margin-bottom:16px; <?php echo $flashType === 'success'
            ? 'background:#e8f6ee; border-left:4px solid #2e7d32; color:#1b5e20;'
            : 'background:#fdecea; border-left:4px solid #c62828; color:#b71c1c;'; ?>">
            <?php echo htmlspecialchars($flashMessage); ?>
        </div>
    <?php endif; ?>

    <section class="stats">
        <article class="stat-card">
            <div class="stat-icon">▦</div>
            <div class="stat-info"><h3>Total Attendance</h3><div class="stat-number" id="totalAttendance">0</div></div>
        </article>
        <article class="stat-card">
            <div class="stat-icon">✓</div>
            <div class="stat-info"><h3>Today's Check-ins</h3><div class="stat-number" id="todayAttendance">0</div></div>
        </article>
        <article class="stat-card">
            <div class="stat-icon">♙</div>
            <div class="stat-info"><h3>Present Volunteers</h3><div class="stat-number" id="presentVolunteers">0</div></div>
        </article>
        <article class="stat-card">
            <div class="stat-icon">▣</div>
            <div class="stat-info"><h3>Activities with Attendance</h3><div class="stat-number" id="activitiesWithAttendance">0</div></div>
        </article>
    </section>

    <section class="panel">
        <div class="panel-top">
            <div>
                <h3>Volunteer Attendance Records</h3>
                <p class="desc">Search, filter, and view recorded volunteer check-ins from the database.</p>
            </div>
            <a href="qr_attendance.php" class="btn">＋ QR Code Attendance</a>
        </div>

        <div class="notice">
            Attendance records are synced live with the MySQL database. Duplicate check-ins for the same volunteer and activity are automatically blocked.
        </div>

        <div class="toolbar">
            <div class="search">
                <span>⌕</span>
                <input type="search" id="searchInput" placeholder="Search attendance ID, volunteer, or activity..." oninput="renderRecords()">
            </div>
            <select id="activityFilter" onchange="renderRecords()">
                <option value="">All Activities</option>
            </select>
            <input type="date" id="dateFilter" aria-label="Filter by date" onchange="renderRecords()">
        </div>

        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Attendance ID</th>
                        <th>Volunteer</th>
                        <th>Community Activity</th>
                        <th>Check-In Date</th>
                        <th>Check-In Time</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="recordsBody"></tbody>
            </table>
            <div class="empty" id="emptyState" hidden>No attendance records found.</div>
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

<!-- VIEW DETAILS MODAL -->
<div class="modal-backdrop" id="detailsModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
    <div class="modal">
        <div class="modal-header">
            <h3 id="modalTitle">Attendance Details</h3>
            <button class="close" type="button" onclick="closeModal()" aria-label="Close">&times;</button>
        </div>
        <div class="detail-grid">
            <div class="detail">
                <span class="detail-label">Attendance ID</span>
                <div class="detail-value" id="detailId"></div>
            </div>
            <div class="detail">
                <span class="detail-label">Status</span>
                <div class="detail-value" id="detailStatus"></div>
            </div>
            <div class="detail full">
                <span class="detail-label">Volunteer Name</span>
                <div class="detail-value" id="detailVolunteer"></div>
            </div>
            <div class="detail full">
                <span class="detail-label">Community Activity</span>
                <div class="detail-value" id="detailActivity"></div>
            </div>
            <div class="detail">
                <span class="detail-label">Check-In Date</span>
                <div class="detail-value" id="detailDate"></div>
            </div>
            <div class="detail">
                <span class="detail-label">Check-In Time</span>
                <div class="detail-value" id="detailTime"></div>
            </div>
            <div class="detail full">
                <span class="detail-label">Check-In Method</span>
                <div class="detail-value" id="detailMethod"></div>
            </div>
        </div>
        <div class="modal-actions">
            <button class="btn" type="button" onclick="closeModal()">Close</button>
        </div>
    </div>
</div>

<!-- HIDDEN DELETE FORM -->
<form id="deleteAttendanceForm" method="POST" action="attendance_records.php" style="display:none;">
    <input type="hidden" name="form_action" value="delete_attendance">
    <input type="hidden" name="attendance_id" id="deleteAttendanceId" value="">
</form>

<script>
    window.SERVER_ATTENDANCE_ACTIVITIES = <?php echo json_encode($activitiesList, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    window.SERVER_ATTENDANCE_RECORDS = <?php echo json_encode($attendanceRecords, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="attendance_records.js"></script>
</body>
</html>