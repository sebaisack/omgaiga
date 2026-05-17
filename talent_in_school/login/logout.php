<?php
session_start();

// Optional: Log logout
error_log("User logged out: " . ($_SESSION['user_name'] ?? 'unknown'));

// Destroy session
session_unset();
session_destroy();

// Clear session cookie
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time() - 3600, '/');
}

// Redirect to login with force_login to ensure clean state
header("Location: unified_login.php?force_login=1");
exit;
?>