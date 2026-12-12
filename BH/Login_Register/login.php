<?php
session_start();
require_once '../db_connect.php';

// Redirect if already logged in
if (isset($_SESSION['user_id']) && isset($_SESSION['user_role'])) {
    if ($_SESSION['user_role'] === 'admin') {
        header("Location: ../Admin_Dashboard/dashboard_profile/admindashboard.php");
    } else {
        header("Location: ../User_Dashboard/user_profile_page/userdashboard.php");
    }
    exit;
}

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if (!$email || !$password) {
        $message = 'Please enter your email address and password.';
        $messageType = 'error';
    } else {
        $stmt = $conn->prepare("SELECT id, first_name, middle_name, last_name, email, account_type, role, status, password FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();

        if (!$user || !password_verify($password, $user['password'])) {
            $message = 'Invalid email address or password. Please check your credentials.';
            $messageType = 'error';
        } elseif (strtolower(trim($user['status'])) !== 'active') {
            $message = 'Your account is currently inactive. Please contact the administrator.';
            $messageType = 'error';
        } else {
            // Regenerate session ID to prevent session fixation attacks
            session_regenerate_id(true);

            // Record login timestamp
            $updateLogin = $conn->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
            $updateLogin->bind_param("i", $user['id']);
            $updateLogin->execute();
            $updateLogin->close();

            // Save user info in PHP Session
            $fullName = trim(implode(' ', array_filter([
                $user['first_name'],
                $user['middle_name'],
                $user['last_name']
            ])));

            $normalizedRole = strtolower(trim($user['role']));

            $_SESSION['user_id']      = $user['id'];
            $_SESSION['user_name']    = $fullName;
            $_SESSION['user_email']   = $user['email'];
            $_SESSION['account_type'] = ($normalizedRole === 'admin') ? 'Admin' : 'User';
            $_SESSION['user_role']    = $normalizedRole;

            // Redirect based on role
            if ($_SESSION['user_role'] === 'admin') {
                header("Location: ../Admin_Dashboard/dashboard_profile/admindashboard.php");
            } else {
                header("Location: ../User_Dashboard/user_profile_page/userdashboard.php");
            }
            exit;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Bayanihan Hub</title>
    <link rel="stylesheet" href="login.css">
</head>

<body>
<div class="page">

    <!-- HEADER -->
    <header class="header">

        <img src="../Logo.png"
             alt="Bayanihan Hub Logo"
             class="logo"
             onclick="window.location.href='../index.php'"
             title="Back to Home">

        <div class="brand">
            <h1 onclick="window.location.href='../index.php'" title="Back to Home">Bayanihan Hub</h1>
            <p>Community Volunteer and Assistance Coordination System</p>
        </div>

    </header>


    <!-- MAIN CONTENT -->
    <main class="main">

        <div class="login-wrapper">

            <!-- WELCOME SECTION -->
            <section class="welcome-panel">

                <div class="welcome-mark" aria-hidden="true">
                    🤝
                </div>

                <div class="small-label">
                    Together, We Help
                </div>

                <h2>Welcome to Bayanihan Hub!</h2>

                <p>
                    Connect with your community, request assistance,
                    and take part in meaningful volunteer activities.
                    Sign in to continue to your account.
                </p>

            </section>


            <!-- LOGIN FORM -->
            <section class="login-panel">

                <div class="eyebrow">
                    ACCOUNT ACCESS
                </div>

                <h2>Sign In</h2>

                <p class="intro">
                    Enter your registered email address and password
                    to access the system.
                </p>


                <div id="message"
                    class="message <?php echo htmlspecialchars($messageType); ?>"
                    role="alert"
                    aria-live="polite"><?php echo htmlspecialchars($message); ?></div>


                <form id="loginForm" method="POST" action="" autocomplete="on">

                    <!-- EMAIL -->
                    <div class="form-group">

                        <label for="email">
                            Email Address
                        </label>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            placeholder="Enter your email address"
                            autocomplete="username"
                            value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                            required
                        >

                    </div>


                    <!-- PASSWORD -->
                    <div class="form-group">

                        <label for="password">
                            Password
                        </label>

                        <div class="input-wrap">

                            <input
                                class="password-input"
                                type="password"
                                id="password"
                                name="password"
                                placeholder="Enter your password"
                                autocomplete="current-password"
                                required
                            >

                        </div>

                    </div>


                    <!-- OPTIONS -->
                    <div class="form-options">

                        <label class="remember">
                            <input type="checkbox" id="rememberEmail">
                            Remember email
                        </label>

                        <a href="forgot_password.php" class="forgot" id="forgotPassword">
                            Forgot password?
                        </a>

                    </div>


                    <!-- LOGIN BUTTON -->
                    <button
                        type="submit"
                        class="login-button"
                        id="loginButton">
                        LOGIN TO ACCOUNT
                    </button>

                    <div class="register-text">
                        Don't have an account?
                        <a href="register.php">Register here</a>
                    </div>

                </form>


                <div class="security-note">
                    Authorized users only. Please keep your account
                    credentials private.
                </div>

            </section>

        </div>

    </main>


    <!-- FOOTER -->
    <footer class="footer">

        <strong>
            Bayanihan Hub: Community Volunteer and Assistance Coordination System
        </strong>

        <br>

        © <?php echo date('Y'); ?> Bayanihan Hub. All Rights Reserved.

    </footer>

</div>

<script src="login.js"></script>

</body>
</html>