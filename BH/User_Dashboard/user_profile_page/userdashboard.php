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

// 2. FETCH LATEST USER PROFILE INFO
try {
    $userStmt = $conn->prepare("SELECT first_name, middle_name, last_name FROM users WHERE id = ? LIMIT 1");
    if ($userStmt) {
        $userStmt->bind_param("i", $userId);
        $userStmt->execute();
        $userResult = $userStmt->get_result();
        if ($userRow = $userResult->fetch_assoc()) {
            $fullName = trim(implode(' ', array_filter([
                $userRow['first_name'] ?? '',
                $userRow['middle_name'] ?? '',
                $userRow['last_name'] ?? ''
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

// Helper for safe user counts
function getUserCount($conn, $sql, $userId) {
    try {
        $stmt = $conn->prepare($sql);
        if (!$stmt) return 0;
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();
        return $row ? (int)$row['total'] : 0;
    } catch (Throwable $e) {
        return 0;
    }
}

// 3. FETCH LIVE SUMMARY COUNTS FOR THIS USER
$myRequestsCount      = getUserCount($conn, "SELECT COUNT(*) AS total FROM assistance_requests WHERE user_id = ?", $userId);
$pendingRequestsCount = getUserCount($conn, "SELECT COUNT(*) AS total FROM assistance_requests WHERE user_id = ? AND status = 'Pending'", $userId);
$activitiesJoinedCount  = getUserCount($conn, "SELECT COUNT(*) AS total FROM activity_participants WHERE user_id = ? AND status != 'Cancelled'", $userId);
$attendanceRecordsCount = getUserCount($conn, "SELECT COUNT(*) AS total FROM attendance_records WHERE user_id = ?", $userId);

// 4. EVALUATE UPCOMING VS COMPLETED ASSIGNMENTS (TIME-AWARE & ATTENDANCE-AWARE)
$upcomingAssignments = [];
$completedActivityIds = [];
$nowTs = time();

try {
    // Include any activity where the user already checked in via QR/manual attendance
    $attIdStmt = $conn->prepare("SELECT DISTINCT activity_id FROM attendance_records WHERE user_id = ?");
    if ($attIdStmt) {
        $attIdStmt->bind_param("i", $userId);
        $attIdStmt->execute();
        $attIdRes = $attIdStmt->get_result();
        while ($aRow = $attIdRes->fetch_assoc()) {
            $completedActivityIds[(int)$aRow['activity_id']] = true;
        }
        $attIdStmt->close();
    }

    $assignStmt = $conn->prepare(
        "SELECT a.id, a.title, a.activity_date, a.start_time, a.end_time, a.location,
                a.status AS activity_status, ap.status AS participant_status
         FROM activity_participants ap
         INNER JOIN activities a ON ap.activity_id = a.id
         WHERE ap.user_id = ?
           AND ap.status != 'Cancelled'
           AND a.status != 'Cancelled'
         ORDER BY a.activity_date ASC, a.start_time ASC"
    );
    if ($assignStmt) {
        $assignStmt->bind_param("i", $userId);
        $assignStmt->execute();
        $assignRes = $assignStmt->get_result();

        while ($row = $assignRes->fetch_assoc()) {
            $actId = (int)$row['id'];
            $pStatus = trim((string)($row['participant_status'] ?? ''));
            $aStatus = trim((string)($row['activity_status'] ?? ''));

            $isPast = false;
            if (!empty($row['activity_date'])) {
                $datePart = substr(trim((string)$row['activity_date']), 0, 10);
                $timePart = !empty($row['end_time']) ? trim((string)$row['end_time']) : '23:59:59';
                $endTs = strtotime($datePart . ' ' . $timePart);
                $isPast = ($endTs !== false && $endTs < $nowTs);
            }

            if ($pStatus === 'Completed' || $aStatus === 'Completed' || isset($completedActivityIds[$actId]) || $isPast) {
                $completedActivityIds[$actId] = true;
            } else {
                $upcomingAssignments[] = [
                    'title'    => $row['title'] ?? 'Community Activity',
                    'date'     => !empty($row['activity_date']) ? date('M d, Y', strtotime($row['activity_date'])) : 'TBA',
                    'time'     => !empty($row['start_time']) ? date('g:i A', strtotime($row['start_time'])) : '',
                    'location' => $row['location'] ?? 'Barangay Hall',
                    'type'     => 'Community Activity'
                ];
            }
        }
        $assignStmt->close();
    }
} catch (Throwable $e) {
    $upcomingAssignments = [];
}

// Also include assigned assistance requests in Upcoming / Completed counts
$completedAssistanceCount = 0;
try {
    $reqAssignStmt = $conn->prepare(
        "SELECT id, reference_code, request_type, location, status, created_at
         FROM assistance_requests
         WHERE FIND_IN_SET(?, REPLACE(IFNULL(assigned_user_ids, ''), ' ', '')) > 0
           AND status != 'Cancelled'
         ORDER BY created_at DESC"
    );
    if ($reqAssignStmt) {
        $reqAssignStmt->bind_param("i", $userId);
        $reqAssignStmt->execute();
        $reqAssignRes = $reqAssignStmt->get_result();

        while ($rRow = $reqAssignRes->fetch_assoc()) {
            $rStatus = trim((string)($rRow['status'] ?? ''));
            if ($rStatus === 'Completed') {
                $completedAssistanceCount++;
            } else {
                $refCode = !empty($rRow['reference_code'])
                    ? $rRow['reference_code']
                    : 'BH-AR' . str_pad((string)$rRow['id'], 3, '0', STR_PAD_LEFT);
                $upcomingAssignments[] = [
                    'title'    => ($rRow['request_type'] ?? 'Assistance Response') . ' (' . $refCode . ')',
                    'date'     => !empty($rRow['created_at']) ? date('M d, Y', strtotime($rRow['created_at'])) : 'Active',
                    'time'     => '',
                    'location' => $rRow['location'] ?? 'Barangay',
                    'type'     => 'Assistance Assignment'
                ];
            }
        }
        $reqAssignStmt->close();
    }
} catch (Throwable $e) {
    // Keep existing counts if column is absent
}

$upcomingAssignmentsCount = count($upcomingAssignments);
$completedActivitiesCount = count($completedActivityIds) + $completedAssistanceCount;
$displayUpcomingList = array_slice($upcomingAssignments, 0, 3);

// 5. FETCH USER'S RECENT ASSISTANCE REQUESTS
$recentRequests = [];
try {
    $reqStmt = $conn->prepare("SELECT id, reference_code, request_type, status, created_at FROM assistance_requests WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
    if ($reqStmt) {
        $reqStmt->bind_param("i", $userId);
        $reqStmt->execute();
        $reqRes = $reqStmt->get_result();
        while ($row = $reqRes->fetch_assoc()) {
            $recentRequests[] = $row;
        }
        $reqStmt->close();
    }
} catch (Throwable $e) {
    $recentRequests = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Dashboard | Bayanihan Hub</title>
    <link rel="stylesheet" href="userdashboard.css?v=2">
</head>

<body>

<div class="page">

    <!-- HEADER -->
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


    <!-- SIDEBAR AND MAIN CONTENT -->
    <div class="layout">

        <aside class="sidebar">

            <h2>User Dashboard</h2>

            <p class="sidebar-description">
                Access community services and participate in volunteer activities
                using one account.
            </p>

            <div class="menu-heading">MAIN MENU</div>

            <nav class="menu" aria-label="User navigation">

                <a class="menu-item active" href="userdashboard.php">
                    <span class="menu-icon">⌂</span>
                    <span>Dashboard</span>
                </a>

                <a class="menu-item" href="../user_activity/request_assistance.php">
                    <span class="menu-icon">✚</span>
                    <span>Request Assistance</span>
                </a>

                <a class="menu-item" href="../user_activity/my_requests.php">
                    <span class="menu-icon">▤</span>
                    <span>My Requests</span>
                </a>

                <a class="menu-item" href="../user_activity/activities.php">
                    <span class="menu-icon">♧</span>
                    <span>Community Activities</span>
                </a>

                <a class="menu-item" href="../user_activity/my_assignments.php">
                    <span class="menu-icon">✓</span>
                    <span>My Assignments</span>
                </a>

                <a class="menu-item" href="../user_activity/qr_attend.php">
                    <span class="menu-icon">▦</span>
                    <span>QR Code Attendance</span>
                </a>

                <a class="menu-item" href="../user_activity/my_participation.php">
                    <span class="menu-icon">◷</span>
                    <span>My Participation</span>
                </a>

                <a class="menu-item" href="notifications.php">
                    <span class="menu-icon">✉</span>
                    <span>Notifications</span>
                </a>

                <a class="menu-item" href="my_profile.php">
                    <span class="menu-icon">⚙</span>
                    <span>My Profile</span>
                </a>

                <a class="menu-item" href="../user_activity/my_activity_logs.php">
                    <span class="menu-icon">▣</span>
                    <span>My Activity Logs</span>
                </a>

                <a class="menu-item logout-item" href="user_logout.php">
                    <span class="menu-icon">↪</span>
                    <span>Logout</span>
                </a>

            </nav>

        </aside>


        <!-- MAIN DASHBOARD -->
        <main class="content">

            <!-- WELCOME BANNER -->
            <section class="welcome">

                <div>
                    <h3>Welcome to Bayanihan Hub, <?php echo htmlspecialchars($userName); ?>!</h3>

                    <p>
                        Access community assistance, explore upcoming activities,
                        manage your assignments, and keep track of your
                        participation — all with one account.
                    </p>
                </div>

                <img
                    src="../../Logo.png"
                    alt=""
                    class="welcome-logo"
                >

            </section>


            <!-- USER SUMMARY -->
            <section class="stats">

                <article class="stat-card">
                    <div class="stat-icon">▤</div>

                    <div class="stat-info">
                        <h3>My Requests</h3>
                        <div class="stat-number"><?php echo $myRequestsCount; ?></div>
                        <p>Submitted assistance requests</p>
                    </div>
                </article>


                <article class="stat-card">
                    <div class="stat-icon">◷</div>

                    <div class="stat-info">
                        <h3>Pending Requests</h3>
                        <div class="stat-number"><?php echo $pendingRequestsCount; ?></div>
                        <p>Requests awaiting review</p>
                    </div>
                </article>


                <article class="stat-card">
                    <div class="stat-icon">♧</div>

                    <div class="stat-info">
                        <h3>Upcoming Assignments</h3>
                        <div class="stat-number"><?php echo $upcomingAssignmentsCount; ?></div>
                        <p>Scheduled community activities</p>
                    </div>
                </article>


                <article class="stat-card">
                    <div class="stat-icon">✓</div>

                    <div class="stat-info">
                        <h3>Completed Activities</h3>
                        <div class="stat-number"><?php echo $completedActivitiesCount; ?></div>
                        <p>Activities you have completed</p>
                    </div>
                </article>

            </section>


            <!-- REQUESTS AND ASSIGNMENTS -->
            <section class="details-grid">

                <div class="panel">

                    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px;">
                        <h3>My Recent Requests</h3>
                        <a href="../user_activity/my_requests.php" style="font-size:11px; font-weight:bold; color:#0872bd; text-decoration:none;">View All &rarr;</a>
                    </div>

                    <p class="panel-description">
                        Review the status of your submitted assistance requests.
                    </p>

                    <div class="table-scroll">

                        <table>
                            <thead>
                                <tr>
                                    <th>Request ID</th>
                                    <th>Request Type</th>
                                    <th>Date</th>
                                    <th>Status</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php if (empty($recentRequests)): ?>
                                    <tr>
                                        <td colspan="4" style="text-align:center; color:#666;">
                                            You have not submitted any assistance requests yet.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($recentRequests as $req): ?>
                                        <?php
                                            $statusRaw = strtolower(trim($req['status'] ?? 'pending'));
                                            $statusClass = 'pending';
                                            if ($statusRaw === 'approved' || $statusRaw === 'completed') {
                                                $statusClass = 'approved';
                                            } elseif ($statusRaw === 'under review' || $statusRaw === 'for review' || $statusRaw === 'in progress') {
                                                $statusClass = 'review';
                                            }
                                            $formattedId = !empty($req['reference_code'])
                                                ? $req['reference_code']
                                                : 'BH-AR' . str_pad((string)$req['id'], 3, '0', STR_PAD_LEFT);
                                            $formattedDate = !empty($req['created_at']) ? date('M d, Y', strtotime($req['created_at'])) : '--';
                                        ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($formattedId); ?></td>
                                            <td><?php echo htmlspecialchars($req['request_type']); ?></td>
                                            <td><?php echo htmlspecialchars($formattedDate); ?></td>
                                            <td>
                                                <span class="status <?php echo $statusClass; ?>">
                                                    <?php echo htmlspecialchars($req['status']); ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>

                    </div>

                </div>


                <div class="panel">

                    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px;">
                        <h3>Upcoming Assignments</h3>
                        <a href="../user_activity/my_assignments.php" style="font-size:11px; font-weight:bold; color:#0872bd; text-decoration:none;">View All &rarr;</a>
                    </div>

                    <p class="panel-description">
                        Keep track of your scheduled community activities and duties.
                    </p>

                    <div class="assignment-list">
                        <?php if (empty($displayUpcomingList)): ?>
                            <div class="assignment">
                                <span class="assignment-icon">♧</span>
                                <div>
                                    <strong>No Upcoming Assignments Yet</strong>
                                    <small>
                                        Visit Community Activities to join upcoming community events.
                                    </small>
                                </div>
                            </div>
                        <?php else: ?>
                            <?php foreach ($displayUpcomingList as $assign): ?>
                                <div class="assignment">
                                    <span class="assignment-icon">♧</span>
                                    <div>
                                        <strong><?php echo htmlspecialchars($assign['title']); ?></strong>
                                        <small>
                                            Schedule: <?php echo htmlspecialchars(trim($assign['date'] . ' ' . $assign['time'])); ?><br>
                                            Location: <?php echo htmlspecialchars($assign['location']); ?>
                                        </small>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                </div>

            </section>


            <!-- PARTICIPATION SUMMARY -->
            <section class="participation">

                <div style="display:flex; justify-content:space-between; align-items:center; gap:10px;">
                    <h3>My Participation</h3>
                    <a href="../user_activity/my_participation.php" style="font-size:11px; font-weight:bold; color:#0872bd; text-decoration:none;">View History &rarr;</a>
                </div>

                <p>
                    A summary of your involvement in community programs and
                    activities.
                </p>

                <div class="participation-grid">

                    <div class="participation-item">
                        <span>Activities Joined</span>
                        <strong><?php echo $activitiesJoinedCount; ?></strong>
                    </div>

                    <div class="participation-item">
                        <span>Attendance Records</span>
                        <strong><?php echo $attendanceRecordsCount; ?></strong>
                    </div>

                    <div class="participation-item">
                        <span>Assignments Completed</span>
                        <strong><?php echo $completedActivitiesCount; ?></strong>
                    </div>

                </div>

            </section>

        </main>

    </div>


    <!-- FOOTER: SAME FORMAT AS ADMIN DASHBOARD -->
    <footer class="footer">

        <strong>
            Bayanihan Hub: Community Volunteer and Assistance Coordination System
        </strong>

        <p>
            Together in service, united in helping the community.
        </p>

        <p>
            &copy; <?php echo date("Y"); ?> Bayanihan Hub. All rights reserved.
        </p>

    </footer>

</div>

</body>
</html>