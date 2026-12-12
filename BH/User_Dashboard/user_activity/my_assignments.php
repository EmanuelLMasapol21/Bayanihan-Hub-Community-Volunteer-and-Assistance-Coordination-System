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

// 2. FETCH LATEST USER PROFILE DETAILS FOR HEADER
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
$userInitial = strtoupper(substr(trim($userName), 0, 1)) ?: 'U';

function recordAssignmentUserLog($conn, $userId, $action, $details) {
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

function isAssignmentSchedulePast($activityDate, $endTime) {
    if (empty($activityDate)) return false;
    $datePart = substr(trim((string)$activityDate), 0, 10);
    $timePart = !empty($endTime) ? trim((string)$endTime) : '23:59:59';
    $endTs = strtotime($datePart . ' ' . $timePart);
    return ($endTs !== false && $endTs < time());
}

// 3. HANDLE COMPLETION PROOF SUBMISSION FOR ASSIGNED ASSISTANCE REQUESTS
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'submit_request_proof') {
    $reqId = (int)($_POST['request_id'] ?? 0);
    $proofNote = trim((string)($_POST['proof_note'] ?? ''));

    if ($reqId <= 0 || $proofNote === '') {
        header("Location: my_assignments.php?err=" . urlencode("Please enter your completion summary before submitting for verification."));
        exit;
    }

    try {
        $chkStmt = $conn->prepare(
            "SELECT id, reference_code, request_type, status, admin_notes
             FROM assistance_requests
             WHERE id = ? AND FIND_IN_SET(?, REPLACE(IFNULL(assigned_user_ids, ''), ' ', '')) > 0
             LIMIT 1"
        );
        $chkStmt->bind_param("ii", $reqId, $userId);
        $chkStmt->execute();
        $reqRow = $chkStmt->get_result()->fetch_assoc();
        $chkStmt->close();

        if (!$reqRow) {
            header("Location: my_assignments.php?err=" . urlencode("Assigned assistance request not found."));
            exit;
        }

        $refCode = !empty($reqRow['reference_code'])
            ? $reqRow['reference_code']
            : 'BH-AR' . str_pad((string)$reqId, 3, '0', STR_PAD_LEFT);

        $timestamp = date('M d, Y g:i A');
        $proofEntry = "[Completion Proof by {$userName} - {$timestamp}]: {$proofNote}";
        $existingNotes = trim((string)($reqRow['admin_notes'] ?? ''));
        $updatedNotes = $existingNotes !== '' ? ($existingNotes . "\n\n" . $proofEntry) : $proofEntry;

        $updStmt = $conn->prepare("UPDATE assistance_requests SET status = 'For Verification', admin_notes = ? WHERE id = ?");
        $updStmt->bind_param("si", $updatedNotes, $reqId);
        $updStmt->execute();
        $updStmt->close();

        recordAssignmentUserLog(
            $conn,
            $userId,
            'Submitted assistance completion proof',
            "Submitted proof for {$refCode} ({$reqRow['request_type']})"
        );

        header("Location: my_assignments.php?done=1&ref=" . urlencode($refCode));
        exit;
    } catch (Throwable $e) {
        header("Location: my_assignments.php?err=" . urlencode("Unable to submit completion proof right now. Please try again."));
        exit;
    }
}

$noticeMessage = '';
$noticeIsError = false;
if (isset($_GET['done']) && $_GET['done'] === '1') {
    $ref = trim((string)($_GET['ref'] ?? 'the assigned request'));
    $noticeMessage = "Completion proof for {$ref} has been submitted! Status is now For Verification by the administrator.";
} elseif (isset($_GET['err']) && trim((string)$_GET['err']) !== '') {
    $noticeMessage = trim((string)$_GET['err']);
    $noticeIsError = true;
}

