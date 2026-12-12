<?php
session_start();
date_default_timezone_set('Asia/Manila');
require_once '../../db_connect.php';

// 1. SECURITY & ROLE GUARD: Only non-admin community users can access this page
$sessionRole = $_SESSION['user_role'] ?? ($_SESSION['role'] ?? '');
if (!isset($_SESSION['user_id']) || $sessionRole === '') {
    header("Location: ../../Login_Register/login.php");
    exit;
}

if (strtolower(trim((string)$sessionRole)) === 'admin') {
    header("Location: ../../Admin_Dashboard/dashboard_profile/admindashboard.php");
    exit;
}

$userId = (int)$_SESSION['user_id'];
$userName = $_SESSION['user_name'] ?? 'Community User';

// 2. FETCH LATEST USER PROFILE DETAILS FOR HEADER
try {
    $userStmt = $conn->prepare("SELECT first_name, middle_name, last_name FROM users WHERE id = ? LIMIT 1");
    if ($userStmt) {
        $userStmt->bind_param("i", $userId);
        $userStmt->execute();
        $userRes = $userStmt->get_result();
        if ($uRow = $userRes->fetch_assoc()) {
            $fullName = trim(implode(' ', array_filter([
                $uRow['first_name'] ?? '',
                $uRow['middle_name'] ?? '',
                $uRow['last_name'] ?? ''
            ])));
            if ($fullName !== '') {
                $userName = $fullName;
                $_SESSION['user_name'] = $userName;
            }
        }
        $userStmt->close();
    }
} catch (Throwable $e) {
    // Keep session defaults if query fails
}

$headerRoleLabel = 'Community User';
$userInitial = strtoupper(substr(trim($userName), 0, 1)) ?: 'U';

// 3. FETCH USER'S ATTENDANCE RECORDS FROM MYSQL (time_in & scan_method)
$attendanceRecords = [];
$uniqueAttendedActivityIds = [];
$completedMap = [];

try {
    $attSql = "SELECT att.id, att.activity_id, att.time_in, att.scan_method, att.status,
                      a.title AS activity_title, a.location, a.activity_date, a.qr_code_token
               FROM attendance_records att
               INNER JOIN activities a ON att.activity_id = a.id
               WHERE att.user_id = ?
               ORDER BY att.time_in DESC, att.id DESC";
    $attStmt = $conn->prepare($attSql);
    if ($attStmt) {
        $attStmt->bind_param("i", $userId);
        $attStmt->execute();
        $attRes = $attStmt->get_result();

        while ($row = $attRes->fetch_assoc()) {
            $attId = (int)$row['id'];
            $actId = (int)$row['activity_id'];
            $uniqueAttendedActivityIds[$actId] = true;

            $codeStr = strtoupper(trim((string)($row['qr_code_token'] ?: ('BH-ACT-' . str_pad((string)$actId, 3, '0', STR_PAD_LEFT)))));
            $ts = !empty($row['time_in']) ? strtotime($row['time_in']) : false;

            $dateLabel = $ts ? date('F j, Y', $ts) : (!empty($row['activity_date']) ? date('F j, Y', strtotime($row['activity_date'])) : '—');
            $timeLabel = $ts ? date('g:i:s A', $ts) : '—';
            $scanMethod = trim((string)($row['scan_method'] ?? 'QR Scan'));
            if ($scanMethod === '') $scanMethod = 'QR Scan';

            $attendanceRecords[] = [
                'id'         => $attId,
                'displayId'  => 'BH-AT' . str_pad((string)$attId, 3, '0', STR_PAD_LEFT),
                'activityId' => $actId,
                'code'       => $codeStr,
                'activity'   => $row['activity_title'] ?? 'Community Activity',
                'location'   => $row['location'] ?? 'Barangay Hall',
                'method'     => $scanMethod,
                'status'     => $row['status'] ?? 'Present',
                'date'       => $dateLabel,
                'time'       => $timeLabel
            ];

            $mapKey = 'act_' . $actId;
            if (!isset($completedMap[$mapKey])) {
                $completedMap[$mapKey] = [
                    'activityId' => $actId,
                    'code'       => $codeStr,
                    'activity'   => $row['activity_title'] ?? 'Community Activity',
                    'location'   => $row['location'] ?? 'Barangay Hall',
                    'date'       => $dateLabel,
                    'time'       => $timeLabel,
                    'recordType' => 'Attendance Recorded (' . $scanMethod . ')'
                ];
            }
        }
        $attStmt->close();
    }
} catch (Throwable $e) {
    $attendanceRecords = [];
}

