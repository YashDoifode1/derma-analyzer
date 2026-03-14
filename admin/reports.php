<?php
$page_title = 'Analytics & Reports';
$page_subtitle = 'System usage statistics and insights';
require_once 'includes/header.php';

$conn = getDBConnection();

$period = $_GET['period'] ?? '30days';
$date_ranges = [
    '7days' => ['interval' => '7 DAY', 'label' => 'Last 7 Days'],
    '30days' => ['interval' => '30 DAY', 'label' => 'Last 30 Days'],
    '90days' => ['interval' => '90 DAY', 'label' => 'Last 90 Days'],
    'year' => ['interval' => '365 DAY', 'label' => 'Last Year']
];
$range = $date_ranges[$period] ?? $date_ranges['30days'];

// User Statistics with error checking
$users = [];
$result = $conn->query("SELECT COUNT(*) as c FROM users");
$users['total'] = $result ? $result->fetch_assoc()['c'] : 0;

$result = $conn->query("SELECT COUNT(*) as c FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL {$range['interval']})");
$users['new'] = $result ? $result->fetch_assoc()['c'] : 0;

$result = $conn->query("SELECT COUNT(DISTINCT user_id) as c FROM user_activity_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL {$range['interval']})");
$users['active'] = $result ? $result->fetch_assoc()['c'] : 0;

$result = $conn->query("SELECT COUNT(*) as c FROM users WHERE is_admin=1");
$users['admins'] = $result ? $result->fetch_assoc()['c'] : 0;

// Analysis Statistics
$analyses = [];
$result = $conn->query("SELECT COUNT(*) as c FROM analysis_history");
$analyses['total'] = $result ? $result->fetch_assoc()['c'] : 0;

$result = $conn->query("SELECT COUNT(*) as c FROM analysis_history WHERE analyzed_at >= DATE_SUB(NOW(), INTERVAL {$range['interval']})");
$analyses['period'] = $result ? $result->fetch_assoc()['c'] : 0;

$result = $conn->query("SELECT AVG(confidence_score) as a FROM analysis_history WHERE confidence_score IS NOT NULL");
$analyses['avg_confidence'] = $result ? round($result->fetch_assoc()['a'] ?? 0, 1) : 0;

$result = $conn->query("SELECT COUNT(*) as c FROM analysis_history WHERE image_path IS NOT NULL");
$analyses['with_images'] = $result ? $result->fetch_assoc()['c'] : 0;

