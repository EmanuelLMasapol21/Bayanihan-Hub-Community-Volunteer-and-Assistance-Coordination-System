<?php
session_start();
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

$adminId = (int)$_SESSION['user_id'];
$adminName = $_SESSION['user_name'] ?? 'Administrator';
$adminInitial = strtoupper(substr(trim($adminName), 0, 1)) ?: 'A';

$statusMessage = '';
$statusType = '';

// 2. HANDLE CLEAR LOGS REQUEST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['clear_logs'])) {
    try {
        $delStmt = $conn->prepare("DELETE FROM activity_logs WHERE user_id = ?");
        if ($delStmt) {
            $delStmt->bind_param("i", $adminId);
            $delStmt->execute();
            $delStmt->close();
        }
        header("Location: admin_logs.php?cleared=1");
        exit;
    } catch (Throwable $e) {
        $statusMessage = 'Unable to clear logs right now. Make sure the activity_logs table exists in your database.';
        $statusType = 'error';
    }
}

if (isset($_GET['cleared']) && $_GET['cleared'] === '1') {
    $statusMessage = 'Your activity logs have been permanently cleared.';
    $statusType = 'success';
}

// 3. HELPER TO CATEGORIZE MODULE FROM ACTION/DETAILS
function detectLogModule($action, $details) {
    $text = strtolower($action . ' ' . $details);
    if (strpos($text, 'profile') !== false || strpos($text, 'password') !== false) {
        return 'My Profile';
    }
    if (strpos($text, 'user') !== false || strpos($text, 'role') !== false || strpos($text, 'account') !== false) {
        return 'User Management';
    }
    if (strpos($text, 'request') !== false || strpos($text, 'assistance') !== false) {
        return 'Assistance Requests';
    }
    if (strpos($text, 'attendance') !== false || strpos($text, 'qr') !== false) {
        return 'QR Code Attendance';
    }
    if (strpos($text, 'activity') !== false || strpos($text, 'event') !== false || strpos($text, 'assignment') !== false) {
        return 'Community Activities';
    }
    if (strpos($text, 'notification') !== false || strpos($text, 'email') !== false || strpos($text, 'announcement') !== false) {
        return 'Notifications and Email';
    }
    if (strpos($text, 'report') !== false || strpos($text, 'export') !== false) {
        return 'Reports and Records';
    }
    if (strpos($text, 'log') !== false) {
        return 'My Activity Logs';
    }
    return 'Dashboard';
}

