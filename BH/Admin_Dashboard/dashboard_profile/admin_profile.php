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

$adminId = (int)$_SESSION['user_id'];
$message = '';
$messageType = '';

// 2. HANDLE PROFILE UPDATE FORM SUBMISSION
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firstName       = trim(preg_replace('/\s+/', ' ', $_POST['first_name'] ?? ''));
    $middleName      = trim(preg_replace('/\s+/', ' ', $_POST['middle_name'] ?? ''));
    $lastName        = trim(preg_replace('/\s+/', ' ', $_POST['last_name'] ?? ''));
    $email           = trim($_POST['email'] ?? '');
    $phone           = trim(preg_replace('/[\s\-]+/', '', $_POST['phone'] ?? ''));
    $address         = trim(preg_replace('/\s+/', ' ', $_POST['address'] ?? ''));
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword     = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($firstName === '' || $lastName === '' || $email === '') {
        $message = 'First name, last name, and email address are required.';
        $messageType = 'error';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Please enter a valid email address.';
        $messageType = 'error';
    } elseif ($phone !== '' && !preg_match('/^(09\d{9}|\+639\d{9})$/', $phone)) {
        $message = 'Please enter a valid Philippine mobile number (e.g., 09XXXXXXXXX or +639XXXXXXXXX).';
        $messageType = 'error';
    } else {
        // Check if email is already taken by another user
        $checkStmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
        $checkStmt->bind_param("si", $email, $adminId);
        $checkStmt->execute();
        $checkRes = $checkStmt->get_result();

        if ($checkRes && $checkRes->num_rows > 0) {
            $message = 'That email address is already used by another account.';
            $messageType = 'error';
            $checkStmt->close();
        } else {
            $checkStmt->close();

            // Optional password change validation
            $passwordError = '';
            $updatePasswordHash = null;

            if ($newPassword !== '' || $confirmPassword !== '' || $currentPassword !== '') {
                if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
                    $passwordError = 'To change your password, fill in your current password, new password, and confirmation.';
                } elseif (strlen($newPassword) < 8) {
                    $passwordError = 'New password must be at least 8 characters long.';
                } elseif ($newPassword !== $confirmPassword) {
                    $passwordError = 'New password and confirmation do not match.';
                } elseif ($newPassword === $currentPassword) {
                    $passwordError = 'New password must be different from your current password.';
                } else {
                    $pwdStmt = $conn->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
                    $pwdStmt->bind_param("i", $adminId);
                    $pwdStmt->execute();
                    $pwdRow = $pwdStmt->get_result()->fetch_assoc();
                    $pwdStmt->close();

                    if (!$pwdRow || !password_verify($currentPassword, $pwdRow['password'])) {
                        $passwordError = 'Your current password is incorrect.';
                    } else {
                        $updatePasswordHash = password_hash($newPassword, PASSWORD_DEFAULT);
                    }
                }
            }

            if ($passwordError !== '') {
                $message = $passwordError;
                $messageType = 'error';
            } else {
                if ($updatePasswordHash !== null) {
                    $updateStmt = $conn->prepare(
                        "UPDATE users 
                         SET first_name = ?, middle_name = ?, last_name = ?, email = ?, phone = ?, address = ?, password = ?
                         WHERE id = ?"
                    );
                    $updateStmt->bind_param(
                        "sssssssi",
                        $firstName,
                        $middleName,
                        $lastName,
                        $email,
                        $phone,
                        $address,
                        $updatePasswordHash,
                        $adminId
                    );
                } else {
                    $updateStmt = $conn->prepare(
                        "UPDATE users 
                         SET first_name = ?, middle_name = ?, last_name = ?, email = ?, phone = ?, address = ?
                         WHERE id = ?"
                    );
                    $updateStmt->bind_param(
                        "ssssssi",
                        $firstName,
                        $middleName,
                        $lastName,
                        $email,
                        $phone,
                        $address,
                        $adminId
                    );
                }

                if ($updateStmt->execute()) {
                    $updateStmt->close();
                    $fullName = trim(implode(' ', array_filter([$firstName, $middleName, $lastName])));
                    $_SESSION['user_name']  = $fullName;
                    $_SESSION['user_email'] = $email;

                    // Log action if activity_logs table exists
                    try {
                        $logAction = $updatePasswordHash !== null
                            ? 'Updated administrator profile and password'
                            : 'Updated administrator profile details';
                        $logDetails = "Updated profile for {$fullName} ({$email})";
                        $logStmt = $conn->prepare("INSERT INTO activity_logs (user_id, action, details) VALUES (?, ?, ?)");
                        if ($logStmt) {
                            $logStmt->bind_param("iss", $adminId, $logAction, $logDetails);
                            $logStmt->execute();
                            $logStmt->close();
                        }
                    } catch (Throwable $e) {
                        // Ignore if activity_logs table has not been created yet
                    }

                    $msgFlag = $updatePasswordHash !== null ? 'updated_pwd' : 'updated';
                    header("Location: admin_profile.php?msg=" . $msgFlag);
                    exit;
                } else {
                    $message = 'Unable to update profile right now. Please try again.';
                    $messageType = 'error';
                    $updateStmt->close();
                }
            }
        }
    }
}

