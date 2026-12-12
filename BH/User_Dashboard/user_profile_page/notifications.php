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

// 2. FETCH LATEST USER PROFILE INFO FOR HEADER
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
$userInitial = mb_strtoupper(mb_substr(trim($userName), 0, 1, 'UTF-8'), 'UTF-8') ?: 'U';

// 3. HANDLE MARK AS READ / MARK ALL AS READ / DELETE ACTIONS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formAction = $_POST['form_action'] ?? '';

    if ($formAction === 'mark_read') {
        $notifId = (int)($_POST['notification_id'] ?? 0);
        if ($notifId > 0) {
            try {
                $updStmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
                if ($updStmt) {
                    $updStmt->bind_param("ii", $notifId, $userId);
                    $updStmt->execute();
                    $updStmt->close();
                }
            } catch (Throwable $e) {
                // Ignore if table doesn't exist yet
            }
        }
        header("Location: notifications.php");
        exit;
    } elseif ($formAction === 'mark_all_read') {
        try {
            $updAllStmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
            if ($updAllStmt) {
                $updAllStmt->bind_param("i", $userId);
                $updAllStmt->execute();
                $updAllStmt->close();
            }
        } catch (Throwable $e) {
            // Ignore if table doesn't exist yet
        }
        header("Location: notifications.php");
        exit;
    } elseif ($formAction === 'delete_notification') {
        $notifId = (int)($_POST['notification_id'] ?? 0);
        if ($notifId > 0) {
            try {
                $delStmt = $conn->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?");
                if ($delStmt) {
                    $delStmt->bind_param("ii", $notifId, $userId);
                    $delStmt->execute();
                    $delStmt->close();
                }
            } catch (Throwable $e) {
                // Ignore if table doesn't exist yet
            }
        }
        header("Location: notifications.php");
        exit;
    }
}

// Helper to choose an icon based on notification title/type
function getNotificationIcon($title, $type = '') {
    $text = strtolower($title . ' ' . $type);
    if (strpos($text, 'assistance') !== false || strpos($text, 'request') !== false) {
        return '📋';
    }
    if (strpos($text, 'assignment') !== false || strpos($text, 'volunteer') !== false) {
        return '👥';
    }
    if (strpos($text, 'activity') !== false || strpos($text, 'schedule') !== false || strpos($text, 'reminder') !== false) {
        return '📅';
    }
    return '📢';
}

// 4. FETCH USER NOTIFICATIONS FROM MYSQL
$notificationsList = [];
$totalCount = 0;
$unreadCount = 0;
$readCount = 0;

try {
    $hasTypeCol = false;
    $colCheck = $conn->query("SHOW COLUMNS FROM notifications LIKE 'notification_type'");
    if ($colCheck && $colCheck->num_rows > 0) {
        $hasTypeCol = true;
    }

    $selectSql = $hasTypeCol
        ? "SELECT id, title, notification_type, message, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC"
        : "SELECT id, title, '' AS notification_type, message, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC";

    $stmt = $conn->prepare($selectSql);
    if ($stmt) {
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $titleText = $row['title'] ?? 'System Notification';
            $typeText  = $row['notification_type'] ?? '';
            $createdAt = $row['created_at'] ?? '';
            $ts        = $createdAt !== '' ? strtotime($createdAt) : false;
            $isRead    = ((int)$row['is_read'] === 1);

            $totalCount++;
            if ($isRead) {
                $readCount++;
            } else {
                $unreadCount++;
            }

            $notificationsList[] = [
                'id'      => (int)$row['id'],
                'icon'    => getNotificationIcon($titleText, $typeText),
                'title'   => $titleText,
                'message' => $row['message'] ?? '',
                'date'    => $ts ? date('F j, Y', $ts) : '—',
                'time'    => $ts ? date('g:i A', $ts) : '—',
                'read'    => $isRead
            ];
        }
        $stmt->close();
    }
} catch (Throwable $e) {
    $notificationsList = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Notifications | Bayanihan Hub</title>
<link rel="stylesheet" href="notifications.css?v=2">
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

<!-- SIDEBAR -->
<aside class="sidebar">
    <h2>User Dashboard</h2>

    <p class="sidebar-description">
        Access community services and participate in volunteer activities using one account.
    </p>

    <div class="menu-heading">MAIN MENU</div>

    <nav class="menu" aria-label="User navigation">

        <a class="menu-item" href="userdashboard.php">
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

        <a class="menu-item active" href="notifications.php">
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

<!-- MAIN CONTENT -->
<main class="content">

    <div class="page-title">
        <h2>Notification Center</h2>
    </div>

    <!-- SUMMARY -->
    <section class="summary-grid">

        <article class="summary-card">
            <span>Total Notifications</span>
            <strong id="totalCount"><?php echo $totalCount; ?></strong>
            <small>All received updates</small>
        </article>

        <article class="summary-card">
            <span>Unread Notifications</span>
            <strong id="unreadCount"><?php echo $unreadCount; ?></strong>
            <small>Notifications that need your attention</small>
        </article>

        <article class="summary-card">
            <span>Read Notifications</span>
            <strong id="readCount"><?php echo $readCount; ?></strong>
            <small>Notifications already viewed</small>
        </article>

    </section>

    <!-- NOTIFICATIONS -->
    <section class="section-panel">

        <div class="panel-heading">
            <h3>Recent Notifications</h3>
            <button class="mark-all-btn" type="button" onclick="markAllAsRead()" <?php echo $unreadCount === 0 ? 'disabled style="opacity:0.55; cursor:not-allowed;"' : ''; ?>>
                Mark All as Read
            </button>
        </div>

        <p class="panel-description">
            View the latest updates and announcements related to your account
            and community activities.
        </p>

        <div class="controls">

            <div class="filter-group">
                <button class="filter-btn active" type="button" onclick="setFilter('all',this)">
                    All
                </button>

                <button class="filter-btn" type="button" onclick="setFilter('unread',this)">
                    Unread
                </button>

                <button class="filter-btn" type="button" onclick="setFilter('read',this)">
                    Read
                </button>
            </div>

        </div>

        <div class="notification-list" id="notificationList"></div>

    </section>

</main>
</div>

<!-- FOOTER -->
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

<!-- HIDDEN FORMS FOR MARKING READ / DELETING IN MYSQL -->
<form id="markReadForm" method="POST" action="notifications.php" style="display:none;">
    <input type="hidden" name="form_action" value="mark_read">
    <input type="hidden" name="notification_id" id="markReadIdInput" value="">
</form>

<form id="markAllReadForm" method="POST" action="notifications.php" style="display:none;">
    <input type="hidden" name="form_action" value="mark_all_read">
</form>

<form id="deleteNotifForm" method="POST" action="notifications.php" style="display:none;">
    <input type="hidden" name="form_action" value="delete_notification">
    <input type="hidden" name="notification_id" id="deleteNotifIdInput" value="">
</form>

<script>
window.SERVER_USER_NOTIFICATIONS = <?php echo json_encode($notificationsList, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="notifications.js"></script>
</body>
</html>