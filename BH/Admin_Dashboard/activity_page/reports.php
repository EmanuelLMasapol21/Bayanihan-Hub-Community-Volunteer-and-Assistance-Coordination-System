<?php
session_start();
require_once '../../db_connect.php';

// 1. SECURITY & ROLE GUARD: Only 'admin' can access this page
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role'])) {
    header("Location: ../../Login_Register/login.php");
    exit;
}

if ($_SESSION['user_role'] !== 'admin') {
    header("Location: ../../User_Dashboard/user_profile_page/userdashboard.php");
    exit;
}

$adminName = $_SESSION['user_name'] ?? 'Administrator';
$adminInitial = strtoupper(substr(trim($adminName), 0, 1)) ?: 'A';

function formatPersonName($first, $middle, $last, $fallback = 'N/A') {
    $name = trim(implode(' ', array_filter([
        trim((string)$first),
        trim((string)$middle),
        trim((string)$last)
    ])));
    return $name !== '' ? $name : $fallback;
}

$reportDatasets = [
    'users'         => [],
    'requests'      => [],
    'attendance'    => [],
    'participation' => [],
    'activities'    => []
];

// 2. FETCH REGISTERED USERS
try {
    $res = $conn->query("SELECT id, first_name, middle_name, last_name, email, phone, account_type, role, status, created_at FROM users ORDER BY id ASC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $isAdmin = (strtolower(trim($row['role'] ?? '')) === 'admin' || strtolower(trim($row['account_type'] ?? '')) === 'admin');
            $roleLabel = $isAdmin ? 'Admin' : ucfirst(strtolower(trim($row['account_type'] ?: 'Resident')));

            $reportDatasets['users'][] = [
                'id'     => 'BH-U' . str_pad((string)$row['id'], 3, '0', STR_PAD_LEFT),
                'name'   => formatPersonName($row['first_name'], $row['middle_name'], $row['last_name']),
                'email'  => $row['email'] ?? 'N/A',
                'phone'  => !empty($row['phone']) ? $row['phone'] : 'N/A',
                'role'   => $roleLabel,
                'status' => ucfirst(strtolower(trim($row['status'] ?: 'Active'))),
                'date'   => !empty($row['created_at']) ? date('Y-m-d', strtotime($row['created_at'])) : ''
            ];
        }
    }
} catch (Throwable $e) {
    $reportDatasets['users'] = [];
}

// 3. FETCH ASSISTANCE REQUESTS
try {
    $sql = "SELECT ar.id, ar.request_type, ar.status, ar.created_at,
                   u.first_name, u.middle_name, u.last_name
            FROM assistance_requests ar
            LEFT JOIN users u ON ar.user_id = u.id
            ORDER BY ar.created_at DESC";
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $reportDatasets['requests'][] = [
                'id'          => 'BH-REQ-' . str_pad((string)$row['id'], 3, '0', STR_PAD_LEFT),
                'applicant'   => formatPersonName($row['first_name'], $row['middle_name'], $row['last_name'], 'Unknown Resident'),
                'requestType' => $row['request_type'] ?? 'General Assistance',
                'date'        => !empty($row['created_at']) ? date('Y-m-d', strtotime($row['created_at'])) : '',
                'status'      => $row['status'] ?? 'Pending'
            ];
        }
    }
} catch (Throwable $e) {
    $reportDatasets['requests'] = [];
}

// 4. FETCH VOLUNTEER ATTENDANCE RECORDS
try {
    $sql = "SELECT att.id, att.check_in_time, att.status,
                   u.first_name, u.middle_name, u.last_name,
                   a.title AS activity_title
            FROM attendance_records att
            LEFT JOIN users u ON att.user_id = u.id
            LEFT JOIN activities a ON att.activity_id = a.id
            ORDER BY att.check_in_time DESC";
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $checkIn = $row['check_in_time'] ?? '';
            $reportDatasets['attendance'][] = [
                'id'           => 'BH-ATT-' . str_pad((string)$row['id'], 3, '0', STR_PAD_LEFT),
                'volunteer'    => formatPersonName($row['first_name'], $row['middle_name'], $row['last_name'], 'Unknown Volunteer'),
                'activityName' => $row['activity_title'] ?? 'Community Activity',
                'date'         => $checkIn !== '' ? date('Y-m-d', strtotime($checkIn)) : '',
                'time'         => $checkIn !== '' ? date('h:i A', strtotime($checkIn)) : 'N/A',
                'status'       => $row['status'] ?? 'Present'
            ];
        }
    }
} catch (Throwable $e) {
    $reportDatasets['attendance'] = [];
}

