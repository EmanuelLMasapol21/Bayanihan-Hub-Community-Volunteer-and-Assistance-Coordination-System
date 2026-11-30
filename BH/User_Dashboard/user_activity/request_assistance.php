<?php
session_start();
date_default_timezone_set('Asia/Manila');
require_once '../../db_connect.php';

// 1. SECURITY & ROLE GUARD: Only 'user' (Resident, Volunteer, Both) can access this page
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role'])) {
    header("Location: ../../Login_Register/login.php");
    exit;
}

if ($_SESSION['user_role'] === 'admin') {
    header("Location: ../../Admin_Dashboard/dashboard_profile/admindashboard.php");
    exit;
}

$userId = (int)$_SESSION['user_id'];
$userName = $_SESSION['user_name'] ?? 'Registered User';
$accountType = $_SESSION['account_type'] ?? 'Community Member';
$userPhone = '';
$userAddress = '';

// 2. FETCH LATEST USER PROFILE DETAILS FOR HEADER & FORM PRE-FILL
try {
    $userStmt = $conn->prepare("SELECT first_name, middle_name, last_name, account_type, phone, address FROM users WHERE id = ? LIMIT 1");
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
            if (!empty($uRow['account_type'])) {
                $accountType = $uRow['account_type'];
                $_SESSION['account_type'] = $accountType;
            }
            $userPhone = trim((string)($uRow['phone'] ?? ''));
            $userAddress = trim((string)($uRow['address'] ?? ''));
        }
        $userStmt->close();
    }
} catch (Throwable $e) {
    // Keep session defaults if query fails
}

$headerRoleLabel = ($accountType === 'Both') ? 'Resident and Volunteer' : $accountType;
$userInitial = strtoupper(substr(trim($userName), 0, 1)) ?: 'U';

