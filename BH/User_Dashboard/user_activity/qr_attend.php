<?php
session_start();
date_default_timezone_set('Asia/Manila');
require_once '../../db_connect.php';

// 1. SECURITY & ROLE GUARD: Only 'user' (Resident, Volunteer, Both) can access this page
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax_action'] ?? '') === 'check_in') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Your session has expired. Please log in again.']);
        exit;
    }
    header("Location: ../../Login_Register/login.php");
    exit;
}

if ($_SESSION['user_role'] === 'admin') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax_action'] ?? '') === 'check_in') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Administrators cannot check in as volunteers here.']);
        exit;
    }
    header("Location: ../../Admin_Dashboard/dashboard_profile/admindashboard.php");
    exit;
}

$userId = (int)$_SESSION['user_id'];
$userName = $_SESSION['user_name'] ?? 'Registered User';
$accountType = $_SESSION['account_type'] ?? 'Community Member';

// 2. FETCH LATEST USER PROFILE DETAILS FOR HEADER
try {
    $userStmt = $conn->prepare("SELECT first_name, middle_name, last_name, account_type FROM users WHERE id = ? LIMIT 1");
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
            if (!empty($uRow['account_type'])) {
                $accountType = $uRow['account_type'];
                $_SESSION['account_type'] = $accountType;
            }
        }
        $userStmt->close();
    }
} catch (Throwable $e) {
    // Keep session defaults if query fails
}

$headerRoleLabel = ($accountType === 'Both') ? 'Resident and Volunteer' : $accountType;
$userInitial = strtoupper(substr(trim($userName), 0, 1)) ?: 'U';

function recordAttendanceUserLog($conn, $userId, $action, $details) {
    try {
        $stmt = $conn->prepare("INSERT INTO activity_logs (user_id, action, details) VALUES (?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("iss", $userId, $action, $details);
            $stmt->execute();
            $stmt->close();
        }
    } catch (Throwable $e) {
        // Ignore if activity_logs table is not yet created
    }
}

// Ensure any existing activities without a qr_code receive one
try {
    $missingQrRes = $conn->query("SELECT id FROM activities WHERE qr_code_token IS NULL OR TRIM(qr_code_token) = ''");
    if ($missingQrRes) {
        $updQr = $conn->prepare("UPDATE activities SET qr_code_token = ? WHERE id = ?");
        while ($mRow = $missingQrRes->fetch_assoc()) {
            $aid = (int)$mRow['id'];
            $generatedCode = 'BH-ACT-' . str_pad((string)$aid, 3, '0', STR_PAD_LEFT);
            if ($updQr) {
                $updQr->bind_param("si", $generatedCode, $aid);
                $updQr->execute();
            }
        }
        if ($updQr) $updQr->close();
    }
} catch (Throwable $e) {
    // Continue safely
}

