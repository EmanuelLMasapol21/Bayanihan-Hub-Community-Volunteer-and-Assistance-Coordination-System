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
$flashMessage = '';
$flashType = '';
$allowedDays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

function recordUserProfileLog($conn, $userId, $action, $details) {
    try {
        $stmt = $conn->prepare("INSERT INTO activity_logs (user_id, action, details) VALUES (?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("iss", $userId, $action, $details);
            $stmt->execute();
            $stmt->close();
        }
    } catch (Throwable $e) {
        // Ignore if activity_logs table is not yet created
    }
}

// 2. ENSURE EXTENDED PROFILE COLUMNS EXIST ON users TABLE
$extraColumns = [
    'birth_date'             => "DATE NULL",
    'gender'                 => "VARCHAR(30) NULL",
    'emergency_contact'      => "VARCHAR(150) NULL",
    'emergency_phone'        => "VARCHAR(30) NULL",
    'emergency_relationship' => "VARCHAR(80) NULL",
    'skills'                 => "TEXT NULL",
    'availability'           => "TEXT NULL",
    'preferred_time'         => "VARCHAR(50) NULL",
    'volunteer_status'       => "VARCHAR(50) NOT NULL DEFAULT 'Available'"
];

foreach ($extraColumns as $colName => $colDefinition) {
    try {
        $checkCol = $conn->query("SHOW COLUMNS FROM users LIKE '{$colName}'");
        if ($checkCol && $checkCol->num_rows === 0) {
            $conn->query("ALTER TABLE users ADD COLUMN {$colName} {$colDefinition}");
        }
    } catch (Throwable $e) {
        // Continue safely if column already exists or permissions restrict ALTER
    }
}

// 3. HANDLE PROFILE SAVE SUBMISSION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'save_profile') {
    $firstName             = trim((string)($_POST['first_name'] ?? ''));
    $lastName              = trim((string)($_POST['last_name'] ?? ''));
    $middleName            = trim((string)($_POST['middle_name'] ?? ''));
    $birthDateRaw          = trim((string)($_POST['birth_date'] ?? ''));
    $gender                = trim((string)($_POST['gender'] ?? ''));
    $address               = trim((string)($_POST['address'] ?? ''));
    $email                 = trim((string)($_POST['email'] ?? ''));
    $phoneRaw              = trim((string)($_POST['phone'] ?? ''));
    $emergencyContact      = trim((string)($_POST['emergency_contact'] ?? ''));
    $emergencyPhoneRaw     = trim((string)($_POST['emergency_phone'] ?? ''));
    $emergencyRelationship = trim((string)($_POST['emergency_relationship'] ?? ''));
    $skillsCsvRaw          = trim((string)($_POST['skills_csv'] ?? ''));
    $preferredTime         = trim((string)($_POST['preferred_time'] ?? ''));
    $volunteerStatus       = trim((string)($_POST['volunteer_status'] ?? 'Available'));

    // Normalize skills list cleanly (deduplicated)
    $cleanSkills = [];
    foreach (explode(',', $skillsCsvRaw) as $sk) {
        $skTrim = trim($sk);
        if ($skTrim !== '' && !in_array($skTrim, $cleanSkills, true)) {
            $cleanSkills[] = $skTrim;
        }
    }
    $skillsCsv = implode(', ', $cleanSkills);

    $availabilityArr = $_POST['availability'] ?? [];
    if (!is_array($availabilityArr)) {
        $availabilityArr = [];
    }
    $cleanAvailability = array_values(array_intersect($allowedDays, array_map('trim', $availabilityArr)));
    $availabilityCsv = implode(', ', $cleanAvailability);

    // Unified Community User account type
    $accountType = 'Both';
    $birthDate = $birthDateRaw !== '' ? $birthDateRaw : null;

    $phoneClean = preg_replace('/[\s\-]/', '', $phoneRaw);
    $emergencyPhoneClean = preg_replace('/[\s\-]/', '', $emergencyPhoneRaw);

    if ($firstName === '' || $lastName === '' || $email === '') {
        $flashMessage = 'First Name, Last Name, and Email Address are required.';
        $flashType = 'error';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $flashMessage = 'Please enter a valid email address.';
        $flashType = 'error';
    } elseif ($birthDate !== null && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthDate) || $birthDate > date('Y-m-d'))) {
        $flashMessage = 'Please enter a valid Date of Birth that is not in the future.';
        $flashType = 'error';
    } elseif ($phoneClean !== '' && !preg_match('/^(09\d{9}|\+639\d{9})$/', $phoneClean)) {
        $flashMessage = 'Please enter a valid Philippine mobile number (e.g., 09171234567).';
        $flashType = 'error';
    } elseif ($emergencyPhoneClean !== '' && !preg_match('/^(09\d{9}|\+639\d{9})$/', $emergencyPhoneClean)) {
        $flashMessage = 'Please enter a valid Philippine emergency contact number (e.g., 09171234567).';
        $flashType = 'error';
    } else {
        try {
            // Check if email belongs to another account
            $dupStmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
            $emailInUse = false;
            if ($dupStmt) {
                $dupStmt->bind_param("si", $email, $userId);
                $dupStmt->execute();
                if ($dupStmt->get_result()->num_rows > 0) {
                    $emailInUse = true;
                }
                $dupStmt->close();
            }

            if ($emailInUse) {
                $flashMessage = 'That email address is already registered to another account.';
                $flashType = 'error';
            } else {
                $updSql = "UPDATE users SET
                               first_name = ?,
                               middle_name = ?,
                               last_name = ?,
                               birth_date = ?,
                               gender = ?,
                               account_type = ?,
                               address = ?,
                               email = ?,
                               phone = ?,
                               emergency_contact = ?,
                               emergency_phone = ?,
                               emergency_relationship = ?,
                               skills = ?,
                               availability = ?,
                               preferred_time = ?,
                               volunteer_status = ?
                           WHERE id = ?";
                $updStmt = $conn->prepare($updSql);
                $updStmt->bind_param(
                    "ssssssssssssssssi",
                    $firstName,
                    $middleName,
                    $lastName,
                    $birthDate,
                    $gender,
                    $accountType,
                    $address,
                    $email,
                    $phoneClean,
                    $emergencyContact,
                    $emergencyPhoneClean,
                    $emergencyRelationship,
                    $skillsCsv,
                    $availabilityCsv,
                    $preferredTime,
                    $volunteerStatus,
                    $userId
                );

                if ($updStmt->execute()) {
                    $updStmt->close();

                    $updatedFullName = trim(implode(' ', array_filter([$firstName, $middleName, $lastName])));
                    $_SESSION['user_name'] = $updatedFullName;
                    $_SESSION['account_type'] = $accountType;

                    recordUserProfileLog(
                        $conn,
                        $userId,
                        'Updated profile information',
                        "Updated personal, contact, skills, and availability details"
                    );

                    header("Location: my_profile.php?msg=saved");
                    exit;
                } else {
                    $flashMessage = 'Unable to save profile changes right now.';
                    $flashType = 'error';
                    $updStmt->close();
                }
            }
        } catch (Throwable $e) {
            $flashMessage = 'Database error while saving your profile.';
            $flashType = 'error';
        }
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'saved') {
    $flashMessage = 'Your profile has been saved successfully to the database.';
    $flashType = 'success';
}

