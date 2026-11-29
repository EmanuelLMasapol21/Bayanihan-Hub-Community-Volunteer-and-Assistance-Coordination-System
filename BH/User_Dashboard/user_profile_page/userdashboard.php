<?php
session_start();
require_once '../../db_connect.php';

// 1. SECURITY & ROLE GUARD: Only 'user' (Resident, Volunteer, Both) can access this page
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role'])) {
    header("Location: ../../Login_Register/login.php");
    exit;
}

if ($_SESSION['user_role'] === 'admin') {
    header("Location: ../../Admin_Dashboard/dashboard_profile/admindashboard.php");
    exit;
}

$userId = (int)$_SESSION['user_id'];
$userName = $_SESSION['user_name'] ?? 'Registered User';
$accountType = $_SESSION['account_type'] ?? 'Community Member';

// 2. FETCH LATEST USER PROFILE INFO (Name & Account Type: Resident, Volunteer, or Both)
try {
    $userStmt = $conn->prepare("SELECT first_name, middle_name, last_name, account_type FROM users WHERE id = ? LIMIT 1");
    $userStmt->bind_param("i", $userId);
    $userStmt->execute();
    $userResult = $userStmt->get_result();
    if ($userRow = $userResult->fetch_assoc()) {
        $userName = trim(implode(' ', array_filter([
            $userRow['first_name'],
            $userRow['middle_name'],
            $userRow['last_name']
        ])));
        $accountType = $userRow['account_type'] ?: 'Community Member';
        $_SESSION['user_name'] = $userName;
        $_SESSION['account_type'] = $accountType;
    }
    $userStmt->close();
} catch (Throwable $e) {
    // Keep session defaults if query fails
}

$userInitial = strtoupper(substr(trim($userName), 0, 1)) ?: 'U';

