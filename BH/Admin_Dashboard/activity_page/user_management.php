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

function recordAdminUserLog($conn, $adminId, $action, $details) {
    try {
        $stmt = $conn->prepare("INSERT INTO activity_logs (user_id, action, details) VALUES (?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("iss", $adminId, $action, $details);
            $stmt->execute();
            $stmt->close();
        }
    } catch (Throwable $e) {
        // Ignore if activity_logs table does not exist yet
    }
}

function notifyAccountChange($conn, $userId, $title, $message) {
    if ($userId <= 0) return 0;
    try {
        $notifStmt = $conn->prepare("INSERT INTO notifications (user_id, title, notification_type, delivery_method, message, is_read, created_at) VALUES (?, ?, 'General Announcement', 'Both', ?, 0, NOW())");
        if ($notifStmt) {
            $notifStmt->bind_param("iss", $userId, $title, $message);
            $notifStmt->execute();
            $notifStmt->close();
        }
        return sendBulkNotificationEmails($conn, [$userId], 'Account Update', $title, $message);
    } catch (Throwable $e) {
        return 0;
    }
}

// 2. HANDLE RESTRICTED UPDATE ACTION ONLY (SKILLS, AVAILABILITY & ACCOUNT STATUS)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formAction = $_POST['form_action'] ?? '';

    if ($formAction === 'update_user_restricted') {
        $editUserId   = (int)($_POST['user_id'] ?? 0);
        $skills       = trim($_POST['skills'] ?? '');
        $availability = trim($_POST['availability'] ?? 'Flexible');
        $statusInput  = strtolower(trim($_POST['status'] ?? 'active'));

        $allowedAvailability = [
            'Flexible',
            'Weekdays',
            'Weekends',
            'Weekdays and Weekends',
            'As Needed',
            'Unavailable'
        ];
        if (!in_array($availability, $allowedAvailability, true)) {
            $availability = 'Flexible';
        }

        $allowedStatuses = ['active', 'inactive', 'suspended'];
        if (!in_array($statusInput, $allowedStatuses, true)) {
            $statusInput = 'active';
        }

        if ($editUserId <= 0) {
            $flashMessage = 'Invalid user record selected.';
            $flashType = 'error';
        } elseif ($editUserId === $currentAdminId && $statusInput !== 'active') {
            $flashMessage = 'You cannot deactivate or suspend your own currently logged-in Admin account.';
            $flashType = 'error';
        } else {
            // Verify user exists and fetch previous status for notification check
            $prevStmt = $conn->prepare("SELECT first_name, middle_name, last_name, status FROM users WHERE id = ? LIMIT 1");
            $prevStmt->bind_param("i", $editUserId);
            $prevStmt->execute();
            $targetUser = $prevStmt->get_result()->fetch_assoc();
            $prevStmt->close();

            if (!$targetUser) {
                $flashMessage = 'User account not found.';
                $flashType = 'error';
            } else {
                $prevStatus = strtolower(trim((string)($targetUser['status'] ?? '')));
                $skillsVal = ($skills !== '') ? $skills : null;

                // Strictly update ONLY skills, availability, and status
                $updStmt = $conn->prepare(
                    "UPDATE users
                     SET skills = ?, availability = ?, status = ?
                     WHERE id = ?"
                );
                $updStmt->bind_param("sssi", $skillsVal, $availability, $statusInput, $editUserId);

                if ($updStmt->execute()) {
                    $updStmt->close();
                    $fullName = trim(implode(' ', array_filter([
                        $targetUser['first_name'] ?? '',
                        $targetUser['middle_name'] ?? '',
                        $targetUser['last_name'] ?? ''
                    ])));

                    $emailed = 0;
                    if ($prevStatus !== $statusInput) {
                        $statusLabel = ucfirst($statusInput);
                        $emailed = notifyAccountChange(
                            $conn,
                            $editUserId,
                            'Account Status Updated',
                            "An administrator updated your Bayanihan Hub account status.\n\nAccount Status: {$statusLabel}"
                        );
                    }

                    recordAdminUserLog(
                        $conn,
                        $currentAdminId,
                        'Updated user status & skills',
                        "Updated skills/availability/status for {$fullName} (Status: " . ucfirst($statusInput) . ")"
                    );
                    header("Location: user_management.php?msg=updated&emailed=" . $emailed);
                    exit;
                } else {
                    $flashMessage = 'Unable to update user details right now.';
                    $flashType = 'error';
                    $updStmt->close();
                }
            }
        }
    } else {
        $flashMessage = 'Action not permitted.';
        $flashType = 'error';
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'updated') {
    $emailedFlag = (int)($_GET['emailed'] ?? 0);
    $flashMessage = $emailedFlag > 0
        ? 'User skills, availability, and status updated — email notification sent!'
        : 'User skills, availability, and account status have been updated.';
    $flashType = 'success';
}

