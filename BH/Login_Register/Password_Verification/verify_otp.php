<?php
session_start();
date_default_timezone_set('Asia/Manila');
require_once '../../db_connect.php';
require_once '../../send_otp.php';

// 1. GUARD: Must come from forgot_password.php with an active recovery session
if (empty($_SESSION['reset_user_id']) || empty($_SESSION['reset_email'])) {
    header("Location: ../forgot_password.php");
    exit;
}

$resetUserId    = (int)$_SESSION['reset_user_id'];
$resetEmail     = $_SESSION['reset_email'];
$errorMessage   = '';
$successMessage = '';

// 2. HANDLE DIRECT RESEND OTP REQUEST
if (isset($_GET['resend']) && $_GET['resend'] === '1') {
    try {
        $uStmt = $conn->prepare("SELECT first_name FROM users WHERE id = ? LIMIT 1");
        if ($uStmt) {
            $uStmt->bind_param("i", $resetUserId);
            $uStmt->execute();
            $uRow = $uStmt->get_result()->fetch_assoc();
            $uStmt->close();

            if ($uRow) {
                $newOtp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $newExp = date('Y-m-d H:i:s', strtotime('+15 minutes'));

                $upd = $conn->prepare("UPDATE users SET reset_token = ?, reset_expires = ? WHERE id = ?");
                $upd->bind_param("ssi", $newOtp, $newExp, $resetUserId);

                if ($upd->execute()) {
                    $upd->close();
                    if (sendEmailOtp($resetEmail, $uRow['first_name'] ?? 'User', $newOtp)) {
                        $successMessage = 'A new 6-digit verification code has been sent to ' . $resetEmail . '.';
                    } else {
                        $errorMessage = 'Unable to send the verification email right now. Please check your SMTP settings or internet connection.';
                    }
                } else {
                    $errorMessage = 'Unable to generate a new verification code right now. Please try again.';
                    $upd->close();
                }
            }
        }
    } catch (Throwable $e) {
        $errorMessage = 'Database error while resending OTP. Please try again.';
    }
}

// 3. HANDLE 6-DIGIT OTP VERIFICATION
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
                    $errorMessage = 'No active verification code found. Please click "Resend OTP" to get a new code.';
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

                <?php if ($successMessage !== ''): ?>
                    <div style="padding:10px 14px; margin-bottom:14px; border-radius:6px; background:#e8f6ee; border-left:4px solid #2e7d32; color:#1b5e20; font-size:14px;">
                        <?php echo htmlspecialchars($successMessage); ?>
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
                    <a href="verify_otp.php?resend=1">Resend OTP</a>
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