function recordAssistanceUserLog($conn, $userId, $action, $details) {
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

$errorMessage = '';
$formFullName = $userName;
$formContact = $userPhone;
$formAddress = $userAddress;
$formCategory = '';
$formUrgency = '';
$formDetails = '';
$formAdditionalInfo = '';

// 3. HANDLE ASSISTANCE REQUEST SUBMISSION
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formFullName       = trim($_POST['full_name'] ?? '');
    $formContact        = trim($_POST['contact_number'] ?? '');
    $formAddress        = trim($_POST['address'] ?? '');
    $formCategory       = trim($_POST['category'] ?? '');
    $formUrgency        = trim($_POST['urgency'] ?? '');
    $formDetails        = trim($_POST['details'] ?? '');
    $formAdditionalInfo = trim($_POST['additional_info'] ?? '');

    $allowedCategories = [
        'Food Assistance',
        'Medical Assistance',
        'Financial Assistance',
        'Educational Assistance',
        'Emergency Assistance',
        'Community Support',
        'Other'
    ];
    $allowedUrgencies = ['Low', 'Medium', 'High'];

    if ($formFullName === '' || $formContact === '' || $formAddress === '' || $formCategory === '' || $formUrgency === '' || $formDetails === '') {
        $errorMessage = 'Please fill in all required fields marked with (*).';
    } elseif (!in_array($formCategory, $allowedCategories, true)) {
        $errorMessage = 'Please select a valid assistance category.';
    } elseif (!in_array($formUrgency, $allowedUrgencies, true)) {
        $errorMessage = 'Please select a valid urgency level.';
    } else {
        // Combine main details, optional info, and any alternate contact/name into description
        $combinedDescription = $formDetails;
        if ($formAdditionalInfo !== '') {
            $combinedDescription .= "\n\nAdditional Information:\n" . $formAdditionalInfo;
        }
        if (strcasecmp($formFullName, $userName) !== 0) {
            $combinedDescription .= "\n\nApplicant Name Provided: " . $formFullName;
        }
        if ($formContact !== '' && $formContact !== $userPhone) {
            $combinedDescription .= "\nContact Number Provided: " . $formContact;
        }

        try {
            // Save phone/address back to user profile if currently blank
            if ($userPhone === '' && $formContact !== '') {
                $updPhone = $conn->prepare("UPDATE users SET phone = ? WHERE id = ?");
                if ($updPhone) {
                    $updPhone->bind_param("si", $formContact, $userId);
                    $updPhone->execute();
                    $updPhone->close();
                }
            }
            if ($userAddress === '' && $formAddress !== '') {
                $updAddr = $conn->prepare("UPDATE users SET address = ? WHERE id = ?");
                if ($updAddr) {
                    $updAddr->bind_param("si", $formAddress, $userId);
                    $updAddr->execute();
                    $updAddr->close();
                }
            }

            $status = 'Pending';
            $tempRefCode = 'BH-AR-' . date('YmdHis') . '-' . $userId;
            $reqTitle = $formCategory . ' Request';
            $dbUrgency = ($formUrgency === 'Medium') ? 'Normal' : $formUrgency;

            $insStmt = $conn->prepare(
                "INSERT INTO assistance_requests (reference_code, user_id, request_type, title, description, urgency, location, contact_number, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $insStmt->bind_param(
                "sisssssss",
                $tempRefCode,
                $userId,
                $formCategory,
                $reqTitle,
                $combinedDescription,
                $dbUrgency,
                $formAddress,
                $formContact,
                $status
            );

            if ($insStmt->execute()) {
                $newReqId = (int)$conn->insert_id;
                $insStmt->close();

                $displayReqId = 'BH-AR' . str_pad((string)$newReqId, 3, '0', STR_PAD_LEFT);
                $updRef = $conn->prepare("UPDATE assistance_requests SET reference_code = ? WHERE id = ?");
                if ($updRef) {
                    $updRef->bind_param("si", $displayReqId, $newReqId);
                    $updRef->execute();
                    $updRef->close();
                }

                // Notify the resident in their Notification Center
                try {
                    $notifTitle = "Assistance Request Submitted ({$displayReqId})";
                    $notifMsg = "Your {$formCategory} request ({$displayReqId}) with {$formUrgency} urgency has been received and is now Pending administrator review.";
                    $notifStmt = $conn->prepare("INSERT INTO notifications (user_id, title, message, is_read) VALUES (?, ?, ?, 0)");
                    if ($notifStmt) {
                        $notifStmt->bind_param("iss", $userId, $notifTitle, $notifMsg);
                        $notifStmt->execute();
                        $notifStmt->close();
                    }
                } catch (Throwable $e) {
                    // Ignore if notifications table is not yet created
                }

                // Notify active administrators
                try {
                    $adminRes = $conn->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'");
                    if ($adminRes) {
                        $adminNotif = $conn->prepare("INSERT INTO notifications (user_id, title, message, is_read) VALUES (?, ?, ?, 0)");
                        $aTitle = "New Assistance Request ({$displayReqId})";
                        $aMsg = "{$formFullName} submitted a {$formCategory} request ({$formUrgency} urgency).";
                        while ($aRow = $adminRes->fetch_assoc()) {
                            $aid = (int)$aRow['id'];
                            if ($adminNotif) {
                                $adminNotif->bind_param("iss", $aid, $aTitle, $aMsg);
                                $adminNotif->execute();
                            }
                        }
                        if ($adminNotif) $adminNotif->close();
                    }
                } catch (Throwable $e) {
                    // Ignore if notifications query fails
                }

                // Record in user activity logs
                recordAssistanceUserLog(
                    $conn,
                    $userId,
                    'Submitted assistance request',
                    "Submitted {$displayReqId} ({$formCategory} - {$formUrgency} urgency)"
                );

                header("Location: request_assistance.php?submitted=1&req_id=" . urlencode($displayReqId));
                exit;
            } else {
                $errorMessage = 'Unable to submit your assistance request right now. Please try again.';
                $insStmt->close();
            }
        } catch (Throwable $e) {
            $errorMessage = 'Database error while submitting request. Please ensure the assistance_requests table exists.';
        }
    }
}