// Helper to map activity category to icon & role label
function getAssignmentMeta($category) {
    $cat = strtolower(trim((string)$category));
    if (strpos($cat, 'clean') !== false || strpos($cat, 'environment') !== false) {
        return ['icon' => '♧', 'role' => 'Environmental & Clean-Up Participant'];
    }
    if (strpos($cat, 'relief') !== false || strpos($cat, 'feeding') !== false || strpos($cat, 'food') !== false) {
        return ['icon' => '▤', 'role' => 'Relief & Distribution Participant'];
    }
    if (strpos($cat, 'health') !== false || strpos($cat, 'medical') !== false) {
        return ['icon' => '✚', 'role' => 'Health & Medical Support Participant'];
    }
    if (strpos($cat, 'disaster') !== false || strpos($cat, 'emergency') !== false) {
        return ['icon' => '⚑', 'role' => 'Emergency Response Participant'];
    }
    return ['icon' => '✓', 'role' => 'Community Service Participant'];
}

// 4. FETCH USER'S COMMUNITY ACTIVITY & ASSISTANCE ASSIGNMENTS FROM MYSQL
$assignments = [];
$totalAssignments = 0;
$upcomingTasks = 0;
$completedTasks = 0;

// 4A. Joined Community Activities
try {
    $sql = "SELECT ap.id AS assignment_id,
                   ap.status AS participant_status,
                   a.id AS activity_id,
                   a.title,
                   a.category,
                   a.description,
                   a.location,
                   a.activity_date,
                   a.start_time,
                   a.end_time,
                   a.qr_code_token,
                   a.status AS activity_status,
                   u.first_name AS creator_first,
                   u.last_name AS creator_last
            FROM activity_participants ap
            INNER JOIN activities a ON ap.activity_id = a.id
            LEFT JOIN users u ON a.created_by = u.id
            WHERE ap.user_id = ?
              AND ap.status != 'Cancelled'
              AND a.status != 'Cancelled'
            ORDER BY a.activity_date ASC, a.start_time ASC, ap.id DESC";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result();

        while ($row = $res->fetch_assoc()) {
            $assignId = (int)$row['assignment_id'];
            $actId = (int)$row['activity_id'];
            $partStatus = trim((string)($row['participant_status'] ?? 'Joined'));
            $actStatus = trim((string)($row['activity_status'] ?? 'Planned'));
            $isPast = isAssignmentSchedulePast($row['activity_date'] ?? '', $row['end_time'] ?? '');

            if ($partStatus === 'Completed' || $actStatus === 'Completed' || $isPast) {
                $filterKey = 'completed';
                $statusLabel = 'Completed';
                $statusCss = 'approved';
                $completedTasks++;
            } elseif ($actStatus === 'Ongoing') {
                $filterKey = 'in progress';
                $statusLabel = 'In Progress';
                $statusCss = 'review';
                $upcomingTasks++;
            } else {
                $filterKey = 'upcoming';
                $statusLabel = 'Upcoming';
                $statusCss = 'pending';
                $upcomingTasks++;
            }

            $totalAssignments++;

            $dateText = !empty($row['activity_date'])
                ? date('F j, Y', strtotime($row['activity_date']))
                : 'Schedule TBA';
            $startText = !empty($row['start_time'])
                ? date('g:i A', strtotime($row['start_time']))
                : '';
            $endText = !empty($row['end_time'])
                ? date('g:i A', strtotime($row['end_time']))
                : '';
            $timeRange = trim($startText . ($endText !== '' ? ' – ' . $endText : ''));
            $scheduleDisplay = $timeRange !== '' ? ($dateText . ' · ' . $timeRange) : $dateText;

            $meta = getAssignmentMeta($row['category'] ?? '');
            $qrCode = strtoupper(trim((string)($row['qr_code_token'] ?: ('BH-ACT-' . str_pad((string)$actId, 3, '0', STR_PAD_LEFT)))));

            $creatorName = trim(($row['creator_first'] ?? '') . ' ' . ($row['creator_last'] ?? ''));
            if ($creatorName === '' || strcasecmp($creatorName, 'ADMIN EMAIL') === 0) {
                $creatorName = 'Community Administrator';
            }

            $assignments[] = [
                'taskType'     => 'activity',
                'rawId'        => $assignId,
                'displayId'    => 'ASG-' . str_pad((string)$assignId, 3, '0', STR_PAD_LEFT),
                'qrCode'       => $qrCode,
                'title'        => $row['title'] ?? 'Community Activity',
                'category'     => $row['category'] ?? 'Community Service',
                'description'  => $row['description'] ?? 'Assist the community team during this scheduled activity.',
                'schedule'     => $scheduleDisplay,
                'location'     => $row['location'] ?? 'Barangay Hall',
                'assignedRole' => $meta['role'],
                'icon'         => $meta['icon'],
                'filterKey'    => $filterKey,
                'statusLabel'  => $statusLabel,
                'statusCss'    => $statusCss,
                'assignedBy'   => $creatorName,
                'canSubmitProof' => false
            ];
        }
        $stmt->close();
    }
} catch (Throwable $e) {
    // Keep partial list if query fails
}

