<?php
session_start();
date_default_timezone_set('Asia/Manila');
require_once '../../db_connect.php';
require_once '../../send_otp.php';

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

function recordActivityJoinLog($conn, $userId, $action, $details) {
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

function isActivitySchedulePast($activityDate, $endTime) {
    if (empty($activityDate)) return false;
    $datePart = substr(trim((string)$activityDate), 0, 10);
    $timePart = !empty($endTime) ? trim((string)$endTime) : '23:59:59';
    $endTs = strtotime($datePart . ' ' . $timePart);
    return ($endTs !== false && $endTs < time());
}

// 3. HANDLE JOIN / EXPRESS INTEREST SUBMISSION IN MYSQL
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'join_activity') {
    $activityId = (int)($_POST['activity_id'] ?? 0);

    if ($activityId <= 0) {
        header("Location: activities.php?err=" . urlencode("Invalid community activity selected."));
        exit;
    }

    try {
        // Fetch activity details and current active participant count
        $actStmt = $conn->prepare(
            "SELECT a.id, a.title, a.location, a.activity_date, a.start_time, a.end_time, a.slots_needed, a.status, a.qr_code_token,
                    (SELECT COUNT(*) FROM activity_participants ap WHERE ap.activity_id = a.id AND ap.status != 'Cancelled') AS joined_count
             FROM activities a
             WHERE a.id = ?
             LIMIT 1"
        );
        $actStmt->bind_param("i", $activityId);
        $actStmt->execute();
        $actRow = $actStmt->get_result()->fetch_assoc();
        $actStmt->close();

        if (!$actRow) {
            header("Location: activities.php?err=" . urlencode("The selected community activity could not be found."));
            exit;
        }

        $actTitle  = $actRow['title'] ?? 'Community Activity';
        $actStatus = trim((string)($actRow['status'] ?? 'Planned'));
        $maxVols   = (int)($actRow['slots_needed'] ?? 0);
        $joinedCnt = (int)($actRow['joined_count'] ?? 0);
        $qrCode    = strtoupper(trim((string)($actRow['qr_code_token'] ?: ('BH-ACT-' . str_pad((string)$activityId, 3, '0', STR_PAD_LEFT)))));
        $isPast    = isActivitySchedulePast($actRow['activity_date'] ?? '', $actRow['end_time'] ?? '');

        if (!in_array($actStatus, ['Planned', 'Upcoming', 'Ongoing'], true) || $isPast) {
            header("Location: activities.php?err=" . urlencode("Registration is closed for \"{$actTitle}\"."));
            exit;
        }

        // Check if user already has a record in activity_participants
        $existStmt = $conn->prepare("SELECT id, status FROM activity_participants WHERE activity_id = ? AND user_id = ? LIMIT 1");
        $existStmt->bind_param("ii", $activityId, $userId);
        $existStmt->execute();
        $existRow = $existStmt->get_result()->fetch_assoc();
        $existStmt->close();

        if ($existRow && ($existRow['status'] ?? '') !== 'Cancelled') {
            header("Location: activities.php?err=" . urlencode("You have already joined \"{$actTitle}\"."));
            exit;
        }

        if ($maxVols > 0 && $joinedCnt >= $maxVols) {
            header("Location: activities.php?err=" . urlencode("All slots for \"{$actTitle}\" are already full."));
            exit;
        }

        if ($existRow) {
            $rejoinStmt = $conn->prepare("UPDATE activity_participants SET status = 'Joined', joined_at = NOW() WHERE id = ?");
            $rejoinId = (int)$existRow['id'];
            $rejoinStmt->bind_param("i", $rejoinId);
            $rejoinStmt->execute();
            $rejoinStmt->close();
        } else {
            $joinStatus = 'Joined';
            $insStmt = $conn->prepare("INSERT INTO activity_participants (activity_id, user_id, status) VALUES (?, ?, ?)");
            $insStmt->bind_param("iis", $activityId, $userId, $joinStatus);
            $insStmt->execute();
            $insStmt->close();
        }

        // Notify the user in their Notification Center AND via PHPMailer email
        try {
            $dateStr = !empty($actRow['activity_date']) ? date('F j, Y', strtotime($actRow['activity_date'])) : 'TBA';
            $timeStr = !empty($actRow['start_time']) ? date('g:i A', strtotime($actRow['start_time'])) : 'TBA';
            $notifTitle = "Activity Registration Confirmed: {$actTitle}";
            $notifMsg = "You have joined \"{$actTitle}\" scheduled on {$dateStr} at {$timeStr}, located at {$actRow['location']}. Your attendance QR code token is {$qrCode}.";

            $notifStmt = $conn->prepare("INSERT INTO notifications (user_id, title, notification_type, delivery_method, message, is_read, created_at) VALUES (?, ?, 'Activity Assignment', 'Announcement', ?, 0, NOW())");
            if ($notifStmt) {
                $notifStmt->bind_param("iss", $userId, $notifTitle, $notifMsg);
                $notifStmt->execute();
                $notifStmt->close();
            }

            if (function_exists('sendBulkNotificationEmails')) {
                sendBulkNotificationEmails(
                    $conn,
                    [$userId],
                    'Activity Registration',
                    $notifTitle,
                    $notifMsg
                );
            }
        } catch (Throwable $e) {
            // Ignore if notifications table or SMTP fails
        }

        // Log action in activity_logs
        recordActivityJoinLog(
            $conn,
            $userId,
            'Joined community activity',
            "Joined \"{$actTitle}\" ({$qrCode})"
        );

        header("Location: activities.php?joined=1&title=" . urlencode($actTitle));
        exit;
    } catch (Throwable $e) {
        header("Location: activities.php?err=" . urlencode("Unable to process your registration right now. Please try again."));
        exit;
    }
}

