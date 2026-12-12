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

// Helper to infer module name from action/details if no dedicated module column exists
function inferUserLogModule($action, $details, $explicitModule = '') {
    $cleanExplicit = trim($explicitModule);
    if ($cleanExplicit !== '' && strcasecmp($cleanExplicit, 'System') !== 0) {
        return $cleanExplicit;
    }
    $text = strtolower($action . ' ' . $details);
    if (strpos($text, 'assistance') !== false || strpos($text, 'request') !== false) {
        return 'Request Assistance';
    }
    if (strpos($text, 'check') !== false || strpos($text, 'qr') !== false || strpos($text, 'attendance') !== false) {
        return 'QR Code Attendance';
    }
    if (strpos($text, 'activity') !== false || strpos($text, 'volunteer') !== false || strpos($text, 'joined') !== false) {
        return 'Community Activities';
    }
    if (strpos($text, 'profile') !== false || strpos($text, 'skill') !== false) {
        return 'My Profile';
    }
    if (strpos($text, 'password') !== false || strpos($text, 'login') !== false || strpos($text, 'logged in') !== false || strpos($text, 'register') !== false || strpos($text, 'logout') !== false) {
        return 'Account & Security';
    }
    return $cleanExplicit !== '' ? $cleanExplicit : 'General';
}

// 3. FETCH USER ACTIVITY LOGS FROM MYSQL
$userLogs = [];
$todayCount = 0;
$modulesSet = [];
$todayYmd = date('Y-m-d');

try {
    $hasModuleCol = false;
    $colCheck = $conn->query("SHOW COLUMNS FROM activity_logs LIKE 'module'");
    if ($colCheck && $colCheck->num_rows > 0) {
        $hasModuleCol = true;
    }

    $selectSql = $hasModuleCol
        ? "SELECT id, action, details, module, created_at FROM activity_logs WHERE user_id = ? ORDER BY created_at DESC, id DESC"
        : "SELECT id, action, details, '' AS module, created_at FROM activity_logs WHERE user_id = ? ORDER BY created_at DESC, id DESC";

    $stmt = $conn->prepare($selectSql);
    if ($stmt) {
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result();

        while ($row = $res->fetch_assoc()) {
            $actionText  = trim((string)($row['action'] ?? 'Activity recorded'));
            $detailsText = trim((string)($row['details'] ?? ''));

            if ($detailsText !== '' && strcasecmp($actionText, $detailsText) !== 0) {
                $description = $actionText . ' — ' . $detailsText;
            } else {
                $description = $actionText !== '' ? $actionText : $detailsText;
            }

            $moduleName = inferUserLogModule($actionText, $detailsText, (string)($row['module'] ?? ''));
            $createdAt  = $row['created_at'] ?? '';
            $ts         = $createdAt !== '' ? strtotime($createdAt) : false;

            if ($ts && date('Y-m-d', $ts) === $todayYmd) {
                $todayCount++;
            }
            if ($moduleName !== '') {
                $modulesSet[$moduleName] = true;
            }

            $userLogs[] = [
                'id'          => (int)$row['id'],
                'description' => $description,
                'module'      => $moduleName,
                'timestamp'   => $ts ? date('c', $ts) : '',
                'dateLabel'   => $ts ? date('F j, Y', $ts) : 'Unknown',
                'timeLabel'   => $ts ? date('g:i A', $ts) : 'Unknown'
            ];
        }
        $stmt->close();
    }
} catch (Throwable $e) {
    $userLogs = [];
}

$totalLogsCount = count($userLogs);
$uniqueModuleCount = count($modulesSet);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Activity Logs | Bayanihan Hub</title>

    <link rel="stylesheet" href="my_activity_logs.css?v=2">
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

    <div class="layout">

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

                <a class="menu-item" href="my_assignments.php">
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

                <a class="menu-item active" href="my_activity_logs.php">
                    <span class="menu-icon">▣</span>
                    <span>My Activity Logs</span>
                </a>

                <a class="menu-item logout-item" href="../user_profile_page/user_logout.php">
                    <span class="menu-icon">↪</span>
                    <span>Logout</span>
                </a>

            </nav>

        </aside>

        <main class="content">

            <div class="page-heading">
                <div>
                    <h2>My Activity Logs</h2>
                </div>
            </div>

            <section class="logs-summary">
                <article class="log-stat">
                    <div class="log-stat-icon">▣</div>
                    <div>
                        <small>Total Activities</small>
                        <strong id="totalLogs"><?php echo $totalLogsCount; ?></strong>
                    </div>
                </article>
                <article class="log-stat">
                    <div class="log-stat-icon">◷</div>
                    <div>
                        <small>Today's Activities</small>
                        <strong id="todayLogs"><?php echo $todayCount; ?></strong>
                    </div>
                </article>
                <article class="log-stat">
                    <div class="log-stat-icon">▤</div>
                    <div>
                        <small>Modules Accessed</small>
                        <strong id="moduleCount"><?php echo $uniqueModuleCount; ?></strong>
                    </div>
                </article>
            </section>

            <section class="logs-panel">
                <h3>Activity History</h3>
                <p class="panel-description">
                    Your activity records are listed below, with the newest activity shown first.
                </p>

                <div class="logs-toolbar">
                    <div class="logs-filters">
                        <input type="search" id="searchLogs"
                               placeholder="Search activity or module..."
                               aria-label="Search activity logs">

                        <select id="filterModule" aria-label="Filter by module">
                            <option value="all">All Modules</option>
                        </select>

                        <select id="filterDate" aria-label="Filter by date">
                            <option value="all">All Dates</option>
                            <option value="today">Today</option>
                            <option value="7days">Last 7 Days</option>
                            <option value="30days">Last 30 Days</option>
                        </select>
                    </div>
                </div>

                <div class="logs-table-wrap">
                    <table class="logs-table">
                        <thead>
                            <tr>
                                <th>Activity Description</th>
                                <th>Module</th>
                                <th>Date</th>
                                <th>Time</th>
                            </tr>
                        </thead>
                        <tbody id="logsTableBody">
                            <?php if (empty($userLogs)): ?>
                                <tr>
                                    <td colspan="4" class="log-empty">
                                        <strong>No activity records yet</strong>
                                        Your activity history will appear here.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($userLogs as $log): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($log['description']); ?></td>
                                        <td><span class="module-badge"><?php echo htmlspecialchars($log['module']); ?></span></td>
                                        <td><?php echo htmlspecialchars($log['dateLabel']); ?></td>
                                        <td><?php echo htmlspecialchars($log['timeLabel']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <p class="logs-note">
                    Note: Your activity logs are securely stored in the Bayanihan Hub database and track your actions across community modules.
                </p>
            </section>

        </main>

    </div>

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

<script>
window.SERVER_USER_ACTIVITY_LOGS = <?php echo json_encode($userLogs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="my_activity_logs.js"></script>

</body>
</html>