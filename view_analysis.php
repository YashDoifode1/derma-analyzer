<?php
require_once 'config/database.php';
requireLogin();

$user = getCurrentUser();
$analysis_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if (!$analysis_id) {
    header('Location: history.php?error=invalid_analysis');
    exit();
}

$conn = getDBConnection();

// Get analysis details with user verification
$stmt = $conn->prepare("
    SELECT ah.*, 
           sc.condition_name, 
           sc.description as condition_description,
           sc.severity_level,
           u.username,
           u.full_name as user_full_name,
           u.email as user_email,
           u.age as user_age,
           u.skin_type as user_skin_type
    FROM analysis_history ah 
    LEFT JOIN skin_conditions sc ON ah.condition_id = sc.id 
    JOIN users u ON ah.user_id = u.id
    WHERE ah.id = ? AND (ah.user_id = ? OR ? IN (SELECT id FROM users WHERE is_admin = 1))
");
$stmt->bind_param("iii", $analysis_id, $user['id'], $user['id']);
$stmt->execute();
$analysis = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$analysis) {
    header('Location: history.php?error=analysis_not_found');
    exit();
}

// Parse notes to check if it's an object detection
$notes_data = [];
$is_object_detection = false;
$object_details = null;

if ($analysis['notes']) {
    $notes_data = json_decode($analysis['notes'], true);
    $is_object_detection = isset($notes_data['type']) && $notes_data['type'] === 'object_detection';
    
    if ($is_object_detection) {
        $object_details = [
            'object_type' => $notes_data['object_type'] ?? 'unknown',
            'object_name' => $notes_data['object_name'] ?? 'Unknown Object',
            'object_icon' => getObjectIcon($notes_data['object_type'] ?? 'unknown'),
            'detection_details' => $notes_data['detection_details'] ?? [],
            'message' => $notes_data['message'] ?? 'Non-skin image detected',
            'recommendation' => $notes_data['recommendation'] ?? 'Please upload a skin or facial image for analysis.'
        ];
    }
}

