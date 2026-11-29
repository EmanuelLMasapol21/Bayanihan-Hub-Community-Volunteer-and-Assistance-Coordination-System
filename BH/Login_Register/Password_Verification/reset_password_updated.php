<?php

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

                <form action="password_reset_success.php" method="post" id="resetForm">

                    <div class="form-group">
                        <label for="password">New Password</label>

                        <div class="input-wrap">
                            <input
                                class="has-toggle"
                                type="password"
                                id="password"
                                name="password"
                                placeholder="Enter new password"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >

                            <button type="button" class="password-toggle" data-target="password" aria-label="Show password" aria-pressed="false">
                                <i class="fa-solid fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>

                        <div class="hint">
                            Use at least 8 characters.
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

                    <button class="primary-button" type="submit">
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