// 4. FETCH CURRENT USER PROFILE DATA FROM MYSQL
$profile = [
    'first_name'             => '',
    'middle_name'            => '',
    'last_name'              => '',
    'birth_date'             => '',
    'gender'                 => '',
    'account_type'           => 'Both',
    'address'                => '',
    'email'                  => '',
    'phone'                  => '',
    'emergency_contact'      => '',
    'emergency_phone'        => '',
    'emergency_relationship' => '',
    'skills'                 => '',
    'availability'           => '',
    'preferred_time'         => '',
    'volunteer_status'       => 'Available'
];

try {
    $stmt = $conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
            foreach ($profile as $key => $defaultVal) {
                if (array_key_exists($key, $row) && $row[$key] !== null) {
                    $profile[$key] = (string)$row[$key];
                }
            }
        }
        $stmt->close();
    }
} catch (Throwable $e) {
    // Keep defaults if query fails
}

$displayFullName = trim(implode(' ', array_filter([
    $profile['first_name'],
    $profile['middle_name'],
    $profile['last_name']
])));
if ($displayFullName === '') {
    $displayFullName = $_SESSION['user_name'] ?? 'Community User';
}

$headerRoleLabel = 'Community User';
$userInitial = strtoupper(substr(trim($profile['first_name'] !== '' ? $profile['first_name'] : $displayFullName), 0, 1)) ?: 'U';

$skillsArray = array_values(array_filter(array_map('trim', explode(',', $profile['skills']))));
$availabilityArray = array_values(array_filter(array_map('trim', explode(',', $profile['availability']))));

