<?php
require_once '../config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

if (is_logged_in()) {
    $user_id = $_SESSION['user_id'];
    
    // Log activity
    log_activity($user_id, 'logout', 'User logged out', "IP: {$_SERVER['REMOTE_ADDR']}");
    
    // Clear remember token
    if (isset($_COOKIE['remember_token'])) {
        $conn->query("UPDATE users SET remember_token = NULL WHERE id = $user_id");
        setcookie('remember_token', '', time() - 3600, '/');
    }
    
    // Clear all session data
    $_SESSION = array();
    
    // Destroy session
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    
    session_destroy();
}

// Redirect to home page
header('Location: ../index.php');
exit;
?>