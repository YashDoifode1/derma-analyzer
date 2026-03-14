<?php
$page_title = 'System Settings';
$page_subtitle = 'Configure global system parameters';
require_once 'includes/header.php';

$conn = getDBConnection();

// Handle form submission
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Update settings
    $settings = [
        'site_name' => $_POST['site_name'] ?? 'Derma Analyzer',
        'site_description' => $_POST['site_description'] ?? 'AI-Powered Skin Analysis',
        'contact_email' => $_POST['contact_email'] ?? '',
        'maintenance_mode' => isset($_POST['maintenance_mode']) ? 'true' : 'false',
        'max_file_size' => $_POST['max_file_size'] ?? '10',
        'allowed_file_types' => json_encode(explode(',', str_replace(' ', '', $_POST['allowed_file_types']))),
        'require_email_verification' => isset($_POST['require_email_verification']) ? 'true' : 'false',
        'default_user_role' => $_POST['default_user_role'] ?? 'user',
        'items_per_page' => $_POST['items_per_page'] ?? '10',
        'session_timeout' => $_POST['session_timeout'] ?? '3600',
        'enable_registration' => isset($_POST['enable_registration']) ? 'true' : 'false',
        'enable_2fa' => isset($_POST['enable_2fa']) ? 'true' : 'false',
        'password_min_length' => $_POST['password_min_length'] ?? '6',
        'max_login_attempts' => $_POST['max_login_attempts'] ?? '5',
        'lockout_duration' => $_POST['lockout_duration'] ?? '900',
        'enable_analytics' => isset($_POST['enable_analytics']) ? 'true' : 'false',
        'analytics_id' => $_POST['analytics_id'] ?? '',
        'enable_debug' => isset($_POST['enable_debug']) ? 'true' : 'false',
        'timezone' => $_POST['timezone'] ?? 'UTC',
        'date_format' => $_POST['date_format'] ?? 'M d, Y',
        'time_format' => $_POST['time_format'] ?? 'H:i',
        'enable_notifications' => isset($_POST['enable_notifications']) ? 'true' : 'false',
        'notification_email' => $_POST['notification_email'] ?? '',
        'backup_frequency' => $_POST['backup_frequency'] ?? 'daily',
        'retention_days' => $_POST['retention_days'] ?? '30'
    ];
    
    $success = true;
    foreach ($settings as $key => $value) {
        $stmt = $conn->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->bind_param("sss", $key, $value, $value);
        if (!$stmt->execute()) {
            $success = false;
            $error = "Failed to update $key";
            break;
        }
        $stmt->close();
    }
    
    if ($success) {
        // Log the action
        $user_id = $_SESSION['user_id'];
        $action = 'updated_system_settings';
        $ip = $_SERVER['REMOTE_ADDR'];
        $agent = $_SERVER['HTTP_USER_AGENT'];
        
        $stmt = $conn->prepare("INSERT INTO user_activity_logs (user_id, action, ip_address, user_agent) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("isss", $user_id, $action, $ip, $agent);
        $stmt->execute();
        $stmt->close();
        
        $message = "System settings updated successfully";
        
        // Update session timeout if changed
        if (isset($settings['session_timeout'])) {
            ini_set('session.gc_maxlifetime', $settings['session_timeout']);
        }
    }
}

