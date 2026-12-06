<?php
session_start();
date_default_timezone_set('Asia/Manila');
require_once '../../db_connect.php';
require_once '../../send_otp.php';

// 1. SECURITY & ROLE GUARD: Only 'admin' can access this page
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role'])) {
    header("Location: ../../Login_Register/login.php");
    exit;
}

if ($_SESSION['user_role'] !== 'admin') {
    header("Location: ../../User_Dashboard/user_profile_page/userdashboard.php");
    exit;
}

$currentAdminId = (int)$_SESSION['user_id'];
$adminName = $_SESSION['user_name'] ?? 'Administrator';
$adminInitial = strtoupper(substr(trim($adminName), 0, 1)) ?: 'A';

$flashMessage = '';
$flashType = '';

function recordNotificationLog($conn, $adminId, $action, $details) {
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

// 2. ENSURE OPTIONAL METADATA COLUMNS EXIST ON notifications TABLE
$hasMetaColumns = false;
try {
    $colType = $conn->query("SHOW COLUMNS FROM notifications LIKE 'notification_type'");
    if ($colType && $colType->num_rows === 0) {
        $conn->query("ALTER TABLE notifications ADD COLUMN notification_type VARCHAR(100) NOT NULL DEFAULT 'General Announcement' AFTER title");
    }
    $colMethod = $conn->query("SHOW COLUMNS FROM notifications LIKE 'delivery_method'");
    if ($colMethod && $colMethod->num_rows === 0) {
        $conn->query("ALTER TABLE notifications ADD COLUMN delivery_method VARCHAR(50) NOT NULL DEFAULT 'Announcement' AFTER notification_type");
    }
    $verifyCols = $conn->query("SHOW COLUMNS FROM notifications LIKE 'notification_type'");
    $hasMetaColumns = ($verifyCols && $verifyCols->num_rows > 0);
} catch (Throwable $e) {
    $hasMetaColumns = false;
}

// 3. HANDLE CREATE & DELETE NOTIFICATION ACTIONS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formAction = $_POST['form_action'] ?? '';

    if ($formAction === 'send_notification') {
        $notifType      = trim($_POST['notification_type'] ?? '');
        $deliveryMethod = trim($_POST['delivery_method'] ?? 'Announcement');
        $subject        = trim($_POST['subject'] ?? '');
        $messageBody    = trim($_POST['message'] ?? '');
        $recipientIds   = $_POST['recipient_ids'] ?? [];

        if (!is_array($recipientIds)) {
            $recipientIds = [];
        }
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $recipientIds), function ($id) {
            return $id > 0;
        })));

        $allowedMethods = ['Announcement', 'Email', 'Both'];
        if (!in_array($deliveryMethod, $allowedMethods, true)) {
            $deliveryMethod = 'Announcement';
        }

        if ($notifType === '' || $subject === '' || $messageBody === '') {
            $flashMessage = 'Please complete the notification type, subject, and message.';
            $flashType = 'error';
        } elseif (empty($cleanIds)) {
            $flashMessage = 'Please select at least one recipient before sending.';
            $flashType = 'error';
        } else {
            try {
                $createdTimestamp = date('Y-m-d H:i:s');
                $insertedCount = 0;

                if ($hasMetaColumns) {
                    $insStmt = $conn->prepare(
                        "INSERT INTO notifications (user_id, title, notification_type, delivery_method, message, is_read, created_at)
                         VALUES (?, ?, ?, ?, ?, 0, ?)"
                    );
                } else {
                    $insStmt = $conn->prepare(
                        "INSERT INTO notifications (user_id, title, message, is_read, created_at)
                         VALUES (?, ?, ?, 0, ?)"
                    );
                }

                if ($insStmt) {
                    foreach ($cleanIds as $uid) {
                        if ($hasMetaColumns) {
                            $insStmt->bind_param("isssss", $uid, $subject, $notifType, $deliveryMethod, $messageBody, $createdTimestamp);
                        } else {
                            $insStmt->bind_param("isss", $uid, $subject, $messageBody, $createdTimestamp);
                        }
                        if ($insStmt->execute()) {
                            $insertedCount++;
                        }
                    }
                    $insStmt->close();
                }

                if ($insertedCount > 0) {
                    $emailsSent = 0;
                    if ($deliveryMethod === 'Email' || $deliveryMethod === 'Both') {
                        $emailsSent = sendBulkNotificationEmails($conn, $cleanIds, $notifType, $subject, $messageBody);
                    }

                    recordNotificationLog(
                        $conn,
                        $currentAdminId,
                        'Sent community notification',
                        "Sent \"{$subject}\" ({$notifType} - {$deliveryMethod}) to {$insertedCount} recipient(s)" . ($emailsSent > 0 ? " ({$emailsSent} emails delivered)" : "")
                    );

                    header("Location: notifications_email.php?msg=sent&count=" . $insertedCount . "&emailed=" . $emailsSent);
                    exit;
                } else {
                    $flashMessage = 'Unable to save notifications. Please check your database connection.';
                    $flashType = 'error';
                }
            } catch (Throwable $e) {
                $flashMessage = 'Database error while sending notifications. Ensure the notifications table exists.';
                $flashType = 'error';
            }
        }
    } elseif ($formAction === 'delete_notification') {
        $delTitle     = $_POST['del_title'] ?? '';
        $delMessage   = $_POST['del_message'] ?? '';
        $delCreatedAt = $_POST['del_created_at'] ?? '';

        if ($delTitle !== '' && $delCreatedAt !== '') {
            try {
                $delStmt = $conn->prepare("DELETE FROM notifications WHERE title = ? AND message = ? AND created_at = ?");
                if ($delStmt) {
                    $delStmt->bind_param("sss", $delTitle, $delMessage, $delCreatedAt);
                    $delStmt->execute();
                    $delStmt->close();

                    recordNotificationLog(
                        $conn,
                        $currentAdminId,
                        'Deleted notification record',
                        "Deleted notification: \"{$delTitle}\""
                    );

                    header("Location: notifications_email.php?msg=deleted");
                    exit;
                }
            } catch (Throwable $e) {
                $flashMessage = 'Unable to delete notification record.';
                $flashType = 'error';
            }
        }
    }
}

