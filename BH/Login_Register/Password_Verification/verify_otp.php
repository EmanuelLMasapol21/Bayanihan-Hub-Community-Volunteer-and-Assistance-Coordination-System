<?php

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Verify OTP | Bayanihan Hub</title>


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
                <a class="back-link" href="forgot_password.php">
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
                    your registered email address to verify your identity.
                </p>

                <form action="reset_password.php" method="get">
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
                    <a href="forgot_password.php">Resend OTP</a>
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



</body>
</html>