// 3. HANDLE AJAX QR / MANUAL CHECK-IN REQUEST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax_action'] ?? '') === 'check_in') {
    header('Content-Type: application/json');

    $rawCode = strtoupper(trim((string)($_POST['qr_code'] ?? '')));
    $methodRaw = trim((string)($_POST['method'] ?? 'Manual'));
    $method = ($methodRaw === 'QR Scan') ? 'QR Scan' : 'Manual';

    if ($rawCode === '') {
        echo json_encode(['success' => false, 'message' => 'Please scan or enter an activity QR code.']);
        exit;
    }

    try {
        // Match activity by exact qr_code (or fallback BH-CA00X display ID)
        $actStmt = $conn->prepare(
            "SELECT id, title, qr_code_token, status
             FROM activities
             WHERE UPPER(TRIM(qr_code_token)) = ?
                OR CONCAT('BH-CA', LPAD(id, 3, '0')) = ?
                OR CONCAT('BH-ACT-', LPAD(id, 3, '0')) = ?
             LIMIT 1"
        );
        $actStmt->bind_param("sss", $rawCode, $rawCode, $rawCode);
        $actStmt->execute();
        $actRow = $actStmt->get_result()->fetch_assoc();
        $actStmt->close();

        if (!$actRow) {
            echo json_encode(['success' => false, 'message' => 'Invalid QR code. This activity is not recognized.']);
            exit;
        }

        $activityId = (int)$actRow['id'];
        $activityTitle = $actRow['title'] ?? 'Community Activity';
        $activityCode = strtoupper(trim((string)($actRow['qr_code_token'] ?: ('BH-ACT-' . str_pad((string)$activityId, 3, '0', STR_PAD_LEFT)))));
        $activityStatus = trim((string)($actRow['status'] ?? 'Planned'));

        if ($activityStatus === 'Cancelled') {
            echo json_encode(['success' => false, 'message' => 'This activity has been cancelled and is no longer accepting check-ins.']);
            exit;
        }

        // Verify this activity is assigned to / joined by the logged-in user
        $assignStmt = $conn->prepare(
            "SELECT id FROM activity_participants
             WHERE activity_id = ? AND user_id = ? AND status != 'Cancelled'
             LIMIT 1"
        );
        $assignStmt->bind_param("ii", $activityId, $userId);
        $assignStmt->execute();
        $isAssigned = $assignStmt->get_result()->num_rows > 0;
        $assignStmt->close();

        if (!$isAssigned) {
            echo json_encode(['success' => false, 'message' => 'This activity is not assigned to your account.']);
            exit;
        }

        // Block duplicate check-in for the same user & activity
        $dupStmt = $conn->prepare(
            "SELECT id FROM attendance_records
             WHERE activity_id = ? AND user_id = ?
             LIMIT 1"
        );
        $dupStmt->bind_param("ii", $activityId, $userId);
        $dupStmt->execute();
        $alreadyCheckedIn = $dupStmt->get_result()->num_rows > 0;
        $dupStmt->close();

        if ($alreadyCheckedIn) {
            echo json_encode(['success' => false, 'message' => 'You have already checked in for ' . $activityTitle . '.']);
            exit;
        }

        // Insert attendance record into MySQL
        $nowSql = date('Y-m-d H:i:s');
        $statusPresent = 'Present';

        $insStmt = $conn->prepare(
            "INSERT INTO attendance_records (activity_id, user_id, check_in_time, method, status)
             VALUES (?, ?, ?, ?, ?)"
        );
        $insStmt->bind_param("iisss", $activityId, $userId, $nowSql, $method, $statusPresent);

        if ($insStmt->execute()) {
            $newAttId = (int)$conn->insert_id;
            $insStmt->close();

            recordAttendanceUserLog(
                $conn,
                $userId,
                'Checked in to community activity',
                "Checked in to \"{$activityTitle}\" ({$activityCode}) via {$method}"
            );

            $dateLabel = date('F j, Y', strtotime($nowSql));
            $timeLabel = date('g:i:s A', strtotime($nowSql));

            echo json_encode([
                'success' => true,
                'message' => "Attendance recorded successfully for {$activityTitle}. Date and time: {$dateLabel} at {$timeLabel}.",
                'record' => [
                    'id'        => $newAttId,
                    'displayId' => 'BH-AT' . str_pad((string)$newAttId, 3, '0', STR_PAD_LEFT),
                    'code'      => $activityCode,
                    'activity'  => $activityTitle,
                    'method'    => $method,
                    'date'      => $dateLabel,
                    'time'      => $timeLabel
                ]
            ]);
            exit;
        } else {
            $insStmt->close();
            echo json_encode(['success' => false, 'message' => 'Unable to save attendance record right now.']);
            exit;
        }
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => 'Database error while recording attendance.']);
        exit;
    }
}