// Get recommendations for this condition (only for skin analyses)
$recommendations = null;
if (!$is_object_detection && $analysis['condition_id']) {
    $stmt = $conn->prepare("
        SELECT sr.* 
        FROM skincare_recommendations sr 
        WHERE sr.condition_id = ? 
        ORDER BY sr.priority ASC
    ");
    $stmt->bind_param("i", $analysis['condition_id']);
    $stmt->execute();
    $recommendations = $stmt->get_result();
    $stmt->close();
}

// Get user's previous analyses for comparison (only for skin analyses)
$previous_analyses = null;
if (!$is_object_detection) {
    $stmt = $conn->prepare("
        SELECT ah.*, sc.condition_name 
        FROM analysis_history ah 
        LEFT JOIN skin_conditions sc ON ah.condition_id = sc.id 
        WHERE ah.user_id = ? AND ah.id != ? 
        AND (ah.notes NOT LIKE '%object_detection%' OR ah.notes IS NULL)
        ORDER BY ah.created_at DESC 
        LIMIT 5
    ");
    $stmt->bind_param("ii", $analysis['user_id'], $analysis_id);
    $stmt->execute();
    $previous_analyses = $stmt->get_result();
    $stmt->close();
}

$conn->close();

// Helper function to get icon for object type
function getObjectIcon($object_type) {
    $icons = [
        'qr_code' => 'qrcode',
        'barcode' => 'barcode',
        'chair' => 'chair',
        'table' => 'table',
        'document' => 'file-alt',
        'building' => 'building',
        'animal' => 'paw',
        'food' => 'utensils',
        'electronics' => 'microchip',
        'landscape' => 'mountain',
        'unknown_object' => 'cube'
    ];
    return $icons[$object_type] ?? 'cube';
}

// Convert stored path to web-accessible path
$image_web_path = '';
if ($analysis['image_path']) {
    // Remove the document root path to get web-accessible path
    $image_web_path = str_replace($_SERVER['DOCUMENT_ROOT'], '', $analysis['image_path']);
    // Remove leading slash if present for consistency
    $image_web_path = ltrim($image_web_path, '/');
}

// Format condition name for display (only for skin analyses)
if (!$is_object_detection) {
    $condition_display = $analysis['condition_name'] 
        ? ucwords(str_replace('_', ' ', $analysis['condition_name'])) 
        : ($analysis['custom_condition'] ?: 'Unknown Condition');
}

// Determine severity color (only for skin analyses)
$severity_colors = [
    'emergency' => '#c0392b',
    'severe' => '#e67e22',
    'moderate' => '#f39c12',
    'mild' => '#27ae60',
    'default' => '#95a5a6'
];
$severity_color = $severity_colors[$analysis['severity_level']] ?? $severity_colors['default'];

// Object detection colors
$object_colors = [
    'primary' => '#9b59b6',
    'secondary' => '#8e44ad',
    'light' => '#f3e8fd'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $is_object_detection ? 'Object Detection Details' : 'Analysis Details'; ?> - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-color: <?php echo $is_object_detection ? '#9b59b6' : '#2c3e50'; ?>;
            --secondary-color: <?php echo $is_object_detection ? '#8e44ad' : '#3498db'; ?>;
            --success-color: #27ae60;
            --danger-color: #e74c3c;
            --warning-color: #f39c12;
            --object-color: #9b59b6;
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

        .container {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 1rem;
        }

        .card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            overflow: hidden;
            margin-bottom: 2rem;
        }

        .card-header {
            background: <?php echo $is_object_detection 
                ? 'linear-gradient(135deg, #9b59b6 0%, #8e44ad 100%)' 
                : 'linear-gradient(135deg, var(--primary-color), #34495e)'; ?>;
            color: white;
            padding: 1.5rem;
        }

        .card-header h2 {
            font-size: 1.5rem;
            font-weight: 500;
        }

        .card-header h2 i {
            margin-right: 0.5rem;
        }

        .card-body {
            padding: 2rem;
        }

        .alert {
            padding: 1rem;
            border-radius: var(--border-radius);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .alert-danger {
            background: #fde8e8;
            color: var(--danger-color);
            border-left: 4px solid var(--danger-color);
        }

        .alert-info {
            background: #e1f0fa;
            color: var(--secondary-color);
            border-left: 4px solid var(--secondary-color);
        }

        .alert-object {
            background: #f3e8fd;
            color: #9b59b6;
            border-left: 4px solid #9b59b6;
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
            background: <?php echo $is_object_detection 
                ? 'linear-gradient(135deg, #9b59b6 0%, #8e44ad 100%)' 
                : 'linear-gradient(135deg, var(--secondary-color), #2980b9)'; ?>;
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px <?php echo $is_object_detection 
                ? 'rgba(155, 89, 182, 0.3)' 
                : 'rgba(52, 152, 219, 0.3)'; ?>;
        }

        .analysis-header {
            background: <?php echo $is_object_detection 
                ? 'linear-gradient(135deg, #9b59b6 0%, #8e44ad 100%)' 
                : 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)'; ?>;
            color: white;
            padding: 2rem;
            border-radius: var(--border-radius);
            margin-bottom: 2rem;
            position: relative;
            overflow: hidden;
        }
        
        .analysis-header::before {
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
        
        .analysis-header-content {
            position: relative;
            z-index: 1;
        }
        
        .analysis-meta {
            display: flex;
            gap: 2rem;
            flex-wrap: wrap;
            margin-top: 1rem;
        }
        
        .meta-item {
            display: flex;
            align-items: center;
            gap: 8px;
            background: rgba(255,255,255,0.1);
            padding: 0.5rem 1rem;
            border-radius: 50px;
            font-size: 0.9rem;
        }
        
        .object-details {
            background: #f3e8fd;
            border-radius: var(--border-radius);
            padding: 2rem;
            margin: 2rem 0;
            border: 2px solid #9b59b6;
        }
        
        .object-icon-large {
            width: 100px;
            height: 100px;
            background: linear-gradient(135deg, #9b59b6 0%, #8e44ad 100%);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            margin: 0 auto 1.5rem;
        }
        
        .object-title {
            font-size: 2.5rem;
            color: #9b59b6;
            text-align: center;
            margin-bottom: 1rem;
        }
        
        .object-info-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 1.5rem;
            margin-bottom: 1rem;
            box-shadow: var(--box-shadow);
        }
        
        .suggestions-list {
            list-style: none;
            padding: 0;
            margin: 1.5rem 0;
        }
        
        .suggestions-list li {
            padding: 0.75rem;
            background: #f8f9fa;
            margin-bottom: 0.5rem;
            border-radius: var(--border-radius);
            display: flex;
            align-items: center;
            gap: 0.5rem;
            border-left: 3px solid #9b59b6;
        }
        
        .suggestions-list li i {
            color: #9b59b6;
        }
        
        .image-comparison {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .image-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 1rem;
            box-shadow: var(--box-shadow);
        }
        
        .image-card h3 {
            margin-bottom: 1rem;
            color: var(--primary-color);
            font-size: 1.1rem;
        }
        
        .analysis-image {
            width: 100%;
            max-height: 400px;
            object-fit: contain;
            border-radius: var(--border-radius);
            background: #f8f9fa;
            cursor: pointer;
            transition: transform 0.3s;
        }
        
        .analysis-image:hover {
            transform: scale(1.02);
        }
        
        .severity-badge {
            display: inline-block;
            padding: 0.5rem 1.5rem;
            border-radius: 50px;
            font-weight: 600;
            color: white;
            margin: 1rem 0;
        }
        
        .confidence-meter-large {
            background: white;
            border-radius: var(--border-radius);
            padding: 1.5rem;
            margin: 1.5rem 0;
        }
        
        .confidence-value {
            font-size: 3rem;
            font-weight: 700;
            color: var(--primary-color);
            text-align: center;
        }
        
        .confidence-label {
            text-align: center;
            color: #7f8c8d;
            margin-bottom: 1rem;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1.5rem;
            margin: 1.5rem 0;
        }
        
        .info-card {
            background: #f8f9fa;
            padding: 1.5rem;
            border-radius: var(--border-radius);
            text-align: center;
        }
        
        .info-card i {
            font-size: 2rem;
            color: <?php echo $is_object_detection ? '#9b59b6' : 'var(--secondary-color)'; ?>;
            margin-bottom: 0.5rem;
        }
        
        .info-card .label {
            color: #7f8c8d;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }
        
        .info-card .value {
            font-size: 1.3rem;
            font-weight: 600;
            color: var(--primary-color);
        }
        
        .recommendations-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            padding: 1.5rem;
        }
        
        .recommendation-card {
            background: #f8f9fa;
            border-radius: var(--border-radius);
            padding: 1.5rem;
            text-align: center;
            transition: transform 0.3s;
        }
        
        .recommendation-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--box-shadow);
        }
        
        .recommendation-card .icon {
            width: 60px;
            height: 60px;
            background: <?php echo $is_object_detection 
                ? 'linear-gradient(135deg, #9b59b6 0%, #8e44ad 100%)' 
                : 'linear-gradient(135deg, var(--secondary-color), #2980b9)'; ?>;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            margin: 0 auto 1rem;
        }
        
        .recommendation-card h4 {
            color: var(--primary-color);
            margin-bottom: 0.5rem;
            text-transform: capitalize;
        }
        
        .recommendation-card p {
            color: #7f8c8d;
            font-size: 0.95rem;
            margin-bottom: 0.5rem;
        }
        
        .table-responsive {
            overflow-x: auto;
        }
        
        .table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .table th {
            background: var(--light-bg);
            padding: 1rem;
            text-align: left;
            font-weight: 600;
            color: var(--primary-color);
        }
        
        .table td {
            padding: 1rem;
            border-bottom: 1px solid var(--light-bg);
        }
        
        .table tbody tr:hover {
            background: #f8f9fa;
        }
        
        .action-buttons {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            margin-top: 2rem;
            padding-top: 2rem;
            border-top: 2px solid var(--light-bg);
        }
        
        .btn-outline {
            background: transparent;
            border: 2px solid <?php echo $is_object_detection ? '#9b59b6' : 'var(--secondary-color)'; ?>;
            color: <?php echo $is_object_detection ? '#9b59b6' : 'var(--secondary-color)'; ?>;
            padding: 0.75rem 1.5rem;
            border-radius: var(--border-radius);
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        
        .btn-outline:hover {
            background: <?php echo $is_object_detection ? '#9b59b6' : 'var(--secondary-color)'; ?>;
            color: white;
        }
        
        .btn-danger-outline {
            border-color: #e74c3c;
            color: #e74c3c;
        }
        
        .btn-danger-outline:hover {
            background: #e74c3c;
            color: white;
        }
        
        .detection-details {
            background: #f8f9fa;
            border-radius: var(--border-radius);
            padding: 1.5rem;
            margin: 1.5rem 0;
        }
        
        .detection-details h4 {
            color: #9b59b6;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .feedback-section {
            background: white;
            border-radius: var(--border-radius);
            padding: 2rem;
            margin-top: 2rem;
        }
        
        .rating-stars {
            display: flex;
            gap: 5px;
            font-size: 1.5rem;
            color: #f39c12;
            cursor: pointer;
        }
        
        .rating-stars i:hover {
            transform: scale(1.1);
        }
        
        .share-buttons {
            display: flex;
            gap: 10px;
            margin-top: 1rem;
        }
        
        .share-btn {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            text-decoration: none;
            transition: transform 0.3s;
        }
        
        .share-btn:hover {
            transform: translateY(-3px);
        }
        
        .share-facebook { background: #3b5998; }
        .share-twitter { background: #1da1f2; }
        .share-whatsapp { background: #25d366; }
        .share-email { background: #ea4335; }
        
        .form-control {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid var(--light-bg);
            border-radius: var(--border-radius);
            font-family: inherit;
            resize: vertical;
        }
        
        .form-control:focus {
            outline: none;
            border-color: <?php echo $is_object_detection ? '#9b59b6' : 'var(--secondary-color)'; ?>;
        }
        
        .badge-object {
            display: inline-block;
            padding: 0.5rem 1rem;
            background: #f3e8fd;
            color: #9b59b6;
            border-radius: 50px;
            font-size: 0.9rem;
            font-weight: 600;
        }
        
        @media print {
            .navbar, .action-buttons, .feedback-section, .share-buttons, .btn {
                display: none;
            }
            
            body {
                background: white;
            }
            
            .container {
                margin: 0;
                padding: 0;
            }
            
            .analysis-header {
                background: <?php echo $is_object_detection ? '#9b59b6' : '#2c3e50'; ?>;
                print-color-adjust: exact;
            }
        }
        
        @media (max-width: 768px) {
            .nav-menu {
                display: none;
            }
            
            .image-comparison {
                grid-template-columns: 1fr;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
            }
            
            .analysis-meta {
                flex-direction: column;
                gap: 0.5rem;
            }
            
            .object-title {
                font-size: 1.8rem;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar">
        <div class="nav-container">
            <a href="index.php" class="logo">
                <i class="fas fa-clinic-medical"></i>
                <?php echo APP_NAME; ?>
            </a>
            <ul class="nav-menu">
                <li><a href="dashboard.php">Dashboard</a></li>
                <li><a href="analyze.php">New Analysis</a></li>
                <li><a href="history.php" class="active">History</a></li>
                <li><a href="profile.php">Profile</a></li>
                <li><a href="logout.php">Logout</a></li>
            </ul>
            <div class="user-info">
                <span>Welcome, <?php echo htmlspecialchars($user['full_name'] ?: $user['username']); ?></span>
                <div class="user-avatar">
                    <?php echo strtoupper(substr($user['username'], 0, 1)); ?>
                </div>
            </div>
        </div>
    </nav>
    
    <!-- Main Content -->
    <div class="container">
        <!-- Analysis Header -->
        <div class="analysis-header">
            <div class="analysis-header-content">
                <div style="display: flex; justify-content: space-between; align-items: start; flex-wrap: wrap; gap: 1rem;">
                    <div>
                        <h1 style="font-size: 2rem; margin-bottom: 0.5rem;">
                            <?php echo $is_object_detection ? 'Object Detection Details' : 'Analysis Details'; ?>
                        </h1>
                        <p>Performed on <?php echo date('F j, Y \a\t g:i A', strtotime($analysis['created_at'] ?? $analysis['analyzed_at'])); ?></p>
                    </div>
                    <div class="analysis-meta">
                        <span class="meta-item">
                            <i class="fas fa-id"></i>
                            ID: #<?php echo str_pad($analysis['id'], 6, '0', STR_PAD_LEFT); ?>
                        </span>
                        <span class="meta-item">
                            <i class="fas fa-user"></i>
                            Patient: <?php echo htmlspecialchars($analysis['user_full_name'] ?: $analysis['username']); ?>
                        </span>
                        <?php if (!$is_object_detection && !empty($notes_data['api_response_time'])): ?>
                            <span class="meta-item">
                                <i class="fas fa-clock"></i>
                                Response: <?php echo number_format($notes_data['api_response_time'], 2); ?>s
                            </span>
                        <?php endif; ?>
                        <?php if ($is_object_detection): ?>
                            <span class="meta-item" style="background: rgba(155, 89, 182, 0.3);">
                                <i class="fas fa-cube"></i>
                                Object Detection
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Image Display -->
        <div class="image-comparison">
            <div class="image-card">
                <h3><i class="fas fa-image"></i> Uploaded Image</h3>
                <?php if ($analysis['image_path'] && file_exists($analysis['image_path'])): ?>
                    <img src="<?php echo $image_web_path; ?>" alt="Uploaded image" class="analysis-image" id="analysisImage" onclick="openFullscreen(this)">
                    <p style="text-align: center; margin-top: 0.5rem; color: #7f8c8d; font-size: 0.9rem;">
                        <i class="fas fa-search-plus"></i> Click image to view fullscreen
                    </p>
                <?php else: ?>
                    <div style="background: #f8f9fa; padding: 3rem; text-align: center; border-radius: var(--border-radius);">
                        <i class="fas fa-image" style="font-size: 3rem; color: #bdc3c7;"></i>
                        <p style="color: #7f8c8d; margin-top: 1rem;">Image not available</p>
                    </div>
                <?php endif; ?>
            </div>
            
            <?php if (!$is_object_detection): ?>
            <div class="image-card">
                <h3><i class="fas fa-chart-pie"></i> Analysis Visualization</h3>
                <div style="position: relative; height: 400px; display: flex; align-items: center; justify-content: center;">
                    <canvas id="analysisChart" width="300" height="300"></canvas>
                    <div style="position: absolute; text-align: center;">
                        <div style="font-size: 2rem; font-weight: 700; color: var(--primary-color);">
                            <?php echo $analysis['confidence_score'] ?? '0'; ?>%
                        </div>
                        <div style="color: #7f8c8d;">Confidence</div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
        
        <?php if ($is_object_detection): ?>
            <!-- Object Detection Results -->
            <div class="object-details">
                <div class="object-icon-large">
                    <i class="fas fa-<?php echo $object_details['object_icon']; ?>"></i>
                </div>
                
                <h2 class="object-title">
                    <?php echo htmlspecialchars($object_details['object_name']); ?>
                </h2>
                
                <div class="alert alert-object" style="margin-bottom: 2rem;">
                    <i class="fas fa-info-circle"></i>
                    <strong>Not a skin image:</strong> <?php echo htmlspecialchars($object_details['message']); ?>
                </div>
                
                <div class="object-info-card">
                    <h4><i class="fas fa-info-circle"></i> Detection Information</h4>
                    <p style="color: #7f8c8d; margin-top: 1rem;">
                        This image was detected as a non-skin object. The system identified it as 
                        <strong><?php echo htmlspecialchars($object_details['object_name']); ?></strong>.
                    </p>
                </div>
                
                <?php if (!empty($object_details['detection_details'])): ?>
                    <div class="detection-details">
                        <h4><i class="fas fa-chart-line"></i> Detection Details</h4>
                        <?php if (isset($object_details['detection_details']['skin_percentage'])): ?>
                            <p><strong>Skin percentage:</strong> <?php echo round($object_details['detection_details']['skin_percentage'] * 100); ?>%</p>
                        <?php endif; ?>
                        <?php if (isset($object_details['detection_details']['faces_detected'])): ?>
                            <p><strong>Faces detected:</strong> <?php echo $object_details['detection_details']['faces_detected']; ?></p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                
                <div class="alert alert-info" style="margin-top: 2rem;">
                    <i class="fas fa-lightbulb"></i>
                    <strong>Recommendation:</strong> <?php echo htmlspecialchars($object_details['recommendation']); ?>
                </div>
            </div>
            
        <?php else: ?>
            <!-- Skin Analysis Results -->
            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-microscope"></i> Analysis Results</h2>
                </div>
                
                <div style="padding: 2rem;">
                    <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 2rem;">
                        <div>
                            <div style="display: flex; align-items: center; gap: 1rem; margin-bottom: 1rem; flex-wrap: wrap;">
                                <h3 style="font-size: 1.8rem; color: var(--primary-color);">
                                    <?php echo $condition_display; ?>
                                </h3>
                                <span class="severity-badge" style="background: <?php echo $severity_color; ?>">
                                    <i class="fas fa-exclamation-triangle"></i>
                                    <?php echo strtoupper($analysis['severity_level'] ?: 'UNKNOWN'); ?>
                                </span>
                            </div>
                            
                            <?php if ($analysis['condition_description']): ?>
                                <p style="color: #34495e; line-height: 1.8; margin-bottom: 2rem;">
                                    <?php echo htmlspecialchars($analysis['condition_description']); ?>
                                </p>
                            <?php endif; ?>
                            
                            <?php if ($analysis['severity_level'] === 'emergency' || $analysis['severity_level'] === 'severe'): ?>
                                <div class="alert alert-danger" style="margin-bottom: 2rem;">
                                    <i class="fas fa-exclamation-triangle"></i>
                                    <strong>Urgent Medical Attention Required:</strong> This condition requires immediate consultation with a dermatologist.
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="info-grid" style="grid-template-columns: 1fr; margin: 0;">
                            <div class="info-card">
                                <i class="fas fa-calendar"></i>
                                <div class="label">Analysis Date</div>
                                <div class="value"><?php echo date('M d, Y', strtotime($analysis['created_at'] ?? $analysis['analyzed_at'])); ?></div>
                            </div>
                            <div class="info-card">
                                <i class="fas fa-clock"></i>
                                <div class="label">Analysis Time</div>
                                <div class="value"><?php echo date('g:i A', strtotime($analysis['created_at'] ?? $analysis['analyzed_at'])); ?></div>
                            </div>
                            <div class="info-card">
                                <i class="fas fa-chart-line"></i>
                                <div class="label">Confidence Score</div>
                                <div class="value"><?php echo $analysis['confidence_score'] ?? 'N/A'; ?>%</div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- All Conditions from Notes -->
                    <?php if (!empty($notes_data['all_conditions']) && count($notes_data['all_conditions']) > 1): ?>
                        <div style="margin-top: 2rem;">
                            <h4 style="margin-bottom: 1rem; color: var(--primary-color);">
                                <i class="fas fa-list"></i> All Detected Conditions
                            </h4>
                            <div style="background: #f8f9fa; border-radius: var(--border-radius); padding: 1.5rem;">
                                <?php foreach ($notes_data['all_conditions'] as $condition): ?>
                                    <div style="display: flex; justify-content: space-between; align-items: center; padding: 0.75rem 0; border-bottom: 1px solid var(--light-bg);">
                                        <span>
                                            <strong><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $condition['condition_name']))); ?></strong>
                                            <small style="color: #7f8c8d; margin-left: 0.5rem;">
                                                (Severity: <?php echo ucfirst($condition['severity']); ?>)
                                            </small>
                                        </span>
                                        <span style="background: <?php
                                            if($condition['confidence'] >= 70) echo '#27ae60';
                                            elseif($condition['confidence'] >= 40) echo '#f39c12';
                                            else echo '#7f8c8d';
                                        ?>; color: white; padding: 0.25rem 0.75rem; border-radius: 50px; font-size: 0.9rem;">
                                            <?php echo $condition['confidence']; ?>%
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Recommendations -->
            <?php if ($recommendations && $recommendations->num_rows > 0): ?>
                <div class="card" style="margin-top: 2rem;">
                    <div class="card-header">
                        <h2><i class="fas fa-prescription-bottle"></i> Personalized Recommendations</h2>
                    </div>
                    
                    <div class="recommendations-grid">
                        <?php 
                        $recommendation_icons = [
                            'cleanser' => 'fa-soap',
                            'moisturizer' => 'fa-cream',
                            'treatment' => 'fa-prescription',
                            'lifestyle' => 'fa-heart',
                            'medical' => 'fa-user-md'
                        ];
                        
                        while ($rec = $recommendations->fetch_assoc()): 
                        ?>
                            <div class="recommendation-card">
                                <div class="icon">
                                    <i class="fas <?php echo $recommendation_icons[$rec['recommendation_type']] ?? 'fa-check'; ?>"></i>
                                </div>
                                <h4><?php echo ucfirst($rec['recommendation_type']); ?></h4>
                                <p><?php echo htmlspecialchars($rec['recommendation']); ?></p>
                                <small style="color: #999;">Priority: <?php echo $rec['priority']; ?></small>
                            </div>
                        <?php endwhile; ?>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- API Recommendation -->
            <?php if (!empty($notes_data['api_recommendation'])): ?>
                <div class="card" style="margin-top: 2rem;">
                    <div class="card-header">
                        <h2><i class="fas fa-robot"></i> AI Recommendation</h2>
                    </div>
                    <div style="padding: 2rem;">
                        <div class="alert alert-info" style="margin-bottom: 0;">
                            <i class="fas fa-info-circle"></i>
                            <?php echo htmlspecialchars($notes_data['api_recommendation']); ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Previous Analyses Comparison -->
            <?php if ($previous_analyses && $previous_analyses->num_rows > 0): ?>
                <div class="card" style="margin-top: 2rem;">
                    <div class="card-header">
                        <h2><i class="fas fa-history"></i> Previous Analyses</h2>
                    </div>
                    
                    <div style="padding: 1.5rem;">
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
                                    <?php while ($prev = $previous_analyses->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo date('M d, Y', strtotime($prev['created_at'] ?? $prev['analyzed_at'])); ?></td>
                                            <td><?php echo ucwords(str_replace('_', ' ', $prev['condition_name'] ?: 'Unknown')); ?></td>
                                            <td>
                                                <div style="display: flex; align-items: center; gap: 5px;">
                                                    <span><?php echo $prev['confidence_score']; ?>%</span>
                                                    <div style="width: 50px; height: 6px; background: #e2e8f0; border-radius: 3px;">
                                                        <div style="width: <?php echo $prev['confidence_score']; ?>%; height: 100%; background: <?php echo $prev['confidence_score'] >= 80 ? '#27ae60' : ($prev['confidence_score'] >= 60 ? '#f39c12' : '#e74c3c'); ?>; border-radius: 3px;"></div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <?php if ($prev['severity_level']): ?>
                                                    <span style="color: <?php echo $severity_colors[$prev['severity_level']] ?? '#95a5a6'; ?>;">
                                                        <i class="fas fa-circle"></i> <?php echo ucfirst($prev['severity_level']); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <a href="view_analysis.php?id=<?php echo $prev['id']; ?>" class="btn btn-primary" style="padding: 0.25rem 0.5rem;">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        
        <!-- Patient Information -->
        <div class="card" style="margin-top: 2rem;">
            <div class="card-header">
                <h2><i class="fas fa-user-circle"></i> Patient Information</h2>
            </div>
            
            <div style="padding: 2rem;">
                <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 1.5rem;">
                    <div>
                        <label style="color: #7f8c8d; font-size: 0.9rem;">Name</label>
                        <p style="font-weight: 600;"><?php echo htmlspecialchars($analysis['user_full_name'] ?: $analysis['username']); ?></p>
                    </div>
                    <div>
                        <label style="color: #7f8c8d; font-size: 0.9rem;">Email</label>
                        <p style="font-weight: 600;"><?php echo htmlspecialchars($analysis['user_email']); ?></p>
                    </div>
                    <div>
                        <label style="color: #7f8c8d; font-size: 0.9rem;">Age</label>
                        <p style="font-weight: 600;"><?php echo $analysis['user_age'] ?: 'Not provided'; ?></p>
                    </div>
                    <div>
                        <label style="color: #7f8c8d; font-size: 0.9rem;">Skin Type</label>
                        <p style="font-weight: 600;"><?php echo ucfirst($analysis['user_skin_type'] ?: 'Not provided'); ?></p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Feedback Section -->
        <div class="feedback-section">
            <h3 style="margin-bottom: 1rem;">Was this <?php echo $is_object_detection ? 'detection' : 'analysis'; ?> helpful?</h3>
            <div class="rating-stars" id="ratingStars">
                <i class="far fa-star" data-rating="1"></i>
                <i class="far fa-star" data-rating="2"></i>
                <i class="far fa-star" data-rating="3"></i>
                <i class="far fa-star" data-rating="4"></i>
                <i class="far fa-star" data-rating="5"></i>
            </div>
            <div style="margin-top: 1rem;">
                <textarea class="form-control" id="feedbackComments" placeholder="Additional comments (optional)" rows="3"></textarea>
            </div>
            <button class="btn btn-primary" style="margin-top: 1rem;" onclick="submitFeedback(<?php echo $analysis['id']; ?>)">
                <i class="fas fa-paper-plane"></i> Submit Feedback
            </button>
            
            <div class="share-buttons">
                <a href="#" class="share-btn share-facebook" onclick="shareOnFacebook()"><i class="fab fa-facebook-f"></i></a>
                <a href="#" class="share-btn share-twitter" onclick="shareOnTwitter()"><i class="fab fa-twitter"></i></a>
                <a href="#" class="share-btn share-whatsapp" onclick="shareOnWhatsApp()"><i class="fab fa-whatsapp"></i></a>
                <a href="#" class="share-btn share-email" onclick="shareByEmail()"><i class="fas fa-envelope"></i></a>
            </div>
        </div>
        
        <!-- Action Buttons -->
        <div class="action-buttons">
            <?php if (!$is_object_detection): ?>
                <a href="download_report.php?id=<?php echo $analysis['id']; ?>" class="btn btn-primary">
                    <i class="fas fa-download"></i> Download Report (PDF)
                </a>
            <?php else: ?>
                <a href="download_object_report.php?id=<?php echo $analysis['id']; ?>" class="btn btn-primary">
                    <i class="fas fa-download"></i> Download Report
                </a>
            <?php endif; ?>
            
            <a href="javascript:window.print()" class="btn-outline">
                <i class="fas fa-print"></i> Print
            </a>
            
            <a href="analyze.php" class="btn-outline">
                <i class="fas fa-plus"></i> New <?php echo $is_object_detection ? 'Upload' : 'Analysis'; ?>
            </a>
            
            <?php if ($user['is_admin'] ?? false): ?>
                <a href="admin/edit_analysis.php?id=<?php echo $analysis['id']; ?>" class="btn-outline">
                    <i class="fas fa-edit"></i> Edit (Admin)
                </a>
            <?php endif; ?>
            
            <a href="history.php" class="btn-outline" style="margin-left: auto;">
                <i class="fas fa-arrow-left"></i> Back to History
            </a>
            
            <button class="btn-outline btn-danger-outline" onclick="confirmDelete(<?php echo $analysis['id']; ?>)">
                <i class="fas fa-trash"></i> Delete
            </button>
        </div>
    </div>
    
    <?php if (!$is_object_detection): ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        // Initialize chart (only for skin analyses)
        const ctx = document.getElementById('analysisChart').getContext('2d');
        new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: ['Confidence', 'Uncertainty'],
                datasets: [{
                    data: [<?php echo $analysis['confidence_score'] ?? 0; ?>, <?php echo 100 - ($analysis['confidence_score'] ?? 0); ?>],
                    backgroundColor: ['#667eea', '#e2e8f0'],
                    borderWidth: 0
                }]
            },
            options: {
                cutout: '80%',
                plugins: {
                    tooltip: { enabled: false },
                    legend: { display: false }
                }
            }
        });
    </script>
    <?php endif; ?>
    
    <script>
        // Rating stars
        const stars = document.querySelectorAll('.rating-stars i');
        stars.forEach(star => {
            star.addEventListener('mouseover', function() {
                const rating = this.dataset.rating;
                highlightStars(rating);
            });
            
            star.addEventListener('mouseout', function() {
                const currentRating = document.querySelector('.rating-stars').dataset.currentRating || 0;
                highlightStars(currentRating);
            });
            
            star.addEventListener('click', function() {
                const rating = this.dataset.rating;
                document.querySelector('.rating-stars').dataset.currentRating = rating;
                highlightStars(rating);
            });
        });
        
        function highlightStars(rating) {
            stars.forEach((star, index) => {
                if (index < rating) {
                    star.className = 'fas fa-star';
                } else {
                    star.className = 'far fa-star';
                }
            });
        }
        
        // Submit feedback
        function submitFeedback(analysisId) {
            const rating = document.querySelector('.rating-stars').dataset.currentRating || 0;
            const comments = document.getElementById('feedbackComments').value;
            
            if (rating == 0) {
                alert('Please select a rating');
                return;
            }
            
            fetch('ajax/submit-feedback.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    analysis_id: analysisId,
                    rating: rating,
                    comments: comments
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Thank you for your feedback!');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Failed to submit feedback. Please try again.');
            });
        }
        
        // Share functions
        function shareOnFacebook() {
            const url = encodeURIComponent(window.location.href);
            window.open(`https://www.facebook.com/sharer/sharer.php?u=${url}`, '_blank');
        }
        
        function shareOnTwitter() {
            const text = encodeURIComponent('Check out my <?php echo $is_object_detection ? 'object detection' : 'skin analysis'; ?> results from <?php echo APP_NAME; ?>');
            const url = encodeURIComponent(window.location.href);
            window.open(`https://twitter.com/intent/tweet?text=${text}&url=${url}`, '_blank');
        }
        
        function shareOnWhatsApp() {
            const text = encodeURIComponent(`Check out my <?php echo $is_object_detection ? 'object detection' : 'skin analysis'; ?> results: ${window.location.href}`);
            window.open(`https://wa.me/?text=${text}`, '_blank');
        }
        
        function shareByEmail() {
            const subject = encodeURIComponent('My <?php echo $is_object_detection ? 'Object Detection' : 'Skin Analysis'; ?> Results');
            const body = encodeURIComponent(`Here are my results: ${window.location.href}`);
            window.location.href = `mailto:?subject=${subject}&body=${body}`;
        }
        
        // Delete confirmation
        function confirmDelete(analysisId) {
            if (confirm('Are you sure you want to delete this <?php echo $is_object_detection ? 'detection' : 'analysis'; ?>? This action cannot be undone.')) {
                window.location.href = `delete_analysis.php?id=${analysisId}`;
            }
        }
        
        // Fullscreen image
        function openFullscreen(img) {
            if (img.requestFullscreen) {
                img.requestFullscreen();
            } else if (img.webkitRequestFullscreen) {
                img.webkitRequestFullscreen();
            } else if (img.msRequestFullscreen) {
                img.msRequestFullscreen();
            }
        }
    </script>
</body>
</html>