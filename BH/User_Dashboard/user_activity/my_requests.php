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

// 2. FETCH LATEST USER PROFILE DETAILS & USER NAME MAP FOR ASSIGNED RESPONDERS
$userNameMap = [];
try {
    $allUsersRes = $conn->query("SELECT id, first_name, middle_name, last_name FROM users");
    if ($allUsersRes) {
        while ($uRow = $allUsersRes->fetch_assoc()) {
            $uid = (int)$uRow['id'];
            $fullName = trim(implode(' ', array_filter([
                $uRow['first_name'] ?? '',
                $uRow['middle_name'] ?? '',
                $uRow['last_name'] ?? ''
            ])));
            $userNameMap[$uid] = $fullName !== '' ? $fullName : "User #{$uid}";

            if ($uid === $userId && $fullName !== '') {
                $userName = $fullName;
                $_SESSION['user_name'] = $userName;
            }
        }
    }
} catch (Throwable $e) {
    // Keep session defaults if query fails
}

$headerRoleLabel = 'Community User';
$userInitial = strtoupper(substr(trim($userName), 0, 1)) ?: 'U';

// 3. FETCH USER'S SUBMITTED ASSISTANCE REQUESTS FROM MYSQL
$myRequests = [];
$totalRequests = 0;
$pendingRequests = 0;
$completedRequests = 0;

