<?php
require_once '../../config/database.php';
requireAdmin();

header('Content-Type: application/json');

$conn = getDBConnection();

// Get API settings
$settings = [];
$result = $conn->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('api_enabled', 'api_token', 'api_url')");
while ($row = $result->fetch_assoc()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}
$conn->close();

if ($settings['api_enabled'] !== 'true' || empty($settings['api_token'])) {
    echo json_encode([
        'success' => false,
        'error' => 'API is not enabled or token is missing'
    ]);
    exit();
}

// Test API with a simple image (base64 encoded 1x1 pixel)
$test_image = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

$start_time = microtime(true);

$ch = curl_init($settings['api_url']);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $test_image);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . $settings['api_token'],
    'Content-Type: application/octet-stream'
]);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curl_error = curl_error($ch);
$response_time = round((microtime(true) - $start_time) * 1000, 2);
curl_close($ch);

// Log the test
$conn = getDBConnection();
$user_id = $_SESSION['user_id'];
$action = 'api_test';
$ip = $_SERVER['REMOTE_ADDR'];
$agent = $_SERVER['HTTP_USER_AGENT'];
$details = json_encode(['http_code' => $http_code, 'response_time' => $response_time]);

$stmt = $conn->prepare("INSERT INTO user_activity_logs (user_id, action, ip_address, user_agent, details) VALUES (?, ?, ?, ?, ?)");
$stmt->bind_param("issss", $user_id, $action, $ip, $agent, $details);
$stmt->execute();
$stmt->close();
$conn->close();

if ($curl_error) {
    echo json_encode([
        'success' => false,
        'error' => 'Connection error: ' . $curl_error
    ]);
} elseif ($http_code === 200) {
    echo json_encode([
        'success' => true,
        'http_code' => $http_code,
        'response_time' => $response_time,
        'model' => $settings['api_url']
    ]);
} else {
    echo json_encode([
        'success' => false,
        'error' => 'API returned HTTP ' . $http_code,
        'http_code' => $http_code,
        'response_time' => $response_time
    ]);
}
?>