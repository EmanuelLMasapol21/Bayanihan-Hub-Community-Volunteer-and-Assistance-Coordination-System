<?php
session_start();
date_default_timezone_set('Asia/Manila');
require_once '../db_connect.php';
require_once '../send_otp.php';

$errorMessage = '';
$emailInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailInput = strtolower(trim($_POST['email'] ?? ''));

    if ($emailInput === '') {
        $errorMessage = 'Please enter your registered email address.';
    } elseif (!filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
        $errorMessage = 'Please enter a valid email address.';
    } else {
        try {
            $stmt = $conn->prepare("SELECT id, first_name, email, status FROM users WHERE email = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("s", $emailInput);
                $stmt->execute();
                $user = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$user) {
                    $errorMessage = 'No Bayanihan Hub account was found with that email address.';
                } elseif (strtolower(trim((string)$user['status'])) !== 'active') {
                    // Keep plain text here; HTML output escapes it once below
                    $errorMessage = 'This account is currently ' . trim((string)$user['status']) . '. Please contact the administrator.';
                } else {
                    $userId    = (int)$user['id'];
                    $otpCode   = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                    $expiresAt = date('Y-m-d H:i:s', strtotime('+15 minutes'));

                    $updStmt = $conn->prepare("UPDATE users SET reset_token = ?, reset_expires = ? WHERE id = ?");
                    $updStmt->bind_param("ssi", $otpCode, $expiresAt, $userId);

                    if ($updStmt->execute()) {
                        $updStmt->close();

                        // Send real OTP email via PHPMailer
                        $emailSent = sendEmailOtp($user['email'], $user['first_name'], $otpCode);

                        if ($emailSent) {
                            session_regenerate_id(true);
                            $_SESSION['reset_user_id'] = $userId;
                            $_SESSION['reset_email']   = $user['email'];
                            $_SESSION['otp_attempts']  = 0;

                            // Log password reset request in activity_logs
                            try {
                                $logStmt = $conn->prepare("INSERT INTO activity_logs (user_id, module, action, details) VALUES (?, 'Account & Security', 'Requested password reset', ?)");
                                if ($logStmt) {
                                    $details = "Sent password reset verification code to {$user['email']}";
                                    $logStmt->bind_param("is", $userId, $details);
                                    $logStmt->execute();
                                    $logStmt->close();
                                }
                            } catch (Throwable $e) {
                                // Ignore if activity_logs query fails
                            }

                            header("Location: Password_Verification/verify_otp.php");
                            exit;
                        } else {
                            // Clear unused token if email delivery failed
                            $clearStmt = $conn->prepare("UPDATE users SET reset_token = NULL, reset_expires = NULL WHERE id = ?");
                            if ($clearStmt) {
                                $clearStmt->bind_param("i", $userId);
                                $clearStmt->execute();
                                $clearStmt->close();
                            }
                            $errorMessage = 'Unable to send the verification email right now. Please try again later.';
                        }
                    } else {
                        $updStmt->close();
                        $errorMessage = 'Unable to generate a verification code right now. Please try again.';
                    }
                }
            }
        } catch (Throwable $e) {
            $errorMessage = 'Unable to process your request right now. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Forgot Password | Bayanihan Hub</title>
<link rel="stylesheet" href="forgot_password.css">
</head>

<body>
<div class="page">

    <header class="header">
        <img src="../Logo.png" alt="Bayanihan Hub Logo" class="logo">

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

                <div class="eyebrow">ACCOUNT RECOVERY</div>
                <h2>Forgot Password?</h2>

                <p class="intro">
                    No worries! Enter the email address associated with
                    your Bayanihan Hub account. We’ll send a 6-digit
                    verification code to your inbox.
                </p>

                <?php if ($errorMessage !== ''): ?>
                    <div class="message error" role="alert" aria-live="polite" style="display:block; padding:10px 14px; margin-bottom:14px; border-radius:6px; background:#fdecea; border-left:4px solid #c62828; color:#b71c1c; font-size:14px;">
                        <?php echo htmlspecialchars($errorMessage); ?>
                    </div>
                <?php endif; ?>

                <form id="forgotForm" action="forgot_password.php" method="POST">
                    <div class="form-group">
                        <label for="email">Registered Email Address</label>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            value="<?php echo htmlspecialchars($emailInput); ?>"
                            placeholder="Enter your registered email"
                            autocomplete="email"
                            required
                        >

                        <div class="hint">
                            Please use the same email address you provided
                            during registration.
                        </div>
                    </div>

                    <button class="primary-button" id="submitBtn" type="submit">
                        CONTINUE
                    </button>
                </form>

                <div class="form-foot">
                    Remember your password?
                    <a href="login.php">Sign In</a>
                </div>

                <div class="security-note">
                    For your security, never share your account password
                    or verification code with anyone.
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
<script>
document.getElementById('forgotForm')?.addEventListener('submit', function () {
    const btn = document.getElementById('submitBtn');
    if (btn) {
        btn.disabled = true;
        btn.textContent = 'SENDING CODE...';
    }
});
</script>
</body>
</html>