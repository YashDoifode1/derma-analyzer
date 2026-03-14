<?php
require_once '../../config/database.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);

if (!isset($data['enabled'])) {
    echo json_encode(['success' => false, 'error' => 'Missing enabled parameter']);
    exit();
}

$enabled = $data['enabled'] ? 'true' : 'false';

$conn = getDBConnection();

$stmt = $conn->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = 'maintenance_mode'");
$stmt->bind_param("s", $enabled);

if ($stmt->execute()) {
    // Log the action
    $user_id = $_SESSION['user_id'];
    $action = $enabled === 'true' ? 'maintenance_enabled' : 'maintenance_disabled';
    $ip = $_SERVER['REMOTE_ADDR'];
    $agent = $_SERVER['HTTP_USER_AGENT'];
    
    $log_stmt = $conn->prepare("INSERT INTO user_activity_logs (user_id, action, ip_address, user_agent) VALUES (?, ?, ?, ?)");
    $log_stmt->bind_param("isss", $user_id, $action, $ip, $agent);
    $log_stmt->execute();
    $log_stmt->close();
    
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'error' => $stmt->error]);
}

$stmt->close();
$conn->close();
?>