if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'updated_pwd') {
        $message = 'Your profile details and password have been updated.';
        $messageType = 'success';
    } elseif ($_GET['msg'] === 'updated') {
        $message = 'Your profile details have been updated successfully.';
        $messageType = 'success';
    }
}

// 3. FETCH LATEST ADMIN RECORD FROM MYSQL
$adminData = [
    'first_name'   => '',
    'middle_name'  => '',
    'last_name'    => '',
    'email'        => $_SESSION['user_email'] ?? '',
    'phone'        => '',
    'address'      => '',
    'role'         => 'admin',
    'account_type' => 'Admin'
];

$fetchStmt = $conn->prepare("SELECT first_name, middle_name, last_name, email, phone, address, role, account_type FROM users WHERE id = ? LIMIT 1");
$fetchStmt->bind_param("i", $adminId);
$fetchStmt->execute();
$fetchRes = $fetchStmt->get_result();
if ($row = $fetchRes->fetch_assoc()) {
    $adminData = $row;
}
$fetchStmt->close();

$adminDisplayName = trim(implode(' ', array_filter([
    $adminData['first_name'],
    $adminData['middle_name'],
    $adminData['last_name']
]))) ?: ($_SESSION['user_name'] ?? 'Administrator');

$adminInitial = strtoupper(substr($adminDisplayName, 0, 1)) ?: 'A';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Profile | Bayanihan Hub</title>
<link rel="stylesheet" href="admin_profile.css">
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
            <strong><?php echo htmlspecialchars($adminDisplayName); ?></strong>
            <small>System Admin</small>
        </div>
    </div>

</header>

<div class="layout">

<!-- SIDEBAR -->
<aside class="sidebar">

    <h2>Admin Dashboard</h2>

    <p class="sidebar-description">
        Manage community assistance and volunteer coordination.
    </p>

    <div class="menu-heading">MAIN MENU</div>

    <nav class="menu" aria-label="Admin navigation">

        <a href="admindashboard.php" class="menu-item">
            <span class="menu-icon">⌂</span>
            <span>Dashboard</span>
        </a>

        <a href="../activity_page/user_management.php" class="menu-item">
            <span class="menu-icon">♙</span>
            <span>User Management</span>
        </a>

        <a href="../activity_page/assistance_requests.php" class="menu-item">
            <span class="menu-icon">▤</span>
            <span>Assistance Requests</span>
        </a>

        <a href="../activity_page/community_activities.php" class="menu-item">
            <span class="menu-icon">✚</span>
            <span>Community Activities and Assignments</span>
        </a>

        <a href="../activity_page/qr_attendance.php" class="menu-item">
            <span class="menu-icon">▦</span>
            <span>QR Code Attendance</span>
        </a>

        <a href="../activity_page/attendance_records.php" class="menu-item">
            <span class="menu-icon">▧</span>
            <span>Attendance Records</span>
        </a>

        <a href="../activity_page/notifications_email.php" class="menu-item">
            <span class="menu-icon">✉</span>
            <span>Notifications and Email</span>
        </a>

        <a href="../activity_page/reports.php" class="menu-item">
            <span class="menu-icon">▥</span>
            <span>Reports and Records</span>
        </a>

        <a href="admin_profile.php" class="menu-item active">
            <span class="menu-icon">⚙</span>
            <span>My Profile</span>
        </a>

        <a href="admin_logs.php" class="menu-item">
            <span class="menu-icon">◷</span>
            <span>My Activity Logs</span>
        </a>

        <a href="admin_logout.php" class="menu-item logout-item">
            <span class="menu-icon">↪</span>
            <span>Logout</span>
        </a>

    </nav>

