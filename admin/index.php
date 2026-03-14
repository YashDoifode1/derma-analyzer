<?php
// Load configuration and session
require_once '../config/database.php';

// If user is logged in → go to dashboard
if (isLoggedIn()) {
    header("Location: dashboard.php");
    exit();
}

// If not logged in → go to login page
header("Location: login.php");
exit();
?>