if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'sent') {
        $sentCount = (int)($_GET['count'] ?? 1);
        $emailedCount = (int)($_GET['emailed'] ?? 0);
        $flashMessage = $emailedCount > 0
            ? "Notification saved for {$sentCount} recipient(s) and {$emailedCount} email(s) sent via PHPMailer!"
            : "Notification saved and sent to {$sentCount} recipient(s)!";
        $flashType = 'success';
    } elseif ($_GET['msg'] === 'deleted') {
        $flashMessage = 'Notification record has been permanently deleted.';
        $flashType = 'success';
    }
}

// 4. FETCH REGISTERED USERS FOR RECIPIENT SELECTION
$recipientsList = [];
try {
    $userRes = $conn->query(
        "SELECT id, first_name, middle_name, last_name, email, account_type, role, status
         FROM users
         ORDER BY first_name ASC, last_name ASC"
    );
    if ($userRes) {
        while ($row = $userRes->fetch_assoc()) {
            $isAdmin = (strtolower(trim($row['role'] ?? '')) === 'admin' || strtolower(trim($row['account_type'] ?? '')) === 'admin');
            $accountTypeLabel = $isAdmin ? 'Admin' : ucfirst(strtolower(trim($row['account_type'] ?: 'Resident')));
            if (!in_array($accountTypeLabel, ['Resident', 'Volunteer', 'Both', 'Admin'], true)) {
                $accountTypeLabel = 'Resident';
            }

            $fullName = trim(implode(' ', array_filter([
                $row['first_name'] ?? '',
                $row['middle_name'] ?? '',
                $row['last_name'] ?? ''
            ])));

            $recipientsList[] = [
                'id'          => (int)$row['id'],
                'name'        => $fullName !== '' ? $fullName : 'Unnamed User',
                'email'       => trim($row['email'] ?? ''),
                'accountType' => $accountTypeLabel,
                'status'      => ucfirst(strtolower(trim($row['status'] ?: 'active')))
            ];
        }
    }
} catch (Throwable $e) {
    $recipientsList = [];
}