</aside>

<!-- MAIN CONTENT -->
<main class="content">

    <div class="page-heading">
        <div>
            <h2>My Profile</h2>
        </div>
    </div>

    <p class="intro">
        View and update your administrator account details.
    </p>

    <section class="panel">
        <h3>Account Information</h3>
        <p class="panel-description">
            Update your personal and contact information below. Changes are saved directly to the database.
        </p>

        <?php if ($message !== ''): ?>
            <div class="profile-note" style="<?php echo $messageType === 'success'
                ? 'background:#e8f6ee; border-left:4px solid #2e7d32; color:#1b5e20;'
                : 'background:#fdecea; border-left:4px solid #c62828; color:#b71c1c;'; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <form id="profileForm" method="POST" action="admin_profile.php">
            <div class="profile-grid">
                <div class="form-group">
                    <label for="first_name">First Name</label>
                    <input type="text" id="first_name" name="first_name" value="<?php echo htmlspecialchars($_POST['first_name'] ?? ($adminData['first_name'] ?? '')); ?>" required maxlength="100">
                </div>

                <div class="form-group">
                    <label for="middle_name">Middle Name</label>
                    <input type="text" id="middle_name" name="middle_name" value="<?php echo htmlspecialchars($_POST['middle_name'] ?? ($adminData['middle_name'] ?? '')); ?>" maxlength="100">
                </div>

                <div class="form-group">
                    <label for="last_name">Last Name</label>
                    <input type="text" id="last_name" name="last_name" value="<?php echo htmlspecialchars($_POST['last_name'] ?? ($adminData['last_name'] ?? '')); ?>" required maxlength="100">
                </div>

                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($_POST['email'] ?? ($adminData['email'] ?? '')); ?>" required maxlength="150">
                </div>

                <div class="form-group">
                    <label for="phone">Contact Number</label>
                    <input type="tel" id="phone" name="phone" value="<?php echo htmlspecialchars($_POST['phone'] ?? ($adminData['phone'] ?? '')); ?>" placeholder="09XXXXXXXXX" maxlength="20">
                </div>

                <div class="form-group">
                    <label for="accountRole">Account Role</label>
                    <input type="text" id="accountRole" value="Admin" readonly>
                </div>

                <div class="form-group full">
                    <label for="address">Address</label>
                    <input type="text" id="address" name="address" value="<?php echo htmlspecialchars($_POST['address'] ?? ($adminData['address'] ?? '')); ?>" maxlength="255">
                </div>

                <div class="form-group">
                    <label for="current_password">Current Password (Optional)</label>
                    <input type="password" id="current_password" name="current_password" autocomplete="new-password" placeholder="Leave blank to keep current password">
                </div>

                <div class="form-group">
                    <label for="new_password">New Password</label>
                    <input type="password" id="new_password" name="new_password" autocomplete="new-password" placeholder="Minimum 8 characters">
                </div>

                <div class="form-group full">
                    <label for="confirm_password">Confirm New Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" placeholder="Re-enter new password">
                </div>
            </div>

            <div class="profile-actions">
                <button type="reset" class="secondary-btn" id="resetBtn">Reset Changes</button>
                <button type="submit" class="primary-btn">Save Changes</button>
            </div>
        </form>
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
</body>
</html>