// Get current settings
$settings = [];
$result = $conn->query("SELECT setting_key, setting_value FROM system_settings");
while ($row = $result->fetch_assoc()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// Set defaults if not set
$defaults = [
    'site_name' => 'Derma Analyzer',
    'site_description' => 'AI-Powered Skin Analysis',
    'contact_email' => 'admin@derma-analyzer.com',
    'maintenance_mode' => 'false',
    'max_file_size' => '10',
    'allowed_file_types' => '["image/jpeg","image/png","image/jpg"]',
    'require_email_verification' => 'false',
    'default_user_role' => 'user',
    'items_per_page' => '10',
    'session_timeout' => '3600',
    'enable_registration' => 'true',
    'enable_2fa' => 'false',
    'password_min_length' => '6',
    'max_login_attempts' => '5',
    'lockout_duration' => '900',
    'enable_analytics' => 'false',
    'analytics_id' => '',
    'enable_debug' => 'false',
    'timezone' => 'UTC',
    'date_format' => 'M d, Y',
    'time_format' => 'H:i',
    'enable_notifications' => 'false',
    'notification_email' => '',
    'backup_frequency' => 'daily',
    'retention_days' => '30'
];

foreach ($defaults as $key => $value) {
    if (!isset($settings[$key])) {
        $settings[$key] = $value;
    }
}

// Parse allowed file types for display
$allowed_types = json_decode($settings['allowed_file_types'], true);
if (!is_array($allowed_types)) {
    $allowed_types = ['image/jpeg', 'image/png', 'image/jpg'];
}

// Get system info
$system_info = [
    'php_version' => phpversion(),
    'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
    'mysql_version' => $conn->server_info,
    'upload_max_filesize' => ini_get('upload_max_filesize'),
    'post_max_size' => ini_get('post_max_size'),
    'memory_limit' => ini_get('memory_limit'),
    'max_execution_time' => ini_get('max_execution_time'),
    'server_time' => date('Y-m-d H:i:s'),
    'server_timezone' => date_default_timezone_get(),
    'disk_free_space' => round(disk_free_space('/') / (1024 * 1024 * 1024), 2) . ' GB',
    'disk_total_space' => round(disk_total_space('/') / (1024 * 1024 * 1024), 2) . ' GB'
];

$conn->close();
?>

<style>
    .settings-tabs {
        display: flex;
        gap: 1rem;
        margin-bottom: 2rem;
        flex-wrap: wrap;
        border-bottom: 2px solid #e9ecef;
        padding-bottom: 1rem;
    }
    
    .tab-btn {
        padding: 0.75rem 1.5rem;
        background: transparent;
        border: none;
        border-radius: 5px;
        color: #666;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s;
    }
    
    .tab-btn:hover {
        background: #f8f9fa;
        color: #667eea;
    }
    
    .tab-btn.active {
        background: #667eea;
        color: white;
    }
    
    .settings-panel {
        display: none;
        animation: fadeIn 0.3s;
    }
    
    .settings-panel.active {
        display: block;
    }
    
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(10px); }
        to { opacity: 1; transform: translateY(0); }
    }
    
    .settings-section {
        background: white;
        border-radius: 10px;
        padding: 2rem;
        margin-bottom: 2rem;
        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
    }
    
    .settings-section h3 {
        color: #333;
        margin-bottom: 1.5rem;
        padding-bottom: 1rem;
        border-bottom: 2px solid #e9ecef;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    
    .settings-section h3 i {
        color: #667eea;
    }
    
    .settings-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 1.5rem;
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
    
    .system-info-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 1rem;
    }
    
    .info-item {
        background: #f8f9fa;
        padding: 1rem;
        border-radius: 8px;
    }
    
    .info-item .label {
        font-size: 0.85rem;
        color: #666;
        margin-bottom: 0.5rem;
    }
    
    .info-item .value {
        font-size: 1.1rem;
        font-weight: 600;
        color: #333;
        font-family: monospace;
    }
    
    .danger-zone {
        border: 2px solid #e74c3c;
        background: #fef5f5;
    }
    
    .danger-zone h3 {
        color: #e74c3c;
        border-bottom-color: #e74c3c;
    }
    
    .danger-zone h3 i {
        color: #e74c3c;
    }
    
    .danger-btn {
        background: #e74c3c;
        color: white;
        padding: 0.75rem 1.5rem;
        border: none;
        border-radius: 5px;
        font-weight: 600;
        cursor: pointer;
        transition: background 0.3s;
    }
    
    .danger-btn:hover {
        background: #c0392b;
    }
</style>

<?php if ($message): ?>
    <div class="alert alert-success"><?php echo $message; ?></div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger"><?php echo $error; ?></div>
<?php endif; ?>

<!-- Settings Tabs -->
<div class="settings-tabs">
    <button class="tab-btn active" onclick="switchTab('general')">General</button>
    <button class="tab-btn" onclick="switchTab('security')">Security</button>
    <button class="tab-btn" onclick="switchTab('upload')">Upload Settings</button>
    <button class="tab-btn" onclick="switchTab('notifications')">Notifications</button>
    <button class="tab-btn" onclick="switchTab('backup')">Backup & Maintenance</button>
    <button class="tab-btn" onclick="switchTab('system')">System Info</button>
