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

// 2. ENSURE assistance_requests.status ENUM SUPPORTS 'In Progress'
try {
    $colStatus = $conn->query("SHOW COLUMNS FROM assistance_requests LIKE 'status'");
    if ($colStatus && $rowCol = $colStatus->fetch_assoc()) {
        if (strpos($rowCol['Type'], "'In Progress'") === false) {
            $conn->query(
                "ALTER TABLE assistance_requests 
                 MODIFY COLUMN status ENUM('Pending', 'Under Review', 'In Progress', 'Approved', 'Completed', 'Rejected') NOT NULL DEFAULT 'Pending'"
            );
        }
    }
} catch (Throwable $e) {
    // Continue safely if schema is already compatible
}

// 3. HANDLE REQUEST STATUS & REMARKS UPDATE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'update_request') {
    $requestId = (int)($_POST['request_id'] ?? 0);
    $newStatus = trim($_POST['status'] ?? 'Pending');
    $adminNote = trim($_POST['admin_remarks'] ?? '');

    $allowedStatuses = ['Pending', 'Under Review', 'In Progress', 'Approved', 'Rejected', 'Completed'];
    if (!in_array($newStatus, $allowedStatuses, true)) {
        $newStatus = 'Pending';
    }

    if ($requestId <= 0) {
        $flashMessage = 'Invalid assistance request selected.';
        $flashType = 'error';
    } else {
        try {
            // Fetch request owner & type before updating so we can notify and log accurately
            $infoSql = "SELECT ar.user_id, ar.reference_code, ar.request_type, u.first_name, u.last_name
                        FROM assistance_requests ar
                        LEFT JOIN users u ON ar.user_id = u.id
                        WHERE ar.id = ? LIMIT 1";
            $infoStmt = $conn->prepare($infoSql);
            $residentId = 0;
            $reqType = 'Assistance Request';
            $residentName = 'Resident';
            $refCode = '';

            if ($infoStmt) {
                $infoStmt->bind_param("i", $requestId);
                $infoStmt->execute();
                if ($infoRow = $infoStmt->get_result()->fetch_assoc()) {
                    $residentId = (int)$infoRow['user_id'];
                    $refCode = trim((string)($infoRow['reference_code'] ?? ''));
                    $reqType = $infoRow['request_type'] ?? 'Assistance Request';
                    $fullName = trim(($infoRow['first_name'] ?? '') . ' ' . ($infoRow['last_name'] ?? ''));
                    if ($fullName !== '') {
                        $residentName = $fullName;
                    }
                }
                $infoStmt->close();
            }

            $updStmt = $conn->prepare("UPDATE assistance_requests SET status = ?, admin_notes = ? WHERE id = ?");
            $updStmt->bind_param("ssi", $newStatus, $adminNote, $requestId);

            if ($updStmt->execute()) {
                $updStmt->close();
                $displayReqId = $refCode !== '' ? $refCode : 'BH-AR' . str_pad((string)$requestId, 3, '0', STR_PAD_LEFT);
                $emailed = 0;

                // Notify the resident in-app AND via email about their assistance request update
                if ($residentId > 0) {
                    try {
                        $notifTitle = "Assistance Request Update ({$displayReqId}): {$newStatus}";
                        $notifMsg = "Your {$reqType} request ({$displayReqId}) status is now \"{$newStatus}\".";
                        if ($adminNote !== '') {
                            $notifMsg .= "\n\nAdministrator Remarks: {$adminNote}";
                        }

                        // Save in-app notification to MySQL
                        $notifStmt = $conn->prepare("INSERT INTO notifications (user_id, title, notification_type, delivery_method, message, is_read, created_at) VALUES (?, ?, 'Assistance Request Decision', 'Both', ?, 0, NOW())");
                        if ($notifStmt) {
                            $notifStmt->bind_param("iss", $residentId, $notifTitle, $notifMsg);
                            $notifStmt->execute();
                            $notifStmt->close();
                        }

                        // Send email copy via PHPMailer
                        $emailed = sendBulkNotificationEmails(
                            $conn,
                            [$residentId],
                            'Assistance Request Decision',
                            $notifTitle,
                            $notifMsg
                        );
                    } catch (Throwable $e) {
                        // Ignore if notifications table or SMTP fails
                    }
                }

                // Log administrator action
                recordAssistanceAdminLog(
                    $conn,
                    $currentAdminId,
                    'Updated assistance request status',
                    "Updated {$displayReqId} ({$reqType} for {$residentName}) to {$newStatus}"
                );

                header("Location: assistance_requests.php?msg=updated&id=" . urlencode($displayReqId) . "&emailed=" . $emailed);
                exit;
            } else {
                $flashMessage = 'Unable to update assistance request right now.';
                $flashType = 'error';
                $updStmt->close();
            }
        } catch (Throwable $e) {
            $flashMessage = 'Database error while updating request. Ensure the assistance_requests table exists.';
            $flashType = 'error';
        }
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'updated') {
    $updatedIdLabel = trim($_GET['id'] ?? 'Request');
    $emailedFlag = (int)($_GET['emailed'] ?? 0);
    $flashMessage = $emailedFlag > 0
        ? "Assistance request ({$updatedIdLabel}) has been updated and the resident was notified in-app and via email!"
        : "Assistance request ({$updatedIdLabel}) has been updated and the resident was notified.";
    $flashType = 'success';
}

