<?php
require_once 'config/database.php';

echo "<h1>Testing Derma API Connection</h1>";

if (empty(HF_API_URL) || HF_API_URL === 'https://your-ngrok-url.ngrok-free.dev/predict') {
    echo "<p style='color: red;'>❌ Please update HF_API_URL in config/database.php with your ngrok URL</p>";
    exit;
}

echo "<p><strong>API URL:</strong> " . HF_API_URL . "</p>";

// Test connection
$ch = curl_init(HF_API_URL . "/health");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'ngrok-skip-browser-warning: true',
    'User-Agent: Mozilla/5.0'
]);

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);

if ($error) {
    echo "<p style='color: red;'>❌ Connection Error: $error</p>";
} elseif ($http_code == 200) {
    echo "<p style='color: green;'>✅ API is reachable! (HTTP $http_code)</p>";
    echo "<pre>" . print_r(json_decode($response, true), true) . "</pre>";
} else {
    echo "<p style='color: orange;'>⚠️ API returned HTTP $http_code</p>";
    echo "<p>Response: " . htmlspecialchars($response) . "</p>";
}
?>