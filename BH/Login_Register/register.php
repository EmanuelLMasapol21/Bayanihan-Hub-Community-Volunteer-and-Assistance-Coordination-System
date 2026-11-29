<?php
session_start();
require_once '../db_connect.php';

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
    $firstName       = trim($_POST['firstName'] ?? '');
    $middleName      = trim($_POST['middleName'] ?? '');
    $lastName        = trim($_POST['lastName'] ?? '');
    $birthDate       = trim($_POST['birthDate'] ?? '');
    $gender          = trim($_POST['gender'] ?? '');
    $phone           = trim($_POST['phone'] ?? '');
    $email           = strtolower(trim($_POST['email'] ?? ''));
    $address         = trim($_POST['address'] ?? '');
    $accountType     = trim($_POST['accountType'] ?? '');
    $password        = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirmPassword'] ?? '';
    $terms           = isset($_POST['terms']);

    if (!$firstName || !$lastName || !$birthDate || !$gender || !$phone || !$email || !$address || !$accountType || !$password || !$confirmPassword) {
        $message = 'Please complete all required fields.';
        $messageType = 'error';
    } elseif (!preg_match('/^09[0-9]{9}$/', $phone)) {
        $message = 'Please enter a valid 11-digit Philippine mobile number starting with 09.';
        $messageType = 'error';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Please enter a valid email address.';
        $messageType = 'error';
    } elseif (strlen($password) < 8) {
        $message = 'Password must contain at least 8 characters.';
        $messageType = 'error';
    } elseif ($password !== $confirmPassword) {
        $message = 'Password and Confirm Password do not match.';
        $messageType = 'error';
    } elseif (!$terms) {
        $message = 'Please agree to the Privacy Policy before registering.';
        $messageType = 'error';
    } else {
        // Check if email already exists in MySQL
        $checkStmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $checkStmt->bind_param("s", $email);
        $checkStmt->execute();
        $checkStmt->store_result();

        if ($checkStmt->num_rows > 0) {
            $message = 'This email address is already registered. Please use another email or sign in.';
            $messageType = 'error';
        } else {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            $role = 'user';
            $status = 'active';

            $insertStmt = $conn->prepare(
                "INSERT INTO users (first_name, middle_name, last_name, birth_date, gender, phone, email, address, account_type, role, status, password)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $insertStmt->bind_param(
                "ssssssssssss",
                $firstName,
                $middleName,
                $lastName,
                $birthDate,
                $gender,
                $phone,
                $email,
                $address,
                $accountType,
                $role,
                $status,
                $hashedPassword
            );

            if ($insertStmt->execute()) {
                $message = 'Registration successful! Redirecting to Login Page...';
                $messageType = 'success';
                header("refresh:2;url=login.php");
            } else {
                $message = 'Database error: Unable to create account. Please try again.';
                $messageType = 'error';
            }
            $insertStmt->close();
        }
        $checkStmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Register | Bayanihan Hub</title>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<link rel="stylesheet" href="register.css">
</head>

<body>

<div class="page">

    <!-- HEADER -->
    <header class="header">

        <img src="Logo.png"
             alt="Bayanihan Hub Logo"
             class="logo">

        <div class="brand">
            <h1>Bayanihan Hub</h1>
            <p>Community Volunteer and Assistance Coordination System</p>
        </div>

    </header>


    <!-- MAIN CONTENT -->
    <main class="main">

        <div class="register-container">

            <!-- FORM HEADING -->
            <div class="register-heading">

                <div class="eyebrow">JOIN OUR COMMUNITY</div>

                <h2>Create Your Account</h2>

                <p>
                    Register to become part of Bayanihan Hub.
                    Provide your information below to get started.
                </p>

            </div>


            <!-- REGISTRATION FORM -->
            <form class="register-form" id="registerForm" method="POST" action="">

                <div id="message"
                    class="message <?php echo htmlspecialchars($messageType); ?>"
                    role="alert"
                    aria-live="polite"><?php echo htmlspecialchars($message); ?></div>


                <!-- PERSONAL INFORMATION -->
                <h3 class="section-title">
                    Personal Information
                </h3>

                <div class="form-grid">

                    <div class="form-group">
                        <label for="firstName">First Name <span class="required">*</span></label>
                        <input type="text" id="firstName" name="firstName" placeholder="Enter first name" required>
                    </div>

                    <div class="form-group">
                        <label for="lastName">Last Name <span class="required">*</span></label>
                        <input type="text" id="lastName" name="lastName" placeholder="Enter last name" required>
                    </div>

                    <div class="form-group">
                        <label for="middleName">Middle Name</label>
                        <input type="text" id="middleName" name="middleName" placeholder="Enter middle name (optional)">
                    </div>

                    <div class="form-group">
                        <label for="birthDate">Date of Birth <span class="required">*</span></label>
                        <input type="date" id="birthDate" name="birthDate" required>
                    </div>

                    <div class="form-group">
                        <label for="gender">Gender <span class="required">*</span></label>
                        <select id="gender" name="gender" required>
                            <option value="">Select gender</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                            <option value="Prefer not to say">Prefer not to say</option>
                        </select>
                    </div>

                </div>


                <!-- CONTACT INFORMATION -->
                <h3 class="section-title">
                    Contact Information
                </h3>

                <div class="form-grid">

                    <div class="form-group">
                        <label for="phone">
                            Contact Number <span class="required">*</span>
                        </label>

                        <input type="tel"
                            id="phone"
                            name="phone"
                            placeholder="e.g. 09XXXXXXXXX"
                            pattern="09[0-9]{9}" maxlength="11"
                            title="Enter an 11-digit Philippine mobile number starting with 09"
                            value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="email">Email Address <span class="required">*</span></label>
                        <input type="email" id="email" name="email" placeholder="Enter your email address"
                               value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
                    </div>

                    <div class="form-group full">
                        <label for="address">Complete Address <span class="required">*</span></label>
                        <textarea id="address" name="address" placeholder="House number, street, barangay, municipality/city, province" required><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
                    </div>
                </div>

                <!-- ACCOUNT TYPE -->
                <h3 class="section-title">Account Type</h3>
                <div class="form-group">
                    <label>Select your participation type <span class="required">*</span></label>
                    <div class="account-options">
                        <label class="account-option">
                            <input type="radio" name="accountType" value="Resident" <?php echo (($_POST['accountType'] ?? '') === 'Resident') ? 'checked' : ''; ?> required>
                            <span>Resident <small>Access community assistance services.</small></span>
                        </label>

                        <label class="account-option">
                            <input type="radio" name="accountType" value="Volunteer" <?php echo (($_POST['accountType'] ?? '') === 'Volunteer') ? 'checked' : ''; ?>>
                            <span>Volunteer <small>Participate in community activities.</small></span>
                        </label>

                        <label class="account-option">
                            <input type="radio" name="accountType" value="Both" <?php echo (($_POST['accountType'] ?? '') === 'Both') ? 'checked' : ''; ?>>
                            <span>Both <small>Access services and volunteer opportunities.</small></span>
                        </label>
                    </div>
                </div>

                <!-- ACCOUNT SECURITY -->
                <h3 class="section-title">Account Security</h3>
                <div class="form-grid">
                    <div class="form-group">
                        <label for="password">Password <span class="required">*</span></label>
                        <div class="input-wrap">
                            <input type="password" id="password" name="password" class="password-input"
                                   placeholder="Create a password" minlength="8" autocomplete="new-password" required>
                            <button type="button" class="toggle-password" data-target="password" aria-label="Show password" aria-pressed="false">
                                <i class="fa-solid fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="confirmPassword">Confirm Password <span class="required">*</span></label>
                        <div class="input-wrap">
                            <input type="password" id="confirmPassword" name="confirmPassword" class="password-input"
                                   placeholder="Confirm your password" minlength="8" autocomplete="new-password" required>
                            <button type="button" class="toggle-password" data-target="confirmPassword" aria-label="Show confirm password" aria-pressed="false">
                                <i class="fa-solid fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- TERMS -->
                <label class="terms">
                    <input type="checkbox" id="terms" name="terms" required>
                    <span>
                        I confirm that the information provided is accurate and that I agree to the system's
                        <a href="#" id="privacyLink">Privacy Policy</a>.
                    </span>
                </label>

                <button type="submit" class="register-button"
                        id="registerButton">
                    CREATE ACCOUNT
                </button>


                <!-- LOGIN LINK -->
                <div class="login-link">
                    Already have an account?
                    <a href="login.php">Sign In</a>
                </div>

            </form>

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

<!-- PRIVACY POLICY MODAL -->
<div class="privacy-modal" id="privacyModal" role="dialog" aria-modal="true" aria-labelledby="privacyTitle">
    <div class="privacy-modal-content">
        <div class="privacy-modal-header">
            <h2 id="privacyTitle"><i class="fa-solid fa-shield-halved"></i> Bayanihan Hub Privacy Policy</h2>
            <button type="button" class="privacy-close" id="privacyClose" aria-label="Close privacy policy">&times;</button>
        </div>

        <p><strong>Effective Date:</strong> November 2026</p>
        <p>Bayanihan Hub: Community Volunteer and Assistance Coordination System respects your privacy. This policy explains what information is collected when you register, why it is used, and how it is handled within the system.</p>

        <h3>1. Information We Collect</h3>
        <p>When you create an account, the system may ask for your name, date of birth, gender, phone number, email address, home address, account type, and password. The system may also record information related to assistance requests, volunteer activities, attendance, and your use of system features.</p>

        <h3>2. How We Use Your Information</h3>
        <ul>
            <li>To create, identify, and manage your Bayanihan Hub account.</li>
            <li>To process and coordinate community assistance requests.</li>
            <li>To organize volunteer registration, activities, assignments, and attendance.</li>
            <li>To send relevant announcements and system notifications.</li>
            <li>To maintain system records and help protect the system from unauthorized use.</li>
        </ul>

        <h3>3. Storage and Protection</h3>
        <p>In this current prototype, registration information is stored in the browser's local storage on the device and browser where the account is created. It is not automatically available on another device or browser. Anyone with access to that browser or device may be able to access locally stored information. Do not use real or highly sensitive personal information in a demonstration or testing environment.</p>
        <p>When the system is connected to a production database, appropriate technical and organizational safeguards should be implemented to protect personal information against unauthorized access, loss, alteration, or disclosure.</p>

        <h3>4. Sharing of Information</h3>
        <p>Personal information should only be accessed by authorized Bayanihan Hub administrators or personnel who need it to perform community coordination and system administration tasks. Information should not be sold or disclosed to unrelated parties. It may be disclosed when required by applicable law or with the user's appropriate authorization.</p>

        <h3>5. Data Retention and Deletion</h3>
        <p>Information should be kept only for as long as it is needed for the purposes described in this policy or as required by applicable rules. Because this prototype uses browser local storage, clearing browser data may remove stored records. Contact the system administrator for assistance with account information or records.</p>

        <h3>6. Your Choices and Rights</h3>
        <p>You are responsible for providing accurate information. You may contact the system administrator to ask about your personal information, request correction of inaccurate details, or raise a concern about how your information is used, subject to applicable laws and system procedures.</p>

        <h3>7. Changes to This Policy</h3>
        <p>This Privacy Policy may be updated when Bayanihan Hub features or data-handling practices change. The latest version should be made available through the registration page.</p>

        <h3>8. Contact</h3>
        <p>For questions, concerns, or requests about this Privacy Policy or your personal information, please contact the Bayanihan Hub system administrator through the appropriate community or system communication channel.</p>

        <div class="privacy-modal-footer">
            <button type="button" class="privacy-done" id="privacyDone">Close</button>
        </div>
    </div>
</div>
<script src="register.js"></script>
</body>
</html>