// 4. INCLUDE ASSIGNED ACTIVITIES MARKED 'Completed' OR PAST THEIR SCHEDULED END TIME
try {
    $compSql = "SELECT a.id, a.title, a.location, a.activity_date, a.start_time, a.end_time, a.qr_code_token,
                       ap.status AS participant_status, a.status AS activity_status
                FROM activity_participants ap
                INNER JOIN activities a ON ap.activity_id = a.id
                WHERE ap.user_id = ?
                  AND ap.status != 'Cancelled'
                  AND a.status != 'Cancelled'
                ORDER BY a.activity_date DESC, a.id DESC";
    $compStmt = $conn->prepare($compSql);
    if ($compStmt) {
        $compStmt->bind_param("i", $userId);
        $compStmt->execute();
        $compRes = $compStmt->get_result();

        while ($cRow = $compRes->fetch_assoc()) {
            $actId = (int)$cRow['id'];
            $pStatus = trim((string)($cRow['participant_status'] ?? ''));
            $aStatus = trim((string)($cRow['activity_status'] ?? ''));

            $isPast = false;
            if (!empty($cRow['activity_date'])) {
                $datePart = substr(trim((string)$cRow['activity_date']), 0, 10);
                $timePart = !empty($cRow['end_time']) ? trim((string)$cRow['end_time']) : '23:59:59';
                $endTs = strtotime($datePart . ' ' . $timePart);
                $isPast = ($endTs !== false && $endTs < time());
            }

            if ($pStatus === 'Completed' || $aStatus === 'Completed' || $isPast) {
                $mapKey = 'act_' . $actId;
                if (!isset($completedMap[$mapKey])) {
                    $codeStr = strtoupper(trim((string)($cRow['qr_code_token'] ?: ('BH-ACT-' . str_pad((string)$actId, 3, '0', STR_PAD_LEFT)))));
                    $dateLabel = !empty($cRow['activity_date']) ? date('F j, Y', strtotime($cRow['activity_date'])) : '—';
                    $timeLabel = !empty($cRow['start_time']) ? date('g:i A', strtotime($cRow['start_time'])) : 'Completed';

                    $completedMap[$mapKey] = [
                        'activityId' => $actId,
                        'code'       => $codeStr,
                        'activity'   => $cRow['title'] ?? 'Community Activity',
                        'location'   => $cRow['location'] ?? 'Barangay Hall',
                        'date'       => $dateLabel,
                        'time'       => $timeLabel,
                        'recordType' => 'Completed Community Activity'
                    ];
                }
            }
        }
        $compStmt->close();
    }
} catch (Throwable $e) {
    // Keep existing map if query fails
}

// 5. INCLUDE COMPLETED ASSISTANCE REQUEST ASSIGNMENTS
try {
    $reqCompSql = "SELECT id, reference_code, request_type, location, created_at
                   FROM assistance_requests
                   WHERE FIND_IN_SET(?, REPLACE(IFNULL(assigned_user_ids, ''), ' ', '')) > 0
                     AND status = 'Completed'
                   ORDER BY created_at DESC, id DESC";
    $reqCompStmt = $conn->prepare($reqCompSql);
    if ($reqCompStmt) {
        $reqCompStmt->bind_param("i", $userId);
        $reqCompStmt->execute();
        $reqCompRes = $reqCompStmt->get_result();

        while ($rRow = $reqCompRes->fetch_assoc()) {
            $reqId = (int)$rRow['id'];
            $refCode = !empty($rRow['reference_code'])
                ? $rRow['reference_code']
                : 'BH-AR' . str_pad((string)$reqId, 3, '0', STR_PAD_LEFT);
            $dateLabel = !empty($rRow['created_at']) ? date('F j, Y', strtotime($rRow['created_at'])) : '—';

            $completedMap['req_' . $reqId] = [
                'activityId' => $reqId,
                'code'       => $refCode,
                'activity'   => ($rRow['request_type'] ?? 'Assistance Response') . ' (Assistance Assignment)',
                'location'   => $rRow['location'] ?? 'Barangay',
                'date'       => $dateLabel,
                'time'       => 'Verified Completed',
                'recordType' => 'Completed Assistance Response'
            ];
        }
        $reqCompStmt->close();
    }
} catch (Throwable $e) {
    // Keep existing map if query fails
}

