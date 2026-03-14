<?php
$page_title = 'Activity Logs';
$page_subtitle = 'Monitor system activity and user actions';
require_once 'includes/header.php';

$conn = getDBConnection();

// Handle log clearing
if (isset($_POST['clear_logs']) && $_POST['clear_logs'] === 'yes') {
    $days = intval($_POST['days'] ?? 30);
    
    // Simple direct query instead of prepare
    $cutoff = date('Y-m-d H:i:s', strtotime("-$days days"));
    $sql = "DELETE FROM user_activity_logs WHERE created_at < '" . $conn->real_escape_string($cutoff) . "'";
    $conn->query($sql);
    $deleted = $conn->affected_rows;
    
    $message = "Cleared $deleted log entries older than $days days";
}

// Pagination and filters
$page = max(1, intval($_GET['page'] ?? 1));
$per_page = 50;
$offset = ($page - 1) * $per_page;

$user_filter = intval($_GET['user'] ?? 0);
$action_filter = $conn->real_escape_string($_GET['action'] ?? '');
$date_from = $conn->real_escape_string($_GET['from'] ?? date('Y-m-d', strtotime('-7 days')));
$date_to = $conn->real_escape_string($_GET['to'] ?? date('Y-m-d'));

// Build WHERE clause using direct escaping (more reliable)
$where = ["1=1"];

if ($user_filter) {
    $where[] = "user_id = $user_filter";
}
if ($action_filter) {
    $where[] = "action = '" . $conn->real_escape_string($action_filter) . "'";
}
if ($date_from) {
    $where[] = "DATE(created_at) >= '" . $conn->real_escape_string($date_from) . "'";
}
if ($date_to) {
    $where[] = "DATE(created_at) <= '" . $conn->real_escape_string($date_to) . "'";
}

$where_clause = implode(" AND ", $where);

// Get total count with simple query
$count_sql = "SELECT COUNT(*) as total FROM user_activity_logs WHERE $where_clause";
$count_result = $conn->query($count_sql);
$total = $count_result ? $count_result->fetch_assoc()['total'] : 0;
$total_pages = ceil($total / $per_page);

// Get logs with simple query
$sql = "SELECT l.*, u.username, u.full_name 
        FROM user_activity_logs l 
        LEFT JOIN users u ON l.user_id = u.id 
        WHERE $where_clause 
        ORDER BY l.created_at DESC 
        LIMIT $offset, $per_page";
$logs = $conn->query($sql);

// Get unique actions for filter dropdown
$actions = $conn->query("SELECT DISTINCT action FROM user_activity_logs ORDER BY action");

// Get users for filter
$users = $conn->query("SELECT id, username FROM users ORDER BY username");

// Get summary stats
$stats = [];
$stats['total'] = $conn->query("SELECT COUNT(*) as c FROM user_activity_logs")->fetch_assoc()['c'] ?? 0;
$stats['today'] = $conn->query("SELECT COUNT(*) as c FROM user_activity_logs WHERE DATE(created_at) = CURDATE()")->fetch_assoc()['c'] ?? 0;
$stats['unique_users'] = $conn->query("SELECT COUNT(DISTINCT user_id) as c FROM user_activity_logs")->fetch_assoc()['c'] ?? 0;

$conn->close();
?>

<!-- Stats Cards -->
<div class="stats-cards">
    <div class="stat-card">
        <div class="stat-info">
            <h3>Total Events</h3>
            <div class="number"><?php echo $stats['total']; ?></div>
        </div>
        <div class="stat-icon"><i class="fas fa-history"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <h3>Today</h3>
            <div class="number"><?php echo $stats['today']; ?></div>
        </div>
        <div class="stat-icon" style="background:#27ae60;"><i class="fas fa-calendar-day"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <h3>Active Users</h3>
            <div class="number"><?php echo $stats['unique_users']; ?></div>
        </div>
        <div class="stat-icon" style="background:#3498db;"><i class="fas fa-users"></i></div>
    </div>
</div>

<?php if (isset($message)): ?>
    <div class="alert alert-success"><?php echo $message; ?></div>
