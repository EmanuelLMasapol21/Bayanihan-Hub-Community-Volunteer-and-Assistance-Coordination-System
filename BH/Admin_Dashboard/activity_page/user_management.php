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

// 2. HANDLE CREATE, UPDATE, PROMOTE, AND DELETE ACTIONS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formAction = $_POST['form_action'] ?? '';

    if ($formAction === 'create_user' || $formAction === 'update_user') {
        $editUserId   = (int)($_POST['user_id'] ?? 0);
        $firstName    = trim($_POST['first_name'] ?? '');
        $middleName   = trim($_POST['middle_name'] ?? '');
        $lastName     = trim($_POST['last_name'] ?? '');
        $email        = strtolower(trim($_POST['email'] ?? ''));
        $phone        = trim($_POST['phone'] ?? '');
        $birthDate    = trim($_POST['birth_date'] ?? '');
        $gender       = trim($_POST['gender'] ?? 'Prefer not to say');
        $address      = trim($_POST['address'] ?? '');
        $skills       = trim($_POST['skills'] ?? '');
        $availability = trim($_POST['availability'] ?? 'Flexible');
        $accountType  = trim($_POST['account_type'] ?? 'Resident');
        $statusInput  = strtolower(trim($_POST['status'] ?? 'active'));
        $rawPassword  = $_POST['password'] ?? '';

        $allowedTypes = ['Resident', 'Volunteer', 'Both', 'Admin'];
        if (!in_array($accountType, $allowedTypes, true)) {
            $accountType = 'Resident';
        }

        $allowedStatuses = ['active', 'inactive', 'suspended'];
        if (!in_array($statusInput, $allowedStatuses, true)) {
            $statusInput = 'active';
        }

        $role = ($accountType === 'Admin') ? 'admin' : 'user';

        if ($birthDate === '') {
            $birthDate = '2000-01-01';
        }
        if ($gender === '') {
            $gender = 'Prefer not to say';
        }

        if ($firstName === '' || $lastName === '' || $email === '') {
            $flashMessage = 'First name, last name, and email address are required.';
            $flashType = 'error';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $flashMessage = 'Please enter a valid email address.';
            $flashType = 'error';
        } elseif ($formAction === 'update_user' && $editUserId === $currentAdminId && ($role !== 'admin' || $statusInput !== 'active')) {
            $flashMessage = 'You cannot remove your own Admin role or deactivate your own account.';
            $flashType = 'error';
        } else {
            // Check duplicate email
            if ($formAction === 'create_user') {
                $dupStmt = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
                $dupStmt->bind_param("s", $email);
            } else {
                $dupStmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
                $dupStmt->bind_param("si", $email, $editUserId);
            }
            $dupStmt->execute();
            $dupRes = $dupStmt->get_result();
            $isDuplicate = ($dupRes && $dupRes->num_rows > 0);
            $dupStmt->close();

            if ($isDuplicate) {
                $flashMessage = 'That email address is already registered to another account.';
                $flashType = 'error';
            } elseif ($formAction === 'create_user') {
                if (strlen($rawPassword) < 8) {
                    $flashMessage = 'Password must be at least 8 characters when creating a new user.';
                    $flashType = 'error';
                } else {
                    $hashedPassword = password_hash($rawPassword, PASSWORD_DEFAULT);
                    $skillsVal = ($skills !== '') ? $skills : null;

                    $insStmt = $conn->prepare(
                        "INSERT INTO users (first_name, middle_name, last_name, birth_date, gender, phone, email, address, account_type, role, status, password, skills, availability)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    );
                    $insStmt->bind_param(
                        "ssssssssssssss",
                        $firstName,
                        $middleName,
                        $lastName,
                        $birthDate,
                        $gender,
                        $phone,
                        $email,
                        $address,
                        $accountType,
                        $role,
                        $statusInput,
                        $hashedPassword,
                        $skillsVal,
                        $availability
                    );

                    if ($insStmt->execute()) {
                        $newUserId = (int)$conn->insert_id;
                        $insStmt->close();

                        $fullName = trim(implode(' ', array_filter([$firstName, $middleName, $lastName])));
                        $statusLabel = ucfirst($statusInput);
                        $emailed = notifyAccountChange(
                            $conn,
                            $newUserId,
                            'Welcome to Bayanihan Hub',
                            "Your Bayanihan Hub account has been created by an administrator.\n\nAccount Type: {$accountType}\nStatus: {$statusLabel}\n\nYou can now sign in using your registered email address ({$email})."
                        );

                        recordAdminUserLog($conn, $currentAdminId, 'Created user account', "Created {$accountType} account for {$fullName} ({$email})");
                        header("Location: user_management.php?msg=created&emailed=" . $emailed);
                        exit;
                    } else {
                        $flashMessage = 'Failed to create user account. Please check your database fields.';
                        $flashType = 'error';
                        $insStmt->close();
                    }
                }
            } else {
                // Fetch previous account_type & status so we only notify if access changed
                $prevType = '';
                $prevStatus = '';
                $prevStmt = $conn->prepare("SELECT account_type, status FROM users WHERE id = ? LIMIT 1");
                if ($prevStmt) {
                    $prevStmt->bind_param("i", $editUserId);
                    $prevStmt->execute();
                    if ($pRow = $prevStmt->get_result()->fetch_assoc()) {
                        $prevType = trim((string)($pRow['account_type'] ?? ''));
                        $prevStatus = strtolower(trim((string)($pRow['status'] ?? '')));
                    }
                    $prevStmt->close();
                }

                if ($rawPassword !== '' && strlen($rawPassword) < 8) {
                    $flashMessage = 'New password must be at least 8 characters long.';
                    $flashType = 'error';
                } else {
                    $skillsVal = ($skills !== '') ? $skills : null;

                    if ($rawPassword !== '') {
                        $hashedPassword = password_hash($rawPassword, PASSWORD_DEFAULT);
                        $updStmt = $conn->prepare(
                            "UPDATE users 
                             SET first_name = ?, middle_name = ?, last_name = ?, birth_date = ?, gender = ?, phone = ?, email = ?, address = ?, account_type = ?, role = ?, status = ?, skills = ?, availability = ?, password = ?
                             WHERE id = ?"
                        );
                        $updStmt->bind_param(
                            "ssssssssssssssi",
                            $firstName,
                            $middleName,
                            $lastName,
                            $birthDate,
                            $gender,
                            $phone,
                            $email,
                            $address,
                            $accountType,
                            $role,
                            $statusInput,
                            $skillsVal,
                            $availability,
                            $hashedPassword,
                            $editUserId
                        );
                    } else {
                        $updStmt = $conn->prepare(
                            "UPDATE users 
                             SET first_name = ?, middle_name = ?, last_name = ?, birth_date = ?, gender = ?, phone = ?, email = ?, address = ?, account_type = ?, role = ?, status = ?, skills = ?, availability = ?
                             WHERE id = ?"
                        );
                        $updStmt->bind_param(
                            "sssssssssssssi",
                            $firstName,
                            $middleName,
                            $lastName,
                            $birthDate,
                            $gender,
                            $phone,
                            $email,
                            $address,
                            $accountType,
                            $role,
                            $statusInput,
                            $skillsVal,
                            $availability,
                            $editUserId
                        );
                    }

                    if ($updStmt->execute()) {
                        $updStmt->close();
                        $fullName = trim(implode(' ', array_filter([$firstName, $middleName, $lastName])));
                        if ($editUserId === $currentAdminId) {
                            $_SESSION['user_name'] = $fullName;
                            $_SESSION['user_email'] = $email;
                        }

                        $emailed = 0;
                        if ($prevType !== $accountType || $prevStatus !== $statusInput) {
                            $statusLabel = ucfirst($statusInput);
                            $emailed = notifyAccountChange(
                                $conn,
                                $editUserId,
                                'Account Status & Role Updated',
                                "An administrator updated your Bayanihan Hub account settings.\n\nAccount Type: {$accountType}\nAccount Status: {$statusLabel}"
                            );
                        }

                        recordAdminUserLog($conn, $currentAdminId, 'Updated user account', "Updated account for {$fullName} ({$accountType} / " . ucfirst($statusInput) . ")");
                        header("Location: user_management.php?msg=updated&emailed=" . $emailed);
                        exit;
                    } else {
                        $flashMessage = 'Unable to update user details right now.';
                        $flashType = 'error';
                        $updStmt->close();
                    }
                }
            }
        }
    } elseif ($formAction === 'promote_admin') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        if ($targetId > 0) {
            $infoStmt = $conn->prepare("SELECT first_name, last_name, email FROM users WHERE id = ? LIMIT 1");
            $infoStmt->bind_param("i", $targetId);
            $infoStmt->execute();
            $targetRow = $infoStmt->get_result()->fetch_assoc();
            $infoStmt->close();

            if ($targetRow) {
                $promStmt = $conn->prepare("UPDATE users SET account_type = 'Admin', role = 'admin', status = 'active' WHERE id = ?");
                $promStmt->bind_param("i", $targetId);
                if ($promStmt->execute()) {
                    $promStmt->close();
                    $targetName = trim($targetRow['first_name'] . ' ' . $targetRow['last_name']);
                    $emailed = notifyAccountChange(
                        $conn,
                        $targetId,
                        'Promoted to System Administrator',
                        "Your Bayanihan Hub account has been promoted to System Admin. You now have access to the Admin Dashboard."
                    );

                    recordAdminUserLog($conn, $currentAdminId, 'Promoted user to Admin', "Promoted {$targetName} ({$targetRow['email']}) to System Admin");
                    header("Location: user_management.php?msg=promoted&emailed=" . $emailed);
                    exit;
                }
                $promStmt->close();
            }
        }
    } elseif ($formAction === 'delete_user') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        if ($targetId === $currentAdminId) {
            $flashMessage = 'You cannot delete your own currently logged-in Admin account.';
            $flashType = 'error';
        } elseif ($targetId > 0) {
            $infoStmt = $conn->prepare("SELECT first_name, last_name, email FROM users WHERE id = ? LIMIT 1");
            $infoStmt->bind_param("i", $targetId);
            $infoStmt->execute();
            $targetRow = $infoStmt->get_result()->fetch_assoc();
            $infoStmt->close();

            $delStmt = $conn->prepare("DELETE FROM users WHERE id = ?");
            $delStmt->bind_param("i", $targetId);
            if ($delStmt->execute()) {
                $targetName = $targetRow ? trim($targetRow['first_name'] . ' ' . $targetRow['last_name']) : "ID #{$targetId}";
                recordAdminUserLog($conn, $currentAdminId, 'Deleted user account', "Deleted user account: {$targetName}");
                header("Location: user_management.php?msg=deleted");
                exit;
            } else {
                $flashMessage = 'Failed to delete user account.';
                $flashType = 'error';
            }
            $delStmt->close();
        }
    }
}