</div>

<form method="POST" id="settingsForm">
    <!-- General Settings Panel -->
    <div id="general-panel" class="settings-panel active">
        <div class="settings-section">
            <h3><i class="fas fa-globe"></i> General Settings</h3>
            
            <div class="settings-grid">
                <div class="setting-group">
                    <label>Site Name</label>
                    <input type="text" name="site_name" class="form-control" value="<?php echo htmlspecialchars($settings['site_name']); ?>" required>
                    <div class="help-text">The name of your application</div>
                </div>
                
                <div class="setting-group">
                    <label>Site Description</label>
                    <input type="text" name="site_description" class="form-control" value="<?php echo htmlspecialchars($settings['site_description']); ?>" required>
                    <div class="help-text">Brief description for meta tags</div>
                </div>
                
                <div class="setting-group">
                    <label>Contact Email</label>
                    <input type="email" name="contact_email" class="form-control" value="<?php echo htmlspecialchars($settings['contact_email']); ?>" required>
                    <div class="help-text">Primary contact email address</div>
                </div>
                
                <div class="setting-group">
                    <label>Timezone</label>
                    <select name="timezone" class="form-control">
                        <?php
                        $timezones = timezone_identifiers_list();
                        foreach ($timezones as $tz) {
                            $selected = ($settings['timezone'] == $tz) ? 'selected' : '';
                            echo "<option value=\"$tz\" $selected>$tz</option>";
                        }
                        ?>
                    </select>
                </div>
                
                <div class="setting-group">
                    <label>Date Format</label>
                    <input type="text" name="date_format" class="form-control" value="<?php echo htmlspecialchars($settings['date_format']); ?>">
                    <div class="help-text">PHP date format string</div>
                </div>
                
                <div class="setting-group">
                    <label>Time Format</label>
                    <input type="text" name="time_format" class="form-control" value="<?php echo htmlspecialchars($settings['time_format']); ?>">
                    <div class="help-text">PHP time format string</div>
                </div>
                
                <div class="setting-group">
                    <label>Items Per Page</label>
                    <input type="number" name="items_per_page" class="form-control" min="5" max="100" value="<?php echo $settings['items_per_page']; ?>">
                    <div class="help-text">Number of items to show in paginated lists</div>
                </div>
                
                <div class="setting-group">
                    <div style="display: flex; align-items: center; gap: 2rem;">
                        <label class="toggle-switch">
                            <input type="checkbox" name="enable_registration" value="1" <?php echo $settings['enable_registration'] == 'true' ? 'checked' : ''; ?>>
                            <span class="toggle-slider"></span>
                        </label>
                        <span>Enable User Registration</span>
                    </div>
                </div>
                
                <div class="setting-group">
                    <div style="display: flex; align-items: center; gap: 2rem;">
                        <label class="toggle-switch">
                            <input type="checkbox" name="enable_debug" value="1" <?php echo $settings['enable_debug'] == 'true' ? 'checked' : ''; ?>>
                            <span class="toggle-slider"></span>
                        </label>
                        <span>Debug Mode</span>
                    </div>
                    <div class="help-text">Enable only for development</div>
                </div>
            </div>
        </div>
        
        <div class="settings-section">
            <h3><i class="fas fa-paint-brush"></i> Appearance</h3>
            
            <div class="settings-grid">
                <div class="setting-group">
                    <label>Primary Color</label>
                    <input type="color" name="primary_color" class="form-control" style="height: 50px;" value="#667eea">
                </div>
                
                <div class="setting-group">
                    <label>Secondary Color</label>
                    <input type="color" name="secondary_color" class="form-control" style="height: 50px;" value="#764ba2">
                </div>
            </div>
        </div>
    </div>
    
    <!-- Security Panel -->
    <div id="security-panel" class="settings-panel">
        <div class="settings-section">
            <h3><i class="fas fa-shield-alt"></i> Security Settings</h3>
            
            <div class="settings-grid">
                <div class="setting-group">
                    <label>Password Minimum Length</label>
                    <input type="number" name="password_min_length" class="form-control" min="4" max="20" value="<?php echo $settings['password_min_length']; ?>">
                </div>
                
                <div class="setting-group">
                    <label>Max Login Attempts</label>
                    <input type="number" name="max_login_attempts" class="form-control" min="1" max="20" value="<?php echo $settings['max_login_attempts']; ?>">
                    <div class="help-text">Before account lockout</div>
                </div>
                
                <div class="setting-group">
                    <label>Lockout Duration (seconds)</label>
                    <input type="number" name="lockout_duration" class="form-control" min="60" max="86400" value="<?php echo $settings['lockout_duration']; ?>">
                    <div class="help-text">900 = 15 minutes</div>
                </div>
                
                <div class="setting-group">
                    <label>Session Timeout (seconds)</label>
                    <input type="number" name="session_timeout" class="form-control" min="300" max="86400" value="<?php echo $settings['session_timeout']; ?>">
                    <div class="help-text">3600 = 1 hour</div>
                </div>
                
                <div class="setting-group">
                    <div style="display: flex; align-items: center; gap: 2rem;">
                        <label class="toggle-switch">
                            <input type="checkbox" name="require_email_verification" value="1" <?php echo $settings['require_email_verification'] == 'true' ? 'checked' : ''; ?>>
                            <span class="toggle-slider"></span>
                        </label>
                        <span>Require Email Verification</span>
                    </div>
                </div>
                
                <div class="setting-group">
                    <div style="display: flex; align-items: center; gap: 2rem;">
                        <label class="toggle-switch">
                            <input type="checkbox" name="enable_2fa" value="1" <?php echo $settings['enable_2fa'] == 'true' ? 'checked' : ''; ?>>
                            <span class="toggle-slider"></span>
                        </label>
                        <span>Enable Two-Factor Authentication</span>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="settings-section">
            <h3><i class="fas fa-user-tag"></i> User Roles</h3>
            
            <div class="setting-group">
                <label>Default User Role</label>
                <select name="default_user_role" class="form-control">
                    <option value="user" <?php echo $settings['default_user_role'] == 'user' ? 'selected' : ''; ?>>User</option>
                    <option value="premium" <?php echo $settings['default_user_role'] == 'premium' ? 'selected' : ''; ?>>Premium User</option>
                    <option value="guest" <?php echo $settings['default_user_role'] == 'guest' ? 'selected' : ''; ?>>Guest</option>
                </select>
            </div>
        </div>
    </div>
    
    <!-- Upload Settings Panel -->
    <div id="upload-panel" class="settings-panel">
        <div class="settings-section">
            <h3><i class="fas fa-upload"></i> Upload Settings</h3>
            
            <div class="settings-grid">
                <div class="setting-group">
                    <label>Max File Size (MB)</label>
                    <input type="number" name="max_file_size" class="form-control" min="1" max="100" value="<?php echo $settings['max_file_size']; ?>">
                    <div class="help-text">Server max: <?php echo $system_info['upload_max_filesize']; ?></div>
                </div>
                
                <div class="setting-group">
                    <label>Allowed File Types</label>
                    <input type="text" name="allowed_file_types" class="form-control" value="<?php echo implode(', ', $allowed_types); ?>">
                    <div class="help-text">Comma-separated MIME types</div>
                </div>
            </div>
            
            <div class="setting-group">
                <label>Upload Directory</label>
                <div class="token-mask" style="padding: 0.75rem;">
                    <?php echo realpath('../uploads') ?: '/uploads/'; ?>
                </div>
                <div class="help-text">
                    <i class="fas fa-info-circle"></i>
                    Write permissions: <?php echo is_writable('../uploads') ? '✅ Yes' : '❌ No'; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Notifications Panel -->
    <div id="notifications-panel" class="settings-panel">
        <div class="settings-section">
            <h3><i class="fas fa-bell"></i> Notification Settings</h3>
            
            <div class="settings-grid">
                <div class="setting-group">
                    <div style="display: flex; align-items: center; gap: 2rem;">
                        <label class="toggle-switch">
                            <input type="checkbox" name="enable_notifications" value="1" <?php echo $settings['enable_notifications'] == 'true' ? 'checked' : ''; ?>>
                            <span class="toggle-slider"></span>
                        </label>
                        <span>Enable Email Notifications</span>
                    </div>
                </div>
                
                <div class="setting-group">
                    <label>Notification Email</label>
                    <input type="email" name="notification_email" class="form-control" value="<?php echo htmlspecialchars($settings['notification_email']); ?>">
                </div>
                
                <div class="setting-group">
                    <div style="display: flex; align-items: center; gap: 2rem;">
                        <label class="toggle-switch">
                            <input type="checkbox" name="enable_analytics" value="1" <?php echo $settings['enable_analytics'] == 'true' ? 'checked' : ''; ?>>
                            <span class="toggle-slider"></span>
                        </label>
                        <span>Enable Analytics</span>
                    </div>
                </div>
                
                <div class="setting-group">
                    <label>Analytics ID</label>
                    <input type="text" name="analytics_id" class="form-control" value="<?php echo htmlspecialchars($settings['analytics_id']); ?>">
                    <div class="help-text">Google Analytics or similar</div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Backup Panel -->
    <div id="backup-panel" class="settings-panel">
        <div class="settings-section">
            <h3><i class="fas fa-database"></i> Backup Settings</h3>
            
            <div class="settings-grid">
                <div class="setting-group">
                    <label>Backup Frequency</label>
                    <select name="backup_frequency" class="form-control">
                        <option value="hourly" <?php echo $settings['backup_frequency'] == 'hourly' ? 'selected' : ''; ?>>Hourly</option>
                        <option value="daily" <?php echo $settings['backup_frequency'] == 'daily' ? 'selected' : ''; ?>>Daily</option>
                        <option value="weekly" <?php echo $settings['backup_frequency'] == 'weekly' ? 'selected' : ''; ?>>Weekly</option>
                        <option value="monthly" <?php echo $settings['backup_frequency'] == 'monthly' ? 'selected' : ''; ?>>Monthly</option>
                    </select>
                </div>
                
                <div class="setting-group">
                    <label>Retention Period (days)</label>
                    <input type="number" name="retention_days" class="form-control" min="1" max="365" value="<?php echo $settings['retention_days']; ?>">
                </div>
            </div>
            
            <div style="margin-top: 2rem; display: flex; gap: 1rem;">
                <button type="button" class="btn btn-primary" onclick="createBackup()">
                    <i class="fas fa-database"></i> Create Backup Now
                </button>
                <button type="button" class="btn btn-secondary" onclick="restoreBackup()">
                    <i class="fas fa-undo"></i> Restore from Backup
                </button>
            </div>
        </div>
    </div>
    
    <!-- System Info Panel -->
    <div id="system-panel" class="settings-panel">
        <div class="settings-section">
            <h3><i class="fas fa-server"></i> System Information</h3>
            
            <div class="system-info-grid">
                <div class="info-item">
                    <div class="label">PHP Version</div>
                    <div class="value"><?php echo $system_info['php_version']; ?></div>
                </div>
                
                <div class="info-item">
                    <div class="label">Server Software</div>
                    <div class="value"><?php echo $system_info['server_software']; ?></div>
                </div>
                
                <div class="info-item">
                    <div class="label">MySQL Version</div>
                    <div class="value"><?php echo $system_info['mysql_version']; ?></div>
                </div>
                
                <div class="info-item">
                    <div class="label">Upload Max Size</div>
                    <div class="value"><?php echo $system_info['upload_max_filesize']; ?></div>
                </div>
                
                <div class="info-item">
                    <div class="label">Post Max Size</div>
                    <div class="value"><?php echo $system_info['post_max_size']; ?></div>
                </div>
                
                <div class="info-item">
                    <div class="label">Memory Limit</div>
                    <div class="value"><?php echo $system_info['memory_limit']; ?></div>
                </div>
                
                <div class="info-item">
                    <div class="label">Max Execution Time</div>
                    <div class="value"><?php echo $system_info['max_execution_time']; ?>s</div>
                </div>
                
                <div class="info-item">
                    <div class="label">Server Time</div>
                    <div class="value"><?php echo $system_info['server_time']; ?></div>
                </div>
                
                <div class="info-item">
                    <div class="label">Server Timezone</div>
                    <div class="value"><?php echo $system_info['server_timezone']; ?></div>
                </div>
                
                <div class="info-item">
                    <div class="label">Disk Free Space</div>
                    <div class="value"><?php echo $system_info['disk_free_space']; ?></div>
                </div>
                
                <div class="info-item">
                    <div class="label">Disk Total Space</div>
                    <div class="value"><?php echo $system_info['disk_total_space']; ?></div>
                </div>
                
                <div class="info-item">
                    <div class="label">Document Root</div>
                    <div class="value" style="font-size: 0.9rem;"><?php echo $_SERVER['DOCUMENT_ROOT']; ?></div>
                </div>
            </div>
        </div>
        
        <div class="settings-section danger-zone">
            <h3><i class="fas fa-exclamation-triangle"></i> Danger Zone</h3>
            
            <div style="display: flex; gap: 1rem; flex-wrap: wrap;">
                <button type="button" class="danger-btn" onclick="clearCache()">
                    <i class="fas fa-trash"></i> Clear System Cache
                </button>
                
                <button type="button" class="danger-btn" onclick="resetDatabase()">
                    <i class="fas fa-database"></i> Reset Database (Demo)
                </button>
                
                <button type="button" class="danger-btn" onclick="optimizeTables()">
                    <i class="fas fa-chart-line"></i> Optimize Tables
                </button>
                
                <div style="margin-left: auto;">
                    <label class="toggle-switch">
                        <input type="checkbox" name="maintenance_mode" value="1" <?php echo $settings['maintenance_mode'] == 'true' ? 'checked' : ''; ?>>
                        <span class="toggle-slider"></span>
                    </label>
                    <span style="margin-left: 1rem;">Maintenance Mode</span>
                </div>
            </div>
            
            <p style="color: #e74c3c; margin-top: 1rem; font-size: 0.9rem;">
                <i class="fas fa-exclamation-circle"></i>
                These actions cannot be undone. Please be certain.
            </p>
        </div>
    </div>
    
    <!-- Save Button -->
    <div style="display: flex; gap: 1rem; margin-top: 2rem; justify-content: flex-end;">
        <button type="submit" class="btn btn-primary">
            <i class="fas fa-save"></i> Save All Settings
        </button>
    </div>
