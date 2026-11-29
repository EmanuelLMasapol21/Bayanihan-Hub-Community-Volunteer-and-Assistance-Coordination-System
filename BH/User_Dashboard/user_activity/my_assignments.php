<?php
session_start();
date_default_timezone_set('Asia/Manila');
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

// Helper to map activity category to icon & role label
function getAssignmentMeta($category) {
    $cat = strtolower(trim((string)$category));
    if (strpos($cat, 'clean') !== false || strpos($cat, 'environment') !== false) {
        return ['icon' => '♧', 'role' => 'Environmental & Clean-Up Volunteer'];
    }
    if (strpos($cat, 'relief') !== false || strpos($cat, 'feeding') !== false || strpos($cat, 'food') !== false) {
        return ['icon' => '▤', 'role' => 'Relief & Distribution Volunteer'];
    }
    if (strpos($cat, 'health') !== false || strpos($cat, 'medical') !== false) {
        return ['icon' => '✚', 'role' => 'Health & Medical Support Volunteer'];
    }
    if (strpos($cat, 'disaster') !== false || strpos($cat, 'emergency') !== false) {
        return ['icon' => '⚑', 'role' => 'Emergency Response Volunteer'];
    }
    return ['icon' => '✓', 'role' => 'Community Service Volunteer'];
}

// 3. FETCH USER'S VOLUNTEER ASSIGNMENTS FROM MYSQL
$assignments = [];
$totalAssignments = 0;
$upcomingTasks = 0;
$completedTasks = 0;