if (isset($_GET['msg'])) {
    $emailedFlag = (int)($_GET['emailed'] ?? 0);
    if ($_GET['msg'] === 'created') {
        $flashMessage = $emailedFlag > 0
            ? 'New user account created and welcome email sent!'
            : 'New user account has been created and saved to the database.';
        $flashType = 'success';
    } elseif ($_GET['msg'] === 'updated') {
        $flashMessage = $emailedFlag > 0
            ? 'User account updated and email notification sent!'
            : 'User account details and role have been updated.';
        $flashType = 'success';
    } elseif ($_GET['msg'] === 'promoted') {
        $flashMessage = $emailedFlag > 0
            ? 'User has been promoted to Admin and notified via email!'
            : 'User has been promoted to Admin and can now access the Admin Dashboard.';
        $flashType = 'success';
    } elseif ($_GET['msg'] === 'deleted') {
        $flashMessage = 'User account has been permanently deleted.';
        $flashType = 'success';
    }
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
        $displayAccountType = $isAdmin ? 'Admin' : ucfirst(strtolower(trim($row['account_type'] ?: 'Resident')));
        if (!in_array($displayAccountType, ['Resident', 'Volunteer', 'Both', 'Admin'], true)) {
            $displayAccountType = 'Resident';
        }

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
        } elseif (in_array($displayAccountType, ['Volunteer', 'Both'], true)) {
            $participationLabel = 'Available for Assignment';
        } else {
            $participationLabel = 'Not Yet Participating';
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
            'accountType'   => $displayAccountType,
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
            <p>View and manage resident, volunteer, and administrator accounts, including personal details, roles, skills, and account status.</p>
        </div>
        <button class="btn" type="button" onclick="openAddModal()">＋ Add User / Admin</button>
    </div>

    <?php if ($flashMessage !== ''): ?>
        <div style="padding:12px 16px; border-radius:8px; margin-bottom:16px; <?php echo $flashType === 'success'
            ? 'background:#e8f6ee; border-left:4px solid #2e7d32; color:#1b5e20;'
            : 'background:#fdecea; border-left:4px solid #c62828; color:#b71c1c;'; ?>">
            <?php echo htmlspecialchars($flashMessage); ?>
        </div>
    <?php endif; ?>

    <section class="stats" aria-label="User statistics">
        <article class="stat-card"><div class="stat-icon">♙</div><div class="stat-info"><h3>Total Accounts</h3><div class="stat-number" id="totalUsers">0</div></div></article>
        <article class="stat-card"><div class="stat-icon">✓</div><div class="stat-info"><h3>Active Accounts</h3><div class="stat-number" id="activeUsers">0</div></div></article>
        <article class="stat-card"><div class="stat-icon">✚</div><div class="stat-info"><h3>Volunteers</h3><div class="stat-number" id="volunteerUsers">0</div></div></article>
        <article class="stat-card"><div class="stat-icon">◷</div><div class="stat-info"><h3>Active Participation</h3><div class="stat-number" id="participatingUsers">0</div></div></article>
    </section>

    <section class="panel">
        <div class="panel-top">
            <div><h3>Registered Accounts</h3><p class="panel-description">Promote users to Admin, update account types, or manage account access directly in the database.</p></div>
        </div>
        <div class="toolbar">
            <div class="search-wrap"><span class="search-icon">⌕</span><input type="search" id="searchInput" placeholder="Search name, email, or user ID..." oninput="renderUsers()"></div>
            <select id="roleFilter" onchange="renderUsers()" aria-label="Filter by account type">
                <option value="">All Account Types</option>
                <option value="Resident">Resident</option>
                <option value="Volunteer">Volunteer</option>
                <option value="Both">Both (Resident &amp; Volunteer)</option>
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
                <thead><tr><th>User ID</th><th>Name / Email</th><th>Contact Number</th><th>Account Type</th><th>Volunteer Skills</th><th>Availability</th><th>Participation</th><th>Account Status</th><th>Actions</th></tr></thead>
                <tbody id="userTableBody"></tbody>
            </table>
            <div class="empty-state" id="emptyState" hidden>No user records found. Add a user or change your search filters.</div>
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

<!-- ADD / EDIT USER MODAL -->
<div class="modal-backdrop" id="userModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
    <div class="modal">
        <div class="modal-header"><h3 id="modalTitle">Add User</h3><button class="close-btn" type="button" onclick="closeModal()" aria-label="Close">&times;</button></div>
        <form id="userForm" method="POST" action="user_management.php">
            <input type="hidden" name="form_action" id="formAction" value="create_user">
            <input type="hidden" name="user_id" id="editUserId" value="">
            <div class="form-grid">
                <div class="form-group"><label for="firstName">First Name *</label><input id="firstName" name="first_name" required maxlength="100" placeholder="First name"></div>
                <div class="form-group"><label for="middleName">Middle Name</label><input id="middleName" name="middle_name" maxlength="100" placeholder="Middle name"></div>
                <div class="form-group"><label for="lastName">Last Name *</label><input id="lastName" name="last_name" required maxlength="100" placeholder="Last name"></div>
                <div class="form-group"><label for="email">Email Address *</label><input id="email" name="email" type="email" required maxlength="150" placeholder="name@gmail.com"></div>
                <div class="form-group"><label for="phone">Contact Number</label><input id="phone" name="phone" type="tel" maxlength="25" placeholder="09XXXXXXXXX"></div>
                <div class="form-group"><label for="birthDate">Birth Date</label><input id="birthDate" name="birth_date" type="date" value="2000-01-01"></div>
                <div class="form-group"><label for="gender">Gender</label><select id="gender" name="gender"><option value="Male">Male</option><option value="Female">Female</option><option value="Prefer not to say" selected>Prefer not to say</option></select></div>
                <div class="form-group"><label for="accountType">Account Type / Role *</label><select id="accountType" name="account_type" required><option value="Resident">Resident</option><option value="Volunteer">Volunteer</option><option value="Both">Both (Resident &amp; Volunteer)</option><option value="Admin">Admin (System Administrator)</option></select></div>
                <div class="form-group full"><label for="address">Complete Address</label><input id="address" name="address" maxlength="255" placeholder="House number, street, barangay, municipality"></div>
                <div class="form-group full"><label for="skills">Volunteer Skills</label><input id="skills" name="skills" maxlength="255" placeholder="e.g. First aid, teaching, organizing, driving"></div>
                <div class="form-group"><label for="availability">Availability</label><select id="availability" name="availability"><option value="Flexible">Flexible</option><option value="Weekdays">Weekdays</option><option value="Weekends">Weekends</option><option value="Weekdays and Weekends">Weekdays and Weekends</option><option value="As Needed">As Needed</option><option value="Unavailable">Unavailable</option></select></div>
                <div class="form-group"><label for="status">Account Status *</label><select id="status" name="status" required><option value="active">Active</option><option value="inactive">Inactive</option><option value="suspended">Suspended</option></select></div>
                <div class="form-group full">
                    <label for="password" id="passwordLabel">Password *</label>
                    <input id="password" name="password" type="password" minlength="8" placeholder="Minimum 8 characters">
                </div>
            </div>
            <div class="form-actions"><button class="btn btn-light" type="button" onclick="closeModal()">Cancel</button><button class="btn" type="submit">Save User</button></div>
        </form>
    </div>
</div>

<!-- VIEW DETAILS MODAL -->
<div class="modal-backdrop" id="detailsModal" role="dialog" aria-modal="true" aria-labelledby="detailsTitle">
    <div class="modal">
        <div class="modal-header"><h3 id="detailsTitle">User Details</h3><button class="close-btn" type="button" onclick="closeDetails()" aria-label="Close">&times;</button></div>
        <div class="detail-grid" id="userDetails"></div>
        <div class="form-actions"><button class="btn btn-light" type="button" onclick="closeDetails()">Close</button></div>
    </div>
</div>

<!-- HIDDEN FORMS FOR PROMOTE / DELETE -->
<form id="promoteForm" method="POST" action="user_management.php" style="display:none;">
    <input type="hidden" name="form_action" value="promote_admin">
    <input type="hidden" name="user_id" id="promoteUserId" value="">
</form>

<form id="deleteForm" method="POST" action="user_management.php" style="display:none;">
    <input type="hidden" name="form_action" value="delete_user">
    <input type="hidden" name="user_id" id="deleteUserId" value="">
</form>

<script>
window.SERVER_USERS = <?php echo json_encode($usersList, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="user_management.js"></script>
</body>
</html>
</body>
</html>
