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

$adminName = $_SESSION['user_name'] ?? 'Administrator';
$adminInitial = strtoupper(substr(trim($adminName), 0, 1)) ?: 'A';

// 2. FETCH LIVE SUMMARY COUNTS FROM MYSQL
function getTableCount($conn, $sql) {
    try {
        $result = $conn->query($sql);
        if ($result && $row = $result->fetch_assoc()) {
            return (int)$row['total'];
        }
    } catch (Throwable $e) {
        return 0;
    }
    return 0;
}

$totalUsers      = getTableCount($conn, "SELECT COUNT(*) AS total FROM users WHERE LOWER(role) != 'admin' AND LOWER(account_type) != 'admin'");
$totalRequests   = getTableCount($conn, "SELECT COUNT(*) AS total FROM assistance_requests");
$totalActivities = getTableCount($conn, "SELECT COUNT(*) AS total FROM activities");
$totalAttendance = getTableCount($conn, "SELECT COUNT(*) AS total FROM attendance_records");

// 3. FETCH RECENT ASSISTANCE REQUESTS
$recentRequests = [];
try {
    $reqResult = $conn->query("SELECT id, reference_code, request_type, status, created_at FROM assistance_requests ORDER BY created_at DESC, id DESC LIMIT 5");
    if ($reqResult) {
        while ($row = $reqResult->fetch_assoc()) {
            $recentRequests[] = $row;
        }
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
    <title>Admin Dashboard | Bayanihan Hub</title>
    <link rel="stylesheet" href="admindashboard.css?v=2">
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

        <div class="admin-account">
            <div class="avatar"><?php echo htmlspecialchars($adminInitial); ?></div>
            <div>
                <strong><?php echo htmlspecialchars($adminName); ?></strong>
                <small>System Admin</small>
            </div>
        </div>

    </header>


    <!-- SIDEBAR AND MAIN CONTENT -->
    <div class="layout">

        <aside class="sidebar">

            <h2>Admin Dashboard</h2>

            <p class="sidebar-description">
                Manage community assistance and volunteer coordination.
            </p>

            <div class="menu-heading">MAIN MENU</div>

            <nav class="menu" aria-label="Admin navigation">

                <a class="menu-item active" href="admindashboard.php">
                    <span class="menu-icon">⌂</span>
                    <span>Dashboard</span>
                </a>

                <a class="menu-item" href="../activity_page/user_management.php">
                    <span class="menu-icon">♙</span>
                    <span>User Management</span>
                </a>

                <a class="menu-item" href="../activity_page/assistance_requests.php">
                    <span class="menu-icon">▤</span>
                    <span>Assistance Requests</span>
                </a>

                <a class="menu-item" href="../activity_page/community_activities.php">
                    <span class="menu-icon">✚</span>
                    <span>Community Activities and Assignments</span>
                </a>

                <a class="menu-item" href="../activity_page/qr_attendance.php">
                    <span class="menu-icon">▦</span>
                    <span>QR Code Attendance</span>
                </a>

                <a class="menu-item" href="../activity_page/attendance_records.php">
                    <span class="menu-icon">▧</span>
                    <span>Attendance Records</span>
                </a>

                <a class="menu-item" href="../activity_page/notifications_email.php">
                    <span class="menu-icon">✉</span>
                    <span>Notifications and Email</span>
                </a>

                <a class="menu-item" href="../activity_page/reports.php">
                    <span class="menu-icon">▥</span>
                    <span>Reports and Records</span>
                </a>

                <a class="menu-item" href="admin_profile.php">
                    <span class="menu-icon">⚙</span>
                    <span>My Profile</span>
                </a>

                <a class="menu-item" href="admin_logs.php">
                    <span class="menu-icon">◷</span>
                    <span>My Activity Logs</span>
                </a>

                <a class="menu-item logout-item" href="admin_logout.php">
                    <span class="menu-icon">↪</span>
                    <span>Logout</span>
                </a>

            </nav>

        </aside>


        <!-- DASHBOARD -->
        <main class="content">

            <!-- WELCOME -->
            <section class="welcome">

                <div>
                    <h3>Welcome to Bayanihan Hub, <?php echo htmlspecialchars($adminName); ?>!</h3>

                    <p>
                        Your central workspace for managing community users,
                        assistance requests, activities, attendance, notifications,
                        and records.
                    </p>
                </div>

                <img
                    src="../../Logo.png"
                    alt=""
                    class="welcome-logo"
                >

            </section>


            <!-- SUMMARY CARDS -->
            <section class="stats">

                <article class="stat-card">
                    <div class="stat-icon">♙</div>

                    <div class="stat-info">
                        <h3>Registered Users</h3>
                        <div class="stat-number"><?php echo $totalUsers; ?></div>
                        <p>Community user accounts</p>
                    </div>
                </article>


                <article class="stat-card">
                    <div class="stat-icon">▤</div>

                    <div class="stat-info">
                        <h3>Assistance Requests</h3>
                        <div class="stat-number"><?php echo $totalRequests; ?></div>
                        <p>Community assistance overview</p>
                    </div>
                </article>


                <article class="stat-card">
                    <div class="stat-icon">✚</div>

                    <div class="stat-info">
                        <h3>Community Activities</h3>
                        <div class="stat-number"><?php echo $totalActivities; ?></div>
                        <p>Activities and assignments</p>
                    </div>
                </article>


                <article class="stat-card">
                    <div class="stat-icon">▦</div>

                    <div class="stat-info">
                        <h3>Attendance Records</h3>
                        <div class="stat-number"><?php echo $totalAttendance; ?></div>
                        <p>QR code attendance overview</p>
                    </div>
                </article>

            </section>


            <!-- DETAILS -->
            <section class="details-grid">

                <div class="panel">

                    <h3>Recent Assistance Requests</h3>

                    <p class="panel-description">
                        Overview of submitted community assistance requests.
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
                                            No assistance requests submitted yet.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($recentRequests as $req): ?>
                                        <?php
                                            $statusLabel = trim((string)($req['status'] ?? 'Pending'));
                                            if ($statusLabel === 'Under Review') {
                                                $statusLabel = 'In Progress';
                                            }
                                            $statusRaw = strtolower($statusLabel);
                                            $statusClass = 'pending';
                                            if ($statusRaw === 'approved' || $statusRaw === 'completed') {
                                                $statusClass = 'approved';
                                            } elseif ($statusRaw === 'for review' || $statusRaw === 'in progress') {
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
                                                    <?php echo htmlspecialchars($statusLabel); ?>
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

                    <h3>System Modules</h3>

                    <p class="panel-description">
                        Main functions managed by the administrator.
                    </p>

                    <div class="module-list">

                        <a class="module" href="../activity_page/user_management.php" style="text-decoration:none; color:inherit;">
                            <span class="module-icon">♙</span>
                            <div>
                                <strong>User Management</strong>
                                <small>Manage user accounts and information.</small>
                            </div>
                        </a>

                        <a class="module" href="../activity_page/community_activities.php" style="text-decoration:none; color:inherit;">
                            <span class="module-icon">✚</span>
                            <div>
                                <strong>Community Activities and Assignments</strong>
                                <small>Organize activities and user assignments.</small>
                            </div>
                        </a>

                        <a class="module" href="../activity_page/notifications_email.php" style="text-decoration:none; color:inherit;">
                            <span class="module-icon">✉</span>
                            <div>
                                <strong>Notifications and Email</strong>
                                <small>Prepare community announcements and updates.</small>
                            </div>
                        </a>

                        <a class="module" href="../activity_page/reports.php" style="text-decoration:none; color:inherit;">
                            <span class="module-icon">▥</span>
                            <div>
                                <strong>Reports and Records</strong>
                                <small>Review community assistance and system records.</small>
                            </div>
                        </a>

                    </div>

                </div>

            </section>

        </main>

    </div>


    <!-- FOOTER: FORMAT RETAINED -->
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