$noticeMessage = '';
$noticeIsError = false;
if (isset($_GET['joined']) && $_GET['joined'] === '1') {
    $joinedTitle = trim((string)($_GET['title'] ?? 'the community activity'));
    $noticeMessage = "You have successfully joined \"{$joinedTitle}\"! A confirmation email has been sent, and it is now listed under My Assignments and QR Code Attendance.";
} elseif (isset($_GET['err']) && trim((string)$_GET['err']) !== '') {
    $noticeMessage = trim((string)$_GET['err']);
    $noticeIsError = true;
}

// Helper for category symbol & roles summary
function getCommunityActivityMeta($category) {
    $cat = strtolower(trim((string)$category));
    if (strpos($cat, 'clean') !== false || strpos($cat, 'environment') !== false) {
        return ['symbol' => '♧', 'roles' => 'Clean-up team, waste segregation & environmental support'];
    }
    if (strpos($cat, 'relief') !== false || strpos($cat, 'outreach') !== false || strpos($cat, 'feeding') !== false) {
        return ['symbol' => '♡', 'roles' => 'Packing, inventory, logistics & distribution assistance'];
    }
    if (strpos($cat, 'health') !== false || strpos($cat, 'medical') !== false) {
        return ['symbol' => '✚', 'roles' => 'Registration desk, triage & health information assistance'];
    }
    if (strpos($cat, 'educat') !== false || strpos($cat, 'learning') !== false) {
        return ['symbol' => '▤', 'roles' => 'Reading companion, facilitator & learning-material support'];
    }
    if (strpos($cat, 'disaster') !== false || strpos($cat, 'emergency') !== false) {
        return ['symbol' => '⚑', 'roles' => 'Emergency response, coordination & relief support'];
    }
    return ['symbol' => '♧', 'roles' => 'Community service & event coordination support'];
}

// 4. FETCH COMMUNITY ACTIVITIES FROM MYSQL
$activitiesList = [];
$categoriesMap = [];