// 4. FETCH USER'S ATTENDANCE HISTORY FROM MYSQL
$checkedInActivityIds = [];
$historyRecords = [];
try {
    $histSql = "SELECT att.id, att.activity_id, att.check_in_time, att.method, att.status,
                       a.title AS activity_title, a.qr_code_token
                FROM attendance_records att
                INNER JOIN activities a ON att.activity_id = a.id
                WHERE att.user_id = ?
                ORDER BY att.check_in_time DESC, att.id DESC";
    $histStmt = $conn->prepare($histSql);
    if ($histStmt) {
        $histStmt->bind_param("i", $userId);
        $histStmt->execute();
        $histRes = $histStmt->get_result();

        while ($hRow = $histRes->fetch_assoc()) {
            $actId = (int)$hRow['activity_id'];
            $attId = (int)$hRow['id'];
            $checkedInActivityIds[$actId] = true;

            $codeStr = strtoupper(trim((string)($hRow['qr_code_token'] ?: ('BH-ACT-' . str_pad((string)$actId, 3, '0', STR_PAD_LEFT)))));
            $ts = !empty($hRow['check_in_time']) ? strtotime($hRow['check_in_time']) : false;

            $historyRecords[] = [
                'id'        => $attId,
                'displayId' => 'BH-AT' . str_pad((string)$attId, 3, '0', STR_PAD_LEFT),
                'code'      => $codeStr,
                'activity'  => $hRow['activity_title'] ?? 'Community Activity',
                'method'    => $hRow['method'] ?? 'QR Scan',
                'date'      => $ts ? date('F j, Y', $ts) : '—',
                'time'      => $ts ? date('g:i:s A', $ts) : '—'
            ];
        }
        $histStmt->close();
    }
} catch (Throwable $e) {
    $historyRecords = [];
}