// Helper for safe user counts
function getUserCount($conn, $sql, $userId) {
    try {
        $stmt = $conn->prepare($sql);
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
$myRequestsCount          = getUserCount($conn, "SELECT COUNT(*) AS total FROM assistance_requests WHERE user_id = ?", $userId);
$pendingRequestsCount     = getUserCount($conn, "SELECT COUNT(*) AS total FROM assistance_requests WHERE user_id = ? AND status = 'Pending'", $userId);
$upcomingAssignmentsCount = getUserCount($conn, "SELECT COUNT(*) AS total FROM activity_participants ap INNER JOIN activities a ON ap.activity_id = a.id WHERE ap.user_id = ? AND ap.status != 'Cancelled' AND a.status IN ('Planned', 'Upcoming', 'Ongoing')", $userId);
$completedActivitiesCount = getUserCount($conn, "SELECT COUNT(*) AS total FROM activity_participants WHERE user_id = ? AND status = 'Completed'", $userId);
$activitiesJoinedCount    = getUserCount($conn, "SELECT COUNT(*) AS total FROM activity_participants WHERE user_id = ? AND status != 'Cancelled'", $userId);
$attendanceRecordsCount   = getUserCount($conn, "SELECT COUNT(*) AS total FROM attendance_records WHERE user_id = ?", $userId);

// 4. FETCH USER'S RECENT ASSISTANCE REQUESTS
$recentRequests = [];
try {
    $reqStmt = $conn->prepare("SELECT id, request_type, status, created_at FROM assistance_requests WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
    $reqStmt->bind_param("i", $userId);
    $reqStmt->execute();
    $reqRes = $reqStmt->get_result();
    while ($row = $reqRes->fetch_assoc()) {
        $recentRequests[] = $row;
    }
    $reqStmt->close();
} catch (Throwable $e) {
    $recentRequests = [];
}

// 5. FETCH USER'S UPCOMING VOLUNTEER ASSIGNMENTS
$upcomingAssignments = [];
try {
    $assignStmt = $conn->prepare(
        "SELECT a.title, a.activity_date, a.start_time, a.location
         FROM activity_participants ap
         INNER JOIN activities a ON ap.activity_id = a.id
         WHERE ap.user_id = ? AND ap.status != 'Cancelled' AND a.status IN ('Planned', 'Upcoming', 'Ongoing')
         ORDER BY a.activity_date ASC LIMIT 3"
    );
    $assignStmt->bind_param("i", $userId);
    $assignStmt->execute();
    $assignRes = $assignStmt->get_result();
    while ($row = $assignRes->fetch_assoc()) {
        $upcomingAssignments[] = $row;
    }
    $assignStmt->close();
} catch (Throwable $e) {
    $upcomingAssignments = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Dashboard | Bayanihan Hub</title>
    <link rel="stylesheet" href="userdashboard.css">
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
                <small><?php echo htmlspecialchars($accountType); ?></small>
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

                <a class="menu-item active" href="userdashboard.php" style="text-decoration:none;">
                    <span class="menu-icon">⌂</span>
                    <span>Dashboard</span>
                </a>

                <a class="menu-item" href="../user_activity/request_assistance.php" style="text-decoration:none;">
                    <span class="menu-icon">✚</span>
                    <span>Request Assistance</span>
                </a>

                <a class="menu-item" href="../user_activity/my_requests.php" style="text-decoration:none;">
                    <span class="menu-icon">▤</span>
                    <span>My Requests</span>
                </a>

                <a class="menu-item" href="../user_activity/activities.php" style="text-decoration:none;">
                    <span class="menu-icon">♧</span>
                    <span>Community Activities</span>
                </a>

                <a class="menu-item" href="../user_activity/my_assignments.php" style="text-decoration:none;">
                    <span class="menu-icon">✓</span>
                    <span>My Assignments</span>
                </a>

                <a class="menu-item" href="../user_activity/qr_attend.php" style="text-decoration:none;">
                    <span class="menu-icon">▦</span>
                    <span>QR Code Attendance</span>
                </a>

                <a class="menu-item" href="../user_activity/my_participation.php" style="text-decoration:none;">
                    <span class="menu-icon">◷</span>
                    <span>My Participation</span>
                </a>

                <a class="menu-item" href="notifications.php" style="text-decoration:none;">
                    <span class="menu-icon">✉</span>
                    <span>Notifications</span>
                </a>

                <a class="menu-item" href="my_profile.php" style="text-decoration:none;">
                    <span class="menu-icon">⚙</span>
                    <span>My Profile</span>
                </a>

<!-- Point activity logs into ../user_activity/ -->
                <a class="menu-item" href="../user_activity/my_activity_logs.php" style="text-decoration:none;">
                    <span class="menu-icon">▣</span>
                    <span>My Activity Logs</span>
                </a>

                <a class="menu-item logout-item" href="user_logout.php" style="text-decoration:none;">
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
                        manage your volunteer assignments, and keep track of your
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
                        <p>Scheduled volunteer activities</p>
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

                    <h3>My Recent Requests</h3>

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
                                            $formattedId = 'BH-' . str_pad((string)$req['id'], 3, '0', STR_PAD_LEFT);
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

                    <h3>Upcoming Volunteer Assignments</h3>

                    <p class="panel-description">
                        Keep track of your scheduled community activities.
                    </p>

                    <div class="assignment-list">
                        <?php if (empty($upcomingAssignments)): ?>
                            <div class="assignment">
                                <span class="assignment-icon">♧</span>
                                <div>
                                    <strong>No Upcoming Assignments Yet</strong>
                                    <small>
                                        Visit Community Activities to join upcoming volunteer events.
                                    </small>
                                </div>
                            </div>
                        <?php else: ?>
                            <?php foreach ($upcomingAssignments as $assign): ?>
                                <?php
                                    $schedDate = !empty($assign['activity_date']) ? date('M d, Y', strtotime($assign['activity_date'])) : 'TBA';
                                    $schedTime = !empty($assign['start_time']) ? date('g:i A', strtotime($assign['start_time'])) : '';
                                ?>
                                <div class="assignment">
                                    <span class="assignment-icon">♧</span>
                                    <div>
                                        <strong><?php echo htmlspecialchars($assign['title']); ?></strong>
                                        <small>
                                            Schedule: <?php echo htmlspecialchars(trim($schedDate . ' ' . $schedTime)); ?><br>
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

                <h3>My Participation</h3>

                <p>
                    A summary of your involvement in community programs and
                    volunteer activities.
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
                        <span>Volunteer Assignments Completed</span>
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