// 4. FETCH LIVE ASSISTANCE REQUESTS FROM MYSQL
$requestsList = [];
try {
    $sql = "SELECT ar.id, ar.reference_code, ar.user_id, ar.request_type, ar.title, ar.urgency, ar.description,
                   ar.location AS request_address, ar.status, ar.admin_notes, ar.created_at,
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

            $requestsList[] = [
                'dbId'       => $reqId,
                'displayId'  => $displayId,
                'firstName'  => $row['first_name'] ?? 'Unknown',
                'middleName' => $row['middle_name'] ?? '',
                'lastName'   => $row['last_name'] ?? 'Resident',
                'phone'      => $row['phone'] ?? '',
                'email'      => $row['email'] ?? '',
                'address'    => $addressText,
                'type'       => $row['request_type'] ?? 'General Assistance',
                'urgency'    => $row['urgency'] ?? 'Normal',
                'date'       => $ts ? date('Y-m-d', $ts) : '',
                'dateLabel'  => $ts ? date('M d, Y', $ts) : '—',
                'reason'     => $row['description'] ?? '',
                'status'     => $statusRaw,
                'note'       => $row['admin_notes'] ?? ''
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
<link rel="stylesheet" href="assistance_requests.css">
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
                Review submitted assistance requests, approve or reject applications,
                and monitor their progress until completion.
            </p>
        </div>
    </div>

    <?php if ($flashMessage !== ''): ?>
        <div style="padding:12px 16px; border-radius:8px; margin-bottom:16px; <?php echo $flashType === 'success'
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
                <h3>Pending Requests</h3>
                <div class="stat-number" id="pendingRequests">0</div>
            </div>
        </article>

        <article class="stat-card">
            <div class="stat-icon">✓</div>
            <div class="stat-info">
                <h3>Approved Requests</h3>
                <div class="stat-number" id="approvedRequests">0</div>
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
                    View request details and manage the status of each application.
                </p>
            </div>
        </div>

        <div class="toolbar">

            <div class="search-wrap">
                <span class="search-icon">⌕</span>
                <input
                    type="search"
                    id="searchInput"
                    placeholder="Search request ID, name, or assistance type..."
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
                <option value="Rejected">Rejected</option>
                <option value="Completed">Completed</option>
            </select>

        </div>

        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Request ID</th>
                        <th>Applicant</th>
                        <th>Assistance Type</th>
                        <th>Date Submitted</th>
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

<!-- REQUEST DETAILS MODAL -->
<div class="modal-backdrop" id="requestModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">

    <div class="modal">

        <div class="modal-header">
            <h3 id="modalTitle">Request Details</h3>
            <button class="close-btn" type="button" onclick="closeModal()" aria-label="Close">
                &times;
            </button>
        </div>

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

        <form id="updateRequestForm" method="POST" action="assistance_requests.php" onsubmit="return confirmSaveProgress();">
            <input type="hidden" name="form_action" value="update_request">
            <input type="hidden" name="request_id" id="modalRequestDbId" value="">

            <div class="form-group">
                <label for="progressStatus">Update Request Status</label>
                <select id="progressStatus" name="status">
                    <option value="Pending">Pending</option>
                    <option value="Approved">Approved</option>
                    <option value="In Progress">In Progress</option>
                    <option value="Rejected">Rejected</option>
                    <option value="Completed">Completed</option>
                </select>
            </div>

            <div class="form-group">
                <label for="adminNote">Administrator's Note / Progress Update</label>
                <textarea
                    id="adminNote"
                    name="admin_remarks"
                    placeholder="Enter remarks or progress updates..."
                ></textarea>
            </div>

            <div class="form-actions">
                <button class="btn btn-light" type="button" onclick="closeModal()">
                    Close
                </button>

                <button class="btn" type="submit">
                    Save Update
                </button>
            </div>
        </form>

    </div>
</div>

<script>
    window.SERVER_REQUESTS = <?php echo json_encode($requestsList, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="assistance_requests.js"></script>

</body>
</html>