$serverProfilePayload = [
    'firstName'             => $profile['first_name'],
    'lastName'              => $profile['last_name'],
    'middleName'            => $profile['middle_name'],
    'birthDate'             => $profile['birth_date'],
    'gender'                => $profile['gender'],
    'userRole'              => 'Both',
    'address'               => $profile['address'],
    'email'                 => $profile['email'],
    'phone'                 => $profile['phone'],
    'emergencyContact'      => $profile['emergency_contact'],
    'emergencyPhone'        => $profile['emergency_phone'],
    'relationship'          => $profile['emergency_relationship'],
    'skills'                => $skillsArray,
    'availability'          => $availabilityArray,
    'preferredTime'         => $profile['preferred_time'],
    'volunteerStatus'       => $profile['volunteer_status'] !== '' ? $profile['volunteer_status'] : 'Available'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | Bayanihan Hub</title>
    <link rel="stylesheet" href="my_profile.css?v=2">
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
            <div class="avatar" id="headerAvatar"><?php echo htmlspecialchars($userInitial); ?></div>
            <div>
                <strong id="headerName"><?php echo htmlspecialchars($displayFullName); ?></strong>
                <small id="headerRole"><?php echo htmlspecialchars($headerRoleLabel); ?></small>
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

                <a class="menu-item" href="notifications.php">
                    <span class="menu-icon">✉</span>
                    <span>Notifications</span>
                </a>

                <a class="menu-item active" href="my_profile.php">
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

            <div class="page-heading">
                <div>
                    <h2>My Profile</h2>
                    <p>
                        Manage your personal information, contact details,
                        skills, and availability.
                    </p>
                </div>
            </div>

            <?php if ($flashMessage !== ''): ?>
                <div id="successMessage" class="message show" style="<?php echo $flashType === 'error'
                    ? 'background:#fdecea; border-color:#f5c6cb; color:#b71c1c;'
                    : ''; ?>">
                    <?php echo htmlspecialchars($flashMessage); ?>
                </div>
            <?php else: ?>
                <div id="successMessage" class="message">
                    Your profile has been saved successfully.
                </div>
            <?php endif; ?>

            <form id="profileForm" method="POST" action="my_profile.php">
                <input type="hidden" name="form_action" value="save_profile">
                <input type="hidden" name="skills_csv" id="skillsCsvInput" value="<?php echo htmlspecialchars(implode(', ', $skillsArray)); ?>">

                <!-- PERSONAL INFORMATION -->
                <section class="panel">

                    <h3>Personal Information</h3>

                    <p class="panel-description">
                        Update your basic personal details.
                    </p>

                    <div class="form-grid">

                        <div class="form-group">
                            <label for="firstName">First Name</label>
                            <input type="text" id="firstName" name="first_name"
                                   value="<?php echo htmlspecialchars($profile['first_name']); ?>"
                                   placeholder="Enter your first name" required>
                        </div>

                        <div class="form-group">
                            <label for="lastName">Last Name</label>
                            <input type="text" id="lastName" name="last_name"
                                   value="<?php echo htmlspecialchars($profile['last_name']); ?>"
                                   placeholder="Enter your last name" required>
                        </div>

                        <div class="form-group">
                            <label for="middleName">Middle Name</label>
                            <input type="text" id="middleName" name="middle_name"
                                   value="<?php echo htmlspecialchars($profile['middle_name']); ?>"
                                   placeholder="Enter your middle name">
                        </div>

                        <div class="form-group">
                            <label for="birthDate">Date of Birth</label>
                            <input type="date" id="birthDate" name="birth_date"
                                   max="<?php echo date('Y-m-d'); ?>"
                                   value="<?php echo htmlspecialchars($profile['birth_date']); ?>">
                        </div>

                        <div class="form-group">
                            <label for="gender">Gender</label>
                            <select id="gender" name="gender">
                                <option value="">Select gender</option>
                                <option value="Male" <?php echo $profile['gender'] === 'Male' ? 'selected' : ''; ?>>Male</option>
                                <option value="Female" <?php echo $profile['gender'] === 'Female' ? 'selected' : ''; ?>>Female</option>
                                <option value="Prefer not to say" <?php echo $profile['gender'] === 'Prefer not to say' ? 'selected' : ''; ?>>Prefer not to say</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="accountRoleDisplay">Account Role</label>
                            <input type="text" id="accountRoleDisplay" value="Community User" readonly
                                   style="background:#f4f9fd; color:#315f87; cursor:default;">
                        </div>

                        <div class="form-group full">
                            <label for="address">Complete Address</label>
                            <textarea id="address" name="address"
                                      placeholder="Enter your complete address"><?php echo htmlspecialchars($profile['address']); ?></textarea>
                        </div>

                    </div>

                </section>

                <!-- CONTACT INFORMATION -->
                <section class="panel" style="margin-top:16px;">

                    <h3>Contact Information</h3>

                    <p class="panel-description">
                        Keep your contact details updated so the community
                        administrators can reach you.
                    </p>

                    <div class="form-grid">

                        <div class="form-group">
                            <label for="email">Email Address</label>
                            <input type="email" id="email" name="email"
                                   value="<?php echo htmlspecialchars($profile['email']); ?>"
                                   placeholder="example@email.com" required>
                        </div>

                        <div class="form-group">
                            <label for="phone">Mobile Number</label>
                            <input type="tel" id="phone" name="phone"
                                   value="<?php echo htmlspecialchars($profile['phone']); ?>"
                                   placeholder="09XX XXX XXXX">
                        </div>

                        <div class="form-group full">
                            <label for="emergencyContact">Emergency Contact Person</label>
                            <input type="text" id="emergencyContact" name="emergency_contact"
                                   value="<?php echo htmlspecialchars($profile['emergency_contact']); ?>"
                                   placeholder="Enter contact person's name">
                        </div>

                        <div class="form-group">
                            <label for="emergencyPhone">Emergency Contact Number</label>
                            <input type="tel" id="emergencyPhone" name="emergency_phone"
                                   value="<?php echo htmlspecialchars($profile['emergency_phone']); ?>"
                                   placeholder="09XX XXX XXXX">
                        </div>

                        <div class="form-group">
                            <label for="relationship">Relationship</label>
                            <input type="text" id="relationship" name="emergency_relationship"
                                   value="<?php echo htmlspecialchars($profile['emergency_relationship']); ?>"
                                   placeholder="e.g. Parent, Sibling">
                        </div>

                    </div>

                </section>

                <!-- COMMUNITY SKILLS -->
                <section class="panel" style="margin-top:16px;">

                    <h3>Community &amp; Service Skills</h3>

                    <p class="panel-description">
                        Add skills that may help administrators assign you
                        to suitable community activities.
                    </p>

                    <div class="skills-input">
                        <input type="text" id="skillInput"
                               placeholder="Enter a skill (e.g., First Aid)">
                        <button type="button" class="add-skill-btn"
                                onclick="addSkill()">
                            + Add Skill
                        </button>
                    </div>

                    <div class="skills-list" id="skillsList">
                        <?php if (empty($skillsArray)): ?>
                            <span class="empty-skills">No skills added yet.</span>
                        <?php else: ?>
                            <?php foreach ($skillsArray as $idx => $sk): ?>
                                <span class="skill-chip">
                                    <?php echo htmlspecialchars($sk); ?>
                                    <button type="button" aria-label="Remove <?php echo htmlspecialchars($sk); ?>" onclick="removeSkill(<?php echo (int)$idx; ?>)">&times;</button>
                                </span>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <p class="note">
                        Examples: First Aid, Teaching, Cooking, Organizing,
                        Communication, and Computer Skills.
                    </p>

                </section>

                <!-- AVAILABILITY -->
                <section class="panel" style="margin-top:16px;">

                    <h3>Community Participation Availability</h3>

                    <p class="panel-description">
                        Select the days when you are usually available
                        for community activities.
                    </p>

                    <div class="availability-grid">
                        <?php foreach ($allowedDays as $day): ?>
                            <label class="availability-option">
                                <input type="checkbox" name="availability[]" value="<?php echo $day; ?>"
                                    <?php echo in_array($day, $availabilityArray, true) ? 'checked' : ''; ?>>
                                <?php echo $day; ?>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div class="section-divider"></div>

                    <div class="form-grid">

                        <div class="form-group">
                            <label for="preferredTime">Preferred Time</label>
                            <select id="preferredTime" name="preferred_time">
                                <option value="">Select preferred time</option>
                                <option value="Morning" <?php echo $profile['preferred_time'] === 'Morning' ? 'selected' : ''; ?>>Morning</option>
                                <option value="Afternoon" <?php echo $profile['preferred_time'] === 'Afternoon' ? 'selected' : ''; ?>>Afternoon</option>
                                <option value="Evening" <?php echo $profile['preferred_time'] === 'Evening' ? 'selected' : ''; ?>>Evening</option>
                                <option value="Flexible" <?php echo $profile['preferred_time'] === 'Flexible' ? 'selected' : ''; ?>>Flexible</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="volunteerStatus">Availability Status</label>
                            <select id="volunteerStatus" name="volunteer_status">
                                <option value="Available" <?php echo $profile['volunteer_status'] === 'Available' ? 'selected' : ''; ?>>Available</option>
                                <option value="Unavailable" <?php echo $profile['volunteer_status'] === 'Unavailable' ? 'selected' : ''; ?>>Unavailable</option>
                                <option value="Temporarily Unavailable" <?php echo $profile['volunteer_status'] === 'Temporarily Unavailable' ? 'selected' : ''; ?>>
                                    Temporarily Unavailable
                                </option>
                            </select>
                        </div>

                    </div>

                </section>

                <!-- FORM BUTTONS -->
                <div class="form-actions">

                    <button type="button" class="btn btn-reset"
                            onclick="resetProfile()">
                        Reset Changes
                    </button>

                    <button type="submit" class="btn btn-save">
                        Save Profile
                    </button>

                </div>

            </form>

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

<script>
window.SERVER_PROFILE_DATA = <?php echo json_encode($serverProfilePayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="my_profile.js"></script>

</body>
</html>