try {
    $sql = "SELECT a.id, a.title, a.category, a.description, a.location,
                   a.activity_date, a.start_time, a.end_time, a.slots_needed, a.status, a.qr_code_token,
                   (SELECT COUNT(*) FROM activity_participants ap1 WHERE ap1.activity_id = a.id AND ap1.status != 'Cancelled') AS joined_count,
                   (SELECT COUNT(*) FROM activity_participants ap2 WHERE ap2.activity_id = a.id AND ap2.user_id = ? AND ap2.status != 'Cancelled') AS is_user_joined
            FROM activities a
            WHERE a.status != 'Cancelled'
            ORDER BY
                CASE a.status
                    WHEN 'Ongoing' THEN 1
                    WHEN 'Planned' THEN 2
                    WHEN 'Upcoming' THEN 2
                    ELSE 3
                END ASC,
                a.activity_date ASC,
                a.start_time ASC,
                a.id DESC";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result();

        while ($row = $res->fetch_assoc()) {
            $actId = (int)$row['id'];
            $catRaw = trim((string)($row['category'] ?? 'Community Service'));
            if ($catRaw === '') {
                $catRaw = 'Community Service';
            }
            $catKey = strtolower($catRaw);
            $categoriesMap[$catKey] = $catRaw;

            $statusRaw = trim((string)($row['status'] ?? 'Planned'));
            if ($statusRaw === 'Upcoming') {
                $statusRaw = 'Planned';
            }

            $isPast = isActivitySchedulePast($row['activity_date'] ?? '', $row['end_time'] ?? '');
            if ($isPast && in_array($statusRaw, ['Planned', 'Ongoing'], true)) {
                $statusRaw = 'Completed';
            }

            $maxVols   = (int)($row['slots_needed'] ?? 0);
            $joinedCnt = (int)($row['joined_count'] ?? 0);
            $userJoined = ((int)($row['is_user_joined'] ?? 0)) > 0;
            $isOpenStatus = in_array($statusRaw, ['Planned', 'Ongoing'], true) && !$isPast;
            $isFull = ($maxVols > 0 && $joinedCnt >= $maxVols);

            $dateText = !empty($row['activity_date'])
                ? date('l, F j, Y', strtotime($row['activity_date']))
                : 'Schedule TBA';
            $startText = !empty($row['start_time'])
                ? date('g:i A', strtotime($row['start_time']))
                : '';
            $endText = !empty($row['end_time'])
                ? date('g:i A', strtotime($row['end_time']))
                : '';
            $timeRange = trim($startText . ($endText !== '' ? ' – ' . $endText : ''));
            $scheduleStr = $timeRange !== '' ? ($dateText . ' · ' . $timeRange) : $dateText;

            $slotsText = $maxVols > 0
                ? "{$joinedCnt} / {$maxVols} participants joined"
                : "{$joinedCnt} participants joined";

            $meta = getCommunityActivityMeta($catRaw);
            $searchBlob = strtolower(implode(' ', [
                $row['title'] ?? '',
                $catRaw,
                $row['description'] ?? '',
                $row['location'] ?? '',
                $statusRaw
            ]));

            $activitiesList[] = [
                'id'          => $actId,
                'title'       => $row['title'] ?? 'Community Activity',
                'category'    => $catRaw,
                'catKey'      => $catKey,
                'description' => $row['description'] ?? 'Join fellow community members in this service activity.',
                'schedule'    => $scheduleStr,
                'location'    => $row['location'] ?? 'Barangay Hall',
                'roles'       => $meta['roles'],
                'symbol'      => $meta['symbol'],
                'slotsText'   => $slotsText,
                'status'      => $statusRaw,
                'userJoined'  => $userJoined,
                'isOpen'      => ($isOpenStatus && !$isFull && !$userJoined),
                'isFull'      => $isFull,
                'searchBlob'  => $searchBlob
            ];
        }
        $stmt->close();
    }
} catch (Throwable $e) {
    $activitiesList = [];
}