// 4. FETCH ADMIN ACTIVITY LOGS FROM MYSQL
$logsData = [];
try {
    $stmt = $conn->prepare("SELECT id, action, details, created_at FROM activity_logs WHERE user_id = ? ORDER BY created_at DESC LIMIT 500");
    if ($stmt) {
        $stmt->bind_param("i", $adminId);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $actionText = trim($row['action'] ?? 'Activity performed');
            $detailsText = trim($row['details'] ?? '');
            $createdAt = $row['created_at'] ?? '';

            $logsData[] = [
                'id'          => (int)$row['id'],
                'description' => $detailsText !== '' ? $detailsText : $actionText,
                'module'      => detectLogModule($actionText, $detailsText),
                'action'      => $actionText,
                'date_iso'    => $createdAt ? date('Y-m-d', strtotime($createdAt)) : '',
                'date_label'  => $createdAt ? date('M d, Y', strtotime($createdAt)) : '—',
                'time_label'  => $createdAt ? date('h:i:s A', strtotime($createdAt)) : '—'
            ];
        }
        $stmt->close();
    }
} catch (Throwable $e) {
    $logsData = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Activity Logs | Bayanihan Hub</title>
<link rel="stylesheet" href="admin_logs.css">
</head>
<body>
<div class="page">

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

<div class="layout">
<aside class="sidebar">
    <h2>Admin Dashboard</h2>
    <p class="sidebar-description">Manage community assistance and volunteer coordination.</p>
    <div class="menu-heading">MAIN MENU</div>
    <nav class="menu" aria-label="Admin navigation">
        <a class="menu-item" href="admindashboard.php"><span class="menu-icon">⌂</span><span>Dashboard</span></a>
        <a class="menu-item" href="../activity_page/user_management.php"><span class="menu-icon">♙</span><span>User Management</span></a>
        <a class="menu-item" href="../activity_page/assistance_requests.php"><span class="menu-icon">▤</span><span>Assistance Requests</span></a>
        <a class="menu-item" href="../activity_page/community_activities.php"><span class="menu-icon">✚</span><span>Community Activities and Assignments</span></a>
        <a class="menu-item" href="../activity_page/qr_attendance.php"><span class="menu-icon">▦</span><span>QR Code Attendance</span></a>
        <a class="menu-item" href="../activity_page/attendance_records.php"><span class="menu-icon">▧</span><span>Attendance Records</span></a>
        <a class="menu-item" href="../activity_page/notifications_email.php"><span class="menu-icon">✉</span><span>Notifications and Email</span></a>
        <a class="menu-item" href="../activity_page/reports.php"><span class="menu-icon">▥</span><span>Reports and Records</span></a>
        <a class="menu-item" href="admin_profile.php"><span class="menu-icon">⚙</span><span>My Profile</span></a>
        <a class="menu-item active" href="admin_logs.php"><span class="menu-icon">◷</span><span>My Activity Logs</span></a>
        <a class="menu-item logout-item" href="admin_logout.php"><span class="menu-icon">↪</span><span>Logout</span></a>
    </nav>
</aside>

<main class="content">
    <div class="page-heading">
        <div>
            <h2>My Activity Logs</h2>
            <p>View your activity history, including actions performed, modules accessed, and updates made within the system.</p>
        </div>
        <div class="actions">
            <form method="POST" action="admin_logs.php" onsubmit="return confirmClearLogs();" style="margin:0;">
                <button class="btn btn-danger" type="submit" name="clear_logs" value="1">Clear Logs</button>
            </form>
        </div>
    </div>

    <?php if ($statusMessage !== ''): ?>
        <div style="padding:12px 16px; border-radius:8px; margin-bottom:16px; <?php echo $statusType === 'success'
            ? 'background:#e8f6ee; border-left:4px solid #2e7d32; color:#1b5e20;'
            : 'background:#fdecea; border-left:4px solid #c62828; color:#b71c1c;'; ?>">
            <?php echo htmlspecialchars($statusMessage); ?>
        </div>
    <?php endif; ?>

    <section class="log-stats" aria-label="Activity log statistics">
        <article class="stat-card"><div class="stat-icon">▤</div><div class="stat-info"><h3>Total Activities</h3><div class="stat-number" id="totalLogs">0</div></div></article>
        <article class="stat-card"><div class="stat-icon">◷</div><div class="stat-info"><h3>Today's Activities</h3><div class="stat-number" id="todayLogs">0</div></div></article>
        <article class="stat-card"><div class="stat-icon">▣</div><div class="stat-info"><h3>Modules Accessed</h3><div class="stat-number" id="moduleCount">0</div></div></article>
    </section>

    <section class="panel">
        <div class="panel-top">
            <div><h3>Activity History</h3><p class="panel-description">A database record of your actions and updates as the logged-in administrator.</p></div>
        </div>
        <div class="toolbar">
            <div class="search-wrap"><span class="search-icon">⌕</span><input type="search" id="searchInput" placeholder="Search activity, module, or description..." oninput="renderLogs()"></div>
            <select id="moduleFilter" onchange="renderLogs()" aria-label="Filter by module">
                <option value="">All Modules</option>
                <option value="Dashboard">Dashboard</option>
                <option value="User Management">User Management</option>
                <option value="Assistance Requests">Assistance Requests</option>
                <option value="Community Activities">Community Activities</option>
                <option value="QR Code Attendance">QR Code Attendance</option>
                <option value="Notifications and Email">Notifications and Email</option>
                <option value="Reports and Records">Reports and Records</option>
                <option value="My Profile">My Profile</option>
                <option value="My Activity Logs">My Activity Logs</option>
            </select>
            <input class="date-filter" type="date" id="dateFilter" aria-label="Filter by date" onchange="renderLogs()">
        </div>
        <div class="table-scroll">
            <table class="log-table">
                <thead><tr><th>#</th><th>Activity Description</th><th>Module</th><th>Action</th><th>Date</th><th>Time</th></tr></thead>
                <tbody id="logsTableBody"></tbody>
            </table>
            <div class="empty-state" id="emptyState" hidden>No activity logs found. Try changing your filters or perform an action in the dashboard.</div>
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
const SERVER_LOGS = <?php echo json_encode($logsData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
const TODAY_ISO = <?php echo json_encode(date('Y-m-d')); ?>;

function escapeHTML(value) {
    return String(value ?? "").replace(/[&<>"']/g, char => ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#39;"
    }[char]));
}

function renderLogs() {
    const query = document.getElementById("searchInput").value.trim().toLowerCase();
    const module = document.getElementById("moduleFilter").value;
    const date = document.getElementById("dateFilter").value;

    const filtered = SERVER_LOGS.filter(log => {
        const searchable = `${log.description || ""} ${log.module || ""} ${log.action || ""}`.toLowerCase();
        return searchable.includes(query)
            && (!module || log.module === module)
            && (!date || log.date_iso === date);
    });

    document.getElementById("logsTableBody").innerHTML = filtered.map((log, index) => `
        <tr>
            <td>${index + 1}</td>
            <td><span class="user-name">${escapeHTML(log.description)}</span></td>
            <td><span class="module-pill">${escapeHTML(log.module)}</span></td>
            <td><span class="activity-pill">${escapeHTML(log.action)}</span></td>
            <td class="log-date">${escapeHTML(log.date_label)}</td>
            <td class="log-date">${escapeHTML(log.time_label)}</td>
        </tr>`).join("");

    document.getElementById("emptyState").hidden = filtered.length !== 0;
    document.getElementById("totalLogs").textContent = SERVER_LOGS.length;
    document.getElementById("todayLogs").textContent = SERVER_LOGS.filter(log => log.date_iso === TODAY_ISO).length;
    document.getElementById("moduleCount").textContent = new Set(SERVER_LOGS.map(log => log.module).filter(Boolean)).size;
}

function confirmClearLogs() {
    if (!SERVER_LOGS.length) {
        alert("There are no activity logs to clear.");
        return false;
    }
    return confirm("Are you sure you want to permanently delete all your activity logs from the database?");
}

renderLogs();
</script>
</body>
</html>