<?php endif; ?>

<!-- Filter Form -->
<form method="GET" class="search-bar" style="flex-wrap: wrap;">
    <select name="user" class="form-control" style="width:150px;">
        <option value="0">All Users</option>
        <?php if($users && $users->num_rows > 0): while($u = $users->fetch_assoc()): ?>
        <option value="<?php echo $u['id']; ?>" <?php echo $user_filter == $u['id'] ? 'selected' : ''; ?>>
            <?php echo htmlspecialchars($u['username']); ?>
        </option>
        <?php endwhile; endif; ?>
    </select>
    
    <select name="action" class="form-control" style="width:150px;">
        <option value="">All Actions</option>
        <?php if($actions && $actions->num_rows > 0): while($a = $actions->fetch_assoc()): ?>
        <option value="<?php echo $a['action']; ?>" <?php echo $action_filter == $a['action'] ? 'selected' : ''; ?>>
            <?php echo ucwords(str_replace('_', ' ', $a['action'])); ?>
        </option>
        <?php endwhile; endif; ?>
    </select>
    
    <input type="date" name="from" class="form-control" style="width:140px;" value="<?php echo $date_from; ?>">
    <input type="date" name="to" class="form-control" style="width:140px;" value="<?php echo $date_to; ?>">
    
    <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Filter</button>
    <a href="logs.php" class="btn btn-secondary"><i class="fas fa-times"></i> Clear</a>
</form>

<!-- Logs Table -->
<div class="table-responsive">
    <table class="data-table">
        <thead>
            <tr>
                <th>Time</th>
                <th>User</th>
                <th>Action</th>
                <th>IP</th>
                <th>Details</th>
            </tr>
        </thead>
        <tbody>
            <?php if($logs && $logs->num_rows > 0): while($log = $logs->fetch_assoc()): ?>
            <tr>
                <td><?php echo date('H:i:s', strtotime($log['created_at'])); ?><br>
                    <small><?php echo date('M d', strtotime($log['created_at'])); ?></small>
                </td>
                <td><?php echo htmlspecialchars($log['username'] ?? 'System'); ?></td>
                <td><span class="status-badge" style="background:#e9ecef;"><?php echo ucwords(str_replace('_', ' ', $log['action'])); ?></span></td>
                <td><?php echo $log['ip_address'] ?? 'N/A'; ?></td>
                <td><small><?php echo htmlspecialchars(substr($log['details'] ?? '', 0, 100)); ?></small></td>
            </tr>
            <?php endwhile; else: ?>
            <tr>
                <td colspan="5" style="text-align:center; padding:2rem;">No logs found</td>
            </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Pagination -->
<?php if($total_pages > 1): ?>
<div class="pagination">
    <?php for($i = 1; $i <= $total_pages; $i++): ?>
    <a href="?page=<?php echo $i; ?>&user=<?php echo $user_filter; ?>&action=<?php echo urlencode($action_filter); ?>&from=<?php echo $date_from; ?>&to=<?php echo $date_to; ?>" 
       class="page-link <?php echo $i == $page ? 'active' : ''; ?>"><?php echo $i; ?></a>
    <?php endfor; ?>
</div>
<?php endif; ?>

<!-- Clear Old Logs -->
<div class="card" style="margin-top:2rem; padding:1.5rem;">
    <h3 style="margin-bottom:1rem;"><i class="fas fa-trash"></i> Maintain Logs</h3>
    <form method="POST" style="display:flex; gap:1rem; align-items:center;">
        <input type="hidden" name="clear_logs" value="yes">
        <select name="days" class="form-control" style="width:150px;">
            <option value="7">7 days</option>
            <option value="30">30 days</option>
            <option value="90">90 days</option>
        </select>
        <button type="submit" class="btn btn-danger" onclick="return confirm('Delete old logs?')">
            <i class="fas fa-trash"></i> Clear Logs
        </button>
    </form>
</div>

<!-- Optional auto-refresh (disabled by default to prevent issues) -->
<!-- <script>setTimeout(() => location.reload(), 60000);</script> -->

<?php require_once 'includes/footer.php'; ?>