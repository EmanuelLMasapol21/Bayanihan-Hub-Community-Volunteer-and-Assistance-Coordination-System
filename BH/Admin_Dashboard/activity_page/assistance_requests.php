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

function recordAssistanceAdminLog($conn, $adminId, $action, $details) {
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

function sendInAppAndEmailAlert($conn, array $userIds, $notifType, $title, $message) {
    $cleanIds = array_values(array_unique(array_filter(array_map('intval', $userIds), fn($id) => $id > 0)));
    if (empty($cleanIds)) return 0;

    try {
        $notifStmt = $conn->prepare(
            "INSERT INTO notifications (user_id, title, notification_type, delivery_method, message, is_read, created_at)
             VALUES (?, ?, ?, 'Both', ?, 0, NOW())"
        );
        if ($notifStmt) {
            foreach ($cleanIds as $uid) {
                $notifStmt->bind_param("isss", $uid, $title, $notifType, $message);
                $notifStmt->execute();
            }
            $notifStmt->close();
        }
        return sendBulkNotificationEmails($conn, $cleanIds, $notifType, $title, $message);
    } catch (Throwable $e) {
        return 0;
    }
}

// 2. ENSURE assistance_requests SUPPORTS 'For Verification', MULTI-ASSIGNMENT & COMPLETION PROOF
try {
    $colStatus = $conn->query("SHOW COLUMNS FROM assistance_requests LIKE 'status'");
    if ($colStatus && $rowCol = $colStatus->fetch_assoc()) {
        if (strpos($rowCol['Type'], "'For Verification'") === false || strpos($rowCol['Type'], "'In Progress'") === false) {
            $conn->query(
                "ALTER TABLE assistance_requests
                 MODIFY COLUMN status ENUM('Pending', 'Under Review', 'Approved', 'In Progress', 'For Verification', 'Completed', 'Rejected') NOT NULL DEFAULT 'Pending'"
            );
        }
    }

    $requiredCols = [
        'assigned_user_ids' => "ALTER TABLE assistance_requests ADD COLUMN assigned_user_ids TEXT NULL AFTER admin_notes",
        'completion_flag'   => "ALTER TABLE assistance_requests ADD COLUMN completion_flag ENUM('Pending', 'Done') NOT NULL DEFAULT 'Pending' AFTER assigned_user_ids",
        'completion_proof'  => "ALTER TABLE assistance_requests ADD COLUMN completion_proof VARCHAR(255) NULL AFTER completion_flag",
        'completion_notes'  => "ALTER TABLE assistance_requests ADD COLUMN completion_notes TEXT NULL AFTER completion_proof",
        'completed_by'      => "ALTER TABLE assistance_requests ADD COLUMN completed_by INT NULL AFTER completion_notes",
        'completed_at'      => "ALTER TABLE assistance_requests ADD COLUMN completed_at DATETIME NULL AFTER completed_by"
    ];

    foreach ($requiredCols as $colName => $alterSql) {
        $checkCol = $conn->query("SHOW COLUMNS FROM assistance_requests LIKE '{$colName}'");
        if ($checkCol && $checkCol->num_rows === 0) {
            $conn->query($alterSql);
        }
    }
} catch (Throwable $e) {
    // Continue safely if schema is already compatible
}

// 3. FETCH ACTIVE COMMUNITY USERS FOR MULTI-USER ASSIGNMENT
$assignableUsersList = [];
$userNameMap = [];
$activeCommunityUserIds = [];
try {
    $uRes = $conn->query(
        "SELECT id, first_name, middle_name, last_name, skills, availability, role, account_type, status
         FROM users
         ORDER BY first_name ASC, last_name ASC"
    );
    if ($uRes) {
        while ($uRow = $uRes->fetch_assoc()) {
            $uid = (int)$uRow['id'];
            $fullName = trim(implode(' ', array_filter([
                $uRow['first_name'] ?? '',
                $uRow['middle_name'] ?? '',
                $uRow['last_name'] ?? ''
            ])));
            $userNameMap[$uid] = $fullName !== '' ? $fullName : "User #{$uid}";

            $isAdmin = (strtolower(trim((string)($uRow['role'] ?? ''))) === 'admin' || strtolower(trim((string)($uRow['account_type'] ?? ''))) === 'admin');
            $isActive = (strtolower(trim((string)($uRow['status'] ?? 'active'))) === 'active');

            if (!$isAdmin) {
                $activeCommunityUserIds[$uid] = true;
                if ($isActive) {
                    $assignableUsersList[] = [
                        'id'           => $uid,
                        'name'         => $userNameMap[$uid],
                        'skills'       => trim((string)($uRow['skills'] ?? '')),
                        'availability' => trim((string)($uRow['availability'] ?? 'Flexible'))
                    ];
                }
            }
        }
    }
} catch (Throwable $e) {
    $assignableUsersList = [];
}

// 4. HANDLE VIEW & EDIT REQUEST SUBMISSION (ASSIGNMENT, PROOF VERIFICATION & STATUS UPDATE)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'update_request') {
    $requestId = (int)($_POST['request_id'] ?? 0);
    $newStatus = trim($_POST['status'] ?? 'Pending');
    $adminNote = trim($_POST['admin_remarks'] ?? '');
    $rawAssigned = isset($_POST['assigned_users']) && is_array($_POST['assigned_users']) ? $_POST['assigned_users'] : [];

    $allowedStatuses = ['Pending', 'Approved', 'In Progress', 'For Verification', 'Completed', 'Rejected'];
    if (!in_array($newStatus, $allowedStatuses, true)) {
        $newStatus = 'Pending';
    }

    if ($requestId <= 0) {
        $flashMessage = 'Invalid assistance request selected.';
        $flashType = 'error';
    } else {
        try {
            $infoSql = "SELECT ar.user_id, ar.reference_code, ar.request_type, ar.title, ar.location,
                               ar.status AS prev_status, ar.admin_notes AS prev_notes,
                               ar.assigned_user_ids, ar.completion_flag, u.first_name, u.last_name
                        FROM assistance_requests ar
                        LEFT JOIN users u ON ar.user_id = u.id
                        WHERE ar.id = ? LIMIT 1";
            $infoStmt = $conn->prepare($infoSql);

            $residentId = 0;
            $reqType = 'Assistance Request';
            $reqTitle = '';
            $reqLocation = '';
            $residentName = 'Applicant';
            $refCode = '';
            $prevStatus = 'Pending';
            $prevNotes = '';
            $prevAssignedIds = [];
            $prevFlag = 'Pending';

            if ($infoStmt) {
                $infoStmt->bind_param("i", $requestId);
                $infoStmt->execute();
                if ($infoRow = $infoStmt->get_result()->fetch_assoc()) {
                    $residentId = (int)$infoRow['user_id'];
                    $refCode = trim((string)($infoRow['reference_code'] ?? ''));
                    $reqType = $infoRow['request_type'] ?? 'Assistance Request';
                    $reqTitle = trim((string)($infoRow['title'] ?? ''));
                    $reqLocation = trim((string)($infoRow['location'] ?? ''));
                    $prevStatus = trim((string)($infoRow['prev_status'] ?? 'Pending'));
                    $prevNotes = trim((string)($infoRow['prev_notes'] ?? ''));
                    $prevFlag = trim((string)($infoRow['completion_flag'] ?? 'Pending'));

                    $prevRaw = trim((string)($infoRow['assigned_user_ids'] ?? ''));
                    if ($prevRaw !== '') {
                        $prevAssignedIds = array_values(array_unique(array_filter(array_map('intval', explode(',', $prevRaw)), fn($id) => $id > 0)));
                    }

                    $fullName = trim(($infoRow['first_name'] ?? '') . ' ' . ($infoRow['last_name'] ?? ''));
                    if ($fullName !== '') {
                        $residentName = $fullName;
                    }
                }
                $infoStmt->close();
            }

            // Sanitize assigned user IDs: only active community users, never the applicant themselves
            $assignedIds = array_values(array_unique(array_filter(
                array_map('intval', $rawAssigned),
                fn($uid) => $uid > 0 && $uid !== $residentId && isset($activeCommunityUserIds[$uid])
            )));
            $assignedIdsCsv = !empty($assignedIds) ? implode(',', $assignedIds) : null;

            // Sync completion_flag with Admin review decision
            $newFlag = $prevFlag;
            if ($newStatus === 'Completed') {
                $newFlag = 'Done';
            } elseif (in_array($newStatus, ['Pending', 'Approved', 'In Progress'], true)) {
                $newFlag = 'Pending';
            }

            $updStmt = $conn->prepare(
                "UPDATE assistance_requests
                 SET status = ?, admin_notes = ?, assigned_user_ids = ?, completion_flag = ?
                 WHERE id = ?"
            );
            $updStmt->bind_param("ssssi", $newStatus, $adminNote, $assignedIdsCsv, $newFlag, $requestId);

            if ($updStmt->execute()) {
                $updStmt->close();
                $displayReqId = $refCode !== '' ? $refCode : 'BH-AR' . str_pad((string)$requestId, 3, '0', STR_PAD_LEFT);
                $emailed = 0;

                // 1. Notify the applicant (community user) about status/assignment updates
                if ($residentId > 0 && isset($activeCommunityUserIds[$residentId])) {
                    $notifTitle = "Assistance Request Update ({$displayReqId}): {$newStatus}";
                    $notifMsg = "Your {$reqType} request ({$displayReqId}) status is now \"{$newStatus}\".";
                    if (!empty($assignedIds)) {
                        $assignedNamesStr = implode(', ', array_map(fn($id) => $userNameMap[$id], $assignedIds));
                        $notifMsg .= "\nAssigned Responders: {$assignedNamesStr}";
                    }
                    if ($adminNote !== '') {
                        $notifMsg .= "\n\nAdministrator Remarks: {$adminNote}";
                    }

                    $emailed += sendInAppAndEmailAlert(
                        $conn,
                        [$residentId],
                        'Assistance Request Update',
                        $notifTitle,
                        $notifMsg
                    );
                }

                // 2. Notify newly assigned community users so they can act on the request
                $newlyAssignedIds = array_values(array_diff($assignedIds, $prevAssignedIds));
                if (!empty($newlyAssignedIds)) {
                    $assignTitle = "New Assistance Assignment ({$displayReqId})";
                    $assignMsg = "You have been assigned by an administrator to assist with {$reqType} ({$displayReqId}) for {$residentName}.";
                    if ($reqTitle !== '') {
                        $assignMsg .= "\nSubject: {$reqTitle}";
                    }
                    if ($reqLocation !== '') {
                        $assignMsg .= "\nLocation: {$reqLocation}";
                    }
                    if ($adminNote !== '') {
                        $assignMsg .= "\nInstructions: {$adminNote}";
                    }
                    $assignMsg .= "\n\nOnce completed, please submit your completion proof in your User Dashboard for administrator verification.";

                    $emailed += sendInAppAndEmailAlert(
                        $conn,
                        $newlyAssignedIds,
                        'Activity Assignment',
                        $assignTitle,
                        $assignMsg
                    );
                }

                // 3. Notify already-assigned responders if status or remarks changed
                $existingAssignedIds = array_values(array_intersect($assignedIds, $prevAssignedIds));
                if (!empty($existingAssignedIds) && ($newStatus !== $prevStatus || $adminNote !== $prevNotes)) {
                    $responderUpdateTitle = "Assigned Request Updated ({$displayReqId}): {$newStatus}";
                    $responderUpdateMsg = "An assistance request you are assigned to ({$displayReqId} - {$reqType} for {$residentName}) was updated to \"{$newStatus}\".";
                    if ($adminNote !== '') {
                        $responderUpdateMsg .= "\nAdministrator Remarks: {$adminNote}";
                    }

                    $emailed += sendInAppAndEmailAlert(
                        $conn,
                        $existingAssignedIds,
                        'Assistance Request Update',
                        $responderUpdateTitle,
                        $responderUpdateMsg
                    );
                }

                // 4. Log administrator action
                $assignedSummary = !empty($assignedIds)
                    ? ' | Assigned: ' . implode(', ', array_map(fn($id) => $userNameMap[$id], $assignedIds))
                    : '';
                recordAssistanceAdminLog(
                    $conn,
                    $currentAdminId,
                    'Updated assistance request',
                    "Updated {$displayReqId} ({$reqType} for {$residentName}) to {$newStatus}{$assignedSummary}"
                );

                header("Location: assistance_requests.php?msg=updated&id=" . urlencode($displayReqId) . "&emailed=" . $emailed);
                exit;
            } else {
                $flashMessage = 'Unable to update assistance request right now.';
                $flashType = 'error';
                $updStmt->close();
            }
        } catch (Throwable $e) {
            $flashMessage = 'Database error while updating request. Please try again.';
            $flashType = 'error';
        }
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'updated') {
    $updatedIdLabel = trim($_GET['id'] ?? 'Request');
    $emailedFlag = (int)($_GET['emailed'] ?? 0);
    $flashMessage = $emailedFlag > 0
        ? "Assistance request ({$updatedIdLabel}) updated and notifications/emails were sent!"
        : "Assistance request ({$updatedIdLabel}) has been updated.";
    $flashType = 'success';
}

// 5. FETCH LIVE ASSISTANCE REQUESTS FROM MYSQL
$requestsList = [];
try {
    $sql = "SELECT ar.id, ar.reference_code, ar.user_id, ar.request_type, ar.title, ar.urgency, ar.description,
                   ar.location AS request_address, ar.status, ar.admin_notes,
                   ar.assigned_user_ids, ar.completion_flag, ar.completion_proof, ar.completion_notes,
                   ar.completed_by, ar.completed_at, ar.created_at,
                   u.first_name, u.middle_name, u.last_name, u.phone, u.email, u.address AS user_address
            FROM assistance_requests ar
            LEFT JOIN users u ON ar.user_id = u.id
            ORDER BY ar.created_at DESC, ar.id DESC";
    $res = $conn->query($sql);

    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $reqId = (int)$row['id'];
            $statusRaw = trim($row['status'] ?? 'Pending');
            if ($statusRaw === 'Under Review') {
                $statusRaw = 'In Progress';
            }

            $addressText = trim((string)($row['request_address'] ?? ''));
            if ($addressText === '') {
                $addressText = trim((string)($row['user_address'] ?? ''));
            }

            $createdAt = $row['created_at'] ?? '';
            $ts = $createdAt !== '' ? strtotime($createdAt) : false;

            $displayId = !empty($row['reference_code'])
                ? $row['reference_code']
                : 'BH-AR' . str_pad((string)$reqId, 3, '0', STR_PAD_LEFT);

            // Parse assigned user IDs & resolve display names
            $assignedIds = [];
            $assignedNames = [];
            $rawCsv = trim((string)($row['assigned_user_ids'] ?? ''));
            if ($rawCsv !== '') {
                foreach (explode(',', $rawCsv) as $idPart) {
                    $uid = (int)trim($idPart);
                    if ($uid > 0 && isset($userNameMap[$uid])) {
                        $assignedIds[] = $uid;
                        $assignedNames[] = $userNameMap[$uid];
                    }
                }
            }

            $completedById = (int)($row['completed_by'] ?? 0);
            $completedAtRaw = $row['completed_at'] ?? '';
            $completedTs = $completedAtRaw !== '' ? strtotime($completedAtRaw) : false;

            $requestsList[] = [
                'dbId'              => $reqId,
                'userId'            => (int)$row['user_id'],
                'displayId'         => $displayId,
                'firstName'         => $row['first_name'] ?? 'Unknown',
                'middleName'        => $row['middle_name'] ?? '',
                'lastName'          => $row['last_name'] ?? 'Applicant',
                'phone'             => $row['phone'] ?? '',
                'email'             => $row['email'] ?? '',
                'address'           => $addressText,
                'type'              => $row['request_type'] ?? 'General Assistance',
                'urgency'           => $row['urgency'] ?? 'Normal',
                'date'              => $ts ? date('Y-m-d', $ts) : '',
                'dateLabel'         => $ts ? date('M d, Y', $ts) : '—',
                'reason'            => $row['description'] ?? '',
                'status'            => $statusRaw,
                'note'              => $row['admin_notes'] ?? '',
                'assignedUserIds'   => $assignedIds,
                'assignedUserNames' => $assignedNames,
                'completionFlag'    => $row['completion_flag'] ?? 'Pending',
                'completionProof'   => $row['completion_proof'] ?? '',
                'completionNotes'   => $row['completion_notes'] ?? '',
                'completedByName'   => $completedById > 0 ? ($userNameMap[$completedById] ?? "User #{$completedById}") : '',
                'completedAtLabel'  => $completedTs ? date('M d, Y h:i A', $completedTs) : ''
            ];
        }
    }
} catch (Throwable $e) {
    $requestsList = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Assistance Requests | Bayanihan Hub</title>
<link rel="stylesheet" href="assistance_requests.css?v=2">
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

        <a class="menu-item active" href="assistance_requests.php">
            <span class="menu-icon">▤</span>
            <span>Assistance Requests</span>
        </a>

        <a class="menu-item" href="community_activities.php">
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
            <h2>Assistance Requests</h2>
            <p>
                Review submitted assistance requests, assign community responders,
                and verify completion proofs before marking requests done.
            </p>
        </div>
    </div>

    <?php if ($flashMessage !== ''): ?>
        <div role="alert" style="padding:12px 16px; border-radius:8px; margin-bottom:16px; <?php echo $flashType === 'success'
            ? 'background:#e8f6ee; border-left:4px solid #2e7d32; color:#1b5e20;'
            : 'background:#fdecea; border-left:4px solid #c62828; color:#b71c1c;'; ?>">
            <?php echo htmlspecialchars($flashMessage); ?>
        </div>
    <?php endif; ?>

    <section class="stats" aria-label="Request statistics">

        <article class="stat-card">
            <div class="stat-icon">▤</div>
            <div class="stat-info">
                <h3>Total Requests</h3>
                <div class="stat-number" id="totalRequests">0</div>
            </div>
        </article>

        <article class="stat-card">
            <div class="stat-icon">◷</div>
            <div class="stat-info">
                <h3>Pending / Active</h3>
                <div class="stat-number" id="pendingRequests">0</div>
            </div>
        </article>

        <article class="stat-card">
            <div class="stat-icon">⚑</div>
            <div class="stat-info">
                <h3>For Proof Verification</h3>
                <div class="stat-number" id="verificationRequests">0</div>
            </div>
        </article>

        <article class="stat-card">
            <div class="stat-icon">★</div>
            <div class="stat-info">
                <h3>Completed Requests</h3>
                <div class="stat-number" id="completedRequests">0</div>
            </div>
        </article>

    </section>

    <section class="panel">

        <div class="panel-top">
            <div>
                <h3>Submitted Assistance Requests</h3>
                <p class="panel-description">
                    Click <strong>View &amp; Edit</strong> to inspect request details, assign multiple users, and review completion proof.
                </p>
            </div>
        </div>

        <div class="toolbar">

            <div class="search-wrap">
                <span class="search-icon">⌕</span>
                <input
                    type="search"
                    id="searchInput"
                    placeholder="Search request ID, applicant, assigned user, or type..."
                    oninput="renderRequests()"
                >
            </div>

            <select id="typeFilter" onchange="renderRequests()" aria-label="Filter by assistance type">
                <option value="">All Assistance Types</option>
                <option value="Food Assistance">Food Assistance</option>
                <option value="Medical Assistance">Medical Assistance</option>
                <option value="Financial Assistance">Financial Assistance</option>
                <option value="Educational Assistance">Educational Assistance</option>
                <option value="Emergency Assistance">Emergency Assistance</option>
                <option value="Community Support">Community Support</option>
            </select>

            <select id="statusFilter" onchange="renderRequests()" aria-label="Filter by status">
                <option value="">All Statuses</option>
                <option value="Pending">Pending</option>
                <option value="Approved">Approved</option>
                <option value="In Progress">In Progress</option>
                <option value="For Verification">For Verification (Proof Submitted)</option>
                <option value="Completed">Completed</option>
                <option value="Rejected">Rejected</option>
            </select>

        </div>

        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Request ID</th>
                        <th>Applicant</th>
                        <th>Assistance Type</th>
                        <th>Assigned Users</th>
                        <th>Completion Flag</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody id="requestTableBody"></tbody>
            </table>

            <div class="empty-state" id="emptyState" hidden>
                No assistance requests found. Try changing your search or filters.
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

<!-- COMBINED VIEW & EDIT REQUEST MODAL -->
<div class="modal-backdrop" id="requestModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">

    <div class="modal">

        <div class="modal-header">
            <h3 id="modalTitle">View &amp; Edit Assistance Request</h3>
            <button class="close-btn" type="button" onclick="closeModal()" aria-label="Close">
                &times;
            </button>
        </div>

        <!-- READ-ONLY REQUEST DETAILS -->
        <div class="detail-grid">

            <div class="detail-item">
                <span class="detail-label">Request ID</span>
                <div class="detail-value" id="detailId"></div>
            </div>

            <div class="detail-item">
                <span class="detail-label">Date Submitted</span>
                <div class="detail-value" id="detailDate"></div>
            </div>

            <div class="detail-item">
                <span class="detail-label">Applicant Name</span>
                <div class="detail-value" id="detailName"></div>
            </div>

            <div class="detail-item">
                <span class="detail-label">Contact Number</span>
                <div class="detail-value" id="detailPhone"></div>
            </div>

            <div class="detail-item">
                <span class="detail-label">Email Address</span>
                <div class="detail-value" id="detailEmail"></div>
            </div>

            <div class="detail-item">
                <span class="detail-label">Assistance Type</span>
                <div class="detail-value" id="detailType"></div>
            </div>

            <div class="detail-item">
                <span class="detail-label">Current Status</span>
                <div class="detail-value" id="detailStatus"></div>
            </div>

            <div class="detail-item">
                <span class="detail-label">Urgency Level</span>
                <div class="detail-value" id="detailUrgency"></div>
            </div>

            <div class="detail-item full">
                <span class="detail-label">Home Address</span>
                <div class="detail-value" id="detailAddress"></div>
            </div>

            <div class="detail-item full">
                <span class="detail-label">Reason for Request</span>
                <div class="detail-value" id="detailReason"></div>
            </div>

        </div>

        <!-- COMPLETION FLAG & USER PROOF REVIEW BOX -->
        <div class="proof-box" id="proofReviewSection">
            <div class="proof-header">
                <strong>Completion Flag &amp; Submitted Proof</strong>
                <span class="pill" id="detailCompletionFlag">Still Pending</span>
            </div>
            <p class="proof-meta" id="detailSubmittedBy">No completion proof submitted yet by assigned user.</p>
            <div class="proof-notes" id="detailCompletionNotes" hidden></div>
            <div class="proof-media" id="detailProofPreview" hidden></div>
        </div>

        <!-- ADMIN EDIT FORM: ASSIGN MULTIPLE USERS, REVIEW PROOF & UPDATE STATUS -->
        <form id="updateRequestForm" method="POST" action="assistance_requests.php" onsubmit="return confirmSaveProgress();">
            <input type="hidden" name="form_action" value="update_request">
            <input type="hidden" name="request_id" id="modalRequestDbId" value="">

            <div class="form-group">
                <label for="userAssignSearch">Assign Community Users (Multiple Allowed)</label>
                <input
                    type="search"
                    id="userAssignSearch"
                    placeholder="Filter active users by name or skills..."
                    oninput="filterAssignableUsers()"
                >
                <div class="assign-checklist" id="assignableUsersList" role="group" aria-label="Select users to assign"></div>
                <small class="field-hint" id="assignedCountHint">0 users selected</small>
            </div>

            <div class="form-group">
                <label for="progressStatus">Request Status &amp; Completion Verification</label>
                <select id="progressStatus" name="status">
                    <option value="Pending">Pending (Awaiting Review)</option>
                    <option value="Approved">Approved (Ready for Assignment)</option>
                    <option value="In Progress">In Progress (Still Pending Completion)</option>
                    <option value="For Verification">For Verification (Proof Under Review)</option>
                    <option value="Completed">Completed (Verified Done)</option>
                    <option value="Rejected">Rejected</option>
                </select>
            </div>

            <div class="form-group">
                <label for="adminNote">Administrator's Note / Verification Remarks</label>
                <textarea
                    id="adminNote"
                    name="admin_remarks"
                    placeholder="Enter assignment instructions, verification feedback, or progress updates..."
                ></textarea>
            </div>

            <div class="form-actions">
                <button class="btn btn-light" type="button" onclick="closeModal()">
                    Close
                </button>

                <button class="btn" type="submit">
                    Save Changes
                </button>
            </div>
        </form>

    </div>
</div>

<script>
    window.SERVER_REQUESTS = <?php echo json_encode($requestsList, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    window.ASSIGNABLE_USERS = <?php echo json_encode($assignableUsersList, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="assistance_requests.js?v=2"></script>

</body>
</html>