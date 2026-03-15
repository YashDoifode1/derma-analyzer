<?php
$page_title = 'API Settings';
$page_subtitle = 'Configure Derma AI Analyzer integration';
require_once 'includes/header.php';
requireAdmin();

$conn = getDBConnection();

// Handle form submission
$message = '';
$error = '';

// Handle reset to defaults
if (isset($_GET['reset'])) {
    $defaults = [
        'api_enabled' => 'true',
        'api_url' => 'https://your-ngrok-url.ngrok-free.dev',
        'api_timeout' => '30',
        'demo_mode_message' => 'Using simulated results for demonstration',
        'api_cache_enabled' => 'false',
        'api_cache_ttl' => '3600',
        'api_max_retries' => '3',
        'api_rate_limit' => '100',
        'api_fallback_mode' => 'mock',
        'api_health_check_interval' => '300',
        'api_auto_disable_on_failure' => 'true',
        'api_notify_on_failure' => 'true',
        'object_detection_enabled' => 'true',
        'object_detection_threshold' => '0.5',
        'skin_detection_threshold' => '0.15',
        'show_object_suggestions' => 'true',
        'log_object_detections' => 'true'
    ];
    
    $success = true;
    foreach ($defaults as $key => $value) {
        $stmt = $conn->prepare("INSERT INTO system_settings (setting_key, setting_value, setting_type, description) 
                                VALUES (?, ?, 'text', ?) 
                                ON DUPLICATE KEY UPDATE setting_value = ?");
        $desc = getSettingDescription($key);
        $stmt->bind_param("ssss", $key, $value, $desc, $value);
        if (!$stmt->execute()) {
            $success = false;
            $error = "Failed to reset $key";
            break;
        }
        $stmt->close();
    }
    
    if ($success) {
        logAdminAction($conn, 'reset_api_settings', 'Reset API settings to defaults');
        $message = "API settings reset to defaults successfully";
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Update settings
    $settings = [
        'api_enabled' => isset($_POST['api_enabled']) ? 'true' : 'false',
        'api_url' => rtrim($_POST['api_url'] ?? '', '/'),
        'api_timeout' => $_POST['api_timeout'] ?? '30',
        'demo_mode_message' => $_POST['demo_mode_message'] ?? 'Using simulated results for demonstration',
        'api_cache_enabled' => isset($_POST['api_cache_enabled']) ? 'true' : 'false',
        'api_cache_ttl' => $_POST['api_cache_ttl'] ?? '3600',
        'api_max_retries' => $_POST['api_max_retries'] ?? '3',
        'api_rate_limit' => $_POST['api_rate_limit'] ?? '100',
        'api_fallback_mode' => $_POST['api_fallback_mode'] ?? 'mock',
        'api_health_check_interval' => $_POST['api_health_check_interval'] ?? '300',
        'api_auto_disable_on_failure' => isset($_POST['api_auto_disable_on_failure']) ? 'true' : 'false',
        'api_notify_on_failure' => isset($_POST['api_notify_on_failure']) ? 'true' : 'false',
        'object_detection_enabled' => isset($_POST['object_detection_enabled']) ? 'true' : 'false',
        'object_detection_threshold' => $_POST['object_detection_threshold'] ?? '0.5',
        'skin_detection_threshold' => $_POST['skin_detection_threshold'] ?? '0.15',
        'show_object_suggestions' => isset($_POST['show_object_suggestions']) ? 'true' : 'false',
        'log_object_detections' => isset($_POST['log_object_detections']) ? 'true' : 'false'
    ];
    
    $success = true;
    foreach ($settings as $key => $value) {
        $stmt = $conn->prepare("INSERT INTO system_settings (setting_key, setting_value, setting_type) 
                                VALUES (?, ?, 'text') 
                                ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->bind_param("sss", $key, $value, $value);
        if (!$stmt->execute()) {
            $success = false;
            $error = "Failed to update $key";
            break;
        }
        $stmt->close();
    }
    
    if ($success) {
        logAdminAction($conn, 'updated_api_settings', 'Updated API configuration');
        $message = "API settings updated successfully";
    }
}

// Get current settings
$settings = [];
$result = $conn->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key LIKE 'api_%' OR setting_key LIKE 'object_%' OR setting_key LIKE 'skin_%' OR setting_key = 'demo_mode_message'");
while ($row = $result->fetch_assoc()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// Set defaults if not set
$defaults = [
    'api_enabled' => 'true',
    'api_url' => '',
    'api_timeout' => '30',
    'demo_mode_message' => 'Using simulated results for demonstration',
    'api_cache_enabled' => 'false',
    'api_cache_ttl' => '3600',
    'api_max_retries' => '3',
    'api_rate_limit' => '100',
    'api_fallback_mode' => 'mock',
    'api_health_check_interval' => '300',
    'api_auto_disable_on_failure' => 'true',
    'api_notify_on_failure' => 'true',
    'object_detection_enabled' => 'true',
    'object_detection_threshold' => '0.5',
    'skin_detection_threshold' => '0.15',
    'show_object_suggestions' => 'true',
    'log_object_detections' => 'true'
];

foreach ($defaults as $key => $value) {
    if (!isset($settings[$key])) {
        $settings[$key] = $value;
    }
}

// Test API connection
$test_result = null;
if (isset($_GET['test'])) {
    $test_result = testAPIConnection($settings);
}

// Get API statistics
$stats = getAPIStatistics($conn);

// Get object detection statistics
$object_stats = getObjectDetectionStatistics($conn);

$conn->close();

function getSettingDescription($key) {
    $descriptions = [
        'api_enabled' => 'Enable/disable AI API integration',
        'api_url' => 'Your ngrok URL for the Derma AI Analyzer',
        'api_timeout' => 'Maximum time to wait for API response',
        'demo_mode_message' => 'Message shown to users in demo mode',
        'api_cache_enabled' => 'Cache API responses for better performance',
        'api_cache_ttl' => 'How long to keep cached results',
        'api_max_retries' => 'Number of retry attempts on failure',
        'api_rate_limit' => 'Maximum API calls per hour',
        'api_fallback_mode' => 'Behavior when API fails',
        'api_health_check_interval' => 'How often to check API health (seconds)',
        'api_auto_disable_on_failure' => 'Auto-disable API after repeated failures',
        'api_notify_on_failure' => 'Send notifications on API failure',
        'object_detection_enabled' => 'Enable detection of non-skin objects (QR codes, chairs, etc.)',
        'object_detection_threshold' => 'Minimum confidence to classify as object (0-1)',
        'skin_detection_threshold' => 'Minimum skin percentage to consider as skin image',
        'show_object_suggestions' => 'Show helpful suggestions for detected objects',
        'log_object_detections' => 'Log non-skin image uploads for analysis'
    ];
    return $descriptions[$key] ?? '';
}

function testAPIConnection($settings) {
    if (empty($settings['api_url'])) {
        return ['success' => false, 'message' => 'API URL not configured'];
    }
    
    $api_url = $settings['api_url'] . '/health';
    
    $ch = curl_init($api_url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'ngrok-skip-browser-warning: true',
        'User-Agent: Mozilla/5.0'
    ]);
    
    $start_time = microtime(true);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    $response_time = round((microtime(true) - $start_time) * 1000, 2);
    curl_close($ch);
    
    if ($curl_error) {
        return ['success' => false, 'message' => 'Connection error: ' . $curl_error];
    }
    
    $data = json_decode($response, true);
    
    if ($http_code === 200) {
        return [
            'success' => true,
            'message' => 'API connection successful!',
            'response_time' => $response_time,
            'http_code' => $http_code,
            'data' => $data
        ];
    } elseif ($http_code === 404) {
        return ['success' => false, 'message' => 'API endpoint not found. Check your URL.'];
    } elseif ($http_code === 502 || $http_code === 503) {
        return ['success' => false, 'message' => 'API server is not reachable. Make sure your Colab notebook is running.'];
    } else {
        return ['success' => false, 'message' => "API returned HTTP $http_code"];
    }
}

function getAPIStatistics($conn) {
    $stats = [];
    
    // Get total API calls
    $result = $conn->query("SELECT COUNT(*) as total FROM api_logs");
    $stats['total_calls'] = $result->fetch_assoc()['total'];
    
    // Get success rate
    $result = $conn->query("SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN http_code = 200 THEN 1 ELSE 0 END) as successful
        FROM api_logs");
    $row = $result->fetch_assoc();
    $stats['success_rate'] = $row['total'] > 0 ? round(($row['successful'] / $row['total']) * 100, 2) : 0;
    
    // Get average response time
    $result = $conn->query("SELECT AVG(response_time) as avg_time FROM api_logs WHERE response_time IS NOT NULL");
    $stats['avg_response_time'] = round($result->fetch_assoc()['avg_time'] ?? 0, 2);
    
    // Get last 24 hours calls
    $result = $conn->query("SELECT COUNT(*) as last_24h FROM api_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)");
    $stats['last_24h'] = $result->fetch_assoc()['last_24h'];
    
    // Get most recent API error
    $result = $conn->query("SELECT * FROM api_logs WHERE http_code != 200 ORDER BY created_at DESC LIMIT 1");
    $stats['last_error'] = $result->fetch_assoc();
    
    return $stats;
}

function getObjectDetectionStatistics($conn) {
    $stats = [];
    
    // Get total object detections
    $result = $conn->query("SELECT COUNT(*) as total FROM analysis_history WHERE notes LIKE '%object_detection%'");
    $stats['total_detections'] = $result->fetch_assoc()['total'];
    
    // Get detections by object type
    $result = $conn->query("
        SELECT 
            JSON_EXTRACT(notes, '$.object_type') as object_type,
            COUNT(*) as count
        FROM analysis_history 
        WHERE notes LIKE '%object_detection%'
        GROUP BY JSON_EXTRACT(notes, '$.object_type')
        ORDER BY count DESC
        LIMIT 5
    ");
    
    $stats['top_objects'] = [];
    while ($row = $result->fetch_assoc()) {
        $stats['top_objects'][] = [
            'type' => trim($row['object_type'], '"'),
            'count' => $row['count']
        ];
    }
    
    // Get last 24 hours detections
    $result = $conn->query("
        SELECT COUNT(*) as last_24h 
        FROM analysis_history 
        WHERE notes LIKE '%object_detection%' 
        AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
    ");
    $stats['last_24h_detections'] = $result->fetch_assoc()['last_24h'];
    
    return $stats;
}

function logAdminAction($conn, $action, $details) {
    $user_id = $_SESSION['user_id'];
    $ip = $_SERVER['REMOTE_ADDR'];
    $agent = $_SERVER['HTTP_USER_AGENT'];
    
    $stmt = $conn->prepare("INSERT INTO user_activity_logs (user_id, action, ip_address, user_agent, details) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("issss", $user_id, $action, $ip, $agent, $details);
    $stmt->execute();
    $stmt->close();
}
?>

<style>
    .settings-section {
        background: white;
        border-radius: 10px;
        padding: 2rem;
        margin-bottom: 2rem;
        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
    }
    
    .settings-section h2 {
        color: #333;
        margin-bottom: 1.5rem;
        padding-bottom: 1rem;
        border-bottom: 2px solid #e9ecef;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    
    .settings-section h2 i {
        color: #667eea;
    }
    
    .settings-section h2 .object-icon {
        color: #9b59b6;
    }
    
    .settings-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 1.5rem;
    }
    
    .test-result {
        padding: 1rem;
        border-radius: 8px;
        margin: 1rem 0;
    }
    
    .test-success {
        background: #d4edda;
        color: #155724;
        border: 1px solid #c3e6cb;
    }
    
    .test-error {
        background: #f8d7da;
        color: #721c24;
        border: 1px solid #f5c6cb;
    }
    
    .model-info {
        background: #f8f9fa;
        padding: 1rem;
        border-radius: 8px;
        margin-top: 1rem;
    }
    
    .model-info h3 {
        font-size: 1rem;
        color: #333;
        margin-bottom: 0.5rem;
    }
    
    .model-info p {
        color: #666;
        font-size: 0.9rem;
    }
    
    .toggle-switch {
        position: relative;
        display: inline-block;
        width: 60px;
        height: 34px;
    }
    
    .toggle-switch input {
        opacity: 0;
        width: 0;
        height: 0;
    }
    
    .toggle-slider {
        position: absolute;
        cursor: pointer;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: #ccc;
        transition: .4s;
        border-radius: 34px;
    }
    
    .toggle-slider:before {
        position: absolute;
        content: "";
        height: 26px;
        width: 26px;
        left: 4px;
        bottom: 4px;
        background-color: white;
        transition: .4s;
        border-radius: 50%;
    }
    
    input:checked + .toggle-slider {
        background-color: #667eea;
    }
    
    input:checked + .toggle-slider:before {
        transform: translateX(26px);
    }
    
    .object-toggle input:checked + .toggle-slider {
        background-color: #9b59b6;
    }
    
    .setting-group {
        margin-bottom: 1.5rem;
    }
    
    .setting-group label {
        display: block;
        margin-bottom: 0.5rem;
        font-weight: 500;
        color: #495057;
    }
    
    .setting-group .help-text {
        font-size: 0.85rem;
        color: #999;
        margin-top: 0.25rem;
    }
    
    .stat-card {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        padding: 1.5rem;
        border-radius: 10px;
        text-align: center;
    }
    
    .object-stat-card {
        background: linear-gradient(135deg, #9b59b6 0%, #8e44ad 100%);
    }
    
    .stat-card .stat-value {
        font-size: 2rem;
        font-weight: bold;
        margin-bottom: 0.5rem;
    }
    
    .stat-card .stat-label {
        font-size: 0.9rem;
        opacity: 0.9;
    }
    
    .stat-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 1rem;
        margin-bottom: 2rem;
    }
    
    .info-box {
        background: #f8f9fa;
        border-left: 4px solid #667eea;
        padding: 1rem;
        margin-bottom: 1rem;
        border-radius: 4px;
    }
    
    .object-info-box {
        border-left-color: #9b59b6;
    }
    
    .info-box strong {
        color: #333;
        display: block;
        margin-bottom: 0.5rem;
    }
    
    .info-box p {
        color: #666;
        margin: 0;
    }
    
    .url-example {
        background: #2d3748;
        color: #a0aec0;
        padding: 0.5rem;
        border-radius: 4px;
        font-family: monospace;
        font-size: 0.9rem;
    }
    
    .btn-test {
        background: #28a745;
        color: white;
        border: none;
        padding: 0.5rem 1rem;
        border-radius: 5px;
        cursor: pointer;
        font-size: 0.9rem;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
    }
    
    .btn-test:hover {
        background: #218838;
    }
    
    .badge {
        display: inline-block;
        padding: 0.25rem 0.5rem;
        border-radius: 4px;
        font-size: 0.75rem;
        font-weight: 600;
    }
    
    .badge-success {
        background: #d4edda;
        color: #155724;
    }
    
    .badge-warning {
        background: #fff3cd;
        color: #856404;
    }
    
    .threshold-slider {
        width: 100%;
        margin: 0.5rem 0;
    }
    
    .object-list {
        list-style: none;
        padding: 0;
        margin: 1rem 0;
    }
    
    .object-list li {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 0.5rem;
        border-bottom: 1px solid #e9ecef;
    }
    
    .object-list li:last-child {
        border-bottom: none;
    }
    
    .object-list .object-name {
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
    
    .object-list .object-name i {
        color: #9b59b6;
        width: 20px;
    }
</style>

<?php if ($message): ?>
    <div class="alert alert-success">
        <i class="fas fa-check-circle"></i>
        <?php echo $message; ?>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger">
        <i class="fas fa-exclamation-circle"></i>
        <?php echo $error; ?>
    </div>
<?php endif; ?>

<?php if ($test_result): ?>
    <div class="test-result <?php echo $test_result['success'] ? 'test-success' : 'test-error'; ?>">
        <strong>
            <i class="fas <?php echo $test_result['success'] ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
            <?php echo $test_result['message']; ?>
        </strong>
        <?php if (isset($test_result['response_time'])): ?>
            <br>Response time: <?php echo $test_result['response_time']; ?>ms
        <?php endif; ?>
        <?php if (isset($test_result['data']) && $test_result['data']): ?>
            <br><br>
            <strong>API Info:</strong><br>
            Model loaded: <?php echo $test_result['data']['model_loaded'] ? 'Yes' : 'No'; ?><br>
            Device: <?php echo $test_result['data']['device'] ?? 'N/A'; ?><br>
            Supported conditions: <?php echo $test_result['data']['supported_conditions'] ?? 'N/A'; ?><br>
            Object detection: <?php echo isset($test_result['data']['object_detection_enabled']) && $test_result['data']['object_detection_enabled'] ? 'Enabled' : 'N/A'; ?>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- API Statistics -->
<?php if ($stats['total_calls'] > 0 || $object_stats['total_detections'] > 0): ?>
<div class="settings-section">
    <h2><i class="fas fa-chart-bar"></i> API Usage Statistics</h2>
    
    <div class="stat-grid">
        <div class="stat-card">
            <div class="stat-value"><?php echo number_format($stats['total_calls']); ?></div>
            <div class="stat-label">Total API Calls</div>
        </div>
        <div class="stat-card" style="background: linear-gradient(135deg, #28a745 0%, #20c997 100%);">
            <div class="stat-value"><?php echo $stats['success_rate']; ?>%</div>
            <div class="stat-label">Success Rate</div>
        </div>
        <div class="stat-card" style="background: linear-gradient(135deg, #ffc107 0%, #fd7e14 100%);">
            <div class="stat-value"><?php echo $stats['avg_response_time']; ?>ms</div>
            <div class="stat-label">Avg Response Time</div>
        </div>
        <div class="stat-card" style="background: linear-gradient(135deg, #17a2b8 0%, #138496 100%);">
            <div class="stat-value"><?php echo $stats['last_24h']; ?></div>
            <div class="stat-label">Last 24 Hours</div>
        </div>
    </div>
    
    <!-- Object Detection Stats -->
    <?php if ($object_stats['total_detections'] > 0): ?>
    <div style="margin-top: 2rem;">
        <h3 style="margin-bottom: 1rem; color: #9b59b6;">
            <i class="fas fa-cube"></i> Object Detection Statistics
        </h3>
        
        <div class="stat-grid">
            <div class="stat-card object-stat-card">
                <div class="stat-value"><?php echo number_format($object_stats['total_detections']); ?></div>
                <div class="stat-label">Total Objects Detected</div>
            </div>
            <div class="stat-card object-stat-card">
                <div class="stat-value"><?php echo $object_stats['last_24h_detections']; ?></div>
                <div class="stat-label">Last 24 Hours</div>
            </div>
        </div>
        
        <?php if (!empty($object_stats['top_objects'])): ?>
        <div class="info-box object-info-box">
            <strong><i class="fas fa-chart-pie"></i> Most Detected Objects</strong>
            <ul class="object-list">
                <?php foreach ($object_stats['top_objects'] as $obj): ?>
                <li>
                    <span class="object-name">
                        <i class="fas fa-<?php 
                            $icon = 'cube';
                            switch($obj['type']) {
                                case 'qr_code': $icon = 'qrcode'; break;
                                case 'barcode': $icon = 'barcode'; break;
                                case 'chair': $icon = 'chair'; break;
                                case 'document': $icon = 'file-alt'; break;
                                case 'building': $icon = 'building'; break;
                                case 'animal': $icon = 'paw'; break;
                                case 'food': $icon = 'utensils'; break;
                            }
                            echo $icon;
                        ?>"></i>
                        <?php echo ucwords(str_replace('_', ' ', $obj['type'])); ?>
                    </span>
                    <span class="badge badge-success"><?php echo $obj['count']; ?> times</span>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    
    <?php if ($stats['last_error']): ?>
        <div class="info-box">
            <strong><i class="fas fa-exclamation-triangle"></i> Last API Error</strong>
            <p>
                <strong>Time:</strong> <?php echo date('Y-m-d H:i:s', strtotime($stats['last_error']['created_at'])); ?><br>
                <strong>HTTP Code:</strong> <?php echo $stats['last_error']['http_code']; ?><br>
                <strong>Response:</strong> <?php echo htmlspecialchars(substr($stats['last_error']['response_data'] ?? '', 0, 200)); ?>
            </p>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<form method="POST">
    <!-- API Status Section -->
    <div class="settings-section">
        <h2><i class="fas fa-power-off"></i> API Status</h2>
        
        <div style="display: flex; align-items: center; gap: 2rem; flex-wrap: wrap;">
            <div>
                <label class="toggle-switch">
                    <input type="checkbox" name="api_enabled" value="1" <?php echo $settings['api_enabled'] == 'true' ? 'checked' : ''; ?>>
                    <span class="toggle-slider"></span>
                </label>
            </div>
            <div>
                <h3 style="margin-bottom: 0.5rem;">
                    <?php echo $settings['api_enabled'] == 'true' ? 'Live Mode (API Enabled)' : 'Demo Mode (API Disabled)'; ?>
                </h3>
                <p style="color: #666;">
                    <?php echo $settings['api_enabled'] == 'true' 
                        ? 'System will use the Derma AI Analyzer API for real analysis with object detection' 
                        : 'System will use simulated results for demonstration'; ?>
                </p>
            </div>
            <div style="margin-left: auto;">
                <a href="?test=1" class="btn-test">
                    <i class="fas fa-plug"></i> Test Connection
                </a>
            </div>
        </div>
    </div>
    
    <!-- API Configuration -->
    <div class="settings-section">
        <h2><i class="fas fa-cog"></i> API Configuration</h2>
        
        <div class="info-box">
            <strong><i class="fas fa-info-circle"></i> How to get your ngrok URL:</strong>
            <p>
                1. Run the Derma AI Analyzer in Google Colab<br>
                2. Look for the line: "📡 Public URL: https://xxxx-xx-xx-xx-xx.ngrok-free.dev"<br>
                3. Copy that URL and paste it below (without /predict)
            </p>
        </div>
        
        <div class="setting-group">
            <label>API Base URL (ngrok URL)</label>
            <input type="url" name="api_url" class="form-control" 
                   value="<?php echo htmlspecialchars($settings['api_url']); ?>" 
                   placeholder="https://your-ngrok-url.ngrok-free.dev"
                   pattern="https?://.*\.ngrok-free\.dev.*"
                   required>
            <div class="help-text">
                <i class="fas fa-info-circle"></i> 
                Example: <span class="url-example">https://nonlactescent-coeternally-sharie.ngrok-free.dev</span>
            </div>
        </div>
        
        <div class="settings-grid">
            <div class="setting-group">
                <label>Timeout (seconds)</label>
                <input type="number" name="api_timeout" class="form-control" min="5" max="120" value="<?php echo $settings['api_timeout']; ?>">
                <div class="help-text">Maximum time to wait for API response</div>
            </div>
            
            <div class="setting-group">
                <label>Max Retries</label>
                <input type="number" name="api_max_retries" class="form-control" min="0" max="10" value="<?php echo $settings['api_max_retries']; ?>">
                <div class="help-text">Number of retry attempts on failure</div>
            </div>
            
            <div class="setting-group">
                <label>Rate Limit (requests/hour)</label>
                <input type="number" name="api_rate_limit" class="form-control" min="1" max="1000" value="<?php echo $settings['api_rate_limit']; ?>">
                <div class="help-text">Maximum API calls per hour per user</div>
            </div>
            
            <div class="setting-group">
                <label>Health Check Interval (seconds)</label>
                <input type="number" name="api_health_check_interval" class="form-control" min="60" max="3600" value="<?php echo $settings['api_health_check_interval']; ?>">
                <div class="help-text">How often to check if API is reachable</div>
            </div>
        </div>
    </div>
    
    <!-- Object Detection Settings -->
    <div class="settings-section">
        <h2><i class="fas fa-cube object-icon"></i> Object Detection Settings</h2>
        
        <div class="info-box object-info-box">
            <strong><i class="fas fa-lightbulb"></i> About Object Detection</strong>
            <p>
                The system can now detect non-skin images (QR codes, chairs, documents, etc.) 
                and provide appropriate information instead of incorrectly analyzing them as skin conditions.
            </p>
        </div>
        
        <div style="display: flex; align-items: center; gap: 2rem; margin-bottom: 1.5rem;">
            <div>
                <label class="toggle-switch object-toggle">
                    <input type="checkbox" name="object_detection_enabled" value="1" <?php echo $settings['object_detection_enabled'] == 'true' ? 'checked' : ''; ?>>
                    <span class="toggle-slider"></span>
                </label>
            </div>
            <div>
                <strong>Enable Object Detection</strong>
                <p style="color: #666; margin-top: 0.25rem;">Detect and handle non-skin images appropriately</p>
            </div>
        </div>
        
        <div class="settings-grid">
            <div class="setting-group">
                <label>Object Detection Threshold (0-1)</label>
                <input type="range" name="object_detection_threshold" class="threshold-slider" 
                       min="0" max="1" step="0.05" value="<?php echo $settings['object_detection_threshold']; ?>"
                       oninput="this.nextElementSibling.value = this.value">
                <output style="margin-left: 0.5rem;"><?php echo $settings['object_detection_threshold']; ?></output>
                <div class="help-text">Minimum confidence to classify as object (higher = stricter)</div>
            </div>
            
            <div class="setting-group">
                <label>Skin Detection Threshold</label>
                <input type="range" name="skin_detection_threshold" class="threshold-slider" 
                       min="0" max="0.5" step="0.01" value="<?php echo $settings['skin_detection_threshold']; ?>"
                       oninput="this.nextElementSibling.value = this.value">
                <output style="margin-left: 0.5rem;"><?php echo $settings['skin_detection_threshold']; ?></output>
                <div class="help-text">Minimum skin percentage to consider as skin image</div>
            </div>
        </div>
        
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 1.5rem; margin-top: 1rem;">
            <div style="display: flex; align-items: center; gap: 1rem;">
                <label class="toggle-switch object-toggle">
                    <input type="checkbox" name="show_object_suggestions" value="1" <?php echo $settings['show_object_suggestions'] == 'true' ? 'checked' : ''; ?>>
                    <span class="toggle-slider"></span>
                </label>
                <div>
                    <strong>Show Object Suggestions</strong>
                    <div class="help-text">Display helpful suggestions for detected objects</div>
                </div>
            </div>
            
            <div style="display: flex; align-items: center; gap: 1rem;">
                <label class="toggle-switch object-toggle">
                    <input type="checkbox" name="log_object_detections" value="1" <?php echo $settings['log_object_detections'] == 'true' ? 'checked' : ''; ?>>
                    <span class="toggle-slider"></span>
                </label>
                <div>
                    <strong>Log Object Detections</strong>
                    <div class="help-text">Track non-skin image uploads for analysis</div>
                </div>
            </div>
        </div>
        
        <!-- Detectable Objects List -->
        <div style="margin-top: 2rem;">
            <h3 style="margin-bottom: 1rem; font-size: 1rem; color: #666;">Detectable Objects:</h3>
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 0.5rem;">
                <span><i class="fas fa-qrcode" style="color: #9b59b6;"></i> QR Codes</span>
                <span><i class="fas fa-barcode" style="color: #9b59b6;"></i> Barcodes</span>
                <span><i class="fas fa-chair" style="color: #9b59b6;"></i> Chairs</span>
                <span><i class="fas fa-table" style="color: #9b59b6;"></i> Tables</span>
                <span><i class="fas fa-file-alt" style="color: #9b59b6;"></i> Documents</span>
                <span><i class="fas fa-building" style="color: #9b59b6;"></i> Buildings</span>
                <span><i class="fas fa-paw" style="color: #9b59b6;"></i> Animals</span>
                <span><i class="fas fa-utensils" style="color: #9b59b6;"></i> Food</span>
                <span><i class="fas fa-microchip" style="color: #9b59b6;"></i> Electronics</span>
                <span><i class="fas fa-mountain" style="color: #9b59b6;"></i> Landscapes</span>
            </div>
        </div>
    </div>
    
    <!-- Advanced Settings -->
    <div class="settings-section">
        <h2><i class="fas fa-shield-alt"></i> Advanced Settings</h2>
        
        <div class="settings-grid">
            <div class="setting-group">
                <label>Fallback Mode</label>
                <select name="api_fallback_mode" class="form-control">
                    <option value="mock" <?php echo $settings['api_fallback_mode'] == 'mock' ? 'selected' : ''; ?>>Mock Data (Recommended)</option>
                    <option value="cache" <?php echo $settings['api_fallback_mode'] == 'cache' ? 'selected' : ''; ?>>Cached Results</option>
                    <option value="error" <?php echo $settings['api_fallback_mode'] == 'error' ? 'selected' : ''; ?>>Show Error Message</option>
                </select>
                <div class="help-text">Behavior when API fails or times out</div>
            </div>
            
            <div class="setting-group">
                <label>Demo Mode Message</label>
                <input type="text" name="demo_mode_message" class="form-control" value="<?php echo htmlspecialchars($settings['demo_mode_message']); ?>">
                <div class="help-text">Message shown to users when API is disabled</div>
            </div>
            
            <div class="setting-group" style="display: flex; align-items: center; gap: 1rem;">
                <label class="toggle-switch">
                    <input type="checkbox" name="api_auto_disable_on_failure" value="1" <?php echo $settings['api_auto_disable_on_failure'] == 'true' ? 'checked' : ''; ?>>
                    <span class="toggle-slider"></span>
                </label>
                <div>
                    <strong>Auto-disable on repeated failures</strong>
                    <div class="help-text">Automatically switch to demo mode after multiple failures</div>
                </div>
            </div>
            
            <div class="setting-group" style="display: flex; align-items: center; gap: 1rem;">
                <label class="toggle-switch">
                    <input type="checkbox" name="api_notify_on_failure" value="1" <?php echo $settings['api_notify_on_failure'] == 'true' ? 'checked' : ''; ?>>
                    <span class="toggle-slider"></span>
                </label>
                <div>
                    <strong>Send notifications on API failure</strong>
                    <div class="help-text">Email admin when API goes down</div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Cache Settings -->
    <div class="settings-section">
        <h2><i class="fas fa-database"></i> Cache Settings</h2>
        
        <div style="display: flex; align-items: center; gap: 2rem; margin-bottom: 1.5rem;">
            <div>
                <label class="toggle-switch">
                    <input type="checkbox" name="api_cache_enabled" value="1" <?php echo $settings['api_cache_enabled'] == 'true' ? 'checked' : ''; ?>>
                    <span class="toggle-slider"></span>
                </label>
            </div>
            <div>
                <strong>Enable Response Caching</strong>
                <p style="color: #666; margin-top: 0.25rem;">Cache identical image analyses to reduce API calls</p>
            </div>
        </div>
        
        <div class="settings-grid">
            <div class="setting-group">
                <label>Cache TTL (seconds)</label>
                <input type="number" name="api_cache_ttl" class="form-control" min="60" max="86400" value="<?php echo $settings['api_cache_ttl']; ?>">
                <div class="help-text">How long to keep cached results (3600 = 1 hour)</div>
            </div>
        </div>
    </div>
    
    <!-- Test Endpoints -->
    <div class="settings-section">
        <h2><i class="fas fa-flask"></i> Test Endpoints</h2>
        
        <p style="margin-bottom: 1rem;">Use these endpoints to verify your API is working:</p>
        
        <table class="table" style="width: 100%;">
            <tr>
                <td><code>/health</code></td>
                <td>Health check - returns API status</td>
                <td>
                    <a href="<?php echo rtrim($settings['api_url'], '/'); ?>/health" target="_blank" class="btn-test" style="background: #6c757d;">
                        <i class="fas fa-external-link-alt"></i> Test
                    </a>
                </td>
            </tr>
            <tr>
                <td><code>/conditions</code></td>
                <td>List all supported conditions</td>
                <td>
                    <a href="<?php echo rtrim($settings['api_url'], '/'); ?>/conditions" target="_blank" class="btn-test" style="background: #6c757d;">
                        <i class="fas fa-external-link-alt"></i> Test
                    </a>
                </td>
            </tr>
            <tr>
                <td><code>/object-categories</code></td>
                <td>List detectable objects</td>
                <td>
                    <a href="<?php echo rtrim($settings['api_url'], '/'); ?>/object-categories" target="_blank" class="btn-test" style="background: #6c757d;">
                        <i class="fas fa-external-link-alt"></i> Test
                    </a>
                </td>
            </tr>
            <tr>
                <td><code>/predict</code></td>
                <td>Main prediction endpoint (supports object detection)</td>
                <td>
                    <span class="btn-test" style="background: #6c757d; opacity: 0.5; cursor: not-allowed;">
                        <i class="fas fa-external-link-alt"></i> POST only
                    </span>
                </td>
            </tr>
        </table>
    </div>
    
    <!-- Save Button -->
    <div style="display: flex; gap: 1rem; margin-top: 2rem;">
        <button type="submit" class="btn btn-primary">
            <i class="fas fa-save"></i> Save All Settings
        </button>
        <a href="?reset=1" class="btn btn-secondary" onclick="return confirm('Reset all API settings to defaults? This will clear your ngrok URL.')">
            <i class="fas fa-undo"></i> Reset to Defaults
        </a>
    </div>
</form>

<script>
// Confirm before leaving if changes were made
let unsavedChanges = false;

document.querySelectorAll('input, select').forEach(input => {
    input.addEventListener('change', () => {
        unsavedChanges = true;
    });
    input.addEventListener('input', () => {
        unsavedChanges = true;
    });
});

window.addEventListener('beforeunload', function(e) {
    if (unsavedChanges) {
        e.preventDefault();
        e.returnValue = 'You have unsaved changes. Are you sure you want to leave?';
    }
});

// Validate ngrok URL format
document.querySelector('form').addEventListener('submit', function(e) {
    const urlInput = document.querySelector('input[name="api_url"]');
    const url = urlInput.value.trim();
    
    if (url && !url.includes('ngrok-free.dev') && !url.includes('localhost')) {
        if (!confirm('The URL does not look like a ngrok URL. Are you sure it\'s correct?')) {
            e.preventDefault();
        }
    }
});

// Auto-test on URL change
let testTimeout;
document.querySelector('input[name="api_url"]').addEventListener('input', function() {
    clearTimeout(testTimeout);
    testTimeout = setTimeout(() => {
        if (this.value.trim()) {
            window.location.href = '?test=1&url=' + encodeURIComponent(this.value);
        }
    }, 1000);
});

// Update threshold display
document.querySelectorAll('.threshold-slider').forEach(slider => {
    slider.addEventListener('input', function() {
        this.nextElementSibling.value = this.value;
    });
});
</script>

<?php require_once 'includes/footer.php'; ?>