</form>

<script>
function switchTab(tab) {
    // Update tab buttons
    document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
    event.target.classList.add('active');
    
    // Update panels
    document.querySelectorAll('.settings-panel').forEach(panel => panel.classList.remove('active'));
    document.getElementById(tab + '-panel').classList.add('active');
}

function createBackup() {
    if (confirm('Create a system backup now? This may take a few moments.')) {
        window.location.href = 'create-backup.php';
    }
}

function restoreBackup() {
    if (confirm('Restore from latest backup? Current data will be overwritten.')) {
        window.location.href = 'restore-backup.php';
    }
}

function clearCache() {
    if (confirm('Clear all system cache? This may temporarily slow down the system.')) {
        fetch('ajax/clear-cache.php')
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showNotification('Cache cleared successfully', 'success');
                } else {
                    showNotification('Failed to clear cache', 'danger');
                }
            });
    }
}

function resetDatabase() {
    if (confirm('⚠️ WARNING: This will reset ALL data to demo state. This cannot be undone. Continue?')) {
        if (confirm('Are you ABSOLUTELY sure? Type "RESET" to confirm.')) {
            const confirmation = prompt('Type "RESET" to confirm database reset:');
            if (confirmation === 'RESET') {
                window.location.href = 'reset-database.php';
            }
        }
    }
}

function optimizeTables() {
    if (confirm('Optimize database tables? This may improve performance.')) {
        window.location.href = 'optimize-tables.php';
    }
}

function showNotification(message, type) {
    const notification = document.createElement('div');
    notification.className = `alert alert-${type}`;
    notification.style.position = 'fixed';
    notification.style.top = '20px';
    notification.style.right = '20px';
    notification.style.zIndex = '9999';
    notification.innerHTML = message;
    document.body.appendChild(notification);
    
    setTimeout(() => notification.remove(), 5000);
}

// Unsaved changes warning
let unsavedChanges = false;

document.querySelectorAll('input, select, textarea').forEach(input => {
    input.addEventListener('change', () => {
        unsavedChanges = true;
    });
});

window.addEventListener('beforeunload', function(e) {
    if (unsavedChanges) {
        e.preventDefault();
        e.returnValue = 'You have unsaved changes. Are you sure you want to leave?';
    }
});
</script>

<?php require_once 'includes/footer.php'; ?>