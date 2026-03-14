<?php
require_once 'config/database.php';
requireLogin();

$user = getCurrentUser();
$conn = getDBConnection();

// Initialize variables to prevent undefined errors
$recent_analyses = null;
$confidence_trend = null;
$severity_dist = null;
$distribution = null;
$monthly_trend = null;
$reminders = null;
$trend_labels = [];
$trend_data = [];
$severity_data = [
    'mild' => 0,
    'moderate' => 0,
    'severe' => 0,
    'emergency' => 0
];
$chart_labels = [];
$chart_data = [];
$chart_colors = ['#3498db', '#e74c3c', '#f39c12', '#27ae60', '#9b59b6', '#1abc9c'];
$condition_details = [];
$monthly_labels = [];
$monthly_counts = [];
$monthly_confidence = [];

// Get user statistics with more detailed analytics
$stats = [];

// Total analyses
$stmt = $conn->prepare("SELECT COUNT(*) as total FROM analysis_history WHERE user_id = ?");
if ($stmt) {
    $stmt->bind_param("i", $user['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['total_analyses'] = $result->fetch_assoc()['total'];
    $stmt->close();
} else {
    $stats['total_analyses'] = 0;
}

// Analyses this month
$stmt = $conn->prepare("
    SELECT COUNT(*) as total 
    FROM analysis_history 
    WHERE user_id = ? AND MONTH(analyzed_at) = MONTH(CURRENT_DATE()) 
    AND YEAR(analyzed_at) = YEAR(CURRENT_DATE())
");
if ($stmt) {
    $stmt->bind_param("i", $user['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['month_analyses'] = $result->fetch_assoc()['total'];
    $stmt->close();
} else {
    $stats['month_analyses'] = 0;
}

// Analyses this week
$stmt = $conn->prepare("
    SELECT COUNT(*) as total 
    FROM analysis_history 
    WHERE user_id = ? AND WEEK(analyzed_at) = WEEK(CURRENT_DATE()) 
    AND YEAR(analyzed_at) = YEAR(CURRENT_DATE())
");
if ($stmt) {
    $stmt->bind_param("i", $user['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['week_analyses'] = $result->fetch_assoc()['total'];
    $stmt->close();
} else {
    $stats['week_analyses'] = 0;
}

// Recent analyses with more details
$stmt = $conn->prepare("
    SELECT ah.*, sc.condition_name, sc.severity_level, sc.description
    FROM analysis_history ah 
    LEFT JOIN skin_conditions sc ON ah.condition_id = sc.id 
    WHERE ah.user_id = ? 
    ORDER BY ah.analyzed_at DESC 
    LIMIT 10
");
if ($stmt) {
    $stmt->bind_param("i", $user['id']);
    $stmt->execute();
    $recent_analyses = $stmt->get_result();
    $stmt->close();
}

// Most common condition
$stmt = $conn->prepare("
    SELECT sc.condition_name, sc.severity_level, COUNT(*) as count,
           AVG(ah.confidence_score) as avg_confidence
    FROM analysis_history ah 
    LEFT JOIN skin_conditions sc ON ah.condition_id = sc.id 
    WHERE ah.user_id = ? AND ah.condition_id IS NOT NULL
    GROUP BY ah.condition_id, sc.condition_name, sc.severity_level
    ORDER BY count DESC 
    LIMIT 1
");
if ($stmt) {
    $stmt->bind_param("i", $user['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $common = $result->fetch_assoc();
    $stats['common_condition'] = $common['condition_name'] ?? 'No data yet';
    $stats['common_count'] = $common['count'] ?? 0;
    $stats['common_severity'] = $common['severity_level'] ?? 'unknown';
    $stats['common_confidence'] = round($common['avg_confidence'] ?? 0, 1);
    $stmt->close();
} else {
    $stats['common_condition'] = 'No data yet';
    $stats['common_count'] = 0;
    $stats['common_severity'] = 'unknown';
    $stats['common_confidence'] = 0;
}

// Average confidence score
$stmt = $conn->prepare("
    SELECT AVG(confidence_score) as avg_confidence 
    FROM analysis_history 
    WHERE user_id = ? AND confidence_score IS NOT NULL
");
if ($stmt) {
    $stmt->bind_param("i", $user['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['avg_confidence'] = round($result->fetch_assoc()['avg_confidence'] ?? 0, 1);
    $stmt->close();
} else {
    $stats['avg_confidence'] = 0;
}

// Confidence trend (last 5 analyses)
$stmt = $conn->prepare("
    SELECT confidence_score, analyzed_at 
    FROM analysis_history 
    WHERE user_id = ? AND confidence_score IS NOT NULL
    ORDER BY analyzed_at DESC 
    LIMIT 5
");
if ($stmt) {
    $stmt->bind_param("i", $user['id']);
    $stmt->execute();
    $confidence_trend = $stmt->get_result();
    while ($row = $confidence_trend->fetch_assoc()) {
        $trend_labels[] = date('M d', strtotime($row['analyzed_at']));
        $trend_data[] = $row['confidence_score'];
    }
    $stmt->close();
}

// Severity distribution
$stmt = $conn->prepare("
    SELECT sc.severity_level, COUNT(*) as count 
    FROM analysis_history ah 
    LEFT JOIN skin_conditions sc ON ah.condition_id = sc.id 
    WHERE ah.user_id = ? AND ah.condition_id IS NOT NULL
    GROUP BY sc.severity_level
");
if ($stmt) {
    $stmt->bind_param("i", $user['id']);
    $stmt->execute();
    $severity_dist = $stmt->get_result();
    while ($row = $severity_dist->fetch_assoc()) {
        if (isset($row['severity_level'])) {
            $severity_data[$row['severity_level']] = $row['count'];
        }
    }
    $stmt->close();
}

// Get condition distribution for chart
$stmt = $conn->prepare("
    SELECT sc.condition_name, COUNT(*) as count,
           AVG(ah.confidence_score) as avg_confidence
    FROM analysis_history ah 
    LEFT JOIN skin_conditions sc ON ah.condition_id = sc.id 
    WHERE ah.user_id = ? AND ah.condition_id IS NOT NULL
    GROUP BY ah.condition_id
    ORDER BY count DESC 
    LIMIT 6
");
if ($stmt) {
    $stmt->bind_param("i", $user['id']);
    $stmt->execute();
    $distribution = $stmt->get_result();
    while ($row = $distribution->fetch_assoc()) {
        $chart_labels[] = ucwords(str_replace('_', ' ', $row['condition_name']));
        $chart_data[] = $row['count'];
        $condition_details[] = [
            'name' => $row['condition_name'],
            'count' => $row['count'],
            'avg_confidence' => round($row['avg_confidence'] ?? 0, 1)
        ];
    }
    $stmt->close();
}

// Monthly trend data
$stmt = $conn->prepare("
    SELECT DATE_FORMAT(analyzed_at, '%Y-%m') as month,
           COUNT(*) as count,
           AVG(confidence_score) as avg_confidence
    FROM analysis_history 
    WHERE user_id = ? AND analyzed_at >= DATE_SUB(CURRENT_DATE(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(analyzed_at, '%Y-%m')
    ORDER BY month ASC
");
if ($stmt) {
    $stmt->bind_param("i", $user['id']);
    $stmt->execute();
    $monthly_trend = $stmt->get_result();
    while ($row = $monthly_trend->fetch_assoc()) {
        $monthly_labels[] = date('M Y', strtotime($row['month'] . '-01'));
        $monthly_counts[] = $row['count'];
        $monthly_confidence[] = round($row['avg_confidence'] ?? 0, 1);
    }
    $stmt->close();
}

// Get streak data (consecutive days with analyses)
$stmt = $conn->prepare("
    SELECT DISTINCT DATE(analyzed_at) as analysis_date
    FROM analysis_history 
    WHERE user_id = ?
    ORDER BY analysis_date DESC
");
$streak = 0;
if ($stmt) {
    $stmt->bind_param("i", $user['id']);
    $stmt->execute();
    $dates = $stmt->get_result();
    $prev_date = null;
    while ($row = $dates->fetch_assoc()) {
        $current = new DateTime($row['analysis_date']);
        if ($prev_date === null) {
            $streak = 1;
        } else {
            $diff = $prev_date->diff($current)->days;
            if ($diff == 1) {
                $streak++;
            } else {
                break;
            }
        }
        $prev_date = $current;
    }
    $stmt->close();
}
$stats['current_streak'] = $streak;

// Last analysis date
$stmt = $conn->prepare("
    SELECT analyzed_at 
    FROM analysis_history 
    WHERE user_id = ? 
    ORDER BY analyzed_at DESC 
    LIMIT 1
");
if ($stmt) {
    $stmt->bind_param("i", $user['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $last_analysis = $result->fetch_assoc();
    $stats['last_analysis'] = $last_analysis ? date('M d, Y', strtotime($last_analysis['analyzed_at'])) : 'Never';
    $stats['days_since_last'] = $last_analysis ? floor((time() - strtotime($last_analysis['analyzed_at'])) / 86400) : 'N/A';
    $stmt->close();
} else {
    $stats['last_analysis'] = 'Never';
    $stats['days_since_last'] = 'N/A';
}

// Get upcoming reminders - FIXED WITH ERROR HANDLING
try {
    // Check if table exists first
    $table_check = $conn->query("SHOW TABLES LIKE 'user_reminders'");
    if ($table_check && $table_check->num_rows > 0) {
        $stmt = $conn->prepare("
            SELECT * FROM user_reminders 
            WHERE user_id = ? AND reminder_date >= CURRENT_DATE()
            ORDER BY reminder_date ASC 
            LIMIT 3
        ");
        if ($stmt) {
            $stmt->bind_param("i", $user['id']);
            $stmt->execute();
            $reminders = $stmt->get_result();
            // Don't close stmt here - we need it for the result
        } else {
            error_log("Failed to prepare reminders query: " . $conn->error);
        }
    } else {
        error_log("user_reminders table does not exist");
    }
} catch (Exception $e) {
    error_log("Error fetching reminders: " . $e->getMessage());
}

// Get skin care tips based on skin type
$skin_tips = [
    'normal' => [
        'tip' => 'Maintain your balanced skin with gentle cleansing and daily moisturizing.',
        'products' => ['Gentle cleanser', 'Lightweight moisturizer', 'SPF 30+ sunscreen']
    ],
    'dry' => [
        'tip' => 'Focus on hydration. Use rich moisturizers and avoid hot showers.',
        'products' => ['Cream cleanser', 'Rich moisturizer', 'Hydrating serum', 'Night cream']
    ],
    'oily' => [
        'tip' => 'Use oil-free products and gentle cleansers. Don\'t skip moisturizer!',
        'products' => ['Gel cleanser', 'Oil-free moisturizer', 'Salicylic acid treatment', 'Mattifying sunscreen']
    ],
    'combination' => [
        'tip' => 'Balance is key. Use different products for different areas.',
        'products' => ['Balancing cleanser', 'Lightweight moisturizer', 'Spot treatments', 'SPF 30+']
    ],
    'sensitive' => [
        'tip' => 'Stick to fragrance-free, gentle products. Patch test new items.',
        'products' => ['Gentle cleanser', 'Fragrance-free moisturizer', 'Calming serum', 'Mineral sunscreen']
    ]
];

$current_tips = $skin_tips[$user['skin_type']] ?? $skin_tips['normal'];

$conn->close();

// Helper function for API status
function isApiEnabled() {
    return defined('HF_API_ENABLED') && HF_API_ENABLED && !empty(HF_API_URL);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- Original Dashboard CSS -->
    <style>
        :root {
            --primary-color: #2c3e50;
            --secondary-color: #3498db;
            --success-color: #27ae60;
            --danger-color: #e74c3c;
            --warning-color: #f39c12;
            --light-bg: #ecf0f1;
            --dark-bg: #2c3e50;
            --text-light: #ffffff;
            --text-dark: #2c3e50;
            --border-radius: 8px;
            --box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            color: var(--text-dark);
        }

        /* Original Navbar Styles */
        .navbar {
            background: white;
            box-shadow: var(--box-shadow);
            padding: 1rem 0;
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .nav-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 1rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .logo {
            font-size: 1.5rem;
            font-weight: bold;
            color: var(--primary-color);
            text-decoration: none;
        }

        .logo i {
            color: var(--secondary-color);
            margin-right: 0.5rem;
        }

        .nav-menu {
            display: flex;
            list-style: none;
            gap: 1.5rem;
        }

        .nav-menu a {
            text-decoration: none;
            color: var(--text-dark);
            font-weight: 500;
            transition: color 0.3s;
        }

        .nav-menu a:hover,
        .nav-menu a.active {
            color: var(--secondary-color);
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, var(--secondary-color), #2980b9);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 1.2rem;
        }

        /* Rest of the dashboard styles */
        .container {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 1rem;
        }

        .welcome-section {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 2rem;
            border-radius: var(--border-radius);
            margin-bottom: 2rem;
            position: relative;
            overflow: hidden;
        }

        .welcome-section::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: rotate 20s linear infinite;
        }

        @keyframes rotate {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        .welcome-content {
            position: relative;
            z-index: 1;
        }

        .api-status-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            border-radius: 50px;
            font-weight: 600;
            font-size: 0.9rem;
            background: rgba(255,255,255,0.2);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.3);
            color: white;
            margin-top: 1rem;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 1.5rem;
            box-shadow: var(--box-shadow);
            transition: transform 0.3s;
            position: relative;
            overflow: hidden;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.15);
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(90deg, var(--secondary-color), #2980b9);
        }

        .stat-card i {
            font-size: 2rem;
            color: var(--secondary-color);
            margin-bottom: 1rem;
        }

        .stat-value {
            font-size: 2rem;
            font-weight: bold;
            color: var(--primary-color);
            margin-bottom: 0.5rem;
        }

        .stat-label {
            color: #7f8c8d;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stat-trend {
            margin-top: 0.5rem;
            font-size: 0.85rem;
            color: var(--success-color);
        }

        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem;
            margin-top: 1.5rem;
        }

        .action-card {
            background: rgba(255,255,255,0.1);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.2);
            border-radius: var(--border-radius);
            padding: 1.5rem;
            text-align: center;
            transition: all 0.3s;
            cursor: pointer;
            text-decoration: none;
            color: white;
        }

        .action-card:hover {
            background: rgba(255,255,255,0.2);
            transform: translateY(-5px);
        }

        .action-card i {
            font-size: 2rem;
            margin-bottom: 0.5rem;
        }

        .action-card h3 {
            font-size: 1.1rem;
            margin-bottom: 0.3rem;
        }

        .action-card p {
            font-size: 0.8rem;
            opacity: 0.8;
        }

        .dashboard-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 2rem;
            margin-bottom: 2rem;
        }

        .card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            overflow: hidden;
            margin-bottom: 2rem;
        }

        .card-header {
            background: linear-gradient(135deg, var(--primary-color), #34495e);
            color: white;
            padding: 1rem 1.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .card-header h2 {
            font-size: 1.2rem;
            font-weight: 500;
        }

        .card-header h2 i {
            margin-right: 0.5rem;
        }

        .card-body {
            padding: 1.5rem;
        }

        .table-responsive {
            overflow-x: auto;
        }

        .table {
            width: 100%;
            border-collapse: collapse;
        }

        .table th {
            text-align: left;
            padding: 1rem 0.5rem;
            color: #7f8c8d;
            font-weight: 600;
            font-size: 0.9rem;
            border-bottom: 2px solid var(--light-bg);
        }

        .table td {
            padding: 1rem 0.5rem;
            border-bottom: 1px solid var(--light-bg);
        }

        .table tbody tr:hover {
            background: #f8f9fa;
        }

        .severity-indicator {
            display: inline-block;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            margin-right: 5px;
        }

        .severity-emergency { background: var(--danger-color); }
        .severity-severe { background: #e67e22; }
        .severity-moderate { background: var(--warning-color); }
        .severity-mild { background: var(--success-color); }

        .confidence-bar {
            width: 80px;
            height: 6px;
            background: var(--light-bg);
            border-radius: 3px;
            overflow: hidden;
        }

        .confidence-fill {
            height: 100%;
            border-radius: 3px;
            transition: width 0.3s ease;
        }

        .chart-container {
            height: 300px;
            margin-top: 1rem;
        }

        .insight-card {
            background: linear-gradient(135deg, var(--secondary-color), #2980b9);
            color: white;
            border-radius: var(--border-radius);
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }

        .insight-card i {
            font-size: 2rem;
            margin-bottom: 1rem;
            opacity: 0.9;
        }

        .insight-value {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 0.3rem;
        }

        .insight-label {
            font-size: 0.9rem;
            opacity: 0.9;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .progress-container {
            margin: 1rem 0;
        }

        .progress-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.3rem;
            font-size: 0.9rem;
            color: #7f8c8d;
        }

        .progress-bar {
            height: 8px;
            background: var(--light-bg);
            border-radius: 4px;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--secondary-color), #2980b9);
            border-radius: 4px;
            transition: width 0.3s ease;
        }

        .badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.8rem;
            font-weight: 500;
        }

        .badge-success { background: #e8f5e9; color: var(--success-color); }
        .badge-warning { background: #fff3e0; color: var(--warning-color); }
        .badge-danger { background: #fdeaea; color: var(--danger-color); }

        .reminder-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem;
            background: #f8f9fa;
            border-radius: var(--border-radius);
            margin-bottom: 0.5rem;
            transition: all 0.3s;
        }

        .reminder-item:hover {
            background: #e1f0fa;
        }

        .reminder-icon {
            width: 40px;
            height: 40px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--secondary-color);
            font-size: 1.2rem;
            box-shadow: var(--box-shadow);
        }

        .btn {
            padding: 0.5rem 1rem;
            border: none;
            border-radius: var(--border-radius);
            font-size: 0.9rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--secondary-color), #2980b9);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(52, 152, 219, 0.3);
        }

        .btn-outline {
            background: transparent;
            border: 2px solid var(--secondary-color);
            color: var(--secondary-color);
        }

        .btn-outline:hover {
            background: var(--secondary-color);
            color: white;
        }

        .btn-block {
            width: 100%;
            justify-content: center;
        }

        .resources-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-top: 2rem;
        }

        .resource-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 1.5rem;
            transition: all 0.3s;
            border: 1px solid var(--light-bg);
            text-decoration: none;
            color: var(--text-dark);
        }

        .resource-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--box-shadow);
            border-color: var(--secondary-color);
        }

        .resource-card i {
            font-size: 2rem;
            color: var(--secondary-color);
            margin-bottom: 1rem;
        }

        .newsletter-card {
            background: linear-gradient(135deg, var(--secondary-color), #2980b9);
            border-radius: var(--border-radius);
            padding: 2rem;
            color: white;
            margin-top: 2rem;
        }

        .newsletter-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .newsletter-input {
            padding: 0.5rem 1rem;
            border: none;
            border-radius: var(--border-radius);
            min-width: 250px;
        }

        .footer {
            background: var(--primary-color);
            color: white;
            margin-top: 3rem;
            padding: 2rem 0;
        }

        .footer-content {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 1rem;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 2rem;
        }

        .footer-section h3 {
            font-size: 1.1rem;
            margin-bottom: 1rem;
        }

        .footer-section ul {
            list-style: none;
        }

        .footer-section ul li {
            margin-bottom: 0.5rem;
        }

        .footer-section ul li a {
            color: rgba(255,255,255,0.7);
            text-decoration: none;
            transition: color 0.3s;
        }

        .footer-section ul li a:hover {
            color: white;
        }

        .footer-bottom {
            text-align: center;
            padding-top: 2rem;
            margin-top: 2rem;
            border-top: 1px solid rgba(255,255,255,0.1);
            color: rgba(255,255,255,0.5);
            font-size: 0.9rem;
        }

        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 2000;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: white;
            border-radius: var(--border-radius);
            max-width: 500px;
            width: 90%;
            padding: 2rem;
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
        }

        .form-control {
            width: 100%;
            padding: 0.5rem;
            border: 1px solid var(--light-bg);
            border-radius: var(--border-radius);
        }

        @media (max-width: 768px) {
            .nav-menu {
                display: none;
            }
            
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .quick-actions {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .resources-grid {
                grid-template-columns: 1fr;
            }
        }

        .fade-in {
            animation: fadeIn 0.5s ease forwards;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        [data-tooltip] {
            position: relative;
            cursor: help;
        }

        [data-tooltip]:before {
            content: attr(data-tooltip);
            position: absolute;
            bottom: 100%;
            left: 50%;
            transform: translateX(-50%);
            padding: 0.5rem;
            background: var(--primary-color);
            color: white;
            font-size: 0.8rem;
            border-radius: var(--border-radius);
            white-space: nowrap;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s;
        }

        [data-tooltip]:hover:before {
            opacity: 1;
            visibility: visible;
            bottom: 120%;
        }
    </style>
</head>
<body>
    <!-- Navigation - Exactly matching original dashboard -->
    <nav class="navbar">
        <div class="nav-container">
            <a href="index.php" class="logo">
                <i class="fas fa-clinic-medical"></i>
                <?php echo APP_NAME; ?>
            </a>
            <ul class="nav-menu">
                <li><a href="dashboard.php" class="active">Dashboard</a></li>
                <li><a href="analyze.php">New Analysis</a></li>
                <li><a href="history.php">History</a></li>
                <li><a href="profile.php">Profile</a></li>
                <li><a href="logout.php">Logout</a></li>
            </ul>
            <div class="user-info">
                <span>Welcome, <?php echo htmlspecialchars($user['full_name'] ?: $user['username']); ?></span>
                <div class="user-avatar">
                    <?php echo strtoupper(substr($user['username'] ?? 'U', 0, 1)); ?>
                </div>
            </div>
        </div>
    </nav>
    
    <!-- Dashboard Content -->
    <div class="container">
        <!-- Welcome Section with API Status -->
        <div class="welcome-section">
            <div class="welcome-content">
                <h1 style="font-size: 2rem; margin-bottom: 0.5rem;">
                    <?php 
                    $hour = date('H');
                    if ($hour < 12) echo 'Good Morning';
                    elseif ($hour < 18) echo 'Good Afternoon';
                    else echo 'Good Evening';
                    ?>, <?php echo htmlspecialchars(explode(' ', $user['full_name'] ?: $user['username'])[0]); ?>!
                </h1>
                <p style="font-size: 1rem; opacity: 0.9; margin-bottom: 1rem;">
                    <?php if ($stats['total_analyses'] > 0): ?>
                        You've performed <strong><?php echo $stats['total_analyses']; ?></strong> analyses so far. 
                        <?php if ($stats['current_streak'] > 1): ?>
                            🔥 <?php echo $stats['current_streak']; ?> day streak!
                        <?php endif; ?>
                    <?php else: ?>
                        Ready to analyze your first skin image? Let's get started!
                    <?php endif; ?>
                </p>
                
                <!-- API Status Badge -->
                <div class="api-status-badge">
                    <i class="fas <?php echo isApiEnabled() ? 'fa-robot' : 'fa-flask'; ?>"></i>
                    <span>
                        <?php if (isApiEnabled()): ?>
                            AI-Powered Analysis
                        <?php else: ?>
                            Demo Mode
                        <?php endif; ?>
                    </span>
                </div>
            </div>
            
            <!-- Quick Actions -->
            <div class="quick-actions">
                <a href="analyze.php" class="action-card">
                    <i class="fas fa-camera"></i>
                    <h3>New Analysis</h3>
                    <p>Upload and analyze</p>
                </a>
                <a href="history.php" class="action-card">
                    <i class="fas fa-history"></i>
                    <h3>View History</h3>
                    <p>Past analyses</p>
                </a>
                <a href="profile.php" class="action-card">
                    <i class="fas fa-user-md"></i>
                    <h3>Profile</h3>
                    <p>Manage account</p>
                </a>
                <a href="#" class="action-card" onclick="event.preventDefault(); showBookingModal();">
                    <i class="fas fa-calendar-check"></i>
                    <h3>Consult</h3>
                    <p>Book appointment</p>
                </a>
            </div>
        </div>
        
        <!-- Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card" data-tooltip="Total analyses performed">
                <i class="fas fa-microscope"></i>
                <div class="stat-value"><?php echo $stats['total_analyses']; ?></div>
                <div class="stat-label">Total Analyses</div>
                <div class="stat-trend">+<?php echo $stats['month_analyses']; ?> this month</div>
            </div>
            
            <div class="stat-card" data-tooltip="Current streak">
                <i class="fas fa-fire"></i>
                <div class="stat-value"><?php echo $stats['current_streak']; ?></div>
                <div class="stat-label">Day Streak</div>
                <?php if ($stats['current_streak'] > 0): ?>
                    <div class="stat-trend">Keep it up! 🔥</div>
                <?php endif; ?>
            </div>
            
            <div class="stat-card" data-tooltip="Average confidence score">
                <i class="fas fa-chart-line"></i>
                <div class="stat-value"><?php echo $stats['avg_confidence']; ?>%</div>
                <div class="stat-label">Avg. Confidence</div>
                <div class="stat-trend">
                    <span class="badge badge-<?php echo $stats['avg_confidence'] >= 80 ? 'success' : ($stats['avg_confidence'] >= 60 ? 'warning' : 'danger'); ?>">
                        <?php echo $stats['avg_confidence'] >= 80 ? 'Excellent' : ($stats['avg_confidence'] >= 60 ? 'Good' : 'Fair'); ?>
                    </span>
                </div>
            </div>
            
            <div class="stat-card" data-tooltip="Most common condition">
                <i class="fas fa-tint"></i>
                <div class="stat-value"><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $stats['common_condition']))); ?></div>
                <div class="stat-label">Most Common</div>
                <div class="stat-trend">
                    <span class="severity-indicator severity-<?php echo $stats['common_severity']; ?>"></span>
                    <?php echo $stats['common_count']; ?> times
                </div>
            </div>
            
            <div class="stat-card" data-tooltip="Your skin type">
                <i class="fas fa-smile"></i>
                <div class="stat-value"><?php echo ucfirst($user['skin_type'] ?: 'Not Set'); ?></div>
                <div class="stat-label">Skin Type</div>
                <?php if (!$user['skin_type']): ?>
                    <a href="profile.php" class="stat-trend" style="color: var(--secondary-color);">Update →</a>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Main Dashboard Grid -->
        <div class="dashboard-grid">
            <!-- Left Column -->
            <div>
                <!-- Recent Analyses Card -->
                <div class="card fade-in">
                    <div class="card-header">
                        <h2><i class="fas fa-history"></i> Recent Analyses</h2>
                        <a href="history.php" style="color: white; text-decoration: none;">
                            View All <i class="fas fa-arrow-right"></i>
                        </a>
                    </div>
                    
                    <?php if ($recent_analyses && $recent_analyses->num_rows > 0): ?>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Condition</th>
                                        <th>Confidence</th>
                                        <th>Severity</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($analysis = $recent_analyses->fetch_assoc()): ?>
                                        <tr>
                                            <td>
                                                <?php echo date('M d, Y', strtotime($analysis['analyzed_at'])); ?>
                                                <br>
                                                <small style="color: #7f8c8d;"><?php echo date('H:i', strtotime($analysis['analyzed_at'])); ?></small>
                                            </td>
                                            <td>
                                                <strong>
                                                    <?php 
                                                    if ($analysis['condition_name']) {
                                                        echo htmlspecialchars(ucwords(str_replace('_', ' ', $analysis['condition_name'])));
                                                    } else {
                                                        echo htmlspecialchars($analysis['custom_condition'] ?: 'Unknown');
                                                    }
                                                    ?>
                                                </strong>
                                            </td>
                                            <td>
                                                <?php if ($analysis['confidence_score']): ?>
                                                    <div style="display: flex; align-items: center; gap: 10px;">
                                                        <span style="font-weight: 600; color: <?php 
                                                            echo $analysis['confidence_score'] >= 80 ? 'var(--success-color)' : 
                                                                ($analysis['confidence_score'] >= 60 ? 'var(--warning-color)' : 'var(--danger-color)'); 
                                                        ?>;"><?php echo $analysis['confidence_score']; ?>%</span>
                                                        <div class="confidence-bar">
                                                            <div class="confidence-fill" style="width: <?php echo $analysis['confidence_score']; ?>%; background: <?php 
                                                                echo $analysis['confidence_score'] >= 80 ? 'var(--success-color)' : 
                                                                    ($analysis['confidence_score'] >= 60 ? 'var(--warning-color)' : 'var(--danger-color)'); 
                                                            ?>;"></div>
                                                        </div>
                                                    </div>
                                                <?php else: ?>
                                                    N/A
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($analysis['severity_level']): ?>
                                                    <div style="display: flex; align-items: center;">
                                                        <span class="severity-indicator severity-<?php echo $analysis['severity_level']; ?>"></span>
                                                        <span><?php echo ucfirst($analysis['severity_level']); ?></span>
                                                    </div>
                                                <?php else: ?>
                                                    <span style="color: #95a5a6;">Unknown</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <a href="view_analysis.php?id=<?php echo $analysis['id']; ?>" class="btn btn-primary" style="padding: 0.25rem 0.75rem; font-size: 0.85rem;">
                                                    <i class="fas fa-eye"></i> View
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php $recent_analyses->close(); ?>
                    <?php else: ?>
                        <div style="text-align: center; padding: 3rem;">
                            <i class="fas fa-history" style="font-size: 3rem; color: #bdc3c7; margin-bottom: 1rem;"></i>
                            <p style="color: #7f8c8d; margin-bottom: 1rem;">No analyses yet. Start your first skin analysis!</p>
                            <a href="analyze.php" class="btn btn-primary">
                                <i class="fas fa-camera"></i> Start Analysis
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Charts Row -->
                <?php if (!empty($chart_labels)): ?>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; margin-top: 2rem;">
                        <!-- Distribution Chart -->
                        <div class="card fade-in">
                            <div class="card-header">
                                <h2><i class="fas fa-chart-pie"></i> Condition Distribution</h2>
                            </div>
                            <div class="card-body">
                                <div class="chart-container">
                                    <canvas id="distributionChart"></canvas>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Confidence Trend Chart -->
                        <div class="card fade-in">
                            <div class="card-header">
                                <h2><i class="fas fa-chart-line"></i> Confidence Trend</h2>
                            </div>
                            <div class="card-body">
                                <div class="chart-container">
                                    <canvas id="trendChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
                
                <!-- Monthly Trend Chart -->
                <?php if (!empty($monthly_labels)): ?>
                    <div class="card fade-in" style="margin-top: 2rem;">
                        <div class="card-header">
                            <h2><i class="fas fa-calendar-alt"></i> Monthly Activity</h2>
                        </div>
                        <div class="card-body">
                            <div class="chart-container" style="height: 250px;">
                                <canvas id="monthlyChart"></canvas>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Right Column -->
            <div>
                <!-- Skin Type Insight Card -->
                <div class="insight-card fade-in">
                    <i class="fas fa-tint"></i>
                    <div class="insight-value"><?php echo ucfirst($user['skin_type'] ?: 'Not Set'); ?></div>
                    <div class="insight-label">Your Skin Type</div>
                    <?php if ($user['skin_type']): ?>
                        <p style="margin-top: 1rem; font-size: 0.9rem; opacity: 0.9;">
                            <?php echo $current_tips['tip']; ?>
                        </p>
                    <?php endif; ?>
                </div>
                
                <!-- Severity Distribution Card -->
                <div class="card fade-in" style="margin-bottom: 1.5rem;">
                    <div class="card-header">
                        <h2><i class="fas fa-exclamation-triangle"></i> Severity Breakdown</h2>
                    </div>
                    <div class="card-body">
                        <?php 
                        $total_severity = array_sum($severity_data);
                        if ($total_severity > 0):
                        ?>
                            <?php foreach ($severity_data as $severity => $count): ?>
                                <?php if ($count > 0): ?>
                                    <div class="progress-container">
                                        <div class="progress-header">
                                            <span>
                                                <span class="severity-indicator severity-<?php echo $severity; ?>"></span>
                                                <?php echo ucfirst($severity); ?>
                                            </span>
                                            <span><?php echo $count; ?> (<?php echo round(($count/$total_severity)*100); ?>%)</span>
                                        </div>
                                        <div class="progress-bar">
                                            <div class="progress-fill" style="width: <?php echo ($count/$total_severity)*100; ?>%;"></div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            
                            <?php if ($severity_data['emergency'] > 0 || $severity_data['severe'] > 0): ?>
                                <div style="margin-top: 1rem; padding: 0.75rem; background: #fdeaea; border-radius: var(--border-radius); color: var(--danger-color);">
                                    <i class="fas fa-exclamation-circle"></i>
                                    <strong>Attention:</strong> You have <?php echo $severity_data['emergency'] + $severity_data['severe']; ?> severe cases. Please consult a dermatologist.
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <p style="color: #7f8c8d; text-align: center;">No severity data available yet.</p>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Reminders Card -->
                <div class="card fade-in" style="margin-bottom: 1.5rem;">
                    <div class="card-header">
                        <h2><i class="fas fa-bell"></i> Upcoming Reminders</h2>
                        <button class="btn btn-primary" style="padding: 0.25rem 0.75rem; font-size: 0.85rem;" onclick="showAddReminderModal()">
                            <i class="fas fa-plus"></i> Add
                        </button>
                    </div>
                    <div class="card-body">
                        <?php if ($reminders && $reminders->num_rows > 0): ?>
                            <?php while ($reminder = $reminders->fetch_assoc()): ?>
                                <div class="reminder-item">
                                    <div class="reminder-icon">
                                        <i class="fas fa-<?php echo $reminder['icon'] ?? 'bell'; ?>"></i>
                                    </div>
                                    <div>
                                        <h4 style="font-size: 1rem; margin-bottom: 0.2rem;"><?php echo htmlspecialchars($reminder['title']); ?></h4>
                                        <p style="font-size: 0.85rem; color: #7f8c8d;"><?php echo date('M d, Y', strtotime($reminder['reminder_date'])); ?></p>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                            <?php $reminders->close(); ?>
                        <?php else: ?>
                            <div style="text-align: center; padding: 1rem;">
                                <i class="fas fa-bell-slash" style="font-size: 2rem; color: #bdc3c7; margin-bottom: 0.5rem;"></i>
                                <p style="color: #7f8c8d;">No reminders set</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Daily Skin Care Progress -->
                <div class="card fade-in" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white;">
                    <div class="card-header" style="background: transparent; border-bottom: 1px solid rgba(255,255,255,0.2);">
                        <h2 style="color: white;"><i class="fas fa-check-circle"></i> Today's Routine</h2>
                    </div>
                    <div class="card-body">
                        <div style="margin-bottom: 1rem;">
                            <div style="display: flex; justify-content: space-between; margin-bottom: 0.3rem;">
                                <span>Morning</span>
                                <span>2/4</span>
                            </div>
                            <div class="progress-bar" style="background: rgba(255,255,255,0.3);">
                                <div class="progress-fill" style="width: 50%; background: white;"></div>
                            </div>
                        </div>
                        
                        <div style="margin-bottom: 1rem;">
                            <div style="display: flex; justify-content: space-between; margin-bottom: 0.3rem;">
                                <span>Evening</span>
                                <span>1/4</span>
                            </div>
                            <div class="progress-bar" style="background: rgba(255,255,255,0.3);">
                                <div class="progress-fill" style="width: 25%; background: white;"></div>
                            </div>
                        </div>
                        
                        <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                            <span style="background: rgba(255,255,255,0.2); padding: 0.2rem 0.5rem; border-radius: 50px; font-size: 0.8rem;">
                                <i class="fas fa-check-circle"></i> Cleanser
                            </span>
                            <span style="background: rgba(255,255,255,0.2); padding: 0.2rem 0.5rem; border-radius: 50px; font-size: 0.8rem;">
                                <i class="fas fa-check-circle"></i> Moisturizer
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Resources Section -->
        <div class="resources-grid">
            <a href="#" class="resource-card">
                <i class="fas fa-sun"></i>
                <h3>Sun Protection Guide</h3>
                <p style="color: #7f8c8d; font-size: 0.9rem;">Learn about SPF and sun safety</p>
            </a>
            
            <a href="#" class="resource-card">
                <i class="fas fa-allergies"></i>
                <h3>Skin Conditions</h3>
                <p style="color: #7f8c8d; font-size: 0.9rem;">Understanding common conditions</p>
            </a>
            
            <a href="#" class="resource-card">
                <i class="fas fa-apple-alt"></i>
                <h3>Nutrition for Skin</h3>
                <p style="color: #7f8c8d; font-size: 0.9rem;">Foods that promote skin health</p>
            </a>
        </div>
        
        <!-- Newsletter Section -->
        <div class="newsletter-card">
            <div class="newsletter-content">
                <div>
                    <h3 style="font-size: 1.3rem;">Stay Updated</h3>
                    <p style="opacity: 0.9;">Get weekly skincare tips and updates</p>
                </div>
                <form onsubmit="event.preventDefault(); subscribeNewsletter();">
                    <input type="email" class="newsletter-input" placeholder="Your email" required>
                    <button class="btn btn-primary" style="margin-left: 0.5rem;">Subscribe</button>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Footer -->
    <footer class="footer">
        <div class="footer-content">
            <div class="footer-section">
                <h3><?php echo APP_NAME; ?></h3>
                <p style="color: rgba(255,255,255,0.7);">AI-powered skin analysis for better dermatological health awareness.</p>
            </div>
            <div class="footer-section">
                <h3>Quick Links</h3>
                <ul>
                    <li><a href="index.php">Home</a></li>
                    <li><a href="dashboard.php">Dashboard</a></li>
                    <li><a href="analyze.php">New Analysis</a></li>
                    <li><a href="history.php">History</a></li>
                </ul>
            </div>
            <div class="footer-section">
                <h3>Resources</h3>
                <ul>
                    <li><a href="#">Blog</a></li>
                    <li><a href="#">FAQ</a></li>
                    <li><a href="#">Support</a></li>
                    <li><a href="#">Contact</a></li>
                </ul>
            </div>
            <div class="footer-section">
                <h3>Contact</h3>
                <ul>
                    <li><i class="fas fa-envelope"></i> support@derma-analyzer.com</li>
                    <li><i class="fas fa-phone"></i> +1 (555) 123-4567</li>
                </ul>
            </div>
        </div>
        <div class="footer-bottom">
            <p>&copy; 2024 <?php echo APP_NAME; ?>. All rights reserved. For informational purposes only.</p>
        </div>
    </footer>
    
    <!-- Modals -->
    <div id="bookingModal" class="modal">
        <div class="modal-content">
            <h2 style="margin-bottom: 1rem;">Book Consultation</h2>
            <p style="color: #7f8c8d; margin-bottom: 1.5rem;">This feature is coming soon! Please call:</p>
            <div style="background: var(--light-bg); padding: 1rem; border-radius: var(--border-radius); text-align: center; margin-bottom: 1.5rem;">
                <h3 style="color: var(--secondary-color);">+1 (555) 123-4567</h3>
            </div>
            <button class="btn btn-primary btn-block" onclick="closeBookingModal()">Close</button>
        </div>
    </div>
    
    <div id="reminderModal" class="modal">
        <div class="modal-content">
            <h2 style="margin-bottom: 1rem;">Set Reminder</h2>
            <form onsubmit="event.preventDefault(); addReminder();">
                <div class="form-group">
                    <label>Title</label>
                    <input type="text" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Date</label>
                    <input type="date" class="form-control" required>
                </div>
                <div style="display: flex; gap: 1rem;">
                    <button type="submit" class="btn btn-primary" style="flex: 1;">Save</button>
                    <button type="button" class="btn btn-outline" style="flex: 1;" onclick="closeReminderModal()">Cancel</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        // Initialize Charts
        <?php if (!empty($chart_labels)): ?>
        document.addEventListener('DOMContentLoaded', function() {
            // Distribution Chart
            const ctx1 = document.getElementById('distributionChart').getContext('2d');
            new Chart(ctx1, {
                type: 'doughnut',
                data: {
                    labels: <?php echo json_encode($chart_labels); ?>,
                    datasets: [{
                        data: <?php echo json_encode($chart_data); ?>,
                        backgroundColor: <?php echo json_encode(array_slice($chart_colors, 0, count($chart_labels))); ?>,
                        borderWidth: 0
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    },
                    cutout: '65%'
                }
            });
            
            // Trend Chart
            const ctx2 = document.getElementById('trendChart').getContext('2d');
            new Chart(ctx2, {
                type: 'line',
                data: {
                    labels: <?php echo json_encode(array_reverse($trend_labels)); ?>,
                    datasets: [{
                        label: 'Confidence Score',
                        data: <?php echo json_encode(array_reverse($trend_data)); ?>,
                        borderColor: '#3498db',
                        backgroundColor: 'rgba(52, 152, 219, 0.1)',
                        borderWidth: 3,
                        pointBackgroundColor: '#3498db',
                        pointBorderColor: 'white',
                        pointBorderWidth: 2,
                        pointRadius: 5,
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
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            max: 100
                        }
                    }
                }
            });
            
            // Monthly Chart
            <?php if (!empty($monthly_labels)): ?>
            const ctx3 = document.getElementById('monthlyChart').getContext('2d');
            new Chart(ctx3, {
                type: 'bar',
                data: {
                    labels: <?php echo json_encode($monthly_labels); ?>,
                    datasets: [
                        {
                            label: 'Analyses',
                            data: <?php echo json_encode($monthly_counts); ?>,
                            backgroundColor: '#3498db',
                            yAxisID: 'y'
                        },
                        {
                            label: 'Confidence',
                            data: <?php echo json_encode($monthly_confidence); ?>,
                            type: 'line',
                            borderColor: '#e74c3c',
                            borderWidth: 3,
                            pointBackgroundColor: '#e74c3c',
                            pointBorderColor: 'white',
                            pointBorderWidth: 2,
                            pointRadius: 4,
                            yAxisID: 'y1',
                            tension: 0.4
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true,
                            title: {
                                display: true,
                                text: 'Count'
                            }
                        },
                        y1: {
                            beginAtZero: true,
                            max: 100,
                            position: 'right',
                            grid: {
                                drawOnChartArea: false
                            },
                            title: {
                                display: true,
                                text: 'Confidence (%)'
                            }
                        }
                    }
                }
            });
            <?php endif; ?>
        });
        <?php endif; ?>
        
        // Modal Functions
        function showBookingModal() {
            document.getElementById('bookingModal').style.display = 'flex';
        }
        
        function closeBookingModal() {
            document.getElementById('bookingModal').style.display = 'none';
        }
        
        function showAddReminderModal() {
            document.getElementById('reminderModal').style.display = 'flex';
        }
        
        function closeReminderModal() {
            document.getElementById('reminderModal').style.display = 'none';
        }
        
        function addReminder() {
            alert('Reminder feature coming soon!');
            closeReminderModal();
        }
        
        function subscribeNewsletter() {
            const email = document.querySelector('.newsletter-input').value;
            if (email && email.includes('@')) {
                alert('Thank you for subscribing!');
                document.querySelector('.newsletter-input').value = '';
            } else {
                alert('Please enter a valid email address.');
            }
        }
        
        // Close modals when clicking outside
        window.onclick = function(event) {
            if (event.target == document.getElementById('bookingModal')) {
                closeBookingModal();
            }
            if (event.target == document.getElementById('reminderModal')) {
                closeReminderModal();
            }
        }
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.altKey && e.key === 'n') {
                e.preventDefault();
                window.location.href = 'analyze.php';
            }
            if (e.key === 'Escape') {
                closeBookingModal();
                closeReminderModal();
            }
        });
        
        // Lazy loading for charts
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('fade-in');
                }
            });
        });
        
        document.querySelectorAll('.card').forEach(card => {
            observer.observe(card);
        });
    </script>
</body>
</html>