// 5. FETCH VOLUNTEER PARTICIPATION RECORDS
try {
    $sql = "SELECT ap.id, ap.status, ap.joined_at,
                   u.first_name, u.middle_name, u.last_name,
                   a.title AS activity_title, a.category, a.activity_date
            FROM activity_participants ap
            LEFT JOIN users u ON ap.user_id = u.id
            LEFT JOIN activities a ON ap.activity_id = a.id
            ORDER BY ap.joined_at DESC";
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rawDate = !empty($row['activity_date']) ? $row['activity_date'] : ($row['joined_at'] ?? '');
            $reportDatasets['participation'][] = [
                'id'           => 'BH-PRT-' . str_pad((string)$row['id'], 3, '0', STR_PAD_LEFT),
                'volunteer'    => formatPersonName($row['first_name'], $row['middle_name'], $row['last_name'], 'Unknown Volunteer'),
                'activityName' => $row['activity_title'] ?? 'Community Activity',
                'date'         => $rawDate !== '' ? date('Y-m-d', strtotime($rawDate)) : '',
                'assignment'   => !empty($row['category']) ? $row['category'] : 'Volunteer Support',
                'status'       => $row['status'] ?? 'Joined'
            ];
        }
    }
} catch (Throwable $e) {
    $reportDatasets['participation'] = [];
}