// 5. FETCH NOTIFICATION HISTORY GROUPED BY BATCH SEND
$notificationHistory = [];
try {
    $metaSelect = $hasMetaColumns
        ? "n.notification_type, n.delivery_method,"
        : "'General Announcement' AS notification_type, 'Announcement' AS delivery_method,";

    $histSql = "SELECT n.id, n.user_id, n.title, {$metaSelect} n.message, n.created_at,
                       u.first_name, u.middle_name, u.last_name, u.email, u.account_type, u.role
                FROM notifications n
                LEFT JOIN users u ON n.user_id = u.id
                ORDER BY n.created_at DESC, n.id DESC
                LIMIT 1000";

    $histRes = $conn->query($histSql);
    $grouped = [];

    if ($histRes) {
        while ($row = $histRes->fetch_assoc()) {
            $titleText   = $row['title'] ?? 'Untitled Notification';
            $messageText = $row['message'] ?? '';
            $typeText    = $row['notification_type'] ?? 'General Announcement';
            $methodText  = $row['delivery_method'] ?? 'Announcement';
            $createdAt   = $row['created_at'] ?? '';

            $batchKey = md5($titleText . '|' . $messageText . '|' . $createdAt);

            if (!isset($grouped[$batchKey])) {
                $grouped[$batchKey] = [
                    'batchKey'       => $batchKey,
                    'firstId'        => (int)$row['id'],
                    'title'          => $titleText,
                    'type'           => $typeText,
                    'method'         => $methodText,
                    'message'        => $messageText,
                    'rawCreatedAt'   => $createdAt,
                    'dateLabel'      => $createdAt ? date('M d, Y', strtotime($createdAt)) : '—',
                    'timeLabel'      => $createdAt ? date('h:i A', strtotime($createdAt)) : '—',
                    'recipients'     => []
                ];
            }

            $recName = trim(implode(' ', array_filter([
                $row['first_name'] ?? '',
                $row['middle_name'] ?? '',
                $row['last_name'] ?? ''
            ])));
            $isRecAdmin = (strtolower(trim($row['role'] ?? '')) === 'admin' || strtolower(trim($row['account_type'] ?? '')) === 'admin');

            $grouped[$batchKey]['recipients'][] = [
                'id'    => (int)$row['user_id'],
                'name'  => $recName !== '' ? $recName : 'User #' . (int)$row['user_id'],
                'email' => trim($row['email'] ?? ''),
                'role'  => $isRecAdmin ? 'Admin' : ucfirst(strtolower(trim($row['account_type'] ?: 'Resident')))
            ];
        }
    }

    $seq = count($grouped);
    foreach ($grouped as $item) {
        $item['displayId'] = 'BH-NOT' . str_pad((string)$seq, 3, '0', STR_PAD_LEFT);
        $item['recipientCount'] = count($item['recipients']);
        $notificationHistory[] = $item;
        $seq--;
    }
} catch (Throwable $e) {
    $notificationHistory = [];
}

