<?php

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
        <img src="Logo.png" alt="Bayanihan Hub Logo" class="logo">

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
                    your Bayanihan Hub account. We’ll guide you through
                    the password recovery process.
                </p>

                <form action="verify_otp.php" method="get">
                    <div class="form-group">
                        <label for="email">Registered Email Address</label>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            placeholder="Enter your registered email"
                            autocomplete="email"
                            required
                        >

                        <div class="hint">
                            Please use the same email address you provided
                            during registration.
                        </div>
                    </div>

                    <button class="primary-button" type="submit">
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
</body>
</html>