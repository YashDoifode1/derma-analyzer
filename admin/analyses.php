<?php
$page_title = 'Analysis Management';
$page_subtitle = 'View and manage all skin analyses';
require_once 'includes/header.php';

$conn = getDBConnection();

// Handle actions
$message = '';
$error = '';

// Delete analysis
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = $_GET['delete'];
    
    // Get image path to delete file
    $stmt = $conn->prepare("SELECT image_path FROM analysis_history WHERE id = ?");
    $stmt->bind_param("i", $delete_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $analysis = $result->fetch_assoc();
    $stmt->close();
    
    // Delete from database
    $stmt = $conn->prepare("DELETE FROM analysis_history WHERE id = ?");
    $stmt->bind_param("i", $delete_id);
    if ($stmt->execute()) {
        // Delete image file
        if ($analysis && $analysis['image_path'] && file_exists($analysis['image_path'])) {
            unlink($analysis['image_path']);
        }
        $message = "Analysis deleted successfully";
    } else {
        $error = "Failed to delete analysis";
    }
    $stmt->close();
}

// Pagination
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 20;
$offset = ($page - 1) * $per_page;

// Search and filters
$search = isset($_GET['search']) ? $_GET['search'] : '';
$user_filter = isset($_GET['user']) ? intval($_GET['user']) : 0;
$condition_filter = isset($_GET['condition']) ? $_GET['condition'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$min_confidence = isset($_GET['min_confidence']) ? intval($_GET['min_confidence']) : 0;

$where_conditions = [];
$params = [];
$types = "";

if ($search) {
    $where_conditions[] = "(u.username LIKE ? OR u.email LIKE ? OR u.full_name LIKE ? OR sc.condition_name LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term, $search_term]);
    $types .= "ssss";
}

if ($user_filter > 0) {
    $where_conditions[] = "ah.user_id = ?";
    $params[] = $user_filter;
    $types .= "i";
}

if ($condition_filter) {
    $where_conditions[] = "sc.condition_name = ?";
    $params[] = $condition_filter;
    $types .= "s";
}

if ($date_from) {
    $where_conditions[] = "DATE(ah.analyzed_at) >= ?";
    $params[] = $date_from;
    $types .= "s";
}

if ($date_to) {
    $where_conditions[] = "DATE(ah.analyzed_at) <= ?";
    $params[] = $date_to;
    $types .= "s";
}

if ($min_confidence > 0) {
    $where_conditions[] = "ah.confidence_score >= ?";
    $params[] = $min_confidence;
    $types .= "i";
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Get total count
$count_query = "
    SELECT COUNT(*) as total 
    FROM analysis_history ah
    LEFT JOIN users u ON ah.user_id = u.id
    LEFT JOIN skin_conditions sc ON ah.condition_id = sc.id
    $where_clause
";
$stmt = $conn->prepare($count_query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$total = $stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

$total_pages = ceil($total / $per_page);

// Get analyses
$query = "
    SELECT ah.*, 
           u.username, u.full_name, u.email,
           sc.condition_name, sc.severity_level,
           DATEDIFF(NOW(), ah.analyzed_at) as days_ago
    FROM analysis_history ah
    LEFT JOIN users u ON ah.user_id = u.id
    LEFT JOIN skin_conditions sc ON ah.condition_id = sc.id
    $where_clause
    ORDER BY ah.analyzed_at DESC
    LIMIT ? OFFSET ?
";

$stmt = $conn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types . "ii", ...array_merge($params, [$per_page, $offset]));
} else {
    $stmt->bind_param("ii", $per_page, $offset);
}
$stmt->execute();
$analyses = $stmt->get_result();
$stmt->close();

// Get users for dropdown
$users = $conn->query("SELECT id, username, full_name FROM users ORDER BY username");

// Get conditions for dropdown
$conditions = $conn->query("SELECT condition_name FROM skin_conditions ORDER BY condition_name");

// Get statistics
$stats = [];

$result = $conn->query("SELECT COUNT(*) as total FROM analysis_history");
$stats['total'] = $result->fetch_assoc()['total'];

$result = $conn->query("SELECT COUNT(*) as total FROM analysis_history WHERE DATE(analyzed_at) = CURDATE()");
$stats['today'] = $result->fetch_assoc()['total'];

$result = $conn->query("SELECT COUNT(*) as total FROM analysis_history WHERE WEEK(analyzed_at) = WEEK(CURDATE())");
$stats['this_week'] = $result->fetch_assoc()['total'];

$result = $conn->query("SELECT AVG(confidence_score) as avg FROM analysis_history WHERE confidence_score IS NOT NULL");
$stats['avg_confidence'] = round($result->fetch_assoc()['avg'] ?? 0, 1);

$conn->close();
?>

<!-- Statistics Cards -->
<div class="stats-cards">
    <div class="stat-card">
        <div class="stat-info">
            <h3>Total Analyses</h3>
            <div class="number"><?php echo $stats['total']; ?></div>
        </div>
        <div class="stat-icon">
            <i class="fas fa-microscope"></i>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-info">
            <h3>Today</h3>
            <div class="number"><?php echo $stats['today']; ?></div>
        </div>
        <div class="stat-icon" style="background: #27ae60;">
            <i class="fas fa-calendar-day"></i>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-info">
            <h3>This Week</h3>
            <div class="number"><?php echo $stats['this_week']; ?></div>
        </div>
        <div class="stat-icon" style="background: #f39c12;">
            <i class="fas fa-calendar-week"></i>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-info">
            <h3>Avg Confidence</h3>
            <div class="number"><?php echo $stats['avg_confidence']; ?>%</div>
        </div>
        <div class="stat-icon" style="background: #3498db;">
            <i class="fas fa-chart-line"></i>
        </div>
    </div>
</div>

<!-- Messages -->
<?php if ($message): ?>
    <div class="alert alert-success"><?php echo $message; ?></div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger"><?php echo $error; ?></div>
<?php endif; ?>

<!-- Search and Filter Bar -->
<div class="search-bar">
    <form method="GET" style="display: flex; gap: 1rem; width: 100%; flex-wrap: wrap;">
        <div style="flex: 2; min-width: 200px;">
            <input type="text" name="search" placeholder="Search by user or condition..." value="<?php echo htmlspecialchars($search); ?>">
        </div>
        
        <div style="width: 150px;">
            <select name="user" class="form-control">
                <option value="0">All Users</option>
                <?php while ($user = $users->fetch_assoc()): ?>
                    <option value="<?php echo $user['id']; ?>" <?php echo $user_filter == $user['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($user['full_name'] ?: $user['username']); ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
        
        <div style="width: 150px;">
            <select name="condition" class="form-control">
                <option value="">All Conditions</option>
                <?php while ($cond = $conditions->fetch_assoc()): ?>
                    <option value="<?php echo $cond['condition_name']; ?>" <?php echo $condition_filter == $cond['condition_name'] ? 'selected' : ''; ?>>
                        <?php echo ucwords(str_replace('_', ' ', $cond['condition_name'])); ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
        
        <div style="width: 120px;">
            <input type="date" name="date_from" class="form-control" placeholder="From" value="<?php echo $date_from; ?>">
        </div>
        
        <div style="width: 120px;">
            <input type="date" name="date_to" class="form-control" placeholder="To" value="<?php echo $date_to; ?>">
        </div>
        
        <div style="width: 100px;">
            <select name="min_confidence" class="form-control">
                <option value="0">Any</option>
                <option value="70" <?php echo $min_confidence == 70 ? 'selected' : ''; ?>>70%+</option>
                <option value="80" <?php echo $min_confidence == 80 ? 'selected' : ''; ?>>80%+</option>
                <option value="90" <?php echo $min_confidence == 90 ? 'selected' : ''; ?>>90%+</option>
            </select>
        </div>
        
        <button type="submit" class="btn btn-primary">
            <i class="fas fa-search"></i> Filter
        </button>
        
        <?php if ($search || $user_filter || $condition_filter || $date_from || $date_to || $min_confidence): ?>
            <a href="analyses.php" class="btn btn-secondary">
                <i class="fas fa-times"></i> Clear
            </a>
        <?php endif; ?>
    </form>
</div>

<!-- Analyses Table -->
<?php if ($analyses->num_rows > 0): ?>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Date/Time</th>
                    <th>User</th>
                    <th>Image</th>
                    <th>Condition</th>
                    <th>Confidence</th>
                    <th>Severity</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($analysis = $analyses->fetch_assoc()): ?>
                    <tr>
                        <td>#<?php echo $analysis['id']; ?></td>
                        <td>
                            <?php echo date('M d, Y', strtotime($analysis['analyzed_at'])); ?>
                            <br>
                            <small><?php echo date('H:i', strtotime($analysis['analyzed_at'])); ?></small>
                            <?php if ($analysis['days_ago'] < 1): ?>
                                <span class="status-badge" style="background: #27ae60; color: white;">Today</span>
                            <?php elseif ($analysis['days_ago'] < 7): ?>
                                <span class="status-badge" style="background: #f39c12; color: white;"><?php echo $analysis['days_ago']; ?>d ago</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <strong><?php echo htmlspecialchars($analysis['full_name'] ?: $analysis['username']); ?></strong>
                            <br>
                            <small><?php echo htmlspecialchars($analysis['email']); ?></small>
                        </td>
                        <td>
                            <?php if ($analysis['image_path'] && file_exists($analysis['image_path'])): ?>
                                <a href="<?php echo $analysis['image_path']; ?>" target="_blank">
                                    <img src="..\<?php echo $analysis['image_path']; ?>" alt="Analysis" style="width: 50px; height: 50px; object-fit: cover; border-radius: 5px;">
                                </a>
                            <?php else: ?>
                                <i class="fas fa-image" style="color: #95a5a6; font-size: 2rem;"></i>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($analysis['condition_name']): ?>
                                <strong><?php echo ucwords(str_replace('_', ' ', $analysis['condition_name'])); ?></strong>
                            <?php else: ?>
                                <span style="color: #999;">Unknown</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($analysis['confidence_score']): ?>
                                <div style="display: flex; align-items: center; gap: 5px;">
                                    <span style="font-weight: 600; color: <?php 
                                        echo $analysis['confidence_score'] >= 80 ? '#27ae60' : 
                                            ($analysis['confidence_score'] >= 60 ? '#f39c12' : '#e74c3c'); 
                                    ?>;"><?php echo $analysis['confidence_score']; ?>%</span>
                                    <div style="width: 50px; height: 6px; background: #e9ecef; border-radius: 3px;">
                                        <div style="width: <?php echo $analysis['confidence_score']; ?>%; height: 100%; background: <?php 
                                            echo $analysis['confidence_score'] >= 80 ? '#27ae60' : 
                                                ($analysis['confidence_score'] >= 60 ? '#f39c12' : '#e74c3c'); 
                                        ?>; border-radius: 3px;"></div>
                                    </div>
                                </div>
                            <?php else: ?>
                                N/A
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($analysis['severity_level']): ?>
                                <span class="status-badge" style="background: <?php
                                    switch($analysis['severity_level']) {
                                        case 'emergency': echo '#c0392b'; break;
                                        case 'severe': echo '#e67e22'; break;
                                        case 'moderate': echo '#f39c12'; break;
                                        default: echo '#27ae60';
                                    }
                                ?>; color: white;">
                                    <?php echo ucfirst($analysis['severity_level']); ?>
                                </span>
                            <?php else: ?>
                                <span class="status-badge" style="background: #95a5a6; color: white;">Unknown</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="action-buttons">
                                <a href="../view_analysis.php?id=<?php echo $analysis['id']; ?>" class="action-btn btn-view" title="View Details" target="_blank">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <a href="../download_report.php?id=<?php echo $analysis['id']; ?>" class="action-btn btn-view" title="Download Report">
                                    <i class="fas fa-download"></i>
                                </a>
                                <a href="#" onclick="confirmDelete(<?php echo $analysis['id']; ?>)" class="action-btn btn-delete" title="Delete">
                                    <i class="fas fa-trash"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
    
    <!-- Pagination -->
    <?php if ($total_pages > 1): ?>
        <div class="pagination">
            <?php if ($page > 1): ?>
                <a href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&user=<?php echo $user_filter; ?>&condition=<?php echo urlencode($condition_filter); ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&min_confidence=<?php echo $min_confidence; ?>" class="page-link">&laquo;</a>
            <?php endif; ?>
            
            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                <a href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&user=<?php echo $user_filter; ?>&condition=<?php echo urlencode($condition_filter); ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&min_confidence=<?php echo $min_confidence; ?>" class="page-link <?php echo $i == $page ? 'active' : ''; ?>">
                    <?php echo $i; ?>
                </a>
            <?php endfor; ?>
            
            <?php if ($page < $total_pages): ?>
                <a href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&user=<?php echo $user_filter; ?>&condition=<?php echo urlencode($condition_filter); ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&min_confidence=<?php echo $min_confidence; ?>" class="page-link">&raquo;</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    
<?php else: ?>
    <div style="text-align: center; padding: 3rem; background: white; border-radius: 10px;">
        <i class="fas fa-microscope" style="font-size: 4rem; color: #bdc3c7; margin-bottom: 1rem;"></i>
        <h3 style="color: #7f8c8d;">No Analyses Found</h3>
        <p style="color: #95a5a6;">Try adjusting your search criteria.</p>
    </div>
<?php endif; ?>

<script>
function confirmDelete(analysisId) {
    if (confirm('Are you sure you want to delete this analysis? This action cannot be undone.')) {
        window.location.href = `?delete=${analysisId}`;
    }
}

// Export functionality
function exportAnalyses() {
    const format = prompt('Export format? (csv/excel/json)', 'csv');
    if (format) {
        window.location.href = `export_analyses.php?format=${format}&search=<?php echo urlencode($search); ?>&user=<?php echo $user_filter; ?>&condition=<?php echo urlencode($condition_filter); ?>`;
    }
}

// Keyboard shortcut for export
document.addEventListener('keydown', function(e) {
    if (e.altKey && e.key === 'e') {
        e.preventDefault();
        exportAnalyses();
    }
});
</script>

<?php require_once 'includes/footer.php'; ?>