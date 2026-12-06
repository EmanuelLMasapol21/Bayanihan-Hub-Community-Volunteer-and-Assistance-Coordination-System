<?php
session_start();
date_default_timezone_set('Asia/Manila');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Password Reset Successful | Bayanihan Hub</title>
<link rel="stylesheet" href="password_reset_success.css">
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

            <section class="auth-panel success-panel">

                <div class="success-mark" aria-hidden="true">
                    &#10003;
                </div>

                <div class="eyebrow">PASSWORD UPDATED</div>

                <h2>Password Reset Successful!</h2>

                <p class="intro">
                    Your password has been successfully changed.
                    You can now return to the Login Page and access your
                    Bayanihan Hub account using your new password.
                </p>

                <div class="note">
                    For your account's safety, keep your new password
                    private and do not share it with anyone.
                </div>

                <a class="primary-button button-link" href="../login.php">
                    BACK TO LOGIN
                </a>

                <div class="security-note">
                    Thank you for being part of Bayanihan Hub.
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
</body>
</html>