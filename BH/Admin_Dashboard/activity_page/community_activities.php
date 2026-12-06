<?php
session_start();
date_default_timezone_set('Asia/Manila');
require_once '../../db_connect.php';
require_once '../../send_otp.php';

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

$currentAdminId = (int)$_SESSION['user_id'];
$adminName = $_SESSION['user_name'] ?? 'Administrator';
$adminInitial = strtoupper(substr(trim($adminName), 0, 1)) ?: 'A';

$flashMessage = '';
$flashType = '';

function recordActivityModuleLog($conn, $adminId, $action, $details) {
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

// 2. ENSURE activity_participants TABLE EXISTS & status ENUM SUPPORTS 'Planned'
try {
    $conn->query("
        CREATE TABLE IF NOT EXISTS activity_participants (
            id INT AUTO_INCREMENT PRIMARY KEY,
            activity_id INT NOT NULL,
            user_id INT NOT NULL,
            status ENUM('Joined', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Joined',
            joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_participant (activity_id, user_id),
            CONSTRAINT fk_ap_activity FOREIGN KEY (activity_id) REFERENCES activities(id) ON DELETE CASCADE,
            CONSTRAINT fk_ap_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $colStatus = $conn->query("SHOW COLUMNS FROM activities LIKE 'status'");
    if ($colStatus && $rowCol = $colStatus->fetch_assoc()) {
        if (strpos($rowCol['Type'], "'Planned'") === false) {
            $conn->query("ALTER TABLE activities MODIFY COLUMN status ENUM('Planned', 'Upcoming', 'Ongoing', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Planned'");
        }
    }
} catch (Throwable $e) {
    // Continue safely if schema is already compatible
}

// 3. HANDLE CREATE, UPDATE, AND DELETE ACTIVITY ACTIONS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formAction = $_POST['form_action'] ?? '';

    if ($formAction === 'create_activity' || $formAction === 'update_activity') {
        $editActivityId = (int)($_POST['activity_id'] ?? 0);
        $title          = trim($_POST['title'] ?? '');
        $category       = trim($_POST['category'] ?? 'Community Service');
        $activityDate   = trim($_POST['activity_date'] ?? '');
        $startTimeRaw   = trim($_POST['start_time'] ?? '');
        $location       = trim($_POST['location'] ?? '');
        $description    = trim($_POST['description'] ?? '');
        $status         = trim($_POST['status'] ?? 'Planned');
        $volunteerIds   = $_POST['volunteer_ids'] ?? [];

        if (!is_array($volunteerIds)) {
            $volunteerIds = [];
        }
        $cleanVolIds = array_values(array_unique(array_filter(array_map('intval', $volunteerIds), function ($id) {
            return $id > 0;
        })));

        $allowedStatuses = ['Planned', 'Ongoing', 'Completed', 'Cancelled'];
        if (!in_array($status, $allowedStatuses, true)) {
            $status = 'Planned';
        }
        if ($category === '') {
            $category = 'Community Service';
        }

        if ($title === '' || $activityDate === '' || $startTimeRaw === '' || $location === '' || $description === '') {
            $flashMessage = 'Please complete all required activity fields (Title, Date, Time, Location, and Description).';
            $flashType = 'error';
        } else {
            $startTime   = strlen($startTimeRaw) === 5 ? $startTimeRaw . ':00' : $startTimeRaw;
            $endTimeTs   = strtotime($activityDate . ' ' . $startTime . ' +2 hours');
            $endTime     = $endTimeTs ? date('H:i:s', $endTimeTs) : $startTime;
            $slotsNeeded = max(15, count($cleanVolIds));

            try {
                if ($formAction === 'create_activity') {
                    $qrCodeToken = 'BH-ACT-' . strtoupper(substr(md5(uniqid((string)mt_rand(), true)), 0, 8));

                    $insStmt = $conn->prepare(
                        "INSERT INTO activities (title, category, description, location, activity_date, start_time, end_time, slots_needed, qr_code_token, status, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    );
                    $insStmt->bind_param(
                        "sssssssissi",
                        $title,
                        $category,
                        $description,
                        $location,
                        $activityDate,
                        $startTime,
                        $endTime,
                        $slotsNeeded,
                        $qrCodeToken,
                        $status,
                        $currentAdminId
                    );

                    if ($insStmt->execute()) {
                        $newActivityId = (int)$conn->insert_id;
                        $insStmt->close();
                        $emailedCount = 0;

                        if (!empty($cleanVolIds)) {
                            $partStmt = $conn->prepare("INSERT IGNORE INTO activity_participants (activity_id, user_id, status) VALUES (?, ?, 'Joined')");
                            $notifStmt = $conn->prepare("INSERT INTO notifications (user_id, title, notification_type, delivery_method, message, is_read, created_at) VALUES (?, ?, 'Volunteer Assignment', 'Both', ?, 0, NOW())");
                            $formattedDate = date('M d, Y', strtotime($activityDate));
                            $formattedTime = date('h:i A', strtotime($startTime));
                            $notifTitle = "New Volunteer Assignment: " . $title;
                            $notifMsg   = "You have been assigned to \"{$title}\" ({$category}) on {$formattedDate} at {$formattedTime}, located at {$location}.";

                            foreach ($cleanVolIds as $vid) {
                                if ($partStmt) {
                                    $partStmt->bind_param("ii", $newActivityId, $vid);
                                    $partStmt->execute();
                                }
                                if ($notifStmt) {
                                    $notifStmt->bind_param("iss", $vid, $notifTitle, $notifMsg);
                                    $notifStmt->execute();
                                }
                            }
                            if ($partStmt) $partStmt->close();
                            if ($notifStmt) $notifStmt->close();

                            // Send email notifications to all newly assigned volunteers via PHPMailer
                            $emailedCount = sendBulkNotificationEmails(
                                $conn,
                                $cleanVolIds,
                                'Volunteer Assignment',
                                $notifTitle,
                                $notifMsg
                            );
                        }

                        recordActivityModuleLog(
                            $conn,
                            $currentAdminId,
                            'Created community activity',
                            "Created \"{$title}\" scheduled on {$activityDate} at {$location} with " . count($cleanVolIds) . " assigned volunteer(s)"
                        );

                        header("Location: community_activities.php?msg=created&emailed=" . $emailedCount);
                        exit;
                    } else {
                        $flashMessage = 'Unable to create activity: ' . $insStmt->error;
                        $flashType = 'error';
                        $insStmt->close();
                    }
                } else {
                    if ($editActivityId <= 0) {
                        $flashMessage = 'Invalid activity selected for editing.';
                        $flashType = 'error';
                    } else {
                        $updStmt = $conn->prepare(
                            "UPDATE activities
                             SET title = ?, category = ?, description = ?, location = ?, activity_date = ?, start_time = ?, end_time = ?, slots_needed = ?, status = ?
                             WHERE id = ?"
                        );
                        $updStmt->bind_param(
                            "sssssssisi",
                            $title,
                            $category,
                            $description,
                            $location,
                            $activityDate,
                            $startTime,
                            $endTime,
                            $slotsNeeded,
                            $status,
                            $editActivityId
                        );

                        if ($updStmt->execute()) {
                            $updStmt->close();
                            $emailedCount = 0;

                            $existingVolIds = [];
                            $existStmt = $conn->prepare("SELECT user_id FROM activity_participants WHERE activity_id = ?");
                            if ($existStmt) {
                                $existStmt->bind_param("i", $editActivityId);
                                $existStmt->execute();
                                $existRes = $existStmt->get_result();
                                while ($eRow = $existRes->fetch_assoc()) {
                                    $existingVolIds[] = (int)$eRow['user_id'];
                                }
                                $existStmt->close();
                            }

                            if (empty($cleanVolIds)) {
                                $delPart = $conn->prepare("DELETE FROM activity_participants WHERE activity_id = ?");
                                if ($delPart) {
                                    $delPart->bind_param("i", $editActivityId);
                                    $delPart->execute();
                                    $delPart->close();
                                }
                            } else {
                                $toRemove = array_diff($existingVolIds, $cleanVolIds);
                                if (!empty($toRemove)) {
                                    $remStmt = $conn->prepare("DELETE FROM activity_participants WHERE activity_id = ? AND user_id = ?");
                                    if ($remStmt) {
                                        foreach ($toRemove as $remUid) {
                                            $remStmt->bind_param("ii", $editActivityId, $remUid);
                                            $remStmt->execute();
                                        }
                                        $remStmt->close();
                                    }
                                }

                                $partStmt = $conn->prepare("INSERT IGNORE INTO activity_participants (activity_id, user_id, status) VALUES (?, ?, ?)");
                                $notifStmt = $conn->prepare("INSERT INTO notifications (user_id, title, notification_type, delivery_method, message, is_read, created_at) VALUES (?, ?, 'Volunteer Assignment', 'Both', ?, 0, NOW())");
                                $partStatus = ($status === 'Completed') ? 'Completed' : 'Joined';
                                $formattedDate = date('M d, Y', strtotime($activityDate));
                                $formattedTime = date('h:i A', strtotime($startTime));
                                $notifTitle = "Volunteer Assignment: " . $title;
                                $notifMsg   = "You have been assigned to \"{$title}\" ({$category}) on {$formattedDate} at {$formattedTime}, located at {$location}.";

                                $newlyAssignedIds = [];
                                foreach ($cleanVolIds as $vid) {
                                    if ($partStmt) {
                                        $partStmt->bind_param("iis", $editActivityId, $vid, $partStatus);
                                        $partStmt->execute();
                                    }
                                    if (!in_array($vid, $existingVolIds, true)) {
                                        $newlyAssignedIds[] = $vid;
                                        if ($notifStmt) {
                                            $notifStmt->bind_param("iss", $vid, $notifTitle, $notifMsg);
                                            $notifStmt->execute();
                                        }
                                    }
                                }
                                if ($partStmt) $partStmt->close();
                                if ($notifStmt) $notifStmt->close();

                                // Send email notifications only to newly added volunteers via PHPMailer
                                if (!empty($newlyAssignedIds)) {
                                    $emailedCount = sendBulkNotificationEmails(
                                        $conn,
                                        $newlyAssignedIds,
                                        'Volunteer Assignment',
                                        $notifTitle,
                                        $notifMsg
                                    );
                                }

                                if ($status === 'Completed') {
                                    $syncDone = $conn->prepare("UPDATE activity_participants SET status = 'Completed' WHERE activity_id = ? AND status = 'Joined'");
                                    if ($syncDone) {
                                        $syncDone->bind_param("i", $editActivityId);
                                        $syncDone->execute();
                                        $syncDone->close();
                                    }
                                }
                            }

                            recordActivityModuleLog(
                                $conn,
                                $currentAdminId,
                                'Updated community activity',
                                "Updated \"{$title}\" ({$status}) with " . count($cleanVolIds) . " assigned volunteer(s)"
                            );

                            header("Location: community_activities.php?msg=updated&emailed=" . $emailedCount);
                            exit;
                        } else {
                            $flashMessage = 'Unable to update activity: ' . $updStmt->error;
                            $flashType = 'error';
                            $updStmt->close();
                        }
                    }
                }
            } catch (Throwable $e) {
                $flashMessage = 'Database error: ' . $e->getMessage();
                $flashType = 'error';
            }
        }
    } elseif ($formAction === 'delete_activity') {
        $deleteId = (int)($_POST['activity_id'] ?? 0);
        if ($deleteId > 0) {
            try {
                $titleText = "Activity #{$deleteId}";
                $tStmt = $conn->prepare("SELECT title FROM activities WHERE id = ? LIMIT 1");
                if ($tStmt) {
                    $tStmt->bind_param("i", $deleteId);
                    $tStmt->execute();
                    if ($tRow = $tStmt->get_result()->fetch_assoc()) {
                        $titleText = $tRow['title'];
                    }
                    $tStmt->close();
                }

                $delStmt = $conn->prepare("DELETE FROM activities WHERE id = ?");
                $delStmt->bind_param("i", $deleteId);
                if ($delStmt->execute()) {
                    $delStmt->close();
                    recordActivityModuleLog(
                        $conn,
                        $currentAdminId,
                        'Deleted community activity',
                        "Deleted activity: \"{$titleText}\""
                    );
                    header("Location: community_activities.php?msg=deleted");
                    exit;
                }
                $delStmt->close();
            } catch (Throwable $e) {
                $flashMessage = 'Unable to delete activity record.';
                $flashType = 'error';
            }
        }
    }
}

if (isset($_GET['msg'])) {
    $emailedFlag = (int)($_GET['emailed'] ?? 0);
    if ($_GET['msg'] === 'created') {
        $flashMessage = $emailedFlag > 0
            ? "New community activity created and {$emailedFlag} assigned volunteer(s) notified via email!"
            : 'New community activity created and saved to the database!';
        $flashType = 'success';
    } elseif ($_GET['msg'] === 'updated') {
        $flashMessage = $emailedFlag > 0
            ? "Community activity updated and {$emailedFlag} newly assigned volunteer(s) notified via email!"
            : 'Community activity and volunteer assignments have been updated.';
        $flashType = 'success';
    } elseif ($_GET['msg'] === 'deleted') {
        $flashMessage = 'Community activity has been permanently deleted.';
        $flashType = 'success';
    }
}

// 4. FETCH ACTIVE VOLUNTEERS / USERS FOR ASSIGNMENT DROPDOWN
$availableVolunteers = [];
try {
    $volRes = $conn->query(
        "SELECT id, first_name, middle_name, last_name, account_type, skills
         FROM users
         WHERE role = 'user' AND status = 'active'
         ORDER BY FIELD(account_type, 'Volunteer', 'Both', 'Resident'), first_name ASC, last_name ASC"
    );
    if ($volRes) {
        while ($row = $volRes->fetch_assoc()) {
            $fullName = trim(implode(' ', array_filter([
                $row['first_name'] ?? '',
                $row['middle_name'] ?? '',
                $row['last_name'] ?? ''
            ])));
            $availableVolunteers[] = [
                'id'          => (int)$row['id'],
                'name'        => $fullName !== '' ? $fullName : 'User #' . (int)$row['id'],
                'accountType' => $row['account_type'] ?? 'Volunteer',
                'skills'      => trim($row['skills'] ?? '')
            ];
        }
    }
} catch (Throwable $e) {
    $availableVolunteers = [];
}

// 5. FETCH ASSIGNED VOLUNTEERS PER ACTIVITY
$assignedMap = [];
try {
    $partSql = "SELECT ap.activity_id, ap.user_id, u.first_name, u.middle_name, u.last_name
                FROM activity_participants ap
                INNER JOIN users u ON ap.user_id = u.id
                WHERE ap.status != 'Cancelled'
                ORDER BY u.first_name ASC, u.last_name ASC";
    $partRes = $conn->query($partSql);
    if ($partRes) {
        while ($pRow = $partRes->fetch_assoc()) {
            $aid = (int)$pRow['activity_id'];
            $uid = (int)$pRow['user_id'];
            $vName = trim(implode(' ', array_filter([
                $pRow['first_name'] ?? '',
                $pRow['middle_name'] ?? '',
                $pRow['last_name'] ?? ''
            ])));
            if (!isset($assignedMap[$aid])) {
                $assignedMap[$aid] = [
                    'ids'   => [],
                    'names' => []
                ];
            }
            $assignedMap[$aid]['ids'][] = $uid;
            $assignedMap[$aid]['names'][] = $vName !== '' ? $vName : "User #{$uid}";
        }
    }
} catch (Throwable $e) {
    $assignedMap = [];
}

// 6. FETCH ALL COMMUNITY ACTIVITIES FROM MYSQL
$activitiesList = [];
try {
    $actRes = $conn->query(
        "SELECT id, title, category, description, location, activity_date, start_time, status
         FROM activities
         ORDER BY activity_date DESC, id DESC"
    );
    if ($actRes) {
        while ($row = $actRes->fetch_assoc()) {
            $aid = (int)$row['id'];
            $rawStatus = trim($row['status'] ?? 'Planned');
            if ($rawStatus === 'Upcoming') {
                $rawStatus = 'Planned';
            }
            if (!in_array($rawStatus, ['Planned', 'Ongoing', 'Completed', 'Cancelled'], true)) {
                $rawStatus = 'Planned';
            }

            $rawTime = $row['start_time'] ?? '08:00:00';
            $timeInput = substr($rawTime, 0, 5);
            $timeDisplay = date('h:i A', strtotime($rawTime));

            $activitiesList[] = [
                'dbId'         => $aid,
                'displayId'    => 'BH-CA' . str_pad((string)$aid, 3, '0', STR_PAD_LEFT),
                'title'        => $row['title'] ?? 'Untitled Activity',
                'category'     => $row['category'] ?? 'Community Service',
                'date'         => $row['activity_date'] ?? date('Y-m-d'),
                'dateLabel'    => !empty($row['activity_date']) ? date('M d, Y', strtotime($row['activity_date'])) : '—',
                'time'         => $timeInput,
                'timeLabel'    => $timeDisplay,
                'location'     => $row['location'] ?? '',
                'description'  => $row['description'] ?? '',
                'volunteerIds' => $assignedMap[$aid]['ids'] ?? [],
                'volunteers'   => $assignedMap[$aid]['names'] ?? [],
                'status'       => $rawStatus
            ];
        }
    }
} catch (Throwable $e) {
    $activitiesList = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Community Activities and Assignments | Bayanihan Hub</title>
<link rel="stylesheet" href="community_activities.css">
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
    <p class="sidebar-description">
        Manage community assistance and volunteer coordination.
    </p>

    <div class="menu-heading">MAIN MENU</div>

    <nav class="menu" aria-label="Admin navigation">

        <a class="menu-item" href="../dashboard_profile/admindashboard.php">
            <span class="menu-icon">⌂</span>
            <span>Dashboard</span>
        </a>

        <a class="menu-item" href="user_management.php">
            <span class="menu-icon">♙</span>
            <span>User Management</span>
        </a>

        <a class="menu-item" href="assistance_requests.php">
            <span class="menu-icon">▤</span>
            <span>Assistance Requests</span>
        </a>

        <a class="menu-item active" href="community_activities.php">
            <span class="menu-icon">✚</span>
            <span>Community Activities and Assignments</span>
        </a>

        <a class="menu-item" href="qr_attendance.php">
            <span class="menu-icon">▦</span>
            <span>QR Code Attendance</span>
        </a>

        <a class="menu-item" href="attendance_records.php">
            <span class="menu-icon">▧</span>
            <span>Attendance Records</span>
        </a>

        <a class="menu-item" href="notifications_email.php">
            <span class="menu-icon">✉</span>
            <span>Notifications and Email</span>
        </a>

        <a class="menu-item" href="reports.php">
            <span class="menu-icon">▥</span>
            <span>Reports and Records</span>
        </a>

        <a class="menu-item" href="../dashboard_profile/admin_profile.php">
            <span class="menu-icon">⚙</span>
            <span>My Profile</span>
        </a>

        <a class="menu-item" href="../dashboard_profile/admin_logs.php">
            <span class="menu-icon">◷</span>
            <span>My Activity Logs</span>
        </a>

        <a class="menu-item logout-item" href="../dashboard_profile/admin_logout.php">
            <span class="menu-icon">↪</span>
            <span>Logout</span>
        </a>

    </nav>
</aside>

<main class="content">

    <div class="page-heading">
        <div>
            <h2>Community Activities and Assignments</h2>
            <p>
                Create community activities, set schedules and locations,
                assign volunteers, and manage community tasks.
            </p>
        </div>

        <button class="btn" type="button" onclick="openAddModal()">
            + Create Activity
        </button>
    </div>

    <?php if ($flashMessage !== ''): ?>
        <div style="padding:12px 16px; border-radius:8px; margin-bottom:16px; <?php echo $flashType === 'success'
            ? 'background:#e8f6ee; border-left:4px solid #2e7d32; color:#1b5e20;'
            : 'background:#fdecea; border-left:4px solid #c62828; color:#b71c1c;'; ?>">
            <?php echo htmlspecialchars($flashMessage); ?>
        </div>
    <?php endif; ?>

    <section class="stats">

        <article class="stat-card">
            <div class="stat-icon">▦</div>
            <div class="stat-info">
                <h3>Total Activities</h3>
                <div class="stat-number" id="totalActivities">0</div>
            </div>
        </article>

        <article class="stat-card">
            <div class="stat-icon">◷</div>
            <div class="stat-info">
                <h3>Planned Activities</h3>
                <div class="stat-number" id="plannedActivities">0</div>
            </div>
        </article>

        <article class="stat-card">
            <div class="stat-icon">↻</div>
            <div class="stat-info">
                <h3>Ongoing Activities</h3>
                <div class="stat-number" id="ongoingActivities">0</div>
            </div>
        </article>

        <article class="stat-card">
            <div class="stat-icon">✓</div>
            <div class="stat-info">
                <h3>Completed Activities</h3>
                <div class="stat-number" id="completedActivities">0</div>
            </div>
        </article>

    </section>

    <section class="panel">

        <div class="panel-top">
            <div>
                <h3>Community Activities</h3>
                <p class="panel-description">
                    View and manage scheduled activities and volunteer assignments.
                </p>
            </div>
        </div>

        <div class="toolbar">

            <div class="search-wrap">
                <span class="search-icon">⌕</span>
                <input
                    type="search"
                    id="searchInput"
                    placeholder="Search activity, location, or volunteer..."
                    oninput="renderActivities()"
                >
            </div>

            <select id="statusFilter" onchange="renderActivities()" aria-label="Filter by activity status">
                <option value="">All Statuses</option>
                <option value="Planned">Planned</option>
                <option value="Ongoing">Ongoing</option>
                <option value="Completed">Completed</option>
                <option value="Cancelled">Cancelled</option>
            </select>

        </div>

        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Activity</th>
                        <th>Schedule</th>
                        <th>Location</th>
                        <th>Assigned Volunteers</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody id="activityTableBody"></tbody>
            </table>

            <div class="empty-state" id="emptyState" hidden>
                No activities found. Click "+ Create Activity" or change your search filters.
            </div>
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

<!-- ADD / EDIT ACTIVITY MODAL -->
<div class="modal-backdrop" id="activityFormModal" role="dialog" aria-modal="true" aria-labelledby="formModalTitle">
    <div class="modal">

        <div class="modal-header">
            <h3 id="formModalTitle">Create New Activity</h3>
            <button class="close-btn" type="button" onclick="closeFormModal()" aria-label="Close">
                &times;
            </button>
        </div>

        <form id="activityForm" method="POST" action="community_activities.php">
            <input type="hidden" name="form_action" id="formAction" value="create_activity">
            <input type="hidden" name="activity_id" id="editActivityId" value="">

            <div class="form-grid">

                <div class="form-group full">
                    <label for="activityTitle">Activity Name *</label>
                    <input
                        type="text"
                        id="activityTitle"
                        name="title"
                        placeholder="Enter activity name"
                        required
                        maxlength="150"
                    >
                </div>

                <div class="form-group">
                    <label for="activityDate">Activity Date *</label>
                    <input type="date" id="activityDate" name="activity_date" required>
                </div>

                <div class="form-group">
                    <label for="activityTime">Activity Time *</label>
                    <input type="time" id="activityTime" name="start_time" required>
                </div>

                <div class="form-group full">
                    <label for="activityLocation">Location *</label>
                    <input
                        type="text"
                        id="activityLocation"
                        name="location"
                        placeholder="Enter activity location"
                        required
                        maxlength="255"
                    >
                </div>

                <div class="form-group full">
                    <label for="activityDescription">Activity Description *</label>
                    <textarea
                        id="activityDescription"
                        name="description"
                        placeholder="Describe the purpose and details of the activity"
                        required
                    ></textarea>
                </div>

                <div class="form-group full">
                    <label for="volunteerSelect">Assign Volunteers</label>
                    <select id="volunteerSelect" name="volunteer_ids[]" multiple>
                        <?php if (empty($availableVolunteers)): ?>
                            <option value="" disabled>No active volunteers or residents registered yet</option>
                        <?php else: ?>
                            <?php foreach ($availableVolunteers as $vol): ?>
                                <option value="<?php echo (int)$vol['id']; ?>">
                                    <?php
                                        $label = $vol['name'] . ' (' . $vol['accountType'] . ')';
                                        if ($vol['skills'] !== '') {
                                            $label .= ' — ' . $vol['skills'];
                                        }
                                        echo htmlspecialchars($label);
                                    ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                    <span class="help-text">
                        Hold Ctrl (Windows) or Command (Mac) to select multiple volunteers.
                        On mobile, tap the names you want to select.
                    </span>
                </div>

                <div class="form-group">
                    <label for="activityCategory">Category</label>
                    <select id="activityCategory" name="category">
                        <option value="Community Service">Community Service</option>
                        <option value="Clean-Up & Environment">Clean-Up &amp; Environment</option>
                        <option value="Relief & Feeding Program">Relief &amp; Feeding Program</option>
                        <option value="Health & Medical Mission">Health &amp; Medical Mission</option>
                        <option value="Disaster Response">Disaster Response</option>
                        <option value="Education & Youth">Education &amp; Youth</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="activityStatus">Activity Status</label>
                    <select id="activityStatus" name="status">
                        <option value="Planned">Planned</option>
                        <option value="Ongoing">Ongoing</option>
                        <option value="Completed">Completed</option>
                        <option value="Cancelled">Cancelled</option>
                    </select>
                </div>

            </div>

            <div class="form-actions">
                <button class="btn btn-light" type="button" onclick="closeFormModal()">
                    Cancel
                </button>

                <button class="btn" type="submit">
                    Save Activity
                </button>
            </div>

        </form>
    </div>
</div>

<!-- VIEW ACTIVITY MODAL -->
<div class="modal-backdrop" id="activityDetailsModal" role="dialog" aria-modal="true" aria-labelledby="detailsTitle">
    <div class="modal">

        <div class="modal-header">
            <h3 id="detailsTitle">Activity Details</h3>
            <button class="close-btn" type="button" onclick="closeDetailsModal()" aria-label="Close">
                &times;
            </button>
        </div>

        <div class="detail-grid">

            <div class="detail-item">
                <span class="detail-label">Activity ID</span>
                <div class="detail-value" id="detailId"></div>
            </div>

            <div class="detail-item">
                <span class="detail-label">Activity Status</span>
                <div class="detail-value" id="detailStatus"></div>
            </div>

            <div class="detail-item full">
                <span class="detail-label">Activity Name</span>
                <div class="detail-value" id="detailTitle"></div>
            </div>

            <div class="detail-item">
                <span class="detail-label">Date</span>
                <div class="detail-value" id="detailDate"></div>
            </div>

            <div class="detail-item">
                <span class="detail-label">Time</span>
                <div class="detail-value" id="detailTime"></div>
            </div>

            <div class="detail-item full">
                <span class="detail-label">Location</span>
                <div class="detail-value" id="detailLocation"></div>
            </div>

            <div class="detail-item full">
                <span class="detail-label">Description</span>
                <div class="detail-value" id="detailDescription"></div>
            </div>

            <div class="detail-item full">
                <span class="detail-label">Assigned Volunteers</span>
                <div class="detail-value" id="detailVolunteers"></div>
            </div>

        </div>

        <div class="form-actions">
            <button class="btn btn-light" type="button" onclick="closeDetailsModal()">
                Close
            </button>

            <button class="btn btn-blue" type="button" onclick="editSelectedActivity()">
                Edit Activity
            </button>

            <button class="btn btn-danger" type="button" onclick="deleteSelectedActivity()">
                Delete Activity
            </button>
        </div>

    </div>
</div>

<!-- HIDDEN DELETE FORM -->
<form id="deleteActivityForm" method="POST" action="community_activities.php" style="display:none;">
    <input type="hidden" name="form_action" value="delete_activity">
    <input type="hidden" name="activity_id" id="deleteActivityId" value="">
</form>

<script>
window.SERVER_ACTIVITIES = <?php echo json_encode($activitiesList, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="community_activities.js"></script>

</body>
</html>