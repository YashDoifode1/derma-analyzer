<?php
session_start();

// Log logout activity if user was logged in
if (isset($_SESSION['user_id'])) {
    require_once '../config/database.php';
    $conn = getDBConnection();
    
    $user_id = $_SESSION['user_id'];
    $action = 'admin_logout';
    $ip = $_SERVER['REMOTE_ADDR'];
    $agent = $_SERVER['HTTP_USER_AGENT'];
    
    $stmt = $conn->prepare("INSERT INTO user_activity_logs (user_id, action, ip_address, user_agent) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("isss", $user_id, $action, $ip, $agent);
    $stmt->execute();
    $stmt->close();
    $conn->close();
}

// Clear all session data
$_SESSION = array();

// Destroy the session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Destroy the session
session_destroy();

// Redirect to admin login
header('Location: login.php?message=logged_out');
exit();
?>