// 5. FETCH USER'S ASSIGNED / JOINED ACTIVITIES FROM MYSQL
$assignedActivities = [];
try {
    $assignSql = "SELECT a.id, a.title, a.location, a.activity_date, a.start_time, a.end_time, a.qr_code_token, a.status
                  FROM activity_participants ap
                  INNER JOIN activities a ON ap.activity_id = a.id
                  WHERE ap.user_id = ? AND ap.status != 'Cancelled' AND a.status != 'Cancelled'
                  ORDER BY a.activity_date ASC, a.start_time ASC";
    $assignStmt = $conn->prepare($assignSql);
    if ($assignStmt) {
        $assignStmt->bind_param("i", $userId);
        $assignStmt->execute();
        $assignRes = $assignStmt->get_result();

        while ($aRow = $assignRes->fetch_assoc()) {
            $actId = (int)$aRow['id'];
            $codeStr = strtoupper(trim((string)($aRow['qr_code_token'] ?: ('BH-ACT-' . str_pad((string)$actId, 3, '0', STR_PAD_LEFT)))));
            $dateText = !empty($aRow['activity_date']) ? date('F j, Y', strtotime($aRow['activity_date'])) : 'TBA';
            $startText = !empty($aRow['start_time']) ? date('g:i A', strtotime($aRow['start_time'])) : '';
            $endText = !empty($aRow['end_time']) ? date('g:i A', strtotime($aRow['end_time'])) : '';
            $timeRange = trim($startText . ($endText !== '' ? ' – ' . $endText : ''));

            $assignedActivities[] = [
                'id'        => $actId,
                'code'      => $codeStr,
                'title'     => $aRow['title'] ?? 'Community Activity',
                'dateText'  => $dateText,
                'timeRange' => $timeRange,
                'location'  => $aRow['location'] ?? 'Barangay Hall',
                'status'    => $aRow['status'] ?? 'Planned',
                'checkedIn' => isset($checkedInActivityIds[$actId])
            ];
        }
        $assignStmt->close();
    }
} catch (Throwable $e) {
    $assignedActivities = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>QR Code Attendance | Bayanihan Hub</title>
<link rel="stylesheet" href="qr_attend.css">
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
    <p class="sidebar-description">
        Access community services and participate in volunteer activities using one account.
    </p>
    <div class="menu-heading">MAIN MENU</div>

    <nav class="menu" aria-label="User navigation">
        <a class="menu-item" href="../user_profile_page/userdashboard.php">
            <span class="menu-icon">⌂</span><span>Dashboard</span>
        </a>
        <a class="menu-item" href="request_assistance.php">
            <span class="menu-icon">✚</span><span>Request Assistance</span>
        </a>
        <a class="menu-item" href="my_requests.php">
            <span class="menu-icon">▤</span><span>My Requests</span>
        </a>
        <a class="menu-item" href="activities.php">
            <span class="menu-icon">♧</span><span>Community Activities</span>
        </a>
        <a class="menu-item" href="my_assignments.php">
            <span class="menu-icon">✓</span><span>My Assignments</span>
        </a>
        <a class="menu-item active" href="qr_attend.php">
            <span class="menu-icon">▦</span><span>QR Code Attendance</span>
        </a>
        <a class="menu-item" href="my_participation.php">
            <span class="menu-icon">◷</span><span>My Participation</span>
        </a>
        <a class="menu-item" href="../user_profile_page/notifications.php">
            <span class="menu-icon">✉</span><span>Notifications</span>
        </a>
        <a class="menu-item" href="../user_profile_page/my_profile.php">
            <span class="menu-icon">⚙</span><span>My Profile</span>
        </a>
        <a class="menu-item" href="my_activity_logs.php">
            <span class="menu-icon">▣</span>
            <span>My Activity Logs</span>
        </a>
        <a class="menu-item logout-item" href="../user_profile_page/user_logout.php">
            <span class="menu-icon">↪</span><span>Logout</span>
        </a>
    </nav>
</aside>

<main class="content">

    <div class="page-title">
        <h2>QR Code Attendance</h2>
    </div>

    <div class="attendance-grid">

        <section class="panel">
            <h3>Scan Activity QR Code</h3>
            <p class="panel-description">
                Allow camera access, then position the activity QR code inside the camera view.
                You can also enter the activity code manually.
            </p>

            <div class="camera-box" id="cameraBox">
                <video id="cameraVideo" playsinline muted></video>
                <div class="camera-placeholder" id="cameraPlaceholder">
                    <div class="camera-symbol">▦</div>
                    <p>Camera preview will appear here.<br>
                    Press <b>Start Camera</b> to begin scanning.</p>
                </div>
                <div class="scan-line" id="scanLine"></div>
            </div>

            <div class="actions">
                <button class="btn btn-primary" id="startCamera" type="button">Start Camera</button>
                <button class="btn btn-secondary" id="stopCamera" type="button" disabled>Stop Camera</button>
            </div>

            <div id="statusMessage" class="status-message info" role="status">
                Ready to scan.
            </div>

            <div class="manual-entry">
                <label for="manualCode">Enter QR Activity Code Manually</label>
                <div class="manual-row">
                    <input type="text" id="manualCode" placeholder="Example: BH-ACT-001" autocomplete="off">
                    <button class="btn btn-primary" id="submitCode" type="button">Check In</button>
                </div>
            </div>
        </section>

        <section class="panel">
            <h3>Your Assigned Activities</h3>

            <div class="activity-list" id="activityList">
                <?php if (empty($assignedActivities)): ?>
                    <p class="history-empty">
                        You do not have any assigned or joined community activities yet.
                        Visit <a href="activities.php" style="font-weight:600; text-decoration:underline;">Community Activities</a> to join an event.
                    </p>
                <?php else: ?>
                    <?php foreach ($assignedActivities as $act): ?>
                        <article class="activity-item" data-code="<?php echo htmlspecialchars($act['code']); ?>">
                            <h4><?php echo htmlspecialchars($act['title']); ?></h4>
                            <p>
                                <?php echo htmlspecialchars($act['dateText']); ?>
                                <?php if ($act['timeRange'] !== ''): ?>
                                    · <?php echo htmlspecialchars($act['timeRange']); ?>
                                <?php endif; ?>
                                <br>
                                <?php echo htmlspecialchars($act['location']); ?>
                            </p>
                            <span class="activity-code" title="Click to copy code into manual check-in" style="cursor:pointer;"
                                  onclick="fillManualCode('<?php echo htmlspecialchars($act['code'], ENT_QUOTES); ?>')">
                                <?php echo htmlspecialchars($act['code']); ?>
                            </span>
                            <?php if ($act['checkedIn']): ?>
                                <span class="checked-in">✓ Attendance recorded</span>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

    </div>

    <section class="panel history-panel">
        <h3>My Attendance History</h3>
        <p class="panel-description">
            Your recorded check-ins saved in the database appear below.
        </p>
        <div class="history-list" id="historyList">
            <p class="history-empty">No attendance records yet.</p>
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
window.SERVER_ATTENDANCE_HISTORY = <?php echo json_encode($historyRecords, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="qr_attend.js"></script>

</body>
</html>