$submitted = isset($_GET['submitted']) && $_GET['submitted'] === '1';
$submittedReqId = trim($_GET['req_id'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Request Assistance | Bayanihan Hub</title>

    <link rel="stylesheet" href="request_assistance.css">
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

                <a class="menu-item active" href="request_assistance.php" aria-current="page">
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

        <!-- REQUEST ASSISTANCE PAGE -->
        <main class="content">

            <div class="page-heading">
                <div>
                    <h2>Request Assistance</h2>
                </div>
            </div>

            <?php if ($submitted): ?>
                <div class="notice" role="status">
                    <strong>Assistance Request Submitted Successfully<?php echo $submittedReqId !== '' ? ' (' . htmlspecialchars($submittedReqId) . ')' : ''; ?>!</strong>
                    Your request has been saved and forwarded to the community administrator for review.
                    You can track its progress anytime in <a href="my_requests.php" style="font-weight:600; text-decoration:underline;">My Requests</a>.
                </div>
            <?php endif; ?>

            <?php if ($errorMessage !== ''): ?>
                <div class="notice" role="alert" style="background:#fdecea; border-left:4px solid #c62828; color:#b71c1c;">
                    <strong>Unable to Submit Request:</strong>
                    <?php echo htmlspecialchars($errorMessage); ?>
                </div>
            <?php endif; ?>

            <section class="form-panel">
                <h3>Assistance Request Form</h3>
                <p class="form-description">
                    Please provide accurate details so the administrator can
                    understand and review your request.
                </p>

                <form method="POST" action="request_assistance.php" id="assistanceForm">
                    <div class="form-grid">

                        <div class="form-group">
                            <label for="fullName">Full Name <span class="required">*</span></label>
                            <input
                                type="text"
                                id="fullName"
                                name="full_name"
                                value="<?php echo htmlspecialchars($formFullName); ?>"
                                placeholder="Enter your complete name"
                                maxlength="100"
                                autocomplete="name"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="contactNumber">Contact Number <span class="required">*</span></label>
                            <input
                                type="tel"
                                id="contactNumber"
                                name="contact_number"
                                value="<?php echo htmlspecialchars($formContact); ?>"
                                placeholder="e.g. 09XXXXXXXXX"
                                maxlength="20"
                                autocomplete="tel"
                                inputmode="tel"
                                required
                            >
                        </div>

                        <div class="form-group full-width">
                            <label for="address">Complete Address <span class="required">*</span></label>
                            <input
                                type="text"
                                id="address"
                                name="address"
                                value="<?php echo htmlspecialchars($formAddress); ?>"
                                placeholder="House number, street, barangay, municipality"
                                maxlength="255"
                                autocomplete="street-address"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="category">Assistance Category <span class="required">*</span></label>
                            <select id="category" name="category" required>
                                <option value="" disabled <?php echo $formCategory === '' ? 'selected' : ''; ?>>Select assistance category</option>
                                <option value="Food Assistance" <?php echo $formCategory === 'Food Assistance' ? 'selected' : ''; ?>>Food Assistance</option>
                                <option value="Medical Assistance" <?php echo $formCategory === 'Medical Assistance' ? 'selected' : ''; ?>>Medical Assistance</option>
                                <option value="Financial Assistance" <?php echo $formCategory === 'Financial Assistance' ? 'selected' : ''; ?>>Financial Assistance</option>
                                <option value="Educational Assistance" <?php echo $formCategory === 'Educational Assistance' ? 'selected' : ''; ?>>Educational Assistance</option>
                                <option value="Emergency Assistance" <?php echo $formCategory === 'Emergency Assistance' ? 'selected' : ''; ?>>Emergency Assistance</option>
                                <option value="Community Support" <?php echo $formCategory === 'Community Support' ? 'selected' : ''; ?>>Community Support</option>
                                <option value="Other" <?php echo $formCategory === 'Other' ? 'selected' : ''; ?>>Other</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="urgency">Urgency Level <span class="required">*</span></label>
                            <select id="urgency" name="urgency" required>
                                <option value="" disabled <?php echo $formUrgency === '' ? 'selected' : ''; ?>>Select urgency level</option>
                                <option value="Low" <?php echo $formUrgency === 'Low' ? 'selected' : ''; ?>>Low - Can wait</option>
                                <option value="Medium" <?php echo $formUrgency === 'Medium' ? 'selected' : ''; ?>>Medium - Needs attention</option>
                                <option value="High" <?php echo $formUrgency === 'High' ? 'selected' : ''; ?>>High - Urgent need</option>
                            </select>
                        </div>

                        <div class="form-group full-width">
                            <label for="details">Request Details <span class="required">*</span></label>
                            <textarea
                                id="details"
                                name="details"
                                placeholder="Explain the assistance you need and your current situation..."
                                maxlength="2000"
                                required
                            ><?php echo htmlspecialchars($formDetails); ?></textarea>
                            <span class="field-hint">
                                Provide details relevant to your request. Maximum of 2,000 characters.
                            </span>
                        </div>

                        <div class="form-group full-width">
                            <label for="additionalInfo">Additional Information (Optional)</label>
                            <textarea
                                id="additionalInfo"
                                name="additional_info"
                                placeholder="Add any other information that may help with the review..."
                                maxlength="1000"
                                style="min-height: 90px;"
                            ><?php echo htmlspecialchars($formAdditionalInfo); ?></textarea>
                        </div>

                    </div>

                    <div class="form-actions">
                        <a href="../user_profile_page/userdashboard.php" class="btn btn-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary">Submit Request</button>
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

        <p>Together in service, united in helping the community.</p>

        <p>
            &copy; <?php echo date("Y"); ?> Bayanihan Hub. All rights reserved.
        </p>
    </footer>

</div>
</body>
</html>