try {
    $sql = "SELECT id, reference_code, request_type, urgency, description, location, status, admin_notes, assigned_user_ids, created_at
            FROM assistance_requests
            WHERE user_id = ?
            ORDER BY created_at DESC, id DESC";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result();

        while ($row = $res->fetch_assoc()) {
            $reqId = (int)$row['id'];
            $statusRaw = trim((string)($row['status'] ?? 'Pending'));
            if ($statusRaw === 'Under Review') {
                $statusRaw = 'In Progress';
            }

            $statusClassMap = [
                'Pending'          => 'pending',
                'Approved'         => 'approved',
                'Rejected'         => 'rejected',
                'In Progress'      => 'in-progress',
                'For Verification' => 'in-progress',
                'Completed'        => 'completed'
            ];
            $statusClass = $statusClassMap[$statusRaw] ?? 'pending';

            $totalRequests++;
            if (in_array($statusRaw, ['Pending', 'Approved', 'In Progress', 'For Verification'], true)) {
                $pendingRequests++;
            } elseif ($statusRaw === 'Completed') {
                $completedRequests++;
            }

            // Resolve assigned community responders
            $assignedNames = [];
            $rawAssigned = trim((string)($row['assigned_user_ids'] ?? ''));
            if ($rawAssigned !== '') {
                foreach (explode(',', $rawAssigned) as $idPart) {
                    $aid = (int)trim($idPart);
                    if ($aid > 0 && isset($userNameMap[$aid])) {
                        $assignedNames[] = $userNameMap[$aid];
                    }
                }
            }

            $createdAt = $row['created_at'] ?? '';
            $ts = $createdAt !== '' ? strtotime($createdAt) : false;
            $displayId = !empty($row['reference_code'])
                ? $row['reference_code']
                : 'BH-AR' . str_pad((string)$reqId, 3, '0', STR_PAD_LEFT);

            $myRequests[] = [
                'displayId'     => $displayId,
                'category'      => $row['request_type'] ?? 'General Assistance',
                'urgency'       => $row['urgency'] ?? 'Normal',
                'location'      => trim((string)($row['location'] ?? '')),
                'dateLabel'     => $ts ? date('F d, Y', $ts) : '—',
                'description'   => $row['description'] ?? '',
                'adminRemarks'  => trim((string)($row['admin_notes'] ?? '')),
                'assignedNames' => $assignedNames,
                'status'        => $statusRaw,
                'statusClass'   => $statusClass
            ];
        }
        $stmt->close();
    }
} catch (Throwable $e) {
    $myRequests = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Requests | Bayanihan Hub</title>
    <link rel="stylesheet" href="my_requests.css">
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

                <a class="menu-item active" href="my_requests.php" aria-current="page">
                    <span class="menu-icon">▤</span>
                    <span>My Requests</span>
                </a>

                <a class="menu-item" href="activities.php">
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

        <!-- MY REQUESTS PAGE -->
        <main class="content">

            <div class="page-heading">
                <div>
                    <h2>My Requests</h2>
                </div>
            </div>

            <!-- REQUEST SUMMARY -->
            <section class="stats">
                <article class="stat-card">
                    <div class="stat-icon">▤</div>
                    <div class="stat-info">
                        <h3>Total Requests</h3>
                        <div class="stat-number" id="totalRequests"><?php echo $totalRequests; ?></div>
                        <p>All submitted requests</p>
                    </div>
                </article>

                <article class="stat-card">
                    <div class="stat-icon">◷</div>
                    <div class="stat-info">
                        <h3>Pending / Active</h3>
                        <div class="stat-number" id="pendingRequests"><?php echo $pendingRequests; ?></div>
                        <p>Awaiting review or in progress</p>
                    </div>
                </article>

                <article class="stat-card">
                    <div class="stat-icon">✓</div>
                    <div class="stat-info">
                        <h3>Completed Requests</h3>
                        <div class="stat-number" id="completedRequests"><?php echo $completedRequests; ?></div>
                        <p>Requests marked as completed</p>
                    </div>
                </article>
            </section>

            <!-- REQUEST LIST -->
            <section class="panel">
                <div class="panel-header">
                    <div>
                        <h3>Submitted Assistance Requests</h3>
                    </div>

                    <select class="filter-control" id="statusFilter" aria-label="Filter requests by status">
                        <option value="all">All Statuses</option>
                        <option value="Pending">Pending</option>
                        <option value="Approved">Approved</option>
                        <option value="In Progress">In Progress</option>
                        <option value="For Verification">For Verification</option>
                        <option value="Completed">Completed</option>
                        <option value="Rejected">Rejected</option>
                    </select>
                </div>

                <div class="table-scroll">
                    <table>
                        <thead>
                            <tr>
                                <th>Request ID</th>
                                <th>Category</th>
                                <th>Submission Date</th>
                                <th>Request Details</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody id="requestTableBody">
                            <?php foreach ($myRequests as $req): ?>
                                <tr data-status="<?php echo htmlspecialchars($req['status']); ?>">
                                    <td class="request-id"><?php echo htmlspecialchars($req['displayId']); ?></td>
                                    <td>
                                        <?php echo htmlspecialchars($req['category']); ?>
                                        <div style="font-size:12px; color:#607b9d; margin-top:2px;">
                                            Urgency: <?php echo htmlspecialchars($req['urgency']); ?>
                                        </div>
                                    </td>
                                    <td><?php echo htmlspecialchars($req['dateLabel']); ?></td>
                                    <td class="request-detail">
                                        <?php echo nl2br(htmlspecialchars($req['description'])); ?>
                                        <?php if ($req['location'] !== ''): ?>
                                            <div style="margin-top:6px; font-size:12px; color:#607b9d;">
                                                <strong>Location:</strong> <?php echo htmlspecialchars($req['location']); ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($req['assignedNames'])): ?>
                                            <div style="margin-top:6px; font-size:12px; color:#07834d;">
                                                <strong>Assigned Responders:</strong>
                                                <?php echo htmlspecialchars(implode(', ', $req['assignedNames'])); ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($req['adminRemarks'] !== ''): ?>
                                            <div style="margin-top:8px; padding:8px 10px; background:#edf6fb; border-left:3px solid #07539b; border-radius:4px; font-size:12px; color:#123b68;">
                                                <strong>Administrator Remarks:</strong>
                                                <?php echo nl2br(htmlspecialchars($req['adminRemarks'])); ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="status <?php echo htmlspecialchars($req['statusClass']); ?>">
                                            <?php echo htmlspecialchars($req['status']); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="empty-state" id="emptyState" <?php echo !empty($myRequests) ? 'hidden' : ''; ?>>
                    <strong>No requests found</strong>
                    <?php if (empty($myRequests)): ?>
                        You have not submitted any assistance requests yet. Click "Request Assistance" in the menu to submit one.
                    <?php else: ?>
                        There are no requests matching the selected status.
                    <?php endif; ?>
                </div>
            </section>

        </main>
    </div>

    <!-- FOOTER -->
    <footer class="footer">
        <strong>
            Bayanihan Hub: Community Volunteer and Assistance Coordination System
        </strong>

        <p>Together in service, united in helping the community.</p>

        <p>
            &copy; <?php echo date("Y"); ?> Bayanihan Hub. All rights reserved.
        </p>
    </footer>

</div>

<script src="my_requests.js"></script>

</body>
</html>