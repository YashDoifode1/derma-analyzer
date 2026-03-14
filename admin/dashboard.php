<?php
$page_title = 'Dashboard';
$page_subtitle = 'System overview and statistics';
require_once 'includes/header.php';

$conn = getDBConnection();

// Get statistics
$stats = [];

// User stats
$result = $conn->query("SELECT COUNT(*) as total FROM users");
$stats['total_users'] = $result->fetch_assoc()['total'];

$result = $conn->query("SELECT COUNT(*) as total FROM users WHERE is_active = 1");
$stats['active_users'] = $result->fetch_assoc()['total'];

$result = $conn->query("SELECT COUNT(*) as total FROM users WHERE is_admin = 1");
$stats['admin_users'] = $result->fetch_assoc()['total'];

// Analysis stats
$result = $conn->query("SELECT COUNT(*) as total FROM analysis_history");
$stats['total_analyses'] = $result->fetch_assoc()['total'];

$today = date('Y-m-d');
$stmt = $conn->prepare("SELECT COUNT(*) as total FROM analysis_history WHERE DATE(analyzed_at) = ?");
$stmt->bind_param("s", $today);
$stmt->execute();
$stats['today_analyses'] = $stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

// Condition stats
$result = $conn->query("SELECT COUNT(*) as total FROM skin_conditions");
$stats['total_conditions'] = $result->fetch_assoc()['total'];

// Recommendation stats
$result = $conn->query("SELECT COUNT(*) as total FROM skincare_recommendations");
$stats['total_recommendations'] = $result->fetch_assoc()['total'];

// Recent activities
$activities = $conn->query("
    SELECT ual.*, u.username, u.full_name 
    FROM user_activity_logs ual 
    LEFT JOIN users u ON ual.user_id = u.id 
    ORDER BY ual.created_at DESC 
    LIMIT 10
");

// System status
$api_enabled = $conn->query("SELECT setting_value FROM system_settings WHERE setting_key = 'api_enabled'")->fetch_assoc()['setting_value'] === 'true';
$maintenance_mode = $conn->query("SELECT setting_value FROM system_settings WHERE setting_key = 'maintenance_mode'")->fetch_assoc()['setting_value'] === 'true';

$conn->close();
?>

<!-- Statistics Cards -->
<div class="stats-cards">
    <div class="stat-card">
        <div class="stat-info">
            <h3>Total Users</h3>
            <div class="number"><?php echo $stats['total_users']; ?></div>
            <small><?php echo $stats['active_users']; ?> active</small>
        </div>
        <div class="stat-icon">
            <i class="fas fa-users"></i>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-info">
            <h3>Total Analyses</h3>
            <div class="number"><?php echo $stats['total_analyses']; ?></div>
            <small><?php echo $stats['today_analyses']; ?> today</small>
        </div>
        <div class="stat-icon">
            <i class="fas fa-microscope"></i>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-info">
            <h3>Conditions</h3>
            <div class="number"><?php echo $stats['total_conditions']; ?></div>
        </div>
        <div class="stat-icon">
            <i class="fas fa-disease"></i>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-info">
            <h3>Recommendations</h3>
            <div class="number"><?php echo $stats['total_recommendations']; ?></div>
        </div>
        <div class="stat-icon">
            <i class="fas fa-prescription"></i>
        </div>
    </div>
</div>

<!-- System Status -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
    <div style="background: white; padding: 1.5rem; border-radius: 10px; box-shadow: 0 4px 6px rgba(0,0,0,0.1);">
        <h3 style="margin-bottom: 1rem; display: flex; align-items: center; gap: 10px;">
            <i class="fas fa-robot" style="color: #667eea;"></i>
            API Status
        </h3>
        <div style="display: flex; align-items: center; justify-content: space-between;">
            <span>Current Mode:</span>
            <span class="status-badge <?php echo $api_enabled ? 'status-active' : 'status-inactive'; ?>">
                <?php echo $api_enabled ? 'Live API' : 'Demo Mode'; ?>
            </span>
        </div>
        <a href="api-settings.php" style="margin-top: 1rem; display: inline-block; color: #667eea;">Configure →</a>
    </div>
    
    <div style="background: white; padding: 1.5rem; border-radius: 10px; box-shadow: 0 4px 6px rgba(0,0,0,0.1);">
        <h3 style="margin-bottom: 1rem; display: flex; align-items: center; gap: 10px;">
            <i class="fas fa-shield-alt" style="color: #667eea;"></i>
            System Status
        </h3>
        <div style="display: flex; align-items: center; justify-content: space-between;">
            <span>Maintenance Mode:</span>
            <span class="status-badge <?php echo $maintenance_mode ? 'status-inactive' : 'status-active'; ?>">
                <?php echo $maintenance_mode ? 'Active' : 'Inactive'; ?>
            </span>
        </div>
        <a href="system-settings.php" style="margin-top: 1rem; display: inline-block; color: #667eea;">Settings →</a>
    </div>
</div>

<!-- Recent Activity -->
<div style="background: white; border-radius: 10px; padding: 1.5rem; box-shadow: 0 4px 6px rgba(0,0,0,0.1);">
    <h3 style="margin-bottom: 1.5rem;">Recent Activity</h3>
    
    <?php if ($activities && $activities->num_rows > 0): ?>
        <div style="overflow-x: auto;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>User</th>
                        <th>Action</th>
                        <th>IP Address</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($activity = $activities->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo date('H:i:s', strtotime($activity['created_at'])); ?><br>
                                <small><?php echo date('M d', strtotime($activity['created_at'])); ?></small>
                            </td>
                            <td>
                                <?php echo htmlspecialchars($activity['full_name'] ?: $activity['username'] ?: 'System'); ?>
                            </td>
                            <td>
                                <span class="status-badge" style="background: #e9ecef;">
                                    <?php echo ucwords(str_replace('_', ' ', $activity['action'])); ?>
                                </span>
                            </td>
                            <td><?php echo $activity['ip_address'] ?: 'N/A'; ?></td>
                            <td><?php echo htmlspecialchars(substr($activity['details'] ?? '', 0, 50)); ?></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p style="text-align: center; color: #999; padding: 2rem;">No recent activity</p>
    <?php endif; ?>
</div>

<!-- Quick Actions -->
<div style="margin-top: 2rem; display: flex; gap: 1rem; flex-wrap: wrap;">
    <a href="users.php" class="btn btn-secondary">
        <i class="fas fa-users"></i> Manage Users
    </a>
    <a href="conditions.php" class="btn btn-secondary">
        <i class="fas fa-disease"></i> Manage Conditions
    </a>
    <a href="recommendations.php" class="btn btn-secondary">
        <i class="fas fa-prescription"></i> Manage Recommendations
    </a>
    <a href="api-settings.php" class="btn btn-secondary">
        <i class="fas fa-robot"></i> API Settings
    </a>
</div>

<script>
// Refresh dashboard data every 60 seconds
setTimeout(() => {
    location.reload();
}, 60000);
</script>

<?php require_once 'includes/footer.php'; ?>