// 4B. Assigned Community Assistance Requests (via assistance_requests.assigned_user_ids)
try {
    $reqSql = "SELECT ar.id, ar.reference_code, ar.request_type, ar.description, ar.urgency,
                      ar.location, ar.contact_number, ar.status, ar.created_at,
                      u.first_name AS req_first, u.last_name AS req_last
               FROM assistance_requests ar
               LEFT JOIN users u ON ar.user_id = u.id
               WHERE FIND_IN_SET(?, REPLACE(IFNULL(ar.assigned_user_ids, ''), ' ', '')) > 0
                 AND ar.status != 'Rejected'
               ORDER BY ar.created_at DESC, ar.id DESC";
    $reqStmt = $conn->prepare($reqSql);
    if ($reqStmt) {
        $reqStmt->bind_param("i", $userId);
        $reqStmt->execute();
        $reqRes = $reqStmt->get_result();

        while ($rRow = $reqRes->fetch_assoc()) {
            $reqId = (int)$rRow['id'];
            $rStatus = trim((string)($rRow['status'] ?? 'In Progress'));
            $refCode = !empty($rRow['reference_code'])
                ? $rRow['reference_code']
                : 'BH-AR' . str_pad((string)$reqId, 3, '0', STR_PAD_LEFT);

            if ($rStatus === 'Completed') {
                $filterKey = 'completed';
                $statusLabel = 'Completed';
                $statusCss = 'approved';
                $completedTasks++;
            } elseif ($rStatus === 'For Verification') {
                $filterKey = 'in progress';
                $statusLabel = 'For Verification';
                $statusCss = 'review';
                $upcomingTasks++;
            } else {
                $filterKey = 'in progress';
                $statusLabel = 'In Progress';
                $statusCss = 'review';
                $upcomingTasks++;
            }

            $totalAssignments++;

            $requesterName = trim(($rRow['req_first'] ?? '') . ' ' . ($rRow['req_last'] ?? ''));
            if ($requesterName === '') {
                $requesterName = 'Community Member';
            }

            $meta = getAssignmentMeta($rRow['request_type'] ?? '');
            $createdLabel = !empty($rRow['created_at'])
                ? 'Assigned Request (' . date('M d, Y', strtotime($rRow['created_at'])) . ')'
                : 'Active Assistance Response';

            $assignments[] = [
                'taskType'       => 'request',
                'rawId'          => $reqId,
                'displayId'      => $refCode,
                'qrCode'         => '',
                'title'          => ($rRow['request_type'] ?? 'Assistance Request') . ' — ' . $requesterName,
                'category'       => $rRow['request_type'] ?? 'Assistance Response',
                'description'    => $rRow['description'] ?? 'Provide community assistance for this approved request.',
                'schedule'       => $createdLabel . ' · Urgency: ' . ($rRow['urgency'] ?? 'Normal'),
                'location'       => ($rRow['location'] ?? 'Barangay') . (!empty($rRow['contact_number']) ? ' (Contact: ' . $rRow['contact_number'] . ')' : ''),
                'assignedRole'   => 'Assistance Responder (' . $refCode . ')',
                'icon'           => $meta['icon'],
                'filterKey'      => $filterKey,
                'statusLabel'    => $statusLabel,
                'statusCss'      => $statusCss,
                'assignedBy'     => 'Community Administrator',
                'canSubmitProof' => in_array($rStatus, ['Approved', 'In Progress'], true)
            ];
        }
        $reqStmt->close();
    }
} catch (Throwable $e) {
    // Keep activity assignments if assistance_requests query fails
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Assignments | Bayanihan Hub</title>
    <link rel="stylesheet" href="my_assignments.css?v=2">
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

    <!-- SIDEBAR AND MAIN CONTENT -->
    <div class="layout">

        <!-- SIDEBAR -->
        <aside class="sidebar">

            <h2>User Dashboard</h2>

            <p class="sidebar-description">
                Access community services and participate in volunteer activities
                using one account.
            </p>

            <div class="menu-heading">MAIN MENU</div>

            <nav class="menu" aria-label="User navigation">

                <a class="menu-item" href="../user_profile_page/userdashboard.php">
                    <span class="menu-icon">⌂</span>
                    <span>Dashboard</span>
                </a>

                <a class="menu-item" href="request_assistance.php">
                    <span class="menu-icon">✚</span>
                    <span>Request Assistance</span>
                </a>

                <a class="menu-item" href="my_requests.php">
                    <span class="menu-icon">▤</span>
                    <span>My Requests</span>
                </a>

                <a class="menu-item" href="activities.php">
                    <span class="menu-icon">♧</span>
                    <span>Community Activities</span>
                </a>

                <a class="menu-item active" href="my_assignments.php">
                    <span class="menu-icon">✓</span>
                    <span>My Assignments</span>
                </a>

                <a class="menu-item" href="qr_attend.php">
                    <span class="menu-icon">▦</span>
                    <span>QR Code Attendance</span>
                </a>

                <a class="menu-item" href="my_participation.php">
                    <span class="menu-icon">◷</span>
                    <span>My Participation</span>
                </a>

                <a class="menu-item" href="../user_profile_page/notifications.php">
                    <span class="menu-icon">✉</span>
                    <span>Notifications</span>
                </a>

                <a class="menu-item" href="../user_profile_page/my_profile.php">
                    <span class="menu-icon">⚙</span>
                    <span>My Profile</span>
                </a>

                <a class="menu-item" href="my_activity_logs.php">
                    <span class="menu-icon">▣</span>
                    <span>My Activity Logs</span>
                </a>

                <a class="menu-item logout-item" href="../user_profile_page/user_logout.php">
                    <span class="menu-icon">↪</span>
                    <span>Logout</span>
                </a>

            </nav>

        </aside>

        <!-- MY ASSIGNMENTS CONTENT -->
        <main class="content">

            <div class="page-heading">
                <div>
                    <h2>My Assignments</h2>
                </div>
            </div>

            <?php if ($noticeMessage !== ''): ?>
                <div class="notice" role="status"
                     style="display:block; padding:12px 14px; border-radius:8px; margin-bottom:14px; font-size:12px; <?php echo $noticeIsError ? 'background:#fdecea; color:#b71c1c;' : 'background:#d7f7e4; color:#07834d;'; ?>">
                    <?php echo htmlspecialchars($noticeMessage); ?>
                </div>
            <?php endif; ?>

            <!-- SUMMARY -->
            <section class="assignment-summary">

                <div class="summary-box">
                    <span>Total Assignments</span>
                    <strong><?php echo $totalAssignments; ?></strong>
                </div>

                <div class="summary-box">
                    <span>Active / Upcoming Tasks</span>
                    <strong><?php echo $upcomingTasks; ?></strong>
                </div>

                <div class="summary-box">
                    <span>Completed Tasks</span>
                    <strong><?php echo $completedTasks; ?></strong>
                </div>

            </section>

            <!-- SEARCH AND FILTER -->
            <div class="assignment-controls">

                <input
                    type="search"
                    id="assignmentSearch"
                    placeholder="Search assignments, locations, or tasks..."
                    aria-label="Search assignments"
                >

                <select id="assignmentFilter" aria-label="Filter assignments by status">
                    <option value="all">All Statuses</option>
                    <option value="upcoming">Upcoming</option>
                    <option value="in progress">In Progress</option>
                    <option value="completed">Completed</option>
                </select>

            </div>

            <!-- ASSIGNMENT CARDS -->
            <section class="task-grid" id="taskGrid">
                <?php foreach ($assignments as $task): ?>
                    <article class="task-card" data-status="<?php echo htmlspecialchars($task['filterKey']); ?>">

                        <div class="task-top">
                            <div class="task-icon"><?php echo htmlspecialchars($task['icon']); ?></div>
                            <span class="status <?php echo htmlspecialchars($task['statusCss']); ?>">
                                <?php echo htmlspecialchars($task['statusLabel']); ?>
                            </span>
                        </div>

                        <h3><?php echo htmlspecialchars($task['title']); ?></h3>

                        <p class="task-description">
                            <?php echo nl2br(htmlspecialchars($task['description'])); ?>
                        </p>

                        <div class="task-details">

                            <div class="task-detail">
                                <b>Schedule</b>
                                <span><?php echo htmlspecialchars($task['schedule']); ?></span>
                            </div>

                            <div class="task-detail">
                                <b>Location</b>
                                <span><?php echo htmlspecialchars($task['location']); ?></span>
                            </div>

                            <div class="task-detail">
                                <b>Assigned Role<?php echo $task['qrCode'] !== '' ? ' &amp; QR Code' : ''; ?></b>
                                <span>
                                    <?php echo htmlspecialchars($task['assignedRole']); ?>
                                    <?php if ($task['qrCode'] !== ''): ?>
                                        (Code: <strong><?php echo htmlspecialchars($task['qrCode']); ?></strong>)
                                    <?php endif; ?>
                                </span>
                            </div>

                        </div>

                        <div class="instructions">
                            <?php if ($task['taskType'] === 'request'): ?>
                                <h4>Assistance Response Guidelines</h4>
                                <ul>
                                    <li>Coordinate with the community recipient at the listed address and contact number.</li>
                                    <li>Once assistance has been delivered, submit your completion notes below for administrator verification.</li>
                                </ul>

                                <?php if ($task['canSubmitProof']): ?>
                                    <form method="POST" action="my_assignments.php" style="margin-top:10px; display:grid; gap:8px;" onsubmit="const b=this.querySelector('button'); if(b){b.disabled=true; b.textContent='Submitting...';}">
                                        <input type="hidden" name="form_action" value="submit_request_proof">
                                        <input type="hidden" name="request_id" value="<?php echo (int)$task['rawId']; ?>">
                                        <input type="text" name="proof_note" placeholder="Enter completion notes / delivery summary..." required style="padding:8px 10px; border:1px solid #cfe2f0; border-radius:6px; font-size:12px;">
                                        <button type="submit" style="padding:8px 12px; border:0; border-radius:6px; background:#079c68; color:#fff; font-size:11px; font-weight:bold; cursor:pointer; justify-self:start;">Submit Completion Proof</button>
                                    </form>
                                <?php endif; ?>
                            <?php else: ?>
                                <h4>Participation Guidelines</h4>
                                <ul>
                                    <li>Arrive 15 minutes before the scheduled start time.</li>
                                    <li>Use code <strong><?php echo htmlspecialchars($task['qrCode']); ?></strong> on the <a href="qr_attend.php" style="text-decoration:underline;">QR Code Attendance</a> page to check in.</li>
                                    <li>Coordinate with the activity leader and follow community safety reminders.</li>
                                </ul>
                            <?php endif; ?>
                        </div>

                        <div class="task-bottom">
                            <small>Assignment ID: <?php echo htmlspecialchars($task['displayId']); ?></small>
                            <small>Assigned by: <?php echo htmlspecialchars($task['assignedBy']); ?></small>
                        </div>

                    </article>
                <?php endforeach; ?>
            </section>

            <div class="empty-state" id="emptyState" <?php echo !empty($assignments) ? 'hidden' : ''; ?>>
                <?php if (empty($assignments)): ?>
                    You have no assignments yet. Visit <a href="activities.php" style="font-weight:600; text-decoration:underline;">Community Activities</a> to join an upcoming activity.
                <?php else: ?>
                    No assignments match your search or selected status.
                <?php endif; ?>
            </div>

        </main>

    </div>
    <!-- END SIDEBAR AND MAIN CONTENT LAYOUT -->

    <!-- FOOTER: OUTSIDE THE LAYOUT -->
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

<!-- SEARCH AND FILTER SCRIPT -->
<script src="my_assignments.js"></script>

</body>
</html>