try {
    $sql = "SELECT ap.id AS assignment_id,
                   ap.status AS participant_status,
                   a.id AS activity_id,
                   a.title,
                   a.category,
                   a.description,
                   a.location,
                   a.activity_date,
                   a.start_time,
                   a.end_time,
                   a.qr_code_token,
                   a.status AS activity_status,
                   u.first_name AS creator_first,
                   u.last_name AS creator_last
            FROM activity_participants ap
            INNER JOIN activities a ON ap.activity_id = a.id
            LEFT JOIN users u ON a.created_by = u.id
            WHERE ap.user_id = ?
              AND ap.status != 'Cancelled'
              AND a.status != 'Cancelled'
            ORDER BY a.activity_date ASC, a.start_time ASC, ap.id DESC";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result();

        while ($row = $res->fetch_assoc()) {
            $assignId = (int)$row['assignment_id'];
            $actId = (int)$row['activity_id'];
            $partStatus = trim((string)($row['participant_status'] ?? 'Joined'));
            $actStatus = trim((string)($row['activity_status'] ?? 'Planned'));

            // Determine unified status for display & filter
            if ($partStatus === 'Completed' || $actStatus === 'Completed') {
                $filterKey = 'completed';
                $statusLabel = 'Completed';
                $statusCss = 'approved';
                $completedTasks++;
            } elseif ($actStatus === 'Ongoing') {
                $filterKey = 'in progress';
                $statusLabel = 'In Progress';
                $statusCss = 'review';
            } else {
                $filterKey = 'upcoming';
                $statusLabel = 'Upcoming';
                $statusCss = 'pending';
                $upcomingTasks++;
            }

            $totalAssignments++;

            $dateText = !empty($row['activity_date'])
                ? date('F j, Y', strtotime($row['activity_date']))
                : 'Schedule TBA';
            $startText = !empty($row['start_time'])
                ? date('g:i A', strtotime($row['start_time']))
                : '';
            $endText = !empty($row['end_time'])
                ? date('g:i A', strtotime($row['end_time']))
                : '';
            $timeRange = trim($startText . ($endText !== '' ? ' – ' . $endText : ''));
            $scheduleDisplay = $timeRange !== '' ? ($dateText . ' · ' . $timeRange) : $dateText;

            $meta = getAssignmentMeta($row['category'] ?? '');
            $qrCode = strtoupper(trim((string)($row['qr_code_token'] ?: ('BH-ACT-' . str_pad((string)$actId, 3, '0', STR_PAD_LEFT)))));

            $creatorName = trim(($row['creator_first'] ?? '') . ' ' . ($row['creator_last'] ?? ''));
            if ($creatorName === '') {
                $creatorName = 'Community Administrator';
            }

            $assignments[] = [
                'displayId'    => 'ASG-' . str_pad((string)$assignId, 3, '0', STR_PAD_LEFT),
                'qrCode'       => $qrCode,
                'title'        => $row['title'] ?? 'Community Activity',
                'category'     => $row['category'] ?? 'Community Service',
                'description'  => $row['description'] ?? 'Assist the community team during this scheduled activity.',
                'schedule'     => $scheduleDisplay,
                'location'     => $row['location'] ?? 'Barangay Hall',
                'assignedRole' => $meta['role'],
                'icon'         => $meta['icon'],
                'filterKey'    => $filterKey,
                'statusLabel'  => $statusLabel,
                'statusCss'    => $statusCss,
                'assignedBy'   => $creatorName
            ];
        }
        $stmt->close();
    }
} catch (Throwable $e) {
    $assignments = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Assignments | Bayanihan Hub</title>
    <link rel="stylesheet" href="my_assignments.css">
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

        <!-- SIDEBAR -->
        <aside class="sidebar">

            <h2>User Dashboard</h2>

            <p class="sidebar-description">
                Access community services and participate in volunteer activities
                using one account.
            </p>

            <div class="menu-heading">MAIN MENU</div>

            <nav class="menu" aria-label="User navigation">

                <a class="menu-item" href="../user_profile_page/userdashboard.php">
                    <span class="menu-icon">⌂</span>
                    <span>Dashboard</span>
                </a>

                <a class="menu-item" href="request_assistance.php">
                    <span class="menu-icon">✚</span>
                    <span>Request Assistance</span>
                </a>

                <a class="menu-item" href="my_requests.php">
                    <span class="menu-icon">▤</span>
                    <span>My Requests</span>
                </a>

                <a class="menu-item" href="activities.php">
                    <span class="menu-icon">♧</span>
                    <span>Community Activities</span>
                </a>

                <a class="menu-item active" href="my_assignments.php">
                    <span class="menu-icon">✓</span>
                    <span>My Assignments</span>
                </a>

                <a class="menu-item" href="qr_attend.php">
                    <span class="menu-icon">▦</span>
                    <span>QR Code Attendance</span>
                </a>

                <a class="menu-item" href="my_participation.php">
                    <span class="menu-icon">◷</span>
                    <span>My Participation</span>
                </a>

                <a class="menu-item" href="../user_profile_page/notifications.php">
                    <span class="menu-icon">✉</span>
                    <span>Notifications</span>
                </a>

                <a class="menu-item" href="../user_profile_page/my_profile.php">
                    <span class="menu-icon">⚙</span>
                    <span>My Profile</span>
                </a>

                <a class="menu-item" href="my_activity_logs.php">
                    <span class="menu-icon">▣</span>
                    <span>My Activity Logs</span>
                </a>

                <a class="menu-item logout-item" href="../user_profile_page/user_logout.php">
                    <span class="menu-icon">↪</span>
                    <span>Logout</span>
                </a>

            </nav>

        </aside>

        <!-- MY ASSIGNMENTS CONTENT -->
        <main class="content">

            <div class="page-heading">
                <div>
                    <h2>My Assignments</h2>
                </div>
            </div>

            <!-- SUMMARY -->
            <section class="assignment-summary">

                <div class="summary-box">
                    <span>Total Assignments</span>
                    <strong><?php echo $totalAssignments; ?></strong>
                </div>

                <div class="summary-box">
                    <span>Upcoming Tasks</span>
                    <strong><?php echo $upcomingTasks; ?></strong>
                </div>

                <div class="summary-box">
                    <span>Completed Tasks</span>
                    <strong><?php echo $completedTasks; ?></strong>
                </div>

            </section>

            <!-- SEARCH AND FILTER -->
            <div class="assignment-controls">

                <input
                    type="search"
                    id="assignmentSearch"
                    placeholder="Search assignments, locations, or tasks..."
                    aria-label="Search assignments"
                >

                <select id="assignmentFilter" aria-label="Filter assignments by status">
                    <option value="all">All Statuses</option>
                    <option value="upcoming">Upcoming</option>
                    <option value="in progress">In Progress</option>
                    <option value="completed">Completed</option>
                </select>

            </div>

            <!-- ASSIGNMENT CARDS -->
            <section class="task-grid" id="taskGrid">
                <?php foreach ($assignments as $task): ?>
                    <article class="task-card" data-status="<?php echo htmlspecialchars($task['filterKey']); ?>">

                        <div class="task-top">
                            <div class="task-icon"><?php echo htmlspecialchars($task['icon']); ?></div>
                            <span class="status <?php echo htmlspecialchars($task['statusCss']); ?>">
                                <?php echo htmlspecialchars($task['statusLabel']); ?>
                            </span>
                        </div>

                        <h3><?php echo htmlspecialchars($task['title']); ?></h3>

                        <p class="task-description">
                            <?php echo nl2br(htmlspecialchars($task['description'])); ?>
                        </p>

                        <div class="task-details">

                            <div class="task-detail">
                                <b>Schedule</b>
                                <span><?php echo htmlspecialchars($task['schedule']); ?></span>
                            </div>

                            <div class="task-detail">
                                <b>Location</b>
                                <span><?php echo htmlspecialchars($task['location']); ?></span>
                            </div>

                            <div class="task-detail">
                                <b>Assigned Role &amp; QR Code</b>
                                <span>
                                    <?php echo htmlspecialchars($task['assignedRole']); ?>
                                    (Code: <strong><?php echo htmlspecialchars($task['qrCode']); ?></strong>)
                                </span>
                            </div>

                        </div>

                        <div class="instructions">
                            <h4>Volunteer Guidelines</h4>
                            <ul>
                                <li>Arrive 15 minutes before the scheduled start time.</li>
                                <li>Use code <strong><?php echo htmlspecialchars($task['qrCode']); ?></strong> on the <a href="qr_attend.php" style="text-decoration:underline;">QR Code Attendance</a> page to check in.</li>
                                <li>Coordinate with the activity leader and follow community safety reminders.</li>
                            </ul>
                        </div>

                        <div class="task-bottom">
                            <small>Assignment ID: <?php echo htmlspecialchars($task['displayId']); ?></small>
                            <small>Assigned by: <?php echo htmlspecialchars($task['assignedBy']); ?></small>
                        </div>

                    </article>
                <?php endforeach; ?>
            </section>

            <div class="empty-state" id="emptyState">
                <?php if (empty($assignments)): ?>
                    You have no volunteer assignments yet. Visit <a href="activities.php" style="font-weight:600; text-decoration:underline;">Community Activities</a> to join an upcoming activity.
                <?php else: ?>
                    No assignments match your search or selected status.
                <?php endif; ?>
            </div>

        </main>

    </div>
    <!-- END SIDEBAR AND MAIN CONTENT LAYOUT -->

    <!-- FOOTER: OUTSIDE THE LAYOUT -->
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

<!-- SEARCH AND FILTER SCRIPT -->
<script src="my_assignments.js"></script>

</body>
</html>