asort($categoriesMap);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Community Activities | Bayanihan Hub</title>
    <link rel="stylesheet" href="activities.css?v=2">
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

                <a class="menu-item active" href="activities.php">
                    <span class="menu-icon">♧</span>
                    <span>Community Activities</span>
                </a>

                <a class="menu-item" href="my_assignments.php">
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


        <!-- MAIN DASHBOARD -->
        <main class="content">
            <div class="page-heading">
                <div>
                    <h2>Community Activities</h2>
                </div>
            </div>

            <div class="activity-toolbar">
                <p><strong>Available Activities</strong><br>Browse opportunities to take part in community service.</p>
                <div class="activity-search">
                    <input type="search" id="activitySearch" placeholder="Search activities..." aria-label="Search activities">
                    <select id="categoryFilter" aria-label="Filter by category">
                        <option value="all">All Categories</option>
                        <?php foreach ($categoriesMap as $catKey => $catLabel): ?>
                            <option value="<?php echo htmlspecialchars($catKey); ?>">
                                <?php echo htmlspecialchars($catLabel); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <?php if ($noticeMessage !== ''): ?>
                <div class="notice" id="activityNotice" role="status"
                     style="display:block; <?php echo $noticeIsError ? 'background:#fdecea; border-color:#f5c6cb; color:#b71c1c;' : ''; ?>">
                    <?php echo htmlspecialchars($noticeMessage); ?>
                </div>
            <?php else: ?>
                <div class="notice" id="activityNotice" role="status"></div>
            <?php endif; ?>

            <section class="activity-grid" id="activityGrid">
                <?php foreach ($activitiesList as $act): ?>
                    <article class="activity-card"
                             data-category="<?php echo htmlspecialchars($act['catKey']); ?>"
                             data-search="<?php echo htmlspecialchars($act['searchBlob']); ?>">
                        <div class="activity-card-top">
                            <div class="activity-symbol"><?php echo htmlspecialchars($act['symbol']); ?></div>
                            <div>
                                <div class="activity-category"><?php echo htmlspecialchars($act['category']); ?></div>
                                <h3><?php echo htmlspecialchars($act['title']); ?></h3>
                            </div>
                        </div>
                        <div class="activity-card-body">
                            <p class="activity-description">
                                <?php echo nl2br(htmlspecialchars($act['description'])); ?>
                            </p>
                            <div class="activity-details">
                                <div class="activity-detail">
                                    <span class="detail-icon">◷</span>
                                    <div><strong>Schedule</strong><br><?php echo htmlspecialchars($act['schedule']); ?></div>
                                </div>
                                <div class="activity-detail">
                                    <span class="detail-icon">⌖</span>
                                    <div><strong>Location</strong><br><?php echo htmlspecialchars($act['location']); ?></div>
                                </div>
                                <div class="activity-detail">
                                    <span class="detail-icon">♙</span>
                                    <div><strong>Roles &amp; Slots</strong><br><?php echo htmlspecialchars($act['roles']); ?> (<?php echo htmlspecialchars($act['slotsText']); ?>)</div>
                                </div>
                            </div>
                            <div class="activity-opportunity">
                                <strong>Community Opportunity</strong>
                                <p>Join this activity to support your community. Once registered, view your task details in My Assignments and check in on-site via QR Code Attendance.</p>
                            </div>
                            <div class="activity-footer">
                                <?php if ($act['userJoined']): ?>
                                    <span class="activity-status">✓ Already Joined</span>
                                    <button class="activity-button" type="button" disabled>Joined</button>
                                <?php elseif ($act['isOpen']): ?>
                                    <span class="activity-status">Registration Open (<?php echo htmlspecialchars($act['status']); ?>)</span>
                                    <form method="POST" action="activities.php" style="margin:0;" onsubmit="const btn=this.querySelector('button[type=submit]'); if(btn){btn.disabled=true; btn.textContent='Joining...';}">
                                        <input type="hidden" name="form_action" value="join_activity">
                                        <input type="hidden" name="activity_id" value="<?php echo (int)$act['id']; ?>">
                                        <button class="activity-button" type="submit">Join Activity</button>
                                    </form>
                                <?php elseif ($act['isFull']): ?>
                                    <span class="activity-status closed">Slots Full</span>
                                    <button class="activity-button" type="button" disabled>Full</button>
                                <?php else: ?>
                                    <span class="activity-status closed"><?php echo htmlspecialchars($act['status']); ?></span>
                                    <button class="activity-button" type="button" disabled>Closed</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>

            <div class="empty-state" id="emptyState" <?php echo !empty($activitiesList) ? 'hidden' : ''; ?>>
                <?php if (empty($activitiesList)): ?>
                    No community activities are currently posted. Please check back soon for upcoming events!
                <?php else: ?>
                    No activities match your search. Try another keyword or category.
                <?php endif; ?>
            </div>
        </main>

    </div>


    <!-- FOOTER: SAME FORMAT AS ADMIN DASHBOARD -->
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
<script src="activities.js"></script>

</body>
</html>