$completedActivities = array_values($completedMap);
$activitiesAttendedCount = count($uniqueAttendedActivityIds);
$attendanceRecordsCount = count($attendanceRecords);
$completedActivitiesCount = count($completedActivities);

$participationPayload = [
    'activitiesCount'     => $activitiesAttendedCount,
    'attendanceCount'     => $attendanceRecordsCount,
    'completedCount'      => $completedActivitiesCount,
    'attendanceRecords'   => $attendanceRecords,
    'completedActivities' => $completedActivities
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Participation | Bayanihan Hub</title>
<link rel="stylesheet" href="my_participation.css?v=2">
</head>
<body>
<div class="page">
<header class="header">
    <img src="../../Logo.png" alt="Bayanihan Hub Logo" class="logo">
    <div class="brand">
        <h1>Bayanihan Hub</h1>
        <p>Community Volunteer and Assistance Coordination System</p>
    </div>
    <div class="user-account">
        <div class="avatar"><?php echo htmlspecialchars($userInitial); ?></div>
        <div>
            <strong><?php echo htmlspecialchars($userName); ?></strong>
            <small><?php echo htmlspecialchars($headerRoleLabel); ?></small>
        </div>
    </div>
</header>

<div class="layout">
<aside class="sidebar">
    <h2>User Dashboard</h2>
    <p class="sidebar-description">Access community services and participate in volunteer activities using one account.</p>
    <div class="menu-heading">MAIN MENU</div>
    <nav class="menu" aria-label="User navigation">
        <a class="menu-item" href="../user_profile_page/userdashboard.php"><span class="menu-icon">⌂</span><span>Dashboard</span></a>
        <a class="menu-item" href="request_assistance.php"><span class="menu-icon">✚</span><span>Request Assistance</span></a>
        <a class="menu-item" href="my_requests.php"><span class="menu-icon">▤</span><span>My Requests</span></a>
        <a class="menu-item" href="activities.php"><span class="menu-icon">♧</span><span>Community Activities</span></a>
        <a class="menu-item" href="my_assignments.php"><span class="menu-icon">✓</span><span>My Assignments</span></a>
        <a class="menu-item" href="qr_attend.php"><span class="menu-icon">▦</span><span>QR Code Attendance</span></a>
        <a class="menu-item active" href="my_participation.php"><span class="menu-icon">◷</span><span>My Participation</span></a>
        <a class="menu-item" href="../user_profile_page/notifications.php"><span class="menu-icon">✉</span><span>Notifications</span></a>
        <a class="menu-item" href="../user_profile_page/my_profile.php"><span class="menu-icon">⚙</span><span>My Profile</span></a>
        <a class="menu-item" href="my_activity_logs.php">
            <span class="menu-icon">▣</span>
            <span>My Activity Logs</span>
        </a>
        <a class="menu-item logout-item" href="../user_profile_page/user_logout.php"><span class="menu-icon">↪</span><span>Logout</span></a>
    </nav>
</aside>

<main class="content">

<div class="page-heading">
    <div>
        <h1>My Participation</h1>
    </div>
</div>

<section class="summary-grid">
    <article class="summary-card">
        <span>Activities Attended</span>
        <strong id="activitiesCount"><?php echo $activitiesAttendedCount; ?></strong>
        <small>Activities with recorded attendance</small>
    </article>
    <article class="summary-card">
        <span>Attendance Records</span>
        <strong id="attendanceCount"><?php echo $attendanceRecordsCount; ?></strong>
        <small>Successful check-ins saved in the database</small>
    </article>
    <article class="summary-card">
        <span>Completed Activities</span>
        <strong id="completedCount"><?php echo $completedActivitiesCount; ?></strong>
        <small>Activities recorded as attended or completed</small>
    </article>
</section>

<section class="section-panel">
    <div class="section-heading">
        <h3>Participation Attendance Records</h3>
        <span class="status status-attended">Attendance History</span>
    </div>
    <p class="section-description">Your successful QR and manual attendance check-ins appear here, including the activity name, date, and time.</p>
    <div class="records-list" id="attendanceRecords"></div>
</section>

<section class="section-panel">
    <div class="section-heading">
        <h3>Previous Assignments and Completed Activities</h3>
    </div>
    <p class="section-description">Activities with a recorded attendance check-in or completed assignment status are listed here as your participation history.</p>
    <div class="records-list" id="completedActivities"></div>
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
window.SERVER_PARTICIPATION_DATA = <?php echo json_encode($participationPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="my_participation.js"></script>
</body>
</html>