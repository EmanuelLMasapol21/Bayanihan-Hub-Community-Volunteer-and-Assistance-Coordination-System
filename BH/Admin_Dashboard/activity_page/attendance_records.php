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

// 2. ENSURE attendance_records.status SUPPORTS 'Excused'
try {
    $colStatus = $conn->query("SHOW COLUMNS FROM attendance_records LIKE 'status'");
    if ($colStatus && $rowCol = $colStatus->fetch_assoc()) {
        if (strpos($rowCol['Type'], "'Excused'") === false) {
            $conn->query("ALTER TABLE attendance_records MODIFY COLUMN status ENUM('Present', 'Late', 'Absent', 'Excused') NOT NULL DEFAULT 'Present'");
        }
    }
} catch (Throwable $e) {
    // Continue safely if schema is already compatible
}

// 3. HANDLE SAFE ATTENDANCE STATUS CORRECTION (NO PERMANENT DELETE)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'update_attendance') {
    $attendanceId = (int)($_POST['attendance_id'] ?? 0);
    $newStatus    = trim($_POST['status'] ?? 'Present');

    if (!in_array($newStatus, ['Present', 'Late', 'Excused'], true)) {
        $newStatus = 'Present';
    }

    if ($attendanceId <= 0) {
        $flashMessage = 'Invalid attendance record selected.';
        $flashType = 'error';
    } else {
        try {
            $infoSql = "SELECT att.id, u.first_name, u.last_name, a.title AS activity_title
                        FROM attendance_records att
                        LEFT JOIN users u ON att.user_id = u.id
                        LEFT JOIN activities a ON att.activity_id = a.id
                        WHERE att.id = ? LIMIT 1";
            $infoStmt = $conn->prepare($infoSql);
            $userLabel = "Record #{$attendanceId}";
            $actLabel = "Activity";

            if ($infoStmt) {
                $infoStmt->bind_param("i", $attendanceId);
                $infoStmt->execute();
                if ($infoRow = $infoStmt->get_result()->fetch_assoc()) {
                    $fullName = trim(($infoRow['first_name'] ?? '') . ' ' . ($infoRow['last_name'] ?? ''));
                    if ($fullName !== '') {
                        $userLabel = $fullName;
                    }
                    if (!empty($infoRow['activity_title'])) {
                        $actLabel = $infoRow['activity_title'];
                    }
                }
                $infoStmt->close();
            }

            $updStmt = $conn->prepare("UPDATE attendance_records SET status = ? WHERE id = ?");
            $updStmt->bind_param("si", $newStatus, $attendanceId);
            if ($updStmt->execute()) {
                $updStmt->close();
                recordAttendanceRecordsLog(
                    $conn,
                    $currentAdminId,
                    'Updated attendance status',
                    "Updated attendance status for {$userLabel} in \"{$actLabel}\" to {$newStatus}"
                );
                header("Location: attendance_records.php?msg=updated");
                exit;
            }
            $updStmt->close();
        } catch (Throwable $e) {
            $flashMessage = 'Unable to update attendance record right now.';
            $flashType = 'error';
        }
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'updated') {
    $flashMessage = 'Attendance status has been updated.';
    $flashType = 'success';
}

// 4. FETCH ACTIVITIES FOR FILTER DROPDOWN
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