$openEmailBatch = trim($_GET['email_batch'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Notifications and Email | Bayanihan Hub</title>
<link rel="stylesheet" href="notifications_email.css">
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

    <p class="sidebar-description">
        Manage community assistance and volunteer coordination.
    </p>

    <div class="menu-heading">MAIN MENU</div>

    <nav class="menu">
        <a class="menu-item" href="../dashboard_profile/admindashboard.php"><span class="menu-icon">⌂</span>Dashboard</a>
        <a class="menu-item" href="user_management.php"><span class="menu-icon">♙</span>User Management</a>
        <a class="menu-item" href="assistance_requests.php"><span class="menu-icon">▤</span>Assistance Requests</a>
        <a class="menu-item" href="community_activities.php"><span class="menu-icon">✚</span>Community Activities and Assignments</a>
        <a class="menu-item" href="qr_attendance.php"><span class="menu-icon">▦</span>QR Code Attendance</a>
        <a class="menu-item" href="attendance_records.php"><span class="menu-icon">▧</span>Attendance Records</a>
        <a class="menu-item active" href="notifications_email.php"><span class="menu-icon">✉</span>Notifications and Email</a>
        <a class="menu-item" href="reports.php"><span class="menu-icon">▥</span>Reports and Records</a>
        <a class="menu-item" href="../dashboard_profile/admin_profile.php"><span class="menu-icon">⚙</span>My Profile</a>
        <a class="menu-item" href="../dashboard_profile/admin_logs.php"><span class="menu-icon">◷</span><span>My Activity Logs</span></a>
        <a class="menu-item logout-item" href="../dashboard_profile/admin_logout.php"><span class="menu-icon">↪</span>Logout</a>
    </nav>
</aside>

<main class="content">

    <div class="heading">
        <h2>Notifications and Email</h2>
        <p>Send announcements and email notifications to residents and volunteers.</p>
    </div>

    <?php if ($flashMessage !== ''): ?>
        <div style="padding:12px 16px; border-radius:8px; margin-bottom:16px; <?php echo $flashType === 'success'
            ? 'background:#e8f6ee; border-left:4px solid #2e7d32; color:#1b5e20;'
            : 'background:#fdecea; border-left:4px solid #c62828; color:#b71c1c;'; ?>">
            <?php echo htmlspecialchars($flashMessage); ?>
        </div>
    <?php endif; ?>

    <!-- STATISTICS -->
    <section class="stats">
        <article class="stat-card">
            <div class="stat-icon">✉</div>
            <div class="stat-info">
                <h3>Total Notifications</h3>
                <div class="stat-number" id="totalNotifications">0</div>
            </div>
        </article>

        <article class="stat-card">
            <div class="stat-icon">▣</div>
            <div class="stat-info">
                <h3>Announcements</h3>
                <div class="stat-number" id="totalAnnouncements">0</div>
            </div>
        </article>

        <article class="stat-card">
            <div class="stat-icon">✓</div>
            <div class="stat-info">
                <h3>Email Notifications</h3>
                <div class="stat-number" id="totalEmails">0</div>
            </div>
        </article>
    </section>

    <!-- CREATE NOTIFICATION -->
    <section class="panel">
        <h3>Create Notification</h3>
        <p class="desc">Compose an announcement or email notification for selected community members.</p>

        <div class="notice">
            Select the recipients manually. Selected members will receive the notification on their dashboard, and Email/Both will also open a pre-filled BCC bulk email in your email app.
        </div>

        <form id="notificationForm" method="POST" action="notifications_email.php">
            <input type="hidden" name="form_action" value="send_notification">
            <div id="hiddenRecipientInputs"></div>

            <div class="form-grid">

                <div class="form-group">
                    <label for="notificationType">Notification Type</label>
                    <select id="notificationType" name="notification_type" required>
                        <option value="">Select notification type</option>
                        <option value="Assistance Request Decision">Assistance Request Decision</option>
                        <option value="Volunteer Assignment">Volunteer Assignment</option>
                        <option value="Activity Reminder">Activity Reminder</option>
                        <option value="Schedule Change">Schedule Change</option>
                        <option value="General Announcement">General Announcement</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="deliveryMethod">Delivery Method</label>
                    <select id="deliveryMethod" name="delivery_method" required>
                        <option value="Announcement">Announcement Only</option>
                        <option value="Email">Email Notification</option>
                        <option value="Both">Announcement and Email</option>
                    </select>
                </div>

                <!-- RECIPIENT SELECTION -->
                <div class="form-group full">
                    <label>Select Recipients</label>

                    <div class="recipient-box">

                        <div class="recipient-header">
                            <strong>Available Residents and Volunteers</strong>
                            <span class="recipient-count" id="selectedCount">0 selected</span>
                        </div>

                        <div class="recipient-controls">
                            <input
                                type="search"
                                id="recipientSearch"
                                placeholder="Search name or email..."
                                oninput="renderRecipients()"
                            >

                            <select id="recipientRole" onchange="renderRecipients()">
                                <option value="">All Account Types</option>
                                <option value="Resident">Residents</option>
                                <option value="Volunteer">Volunteers</option>
                                <option value="Both">Both (Resident &amp; Volunteer)</option>
                                <option value="Admin">Administrators</option>
                            </select>

                            <select id="recipientStatus" onchange="renderRecipients()">
                                <option value="Active">Active Users Only</option>
                                <option value="">All Statuses</option>
                                <option value="Inactive">Inactive</option>
                                <option value="Suspended">Suspended</option>
                            </select>
                        </div>

                        <div class="recipient-list" id="recipientList"></div>

                        <div class="recipient-footer">
                            <span id="recipientSummary">0 recipients selected</span>
                            <span>
                                <button type="button" class="action" onclick="selectAllVisible()" style="margin-right:6px;">Select All Visible</button>
                                <button type="button" class="action" onclick="clearRecipients()">Clear</button>
                            </span>
                        </div>

                    </div>

                    <span class="helper">
                        Recipient accounts are loaded directly from your registered database users.
                    </span>
                </div>

                <div class="form-group full">
                    <label for="notificationSubject">Subject / Announcement Title</label>
                    <input
                        type="text"
                        id="notificationSubject"
                        name="subject"
                        placeholder="Enter notification subject"
                        required
                        maxlength="150"
                    >
                </div>

                <div class="form-group full">
                    <label for="notificationMessage">Message</label>
                    <textarea
                        id="notificationMessage"
                        name="message"
                        placeholder="Write your announcement or email message here..."
                        required
                    ></textarea>
                </div>

            </div>

            <div class="form-actions">
                <button type="submit" class="btn">✉ Send Notification</button>
                <button type="reset" class="btn btn-light" onclick="setTimeout(clearRecipients,0)">Clear Form</button>
            </div>

        </form>
    </section>

    <!-- NOTIFICATION HISTORY -->
    <section class="panel">

        <div class="panel-top">
            <div>
                <h3>Notification History</h3>
                <p class="desc">View and manage previously sent announcements and email notifications.</p>
            </div>
        </div>

        <div class="toolbar">
            <div class="search">
                <span>⌕</span>
                <input
                    type="search"
                    id="searchInput"
                    placeholder="Search notification, recipient, or subject..."
                    oninput="renderNotifications()"
                >
            </div>

            <select id="typeFilter" onchange="renderNotifications()">
                <option value="">All Notification Types</option>
                <option value="Assistance Request Decision">Assistance Request Decision</option>
                <option value="Volunteer Assignment">Volunteer Assignment</option>
                <option value="Activity Reminder">Activity Reminder</option>
                <option value="Schedule Change">Schedule Change</option>
                <option value="General Announcement">General Announcement</option>
            </select>

            <select id="methodFilter" onchange="renderNotifications()">
                <option value="">All Delivery Methods</option>
                <option value="Announcement">Announcement</option>
                <option value="Email">Email</option>
                <option value="Both">Announcement and Email</option>
            </select>
        </div>

        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Notification ID</th>
                        <th>Recipients</th>
                        <th>Subject</th>
                        <th>Notification Type</th>
                        <th>Delivery Method</th>
                        <th>Date Created</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="notificationsBody"></tbody>
            </table>

            <div class="empty" id="emptyState" hidden>No notifications found.</div>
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

<!-- VIEW NOTIFICATION MODAL -->
<div class="modal-backdrop" id="detailsModal" role="dialog" aria-modal="true">
    <div class="modal">

        <div class="modal-header">
            <h3>Notification Details</h3>
            <button class="close" type="button" onclick="closeModal()" aria-label="Close">&times;</button>
        </div>

        <div class="detail">
            <span class="detail-label">Notification ID</span>
            <div class="detail-value" id="detailId"></div>
        </div>

        <div class="detail">
            <span class="detail-label">Recipients</span>
            <div class="detail-value" id="detailRecipients" style="white-space:pre-line;"></div>
        </div>

        <div class="detail">
            <span class="detail-label">Subject</span>
            <div class="detail-value" id="detailSubject"></div>
        </div>

        <div class="detail">
            <span class="detail-label">Notification Type</span>
            <div class="detail-value" id="detailType"></div>
        </div>

        <div class="detail">
            <span class="detail-label">Delivery Method</span>
            <div class="detail-value" id="detailMethod"></div>
        </div>

        <div class="detail">
            <span class="detail-label">Message</span>
            <div class="detail-value" id="detailMessage" style="white-space:pre-line;"></div>
        </div>

        <div class="detail">
            <span class="detail-label">Date Created</span>
            <div class="detail-value" id="detailDate"></div>
        </div>

        <div class="modal-actions">
            <button class="btn btn-light" type="button" id="modalEmailBtn" onclick="openBatchEmail()" style="display:none;">✉ Open in Email App</button>
            <button class="btn" type="button" onclick="closeModal()">Close</button>
        </div>
    </div>
</div>

<!-- HIDDEN DELETE FORM -->
<form id="deleteNotifForm" method="POST" action="notifications_email.php" style="display:none;">
    <input type="hidden" name="form_action" value="delete_notification">
    <input type="hidden" name="del_title" id="delTitleInput">
    <input type="hidden" name="del_message" id="delMessageInput">
    <input type="hidden" name="del_created_at" id="delCreatedAtInput">
</form>

<script>
window.SERVER_USERS = <?php echo json_encode($recipientsList, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
window.SERVER_NOTIFICATIONS = <?php echo json_encode($notificationHistory, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
window.OPEN_EMAIL_BATCH = <?php echo json_encode($openEmailBatch, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="notifications_email.js"></script>

</body>
</html>