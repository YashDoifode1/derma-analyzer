<?php
require_once '../../config/database.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    echo json_encode(['success' => false, 'error' => 'Invalid data']);
    exit();
}

$conn = getDBConnection();

// Update each setting
$settings = [
    'api_token' => $data['api_token'] ?? '',
    'api_url' => $data['api_url'] ?? '',
    'api_timeout' => $data['api_timeout'] ?? '30',
    'demo_mode_message' => $data['demo_mode_message'] ?? 'Using simulated results for demonstration'
];

$success = true;
$error = '';

foreach ($settings as $key => $value) {
    $stmt = $conn->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = ?");
    $stmt->bind_param("ss", $value, $key);
    if (!$stmt->execute()) {
        $success = false;
        $error = "Failed to update $key";
        break;
    }
    $stmt->close();
}

// Log the action
if ($success) {
    $user_id = $_SESSION['user_id'];
    $action = 'updated_api_settings';
    $ip = $_SERVER['REMOTE_ADDR'];
    $agent = $_SERVER['HTTP_USER_AGENT'];
    
    $stmt = $conn->prepare("INSERT INTO user_activity_logs (user_id, action, ip_address, user_agent) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("isss", $user_id, $action, $ip, $agent);
    $stmt->execute();
    $stmt->close();
}

$conn->close();

echo json_encode(['success' => $success, 'error' => $error]);
?>