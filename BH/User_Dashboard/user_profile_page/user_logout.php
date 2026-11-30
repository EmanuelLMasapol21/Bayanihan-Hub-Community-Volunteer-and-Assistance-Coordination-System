<?php

if (session_status() === PHP_SESSION_NONE) {
    // Use the existing PHP session name and cookie settings.
    session_start();
}

// Remove all data stored in the current session.
$_SESSION = [];

// Invalidate the session cookie in the browser.
if (ini_get("session.use_cookies")) {
    $cookieParams = session_get_cookie_params();

    setcookie(
        session_name(),
        "",
        time() - 42000,
        $cookieParams["path"] ?: "/",
        $cookieParams["domain"] ?? "",
        (bool) ($cookieParams["secure"] ?? false),
        (bool) ($cookieParams["httponly"] ?? true)
    );
}

// Destroy the server-side session.
session_destroy();

// Send the visitor back to the login page.
header("Location: ../../Login_Register/login.php");
exit;
?>
