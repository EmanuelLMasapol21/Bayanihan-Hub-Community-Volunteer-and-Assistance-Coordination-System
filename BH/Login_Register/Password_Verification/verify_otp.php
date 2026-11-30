<?php
session_start();
date_default_timezone_set('Asia/Manila');
require_once '../../db_connect.php';

// 1. GUARD: Must come from forgot_password.php with an active recovery session
if (empty($_SESSION['reset_user_id']) || empty($_SESSION['reset_email'])) {
    header("Location: ../forgot_password.php");
    exit;
}

$resetUserId = (int)$_SESSION['reset_user_id'];
$resetEmail  = $_SESSION['reset_email'];
$demoOtp     = $_SESSION['reset_otp_demo'] ?? '';
$errorMessage = '';

// 2. HANDLE 6-DIGIT OTP VERIFICATION
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $digits = [
        trim($_POST['otp1'] ?? ''),
        trim($_POST['otp2'] ?? ''),
        trim($_POST['otp3'] ?? ''),
        trim($_POST['otp4'] ?? ''),
        trim($_POST['otp5'] ?? ''),
        trim($_POST['otp6'] ?? '')
    ];
    $enteredOtp = implode('', $digits);

    if (!preg_match('/^\d{6}$/', $enteredOtp)) {
        $errorMessage = 'Please enter all 6 numeric digits of your verification code.';
    } else {
        try {
            $stmt = $conn->prepare(
                "SELECT reset_token, reset_expires
                 FROM users
                 WHERE id = ?
                 LIMIT 1"
            );
            if ($stmt) {
                $stmt->bind_param("i", $resetUserId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$row || empty($row['reset_token'])) {
                    $errorMessage = 'No active verification code found. Please request a new OTP.';
                } elseif (!empty($row['reset_expires']) && strtotime($row['reset_expires']) < time()) {
                    $errorMessage = 'Your verification code has expired. Please click "Resend OTP" to get a new code.';
                } elseif (!hash_equals((string)$row['reset_token'], $enteredOtp)) {
                    $errorMessage = 'Invalid verification code. Please check the 6-digit code and try again.';
                } else {
                    $_SESSION['reset_verified'] = true;
                    header("Location: reset_password_updated.php");
                    exit;
                }
            }
        } catch (Throwable $e) {
            $errorMessage = 'Database error while verifying OTP. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Verify OTP | Bayanihan Hub</title>
<link rel="stylesheet" href="verify_otp.css">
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
                <a class="back-link" href="../forgot_password.php">
                    &#8592; BACK
                </a>

                <div class="steps">
                    <span class="active"></span>
                    <span class="active"></span>
                    <span></span>
                </div>

                <div class="eyebrow">ACCOUNT VERIFICATION</div>
                <h2>Verify OTP</h2>

                <p class="intro">
                    Enter the 6-digit One-Time Password (OTP) sent to
                    <strong><?php echo htmlspecialchars($resetEmail); ?></strong>
                    to verify your identity.
                </p>

                <?php if ($demoOtp !== ''): ?>
                    <div style="padding:10px 14px; margin-bottom:14px; border-radius:6px; background:#e8f4fd; border-left:4px solid #1976d2; color:#0d47a1; font-size:13px;">
                        <strong>Localhost Verification Code:</strong>
                        <span style="font-size:15px; font-weight:700; letter-spacing:2px;"><?php echo htmlspecialchars($demoOtp); ?></span>
                        (Valid for 15 minutes)
                    </div>
                <?php endif; ?>

                <?php if ($errorMessage !== ''): ?>
                    <div style="padding:10px 14px; margin-bottom:14px; border-radius:6px; background:#fdecea; border-left:4px solid #c62828; color:#b71c1c; font-size:14px;">
                        <?php echo htmlspecialchars($errorMessage); ?>
                    </div>
                <?php endif; ?>

                <form action="verify_otp.php" method="POST">
                    <div class="form-group">
                        <label for="otp1">One-Time Password</label>

                        <div class="otp-grid">
                            <input id="otp1" name="otp1" type="text"
                                inputmode="numeric" maxlength="1"
                                autocomplete="one-time-code"
                                aria-label="OTP digit 1" required>

                            <input name="otp2" type="text"
                                inputmode="numeric" maxlength="1"
                                aria-label="OTP digit 2" required>

                            <input name="otp3" type="text"
                                inputmode="numeric" maxlength="1"
                                aria-label="OTP digit 3" required>

                            <input name="otp4" type="text"
                                inputmode="numeric" maxlength="1"
                                aria-label="OTP digit 4" required>

                            <input name="otp5" type="text"
                                inputmode="numeric" maxlength="1"
                                aria-label="OTP digit 5" required>

                            <input name="otp6" type="text"
                                inputmode="numeric" maxlength="1"
                                aria-label="OTP digit 6" required>
                        </div>

                        <div class="hint">
                            Please enter all six digits of your verification code.
                        </div>
                    </div>

                    <button class="primary-button" type="submit">
                        VERIFY OTP
                    </button>
                </form>

                <div class="form-foot">
                    Didn't receive the code?
                    <a href="../forgot_password.php">Resend OTP</a>
                </div>

                <div class="security-note">
                    Your verification code should only be used by you.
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

<script src="verify_otp.js"></script>
</body>
</html>