// 5. FETCH LIVE ATTENDANCE RECORDS FROM MYSQL
$attendanceRecords = [];
try {
    $sql = "SELECT att.id, att.activity_id, att.user_id, att.time_in, att.scan_method, att.status,
                   u.first_name, u.middle_name, u.last_name,
                   a.title AS activity_title
            FROM attendance_records att
            LEFT JOIN users u ON att.user_id = u.id
            LEFT JOIN activities a ON att.activity_id = a.id
            ORDER BY att.time_in DESC, att.id DESC";
    $res = $conn->query($sql);

    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $attId = (int)$row['id'];
            $actId = (int)$row['activity_id'];
            $usrId = (int)$row['user_id'];

            $userName = trim(implode(' ', array_filter([
                $row['first_name'] ?? '',
                $row['middle_name'] ?? '',
                $row['last_name'] ?? ''
            ])));
            if ($userName === '') {
                $userName = 'User #' . $usrId;
            }

            $checkIn = $row['time_in'] ?? '';
            $ts = $checkIn !== '' ? strtotime($checkIn) : false;

            $attendanceRecords[] = [
                'dbId'              => $attId,
                'displayId'         => 'BH-AT' . str_pad((string)$attId, 3, '0', STR_PAD_LEFT),
                'activityId'        => $actId,
                'activityDisplayId' => 'BH-CA' . str_pad((string)$actId, 3, '0', STR_PAD_LEFT),
                'activityTitle'     => $row['activity_title'] ?? ('Activity #' . $actId),
                'userId'            => $usrId,
                'userDisplayId'     => 'BH-U' . str_pad((string)$usrId, 3, '0', STR_PAD_LEFT),
                'volunteer'         => $userName,
                'date'              => $ts ? date('Y-m-d', $ts) : '',
                'dateLabel'         => $ts ? date('M d, Y', $ts) : '—',
                'timeLabel'         => $ts ? date('h:i:s A', $ts) : '—',
                'method'            => $row['scan_method'] ?? 'QR Scan',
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
<link rel="stylesheet" href="attendance_records.css?v=2">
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
        <p>View and monitor community user attendance, including check-in dates, times, and verification methods.</p>
    </div>

    <?php if ($flashMessage !== ''): ?>
        <div role="alert" style="padding:12px 16px; border-radius:8px; margin-bottom:16px; <?php echo $flashType === 'success'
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
            <div class="stat-info"><h3>Present Users</h3><div class="stat-number" id="presentVolunteers">0</div></div>
        </article>
        <article class="stat-card">
            <div class="stat-icon">▣</div>
            <div class="stat-info"><h3>Activities with Attendance</h3><div class="stat-number" id="activitiesWithAttendance">0</div></div>
        </article>
    </section>

    <section class="panel">
        <div class="panel-top">
            <div>
                <h3>Community User Attendance Records</h3>
                <p class="desc">Search, filter, and review recorded user check-ins from the database.</p>
            </div>
            <a href="qr_attendance.php" class="btn">＋ QR Code Attendance</a>
        </div>

        <div class="notice">
            Attendance records are synced live with the MySQL database. Permanent deletion is disabled to preserve audit integrity.
        </div>

        <div class="toolbar">
            <div class="search">
                <span>⌕</span>
                <input type="search" id="searchInput" placeholder="Search attendance ID, user, or activity..." oninput="renderRecords()">
            </div>
            <select id="activityFilter" onchange="renderRecords()">
                <option value="">All Activities</option>
            </select>
            <input
                type="date"
                id="dateFilter"
                min="2020-01-01"
                max="<?php echo date('Y-m-d', strtotime('+5 years')); ?>"
                aria-label="Filter by date"
                onchange="renderRecords()"
            >
        </div>

        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Attendance ID</th>
                        <th>Community User</th>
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

<!-- VIEW & EDIT ATTENDANCE MODAL -->
<div class="modal-backdrop" id="detailsModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
    <div class="modal">
        <div class="modal-header">
            <h3 id="modalTitle">View &amp; Edit Attendance Record</h3>
            <button class="close" type="button" onclick="closeModal()" aria-label="Close">&times;</button>
        </div>
        <div class="detail-grid">
            <div class="detail">
                <span class="detail-label">Attendance ID</span>
                <div class="detail-value" id="detailId"></div>
            </div>
            <div class="detail">
                <span class="detail-label">Current Status</span>
                <div class="detail-value" id="detailStatus"></div>
            </div>
            <div class="detail full">
                <span class="detail-label">Community User</span>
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

        <form method="POST" action="attendance_records.php" style="margin-top:14px;">
            <input type="hidden" name="form_action" value="update_attendance">
            <input type="hidden" name="attendance_id" id="editAttendanceId" value="">
            <div class="form-group">
                <label for="editAttendanceStatus">Update Attendance Status</label>
                <select id="editAttendanceStatus" name="status">
                    <option value="Present">Present</option>
                    <option value="Late">Late</option>
                    <option value="Excused">Excused</option>
                </select>
            </div>
            <div class="modal-actions">
                <button class="btn btn-light" type="button" onclick="closeModal()">Close</button>
                <button class="btn" type="submit">Save Status</button>
            </div>
        </form>
    </div>
</div>

<script>
    window.SERVER_ATTENDANCE_ACTIVITIES = <?php echo json_encode($activitiesList, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    window.SERVER_ATTENDANCE_RECORDS = <?php echo json_encode($attendanceRecords, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="attendance_records.js?v=2"></script>
</body>
</html>