// 6. FETCH COMMUNITY ACTIVITIES
try {
    $sql = "SELECT id, title, location, description, activity_date, status
            FROM activities
            ORDER BY activity_date DESC";
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $reportDatasets['activities'][] = [
                'id'          => 'BH-ACT-' . str_pad((string)$row['id'], 3, '0', STR_PAD_LEFT),
                'title'       => $row['title'] ?? 'Community Activity',
                'date'        => !empty($row['activity_date']) ? date('Y-m-d', strtotime($row['activity_date'])) : '',
                'location'    => !empty($row['location']) ? $row['location'] : 'N/A',
                'description' => !empty($row['description']) ? $row['description'] : 'N/A',
                'status'      => $row['status'] ?? 'Upcoming'
            ];
        }
    }
} catch (Throwable $e) {
    $reportDatasets['activities'] = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reports and Records | Bayanihan Hub</title>
<link rel="stylesheet" href="reports.css">
</head>

<body>
<div class="page">

    <!-- HEADER: SAME AS ADMIN DASHBOARD -->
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

        <!-- SIDEBAR: SAME MENU AND DESIGN AS ADMIN DASHBOARD -->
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

                <a class="menu-item active" href="reports.php">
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

        <!-- REPORTS AND RECORDS CONTENT -->
        <main class="content">

            <!-- PAGE HEADING -->
            <div class="page-heading">
                <div>
                    <h2>Reports and Records</h2>
                    <p class="page-description">
                        Generate and review reports about registered users,
                        assistance requests, volunteer attendance, participation,
                        and completed community activities.
                    </p>
                </div>
            </div>

            <!-- SUMMARY CARDS -->
            <section class="stats">
                <article class="stat-card">
                    <div class="stat-icon">♙</div>
                    <div class="stat-info">
                        <h3>Registered Users</h3>
                        <div class="stat-number" id="totalUsers">0</div>
                        <p>User accounts overview</p>
                    </div>
                </article>

                <article class="stat-card">
                    <div class="stat-icon">▤</div>
                    <div class="stat-info">
                        <h3>Assistance Requests</h3>
                        <div class="stat-number" id="totalRequests">0</div>
                        <p>Community assistance overview</p>
                    </div>
                </article>

                <article class="stat-card">
                    <div class="stat-icon">▦</div>
                    <div class="stat-info">
                        <h3>Volunteer Attendance</h3>
                        <div class="stat-number" id="totalAttendance">0</div>
                        <p>Volunteer attendance overview</p>
                    </div>
                </article>

                <article class="stat-card">
                    <div class="stat-icon">✚</div>
                    <div class="stat-info">
                        <h3>Completed Activities</h3>
                        <div class="stat-number" id="totalActivities">0</div>
                        <p>Completed community activities</p>
                    </div>
                </article>
            </section>

            <!-- REPORT GENERATOR -->
            <section class="panel">
                <h3>Generate Report</h3>
                <p class="panel-description">
                    Select a report category and date range to view the corresponding records.
                </p>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="reportType">Report Category</label>
                        <select id="reportType">
                            <option value="users">Registered Users</option>
                            <option value="requests">Assistance Requests</option>
                            <option value="attendance">Volunteer Attendance</option>
                            <option value="participation">Volunteer Participation</option>
                            <option value="activities">Completed Community Activities</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="searchReport">Search Records</label>
                        <input type="text" id="searchReport" placeholder="Search records...">
                    </div>

                    <div class="form-group">
                        <label for="startDate">Start Date</label>
                        <input type="date" id="startDate">
                    </div>

                    <div class="form-group">
                        <label for="endDate">End Date</label>
                        <input type="date" id="endDate">
                    </div>
                </div>

                <div class="form-actions">
                    <button class="btn btn-primary" type="button" onclick="generateReport()">Generate Report</button>
                    <button class="btn btn-green" type="button" onclick="exportCSV()">Export CSV</button>
                    <button class="btn btn-light" type="button" onclick="printReport()">Print Report</button>
                    <button class="btn btn-light" type="button" onclick="resetFilters()">Reset Filters</button>
                </div>
            </section>

            <!-- REPORT TABLE -->
            <section class="panel">
                <div class="report-toolbar">
                    <strong id="reportTitle">Registered Users Report</strong>
                    <span id="recordCount">0 records found</span>
                </div>

                <div class="table-scroll">
                    <table>
                        <thead id="reportHead"></thead>
                        <tbody id="reportBody">
                            <tr>
                                <td class="empty-message">No records available.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- REPORT CATEGORIES -->
            <section class="details-grid">
                <div class="panel">
                    <h3>Available Reports</h3>
                    <p class="panel-description">
                        Records that can be generated by the administrator.
                    </p>

                    <div class="module-list">
                        <div class="module">
                            <span class="module-icon">♙</span>
                            <div>
                                <strong>Registered Users</strong>
                                <small>View resident and volunteer account records.</small>
                            </div>
                        </div>

                        <div class="module">
                            <span class="module-icon">▤</span>
                            <div>
                                <strong>Assistance Requests</strong>
                                <small>Review submitted assistance requests and their status.</small>
                            </div>
                        </div>

                        <div class="module">
                            <span class="module-icon">▦</span>
                            <div>
                                <strong>Volunteer Attendance</strong>
                                <small>Review volunteer attendance records.</small>
                            </div>
                        </div>

                        <div class="module">
                            <span class="module-icon">✚</span>
                            <div>
                                <strong>Volunteer Participation and Activities</strong>
                                <small>Review participation and completed community activities.</small>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="panel">
                    <h3>Report Actions</h3>
                    <p class="panel-description">
                        Use the available tools to save or print generated reports.
                    </p>

                    <div class="module-list">
                        <div class="module">
                            <span class="module-icon">▤</span>
                            <div>
                                <strong>Generate Report</strong>
                                <small>Display records based on the selected category and filters.</small>
                            </div>
                        </div>

                        <div class="module">
                            <span class="module-icon">↓</span>
                            <div>
                                <strong>Export CSV</strong>
                                <small>Download the displayed records as a CSV file.</small>
                            </div>
                        </div>

                        <div class="module">
                            <span class="module-icon">▣</span>
                            <div>
                                <strong>Print Report</strong>
                                <small>Open a print-ready copy of the generated report.</small>
                            </div>
                        </div>
                    </div>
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
        <p>&copy; <?php echo date("Y"); ?> Bayanihan Hub. All rights reserved.</p>
    </footer>

</div>

<script>
window.SERVER_REPORTS_DATA = <?php echo json_encode($reportDatasets, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="reports.js"></script>

</body>
</html>