// Daily trends for chart (last 14 days)
$trends = $conn->query("
    SELECT DATE(analyzed_at) as date, COUNT(*) as count 
    FROM analysis_history 
    WHERE analyzed_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
    GROUP BY DATE(analyzed_at)
    ORDER BY date
");

$chart_labels = [];
$chart_data = [];
if($trends && $trends->num_rows > 0) {
    while($t = $trends->fetch_assoc()) {
        $chart_labels[] = date('M d', strtotime($t['date']));
        $chart_data[] = (int)$t['count'];
    }
} else {
    // Default data if no trends
    $chart_labels = ['No Data'];
    $chart_data = [0];
}

// Top conditions
$conditions = $conn->query("
    SELECT sc.condition_name, COUNT(*) as count 
    FROM analysis_history ah 
    JOIN skin_conditions sc ON ah.condition_id = sc.id 
    GROUP BY sc.condition_name 
    ORDER BY count DESC 
    LIMIT 5
");

// User growth (last 30 days)
$growth = $conn->query("
    SELECT DATE(created_at) as date, COUNT(*) as count 
    FROM users 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY DATE(created_at)
    ORDER BY date DESC
");

$conn->close();
?>

<!-- Period Selector -->
<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:2rem; flex-wrap:wrap; gap:1rem;">
    <h2 style="color:#333;">Analytics Overview</h2>
    <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
        <?php foreach($date_ranges as $key => $r): ?>
        <a href="?period=<?php echo $key; ?>" class="btn <?php echo $period == $key ? 'btn-primary' : 'btn-secondary'; ?>">
            <?php echo $r['label']; ?>
        </a>
        <?php endforeach; ?>
    </div>
</div>

<!-- Key Metrics -->
<div class="stats-cards">
    <div class="stat-card">
        <div class="stat-info">
            <h3>Total Users</h3>
            <div class="number"><?php echo $users['total']; ?></div>
            <small>+<?php echo $users['new']; ?> new</small>
        </div>
        <div class="stat-icon"><i class="fas fa-users"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <h3>Active Users</h3>
            <div class="number"><?php echo $users['active']; ?></div>
            <small><?php echo $users['total'] > 0 ? round($users['active'] / $users['total'] * 100) : 0; ?>% active</small>
        </div>
        <div class="stat-icon" style="background:#27ae60;"><i class="fas fa-user-check"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <h3>Total Analyses</h3>
            <div class="number"><?php echo $analyses['total']; ?></div>
            <small>+<?php echo $analyses['period']; ?> in period</small>
        </div>
        <div class="stat-icon" style="background:#f39c12;"><i class="fas fa-microscope"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <h3>Avg Confidence</h3>
            <div class="number"><?php echo $analyses['avg_confidence']; ?>%</div>
            <small>across all analyses</small>
        </div>
        <div class="stat-icon" style="background:#3498db;"><i class="fas fa-chart-line"></i></div>
    </div>
</div>

<!-- Charts Row -->
<div style="display:grid; grid-template-columns:2fr 1fr; gap:1.5rem; margin-bottom:2rem;">
    <!-- Trend Chart -->
    <div style="background:white; border-radius:10px; padding:1.5rem; box-shadow:0 4px 6px rgba(0,0,0,0.1);">
        <h3 style="margin-bottom:1rem;">Daily Analysis Trend (Last 14 Days)</h3>
        <div style="height:250px; position:relative;">
            <canvas id="trendChart"></canvas>
        </div>
        <?php if(empty($chart_data) || $chart_data[0] == 0): ?>
        <p style="text-align:center; color:#999; margin-top:1rem;">No analysis data available for this period</p>
        <?php endif; ?>
    </div>
    
    <!-- Top Conditions -->
    <div style="background:white; border-radius:10px; padding:1.5rem; box-shadow:0 4px 6px rgba(0,0,0,0.1);">
        <h3 style="margin-bottom:1rem;">Top Conditions</h3>
        <?php if($conditions && $conditions->num_rows > 0): ?>
            <?php while($c = $conditions->fetch_assoc()): 
                $percentage = $analyses['total'] > 0 ? round($c['count'] / $analyses['total'] * 100, 1) : 0;
            ?>
            <div style="margin-bottom:1rem;">
                <div style="display:flex; justify-content:space-between; margin-bottom:0.5rem;">
                    <span><?php echo ucwords(str_replace('_', ' ', $c['condition_name'])); ?></span>
                    <span><?php echo $c['count']; ?> (<?php echo $percentage; ?>%)</span>
                </div>
                <div style="width:100%; height:8px; background:#e9ecef; border-radius:4px;">
                    <div style="width:<?php echo $percentage; ?>%; height:100%; background:#667eea; border-radius:4px;"></div>
                </div>
            </div>
            <?php endwhile; ?>
        <?php else: ?>
            <p style="text-align:center; color:#999; padding:2rem;">No condition data available</p>
        <?php endif; ?>
    </div>
</div>

<!-- User Growth Table -->
<div style="background:white; border-radius:10px; padding:1.5rem; box-shadow:0 4px 6px rgba(0,0,0,0.1);">
    <h3 style="margin-bottom:1rem;">User Growth (Last 30 Days)</h3>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>New Users</th>
                    <th>Cumulative</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                if($growth && $growth->num_rows > 0):
                    $cumulative = $users['total'] - $users['new'];
                    while($g = $growth->fetch_assoc()): 
                        $cumulative += $g['count'];
                ?>
                <tr>
                    <td><?php echo date('M d, Y', strtotime($g['date'])); ?></td>
                    <td><span class="status-badge" style="background:#27ae60; color:white;">+<?php echo $g['count']; ?></span></td>
                    <td><?php echo $cumulative; ?></td>
                </tr>
                <?php endwhile; else: ?>
                <tr>
                    <td colspan="3" style="text-align:center; padding:2rem;">No user growth data available</td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Export Button -->
<div style="margin-top:2rem; text-align:right;">
    <button class="btn btn-primary" onclick="exportReport()">
        <i class="fas fa-download"></i> Export Report
    </button>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Wait for DOM to load completely
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('trendChart');
    if (!ctx) return;
    
    // Destroy any existing chart
    if (window.myChart) {
        window.myChart.destroy();
    }
    
    // Create new chart with proper configuration
    window.myChart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode($chart_labels); ?>,
            datasets: [{
                label: 'Analyses',
                data: <?php echo json_encode($chart_data); ?>,
                borderColor: '#667eea',
                backgroundColor: 'rgba(102,126,234,0.1)',
                borderWidth: 2,
                pointBackgroundColor: '#667eea',
                pointBorderColor: '#fff',
                pointBorderWidth: 2,
                pointRadius: 4,
                pointHoverRadius: 6,
                tension: 0.4,
                fill: true
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    mode: 'index',
                    intersect: false,
                    backgroundColor: 'rgba(0,0,0,0.8)',
                    titleColor: '#fff',
                    bodyColor: '#fff'
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: {
                        color: 'rgba(0,0,0,0.05)'
                    }
                },
                x: {
                    grid: {
                        display: false
                    }
                }
            },
            animation: {
                duration: 1000,
                easing: 'easeInOutQuart'
            }
        }
    });
});

function exportReport() {
    const format = prompt('Export format? (csv/pdf)', 'csv');
    if(format) {
        window.location.href = 'export-report.php?format=' + format + '&period=<?php echo $period; ?>';
    }
}
</script>

<?php require_once 'includes/footer.php'; ?>