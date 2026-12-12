<?php
session_start();
date_default_timezone_set('Asia/Manila');
require_once '../../db_connect.php';
require_once '../../send_otp.php';

// 1. GUARD: User must have passed OTP verification first
if (empty($_SESSION['reset_user_id']) || empty($_SESSION['reset_verified'])) {
    header("Location: ../forgot_password.php");
    exit;
}

$resetUserId = (int)$_SESSION['reset_user_id'];
$resetEmail  = $_SESSION['reset_email'] ?? '';
$errorMessage = '';

// 2. HANDLE NEW PASSWORD SUBMISSION
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newPassword     = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).{8,}$/', $newPassword)) {
        $errorMessage = 'New password must be at least 8 characters and include an uppercase letter, a lowercase letter, a number, and a special character.';
    } elseif ($newPassword !== $confirmPassword) {
        $errorMessage = 'New Password and Confirm New Password do not match.';
    } else {
        try {
            // Check that the new password is not the same as the current password
            $currStmt = $conn->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
            $currStmt->bind_param("i", $resetUserId);
            $currStmt->execute();
            $currUser = $currStmt->get_result()->fetch_assoc();
            $currStmt->close();

            if ($currUser && password_verify($newPassword, $currUser['password'])) {
                $errorMessage = 'Please choose a new password that is different from your current password.';
            } else {
                $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

                // Update password and clear reset_token / reset_expires so the code cannot be reused
                $updStmt = $conn->prepare(
                    "UPDATE users
                     SET password = ?, reset_token = NULL, reset_expires = NULL
                     WHERE id = ?"
                );
                $updStmt->bind_param("si", $hashedPassword, $resetUserId);

                if ($updStmt->execute()) {
                    $updStmt->close();

                    // Record password reset in activity_logs
                    try {
                        $logStmt = $conn->prepare(
                            "INSERT INTO activity_logs (user_id, module, action, details)
                             VALUES (?, 'Account & Security', 'Password reset completed', ?)"
                        );
                        if ($logStmt) {
                            $details = "Reset account password via OTP recovery ({$resetEmail})";
                            $logStmt->bind_param("is", $resetUserId, $details);
                            $logStmt->execute();
                            $logStmt->close();
                        }
                    } catch (Throwable $e) {
                        // Ignore if activity_logs query fails
                    }

                    // Send password change confirmation email via PHPMailer
                    sendBulkNotificationEmails(
                        $conn,
                        [$resetUserId],
                        'Account Security Alert',
                        'Your Bayanihan Hub Password Was Changed',
                        'Your Bayanihan Hub account password was successfully reset on ' . date('M d, Y \a\t h:i A') . '. If you did not make this change, please contact a system administrator immediately.'
                    );

                    // Clear recovery session variables and regenerate session ID
                    unset(
                        $_SESSION['reset_user_id'],
                        $_SESSION['reset_email'],
                        $_SESSION['reset_otp_demo'],
                        $_SESSION['reset_verified'],
                        $_SESSION['otp_attempts']
                    );
                    session_regenerate_id(true);

                    header("Location: password_reset_success.php");
                    exit;
                } else {
                    $errorMessage = 'Unable to update your password right now. Please try again.';
                    $updStmt->close();
                }
            }
        } catch (Throwable $e) {
            $errorMessage = 'Unable to reset password right now. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reset Password | Bayanihan Hub</title>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<link rel="stylesheet" href="reset_password_updated.css">

</head>

<body>
<div class="page">

    <header class="header">
        <img src="../../Logo.png" alt="Bayanihan Hub Logo" class="logo">

        <div class="brand">
            <h1>Bayanihan Hub</h1>
            <p>Community Volunteer and Assistance Coordination System</p>
        </div>
    </header>

    <main class="main">
        <div class="auth-wrapper">

            <section class="welcome-panel">
                <div class="welcome-mark" aria-hidden="true">🤝</div>
                <div class="small-label">Together, We Help</div>

                <h2>Here for Our Community</h2>

                <p>
                    Your Bayanihan Hub account helps you connect with
                    community assistance and volunteer opportunities.
                    Follow the steps to securely regain access to your account.
                </p>
            </section>

            <section class="auth-panel">
                <a class="back-link" href="verify_otp.php">
                    &#8592; BACK
                </a>

                <div class="steps">
                    <span class="active"></span>
                    <span class="active"></span>
                    <span class="active"></span>
                </div>

                <div class="eyebrow">CREATE NEW CREDENTIALS</div>
                <h2>Reset Password</h2>

                <p class="intro">
                    Create a new password for your Bayanihan Hub account.
                    Make sure it is strong and easy for you to remember.
                </p>

                <?php if ($errorMessage !== ''): ?>
                    <div role="alert" aria-live="polite" style="padding:10px 14px; margin-bottom:14px; border-radius:6px; background:#fdecea; border-left:4px solid #c62828; color:#b71c1c; font-size:14px;">
                        <?php echo htmlspecialchars($errorMessage); ?>
                    </div>
                <?php endif; ?>

                <form action="reset_password_updated.php" method="POST" id="resetForm">

                    <div class="form-group">
                        <label for="password">New Password</label>

                        <div class="input-wrap">
                            <input
                                class="has-toggle"
                                type="password"
                                id="password"
                                name="password"
                                placeholder="Create a strong new password"
                                minlength="8"
                                pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).{8,}"
                                title="Must be at least 8 characters and include an uppercase letter, a lowercase letter, a number, and a special character."
                                autocomplete="new-password"
                                required
                            >

                            <button type="button" class="password-toggle" data-target="password" aria-label="Show password" aria-pressed="false">
                                <i class="fa-solid fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>

                        <div class="hint">
                            Must be at least 8 characters with uppercase, lowercase, number, and symbol (e.g., <code>Bayanihan@2026</code>).
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">
                            Confirm New Password
                        </label>

                        <div class="input-wrap">
                            <input
                                class="has-toggle"
                                type="password"
                                id="confirm_password"
                                name="confirm_password"
                                placeholder="Re-enter new password"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >

                            <button type="button" class="password-toggle" data-target="confirm_password" aria-label="Show confirm password" aria-pressed="false">
                                <i class="fa-solid fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>

                    <button class="primary-button" id="resetBtn" type="submit">
                        RESET PASSWORD
                    </button>

                </form>

                <div class="security-note">
                    Choose a password that you do not use for other
                    websites or accounts.
                </div>
            </section>

        </div>
    </main>

    <footer class="footer">
        <strong>
            Bayanihan Hub: Community Volunteer and Assistance Coordination System
        </strong>
        <br>
        © <?php echo date('Y'); ?> Bayanihan Hub. All Rights Reserved.
    </footer>

</div>
<script src="reset_password_updated.js"></script>
</body>
</html>