// 3. FETCH PARTICIPATION COUNTS IF activity_participants TABLE EXISTS
$participationMap = [];
try {
    $partRes = $conn->query(
        "SELECT user_id,
                SUM(CASE WHEN status = 'Joined' THEN 1 ELSE 0 END) AS joined_count,
                SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS completed_count
         FROM activity_participants
         GROUP BY user_id"
    );
    if ($partRes) {
        while ($pRow = $partRes->fetch_assoc()) {
            $participationMap[(int)$pRow['user_id']] = [
                'joined'    => (int)$pRow['joined_count'],
                'completed' => (int)$pRow['completed_count']
            ];
        }
    }
} catch (Throwable $e) {
    $participationMap = [];
}

// 4. FETCH ALL REGISTERED USERS FROM MYSQL
$usersList = [];
$usersRes = $conn->query(
    "SELECT id, first_name, middle_name, last_name, birth_date, gender, phone, email, address, account_type, role, status, skills, availability, created_at
     FROM users
     ORDER BY id ASC"
);

if ($usersRes) {
    while ($row = $usersRes->fetch_assoc()) {
        $uid = (int)$row['id'];
        $isAdmin = (strtolower(trim($row['role'])) === 'admin' || strtolower(trim($row['account_type'])) === 'admin');
        $displayRole = $isAdmin ? 'Admin' : 'User';

        $statusLabel = ucfirst(strtolower(trim($row['status'] ?: 'active')));
        if (!in_array($statusLabel, ['Active', 'Inactive', 'Suspended'], true)) {
            $statusLabel = 'Active';
        }

        // Derive live participation status
        $joinedCount = $participationMap[$uid]['joined'] ?? 0;
        $completedCount = $participationMap[$uid]['completed'] ?? 0;
        if ($isAdmin) {
            $participationLabel = 'System Administrator';
        } elseif ($joinedCount > 0) {
            $participationLabel = 'Participating';
        } elseif ($completedCount > 0) {
            $participationLabel = 'Completed Activity';
        } elseif ($statusLabel === 'Active') {
            $participationLabel = 'Available for Assignment';
        } else {
            $participationLabel = 'Not Participating';
        }

        $usersList[] = [
            'dbId'          => $uid,
            'displayId'     => 'BH-U' . str_pad((string)$uid, 3, '0', STR_PAD_LEFT),
            'firstName'     => $row['first_name'] ?? '',
            'middleName'    => $row['middle_name'] ?? '',
            'lastName'      => $row['last_name'] ?? '',
            'birthDate'     => $row['birth_date'] ?? '',
            'gender'        => $row['gender'] ?? 'Prefer not to say',
            'email'         => $row['email'] ?? '',
            'phone'         => $row['phone'] ?? '',
            'address'       => $row['address'] ?? '',
            'skills'        => $row['skills'] ?? '',
            'availability'  => $row['availability'] ?? 'Flexible',
            'accountType'   => $displayRole,
            'role'          => $isAdmin ? 'admin' : 'user',
            'status'        => $statusLabel,
            'participation' => $participationLabel,
            'isCurrentUser' => ($uid === $currentAdminId),
            'createdAt'     => !empty($row['created_at']) ? date('M d, Y', strtotime($row['created_at'])) : '—'
        ];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>User Management | Bayanihan Hub</title>
<link rel="stylesheet" href="user_management.css">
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
        <a class="menu-item" href="../dashboard_profile/admindashboard.php"><span class="menu-icon">⌂</span><span>Dashboard</span></a>
        <a class="menu-item active" href="user_management.php"><span class="menu-icon">♙</span><span>User Management</span></a>
        <a class="menu-item" href="assistance_requests.php"><span class="menu-icon">▤</span><span>Assistance Requests</span></a>
        <a class="menu-item" href="community_activities.php"><span class="menu-icon">✚</span><span>Community Activities and Assignments</span></a>
        <a class="menu-item" href="qr_attendance.php"><span class="menu-icon">▦</span><span>QR Code Attendance</span></a>
        <a class="menu-item" href="attendance_records.php"><span class="menu-icon">▧</span><span>Attendance Records</span></a>
        <a class="menu-item" href="notifications_email.php"><span class="menu-icon">✉</span><span>Notifications and Email</span></a>
        <a class="menu-item" href="reports.php"><span class="menu-icon">▥</span><span>Reports and Records</span></a>
        <a class="menu-item" href="../dashboard_profile/admin_profile.php"><span class="menu-icon">⚙</span><span>My Profile</span></a>
        <a class="menu-item" href="../dashboard_profile/admin_logs.php"><span class="menu-icon">◷</span><span>My Activity Logs</span></a>
        <a class="menu-item logout-item" href="../dashboard_profile/admin_logout.php"><span class="menu-icon">↪</span><span>Logout</span></a>
    </nav>
</aside>

<main class="content">
    <div class="page-heading">
        <div>
            <h2>User Management</h2>
            <p>View registered community accounts and update user skills, availability, and account status.</p>
        </div>
    </div>

    <?php if ($flashMessage !== ''): ?>
        <div role="alert" style="padding:12px 16px; border-radius:8px; margin-bottom:16px; <?php echo $flashType === 'success'
            ? 'background:#e8f6ee; border-left:4px solid #2e7d32; color:#1b5e20;'
            : 'background:#fdecea; border-left:4px solid #c62828; color:#b71c1c;'; ?>">
            <?php echo htmlspecialchars($flashMessage); ?>
        </div>
    <?php endif; ?>

    <section class="stats" aria-label="User statistics">
        <article class="stat-card"><div class="stat-icon">♙</div><div class="stat-info"><h3>Total Accounts</h3><div class="stat-number" id="totalUsers">0</div></div></article>
        <article class="stat-card"><div class="stat-icon">✓</div><div class="stat-info"><h3>Active Accounts</h3><div class="stat-number" id="activeUsers">0</div></div></article>
        <article class="stat-card"><div class="stat-icon">✚</div><div class="stat-info"><h3>Community Users</h3><div class="stat-number" id="regularUsers">0</div></div></article>
        <article class="stat-card"><div class="stat-icon">◷</div><div class="stat-info"><h3>Active Participation</h3><div class="stat-number" id="participatingUsers">0</div></div></article>
    </section>

    <section class="panel">
        <div class="panel-top">
            <div>
                <h3>Registered Accounts</h3>
                <p class="panel-description">View account records or update skills, availability, and account access status.</p>
            </div>
        </div>
        <div class="toolbar">
            <div class="search-wrap"><span class="search-icon">⌕</span><input type="search" id="searchInput" placeholder="Search name, email, or user ID..." oninput="renderUsers()"></div>
            <select id="roleFilter" onchange="renderUsers()" aria-label="Filter by role">
                <option value="">All Roles</option>
                <option value="User">User</option>
                <option value="Admin">Admin</option>
            </select>
            <select id="statusFilter" onchange="renderUsers()" aria-label="Filter by status">
                <option value="">All Statuses</option>
                <option value="Active">Active</option>
                <option value="Inactive">Inactive</option>
                <option value="Suspended">Suspended</option>
            </select>
        </div>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>User ID</th>
                        <th>Name / Email</th>
                        <th>Contact Number</th>
                        <th>Role</th>
                        <th>Skills</th>
                        <th>Availability</th>
                        <th>Participation</th>
                        <th>Account Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="userTableBody"></tbody>
            </table>
            <div class="empty-state" id="emptyState" hidden>No user records found. Try changing your search filters.</div>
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

<!-- RESTRICTED EDIT MODAL (SKILLS, AVAILABILITY & ACCOUNT STATUS ONLY) -->
<div class="modal-backdrop" id="userModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
    <div class="modal">
        <div class="modal-header">
            <h3 id="modalTitle">Edit User Status &amp; Skills</h3>
            <button class="close-btn" type="button" onclick="closeModal()" aria-label="Close">&times;</button>
        </div>

        <form id="userForm" method="POST" action="user_management.php">
            <input type="hidden" name="form_action" value="update_user_restricted">
            <input type="hidden" name="user_id" id="editUserId" value="">

            <!-- Read-only User Identification Header -->
            <div id="editUserSummary" style="padding:10px 14px; margin-bottom:16px; border-radius:8px; background:#f3f8fc; border:1px solid #d9eaf4; font-size:13px; color:#123b68;">
                <strong id="editUserName">User Name</strong><br>
                <span id="editUserEmail" style="color:#607b9d;">user@email.com</span>
            </div>

            <div class="form-grid">
                <div class="form-group full">
                    <label for="skills">Skills</label>
                    <input id="skills" name="skills" maxlength="255" placeholder="e.g. First aid, teaching, organizing, driving">
                </div>

                <div class="form-group">
                    <label for="availability">Availability</label>
                    <select id="availability" name="availability">
                        <option value="Flexible">Flexible</option>
                        <option value="Weekdays">Weekdays</option>
                        <option value="Weekends">Weekends</option>
                        <option value="Weekdays and Weekends">Weekdays and Weekends</option>
                        <option value="As Needed">As Needed</option>
                        <option value="Unavailable">Unavailable</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="status">Account Status <span class="required">*</span></label>
                    <select id="status" name="status" required>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="suspended">Suspended</option>
                    </select>
                </div>
            </div>

            <div class="form-actions">
                <button class="btn btn-light" type="button" onclick="closeModal()">Cancel</button>
                <button class="btn" type="submit">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- VIEW DETAILS MODAL -->
<div class="modal-backdrop" id="detailsModal" role="dialog" aria-modal="true" aria-labelledby="detailsTitle">
    <div class="modal">
        <div class="modal-header">
            <h3 id="detailsTitle">User Details</h3>
            <button class="close-btn" type="button" onclick="closeDetails()" aria-label="Close">&times;</button>
        </div>
        <div class="detail-grid" id="userDetails"></div>
        <div class="form-actions">
            <button class="btn btn-light" type="button" onclick="closeDetails()">Close</button>
        </div>
    </div>
</div>

<script>
window.SERVER_USERS = <?php echo json_encode($usersList, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="user_management.js?v=2"></script>
</body>
</html>
