<?php
// logout.php — destroys session and redirects to login
session_start();
require_once __DIR__ . '/db.php';

// Clear all session data
$_SESSION = [];

// Destroy the session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Clear remember-me cookie if set
if (isset($_COOKIE['remember_token'])) {
    setcookie('remember_token', '', time() - 3600, BASE_URL ?: '/');
}

session_destroy();
redirect('/login.php?msg=logged_out');
?>

