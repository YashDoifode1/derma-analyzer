<?php
require_once 'config/database.php';
requireLogin();

$user = getCurrentUser();
$error = '';
$result = null;
$object_detection = null;

// Handle analysis submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['skin_image'])) {
    $start_time = microtime(true);
    
    // Validate and upload image
    $upload_result = validateAndUploadImage($_FILES['skin_image']);
    
    if ($upload_result['success']) {
        $filepath = $upload_result['filepath'];
        $image_content = file_get_contents($filepath);
        
        // Call the ngrok API
        $api_response = callDermaAPI($image_content);
        
        // Calculate response time
        $response_time = microtime(true) - $start_time;
        
        // Log API call
        logApiCall(
            $user['id'],
            '/predict',
            'Image: ' . $upload_result['filename'],
            $api_response['response'] ?? 'Error',
            $api_response['success'] ? 200 : 500,
            $response_time
        );
        
        if ($api_response['success']) {
            $api_data = json_decode($api_response['response'], true);
            
            // Check if it's a skin image or object detection
            if (isset($api_data['is_skin_image']) && $api_data['is_skin_image'] === false) {
                // Handle object detection
                $object_detection = [
                    'object_type' => $api_data['detection']['object_type'] ?? 'unknown',
                    'object_name' => $api_data['detection']['object_name'] ?? 'Unknown Object',
                    'description' => $api_data['detection']['description'] ?? '',
                    'info' => $api_data['detection']['info'] ?? '',
                    'suggestions' => $api_data['detection']['suggestions'] ?? [],
                    'confidence' => $api_data['detection']['confidence'] ?? 0,
                    'detection_details' => $api_data['detection']['detection_details'] ?? [],
                    'message' => $api_data['message'] ?? 'Non-skin image detected',
                    'recommendation' => $api_data['recommendation'] ?? 'Please upload a skin or facial image for analysis.'
                ];
                
                // Save to database as non-skin detection
                $conn = getDBConnection();
                
                $notes = json_encode([
                    'type' => 'object_detection',
                    'object_type' => $object_detection['object_type'],
                    'object_name' => $object_detection['object_name'],
                    'detection_details' => $object_detection['detection_details'],
                    'api_response_time' => $response_time
                ]);
                
                // Insert into analysis_history with condition_id = 20 (default) but mark as object
                $stmt = $conn->prepare("
                    INSERT INTO analysis_history 
                    (user_id, image_path, condition_id, confidence_score, notes) 
                    VALUES (?, ?, 20, 0, ?)
                ");
                
                $stmt->bind_param(
                    "iss", 
                    $user['id'], 
                    $filepath, 
                    $notes
                );
                $stmt->execute();
                $analysis_id = $stmt->insert_id;
                $stmt->close();
                $conn->close();
                
                // Log user activity
                logUserActivity($user['id'], 'object_detected', "Object: {$object_detection['object_name']}");
                
            } else {
                // Parse skin analysis response
                $parsed = parseApiResponse($api_response['response']);
                
                // Save to database
                $conn = getDBConnection();
                
                $stmt = $conn->prepare("
                    INSERT INTO analysis_history 
                    (user_id, image_path, condition_id, confidence_score, notes) 
                    VALUES (?, ?, ?, ?, ?)
                ");
                
                $notes = json_encode([
                    'all_conditions' => $parsed['all_conditions'],
                    'api_response_time' => $response_time,
                    'detection_info' => $api_data['detection'] ?? []
                ]);
                
                $stmt->bind_param(
                    "isids", 
                    $user['id'], 
                    $filepath, 
                    $parsed['condition_id'], 
                    $parsed['confidence'],
                    $notes
                );
                $stmt->execute();
                $analysis_id = $stmt->insert_id;
                $stmt->close();
                
                // Get recommendations
                $recommendations = getRecommendations($conn, $parsed['condition_id']);
                
                $conn->close();
                
                // Store complete result
                $result = [
                    'id' => $analysis_id,
                    'condition_id' => $parsed['condition_id'],
                    'condition_name' => $parsed['condition_name'],
                    'full_name' => $parsed['full_name'],
                    'description' => $parsed['description'],
                    'confidence' => $parsed['confidence'],
                    'severity' => $parsed['severity'],
                    'emergency' => $parsed['emergency'],
                    'image' => $filepath,
                    'recommendations' => $recommendations,
                    'all_conditions' => $parsed['all_conditions'],
                    'api_recommendation' => $parsed['recommendation'],
                    'detection_info' => $api_data['detection'] ?? []
                ];
            }
            
            // Log user activity
            logUserActivity($user['id'], 'analysis_completed', "Analysis ID: $analysis_id");
            
        } else {
            $error = "API Error: " . ($api_response['error'] ?? 'Unknown error');
            
            // Log error activity
            logUserActivity($user['id'], 'analysis_failed', $error);
            
            // Try to get response body for debugging
            if (isset($api_response['response'])) {
                error_log("API Error Response: " . $api_response['response']);
            }
        }
    } else {
        $error = implode('<br>', $upload_result['errors']);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New Analysis - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #2c3e50;
            --secondary-color: #3498db;
            --success-color: #27ae60;
            --danger-color: #e74c3c;
            --warning-color: #f39c12;
            --info-color: #3498db;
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
            max-width: 1000px;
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
            background: linear-gradient(135deg, var(--primary-color), #34495e);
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
            color: var(--info-color);
            border-left: 4px solid var(--info-color);
        }

        .alert-warning {
            background: #fef5e7;
            color: var(--warning-color);
            border-left: 4px solid var(--warning-color);
        }

        .alert-object {
            background: #f3e8fd;
            color: var(--object-color);
            border-left: 4px solid var(--object-color);
        }

        .upload-area {
            border: 2px dashed var(--light-bg);
            border-radius: var(--border-radius);
            padding: 3rem;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            background: #f8f9fa;
        }

        .upload-area:hover {
            border-color: var(--secondary-color);
            background: rgba(52, 152, 219, 0.05);
        }

        .upload-area i {
            font-size: 4rem;
            color: var(--secondary-color);
            margin-bottom: 1rem;
        }

        .upload-area h3 {
            color: var(--text-dark);
            margin-bottom: 0.5rem;
        }

        .upload-area p {
            color: #7f8c8d;
        }

        .preview-container {
            margin-top: 2rem;
            text-align: center;
            min-height: 200px;
            border: 1px solid var(--light-bg);
            border-radius: var(--border-radius);
            padding: 1rem;
            background: #f8f9fa;
        }

        .preview-image {
            max-width: 100%;
            max-height: 300px;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
        }

        .btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: var(--border-radius);
            font-size: 1rem;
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

        .btn-primary:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(52, 152, 219, 0.3);
        }

        .btn-primary:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .btn-object {
            background: linear-gradient(135deg, var(--object-color), #8e44ad);
            color: white;
        }

        .btn-object:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(155, 89, 182, 0.3);
        }

        .btn-block {
            width: 100%;
            justify-content: center;
            margin-top: 1rem;
        }

        .result-section {
            background: #f8f9fa;
            border-radius: var(--border-radius);
            padding: 2rem;
            margin-bottom: 2rem;
        }

        .object-section {
            background: #f3e8fd;
            border-radius: var(--border-radius);
            padding: 2rem;
            margin-bottom: 2rem;
            border: 2px solid var(--object-color);
        }

        .condition-badge {
            background: linear-gradient(135deg, var(--secondary-color), #2980b9);
            color: white;
            padding: 0.25rem 1rem;
            border-radius: 50px;
            display: inline-block;
            font-size: 0.9rem;
            margin-bottom: 1rem;
        }

        .object-badge {
            background: linear-gradient(135deg, var(--object-color), #8e44ad);
            color: white;
            padding: 0.25rem 1rem;
            border-radius: 50px;
            display: inline-block;
            font-size: 0.9rem;
            margin-bottom: 1rem;
        }

        .condition-title {
            font-size: 2.5rem;
            color: var(--primary-color);
            margin-bottom: 1rem;
            text-transform: capitalize;
        }

        .object-title {
            font-size: 2.5rem;
            color: var(--object-color);
            margin-bottom: 1rem;
        }

        .confidence-meter {
            margin: 1.5rem 0;
        }

        .confidence-bar {
            background: var(--light-bg);
            height: 20px;
            border-radius: 10px;
            overflow: hidden;
        }

        .confidence-fill {
            background: linear-gradient(90deg, var(--secondary-color), #2980b9);
            height: 100%;
            transition: width 1s ease;
        }

        .object-confidence-fill {
            background: linear-gradient(90deg, var(--object-color), #8e44ad);
            height: 100%;
            transition: width 1s ease;
        }

        .recommendations-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-top: 1.5rem;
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
            background: linear-gradient(135deg, var(--secondary-color), #2980b9);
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
        }

        .object-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 2rem;
            text-align: center;
            border: 1px solid var(--object-color);
            margin-bottom: 1.5rem;
        }

        .object-card .icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--object-color), #8e44ad);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            margin: 0 auto 1.5rem;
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
            border-left: 3px solid var(--object-color);
        }

        .suggestions-list li i {
            color: var(--object-color);
        }

        .detection-details {
            background: #f8f9fa;
            border-radius: var(--border-radius);
            padding: 1rem;
            margin: 1rem 0;
            font-size: 0.9rem;
        }

        .placeholder-text {
            color: #7f8c8d;
            font-style: italic;
        }

        @media (max-width: 768px) {
            .nav-menu {
                display: none;
            }
            
            .condition-title,
            .object-title {
                font-size: 1.8rem;
            }
            
            .recommendations-grid {
                grid-template-columns: 1fr;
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
                <li><a href="analyze.php" class="active">New Analysis</a></li>
                <li><a href="history.php">History</a></li>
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
    
    <!-- Analysis Content -->
    <div class="container">
        <h1 style="color: white; margin-bottom: 2rem;">New Skin Analysis</h1>
        
        <?php if (empty(HF_API_URL) || HF_API_URL === 'https://your-ngrok-url.ngrok-free.dev/predict'): ?>
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle"></i>
                <strong>Configuration Required:</strong> Please update the HF_API_URL in config/database.php with your ngrok URL.
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo $error; ?>
            </div>
        <?php endif; ?>
        
        <?php if (!$result && !$object_detection): ?>
            <!-- Upload Form -->
            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-upload"></i> Upload Image for Analysis</h2>
                </div>
                <div class="card-body">
                    <form method="POST" enctype="multipart/form-data" id="analysisForm">
                        <div class="upload-area" id="uploadArea">
                            <i class="fas fa-cloud-upload-alt"></i>
                            <h3>Drag & Drop or Click to Upload</h3>
                            <p>Supported formats: JPEG, PNG (Max <?php echo MAX_FILE_SIZE / 1024 / 1024; ?>MB)</p>
                            <input type="file" name="skin_image" id="skin_image" class="file-input" accept="image/jpeg,image/png,image/jpg" required style="display: none;">
                        </div>
                        
                        <div class="preview-container" id="previewContainer">
                            <span class="placeholder-text">Image preview will appear here</span>
                        </div>
                        
                        <button type="submit" class="btn btn-primary btn-block" id="analyzeBtn" disabled>
                            <i class="fas fa-microscope"></i> Analyze Image
                        </button>
                    </form>
                </div>
            </div>
            
            <!-- Information Card -->
            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-info-circle"></i> About the System</h2>
                </div>
                <div class="card-body">
                    <div style="display: flex; gap: 2rem; flex-wrap: wrap;">
                        <div style="flex: 1; min-width: 200px;">
                            <h3><i class="fas fa-check-circle" style="color: var(--success-color);"></i> Skin Analysis</h3>
                            <p style="color: #7f8c8d;">Upload images of skin conditions for AI-powered analysis and recommendations.</p>
                        </div>
                        <div style="flex: 1; min-width: 200px;">
                            <h3><i class="fas fa-exclamation-triangle" style="color: var(--object-color);"></i> Object Detection</h3>
                            <p style="color: #7f8c8d;">If you upload non-skin images (QR codes, chairs, documents), the system will detect them and provide appropriate information.</p>
                        </div>
                    </div>
                </div>
            </div>
            
        <?php elseif ($object_detection): ?>
            <!-- Object Detection Results -->
            <div class="card">
                <div class="card-header" style="background: linear-gradient(135deg, var(--object-color), #8e44ad);">
                    <h2><i class="fas fa-cube"></i> Object Detection Results</h2>
                </div>
                <div class="card-body">
                    <div class="object-section">
                        <div class="object-badge">
                            <i class="fas fa-robot"></i> Object Detection
                            <span style="margin-left: 10px; background: rgba(255,255,255,0.3); padding: 2px 8px; border-radius: 50px; font-size: 0.8rem;">
                                <i class="fas fa-microchip"></i> AI Powered
                            </span>
                        </div>
                        
                        <h3 class="object-title">
                            <i class="fas fa-cube"></i> <?php echo htmlspecialchars($object_detection['object_name']); ?>
                        </h3>
                        
                        <div class="alert alert-object">
                            <i class="fas fa-info-circle"></i>
                            <strong>Not a skin image:</strong> <?php echo htmlspecialchars($object_detection['message']); ?>
                        </div>
                        
                        <?php if ($object_detection['description']): ?>
                            <div class="object-card">
                                <div class="icon">
                                    <i class="fas fa-<?php 
                                        $icon = 'cube';
                                        switch($object_detection['object_type']) {
                                            case 'qr_code': $icon = 'qrcode'; break;
                                            case 'barcode': $icon = 'barcode'; break;
                                            case 'chair': $icon = 'chair'; break;
                                            case 'table': $icon = 'table'; break;
                                            case 'document': $icon = 'file-alt'; break;
                                            case 'building': $icon = 'building'; break;
                                            case 'animal': $icon = 'paw'; break;
                                            case 'food': $icon = 'utensils'; break;
                                            case 'electronics': $icon = 'microchip'; break;
                                            case 'landscape': $icon = 'mountain'; break;
                                        }
                                        echo $icon;
                                    ?>"></i>
                                </div>
                                <h4>Description</h4>
                                <p style="color: #7f8c8d; font-size: 1.1rem;"><?php echo htmlspecialchars($object_detection['description']); ?></p>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($object_detection['info']): ?>
                            <div class="object-card">
                                <h4><i class="fas fa-info-circle"></i> Information</h4>
                                <p style="color: #7f8c8d;"><?php echo htmlspecialchars($object_detection['info']); ?></p>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (!empty($object_detection['suggestions'])): ?>
                            <div class="object-card">
                                <h4><i class="fas fa-lightbulb"></i> Suggestions</h4>
                                <ul class="suggestions-list">
                                    <?php foreach ($object_detection['suggestions'] as $suggestion): ?>
                                        <li>
                                            <i class="fas fa-arrow-right"></i>
                                            <?php echo htmlspecialchars($suggestion); ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($object_detection['confidence'] > 0): ?>
                            <div class="confidence-meter">
                                <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                                    <span>Detection Confidence</span>
                                    <span><?php echo round($object_detection['confidence'] * 100); ?>%</span>
                                </div>
                                <div class="confidence-bar">
                                    <div class="object-confidence-fill" style="width: <?php echo $object_detection['confidence'] * 100; ?>%"></div>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (!empty($object_detection['detection_details'])): ?>
                            <div class="detection-details">
                                <h4><i class="fas fa-chart-line"></i> Detection Details</h4>
                                <?php if (isset($object_detection['detection_details']['skin_percentage'])): ?>
                                    <p><strong>Skin percentage:</strong> <?php echo round($object_detection['detection_details']['skin_percentage'] * 100); ?>%</p>
                                <?php endif; ?>
                                <?php if (isset($object_detection['detection_details']['faces_detected'])): ?>
                                    <p><strong>Faces detected:</strong> <?php echo $object_detection['detection_details']['faces_detected']; ?></p>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        
                        <div class="alert alert-info" style="margin-top: 1.5rem;">
                            <i class="fas fa-lightbulb"></i>
                            <strong>Recommendation:</strong> <?php echo htmlspecialchars($object_detection['recommendation']); ?>
                        </div>
                    </div>
                    
                    <!-- Actions -->
                    <div style="display: flex; gap: 1rem; margin-top: 2rem; flex-wrap: wrap;">
                        <a href="analyze.php" class="btn btn-object">
                            <i class="fas fa-redo"></i> Try Another Image
                        </a>
                        <a href="history.php" class="btn" style="background: var(--light-bg); color: var(--text-dark);">
                            <i class="fas fa-history"></i> View History
                        </a>
                    </div>
                </div>
            </div>
            
        <?php else: ?>
            <!-- Skin Analysis Results -->
            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-chart-bar"></i> Analysis Results</h2>
                </div>
                <div class="card-body">
                    <?php if (!empty($result['detection_info'])): ?>
                        <div class="detection-details" style="margin-bottom: 1rem;">
                            <h4><i class="fas fa-chart-line"></i> Image Analysis</h4>
                            <?php if (isset($result['detection_info']['skin_percentage'])): ?>
                                <p><strong>Skin percentage:</strong> <?php echo round($result['detection_info']['skin_percentage'] * 100); ?>%</p>
                            <?php endif; ?>
                            <?php if (isset($result['detection_info']['faces_detected'])): ?>
                                <p><strong>Faces detected:</strong> <?php echo $result['detection_info']['faces_detected']; ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    
                    <div class="result-section">
                        <div class="condition-badge">
                            <i class="fas fa-microscope"></i> Analysis Complete
                            <span style="margin-left: 10px; background: rgba(255,255,255,0.3); padding: 2px 8px; border-radius: 50px; font-size: 0.8rem;">
                                <i class="fas fa-robot"></i> AI Powered
                            </span>
                        </div>
                        
                        <h3 class="condition-title">
                            <?php echo htmlspecialchars($result['full_name'] ?: ucwords(str_replace('_', ' ', $result['condition_name']))); ?>
                        </h3>
                        
                        <?php if ($result['description']): ?>
                            <p style="color: #7f8c8d; margin-bottom: 1.5rem;"><?php echo htmlspecialchars($result['description']); ?></p>
                        <?php endif; ?>
                        
                        <div class="confidence-meter">
                            <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                                <span>Confidence Score</span>
                                <span><?php echo $result['confidence']; ?>%</span>
                            </div>
                            <div class="confidence-bar">
                                <div class="confidence-fill" style="width: <?php echo $result['confidence']; ?>%"></div>
                            </div>
                        </div>
                        
                        <div style="margin: 1rem 0;">
                            <strong>Severity Level:</strong> 
                            <span class="condition-badge" style="background: <?php
                                switch($result['severity']) {
                                    case 'emergency':
                                        echo '#c0392b';
                                        break;
                                    case 'severe':
                                        echo '#e67e22';
                                        break;
                                    case 'moderate':
                                        echo '#f39c12';
                                        break;
                                    default:
                                        echo '#27ae60';
                                }
                            ?>"><?php echo ucfirst($result['severity']); ?></span>
                        </div>
                        
                        <?php if ($result['emergency'] || $result['severity'] === 'emergency' || $result['severity'] === 'severe'): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-triangle"></i>
                                <strong>Important:</strong> Please consult a dermatologist immediately. This condition requires professional medical attention.
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($result['api_recommendation']): ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle"></i>
                                <?php echo htmlspecialchars($result['api_recommendation']); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Other possible conditions -->
                    <?php if (!empty($result['all_conditions']) && count($result['all_conditions']) > 1): ?>
                        <h3 style="margin: 2rem 0 1rem;"><i class="fas fa-list"></i> Other Possible Conditions</h3>
                        <div style="background: #f8f9fa; border-radius: var(--border-radius); padding: 1.5rem;">
                            <?php foreach ($result['all_conditions'] as $index => $condition): ?>
                                <?php if ($index > 0): // Skip first as it's already shown ?>
                                    <div style="display: flex; justify-content: space-between; align-items: center; padding: 0.5rem 0; border-bottom: 1px solid var(--light-bg);">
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
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Database Recommendations -->
                    <?php if ($result['recommendations'] && $result['recommendations']->num_rows > 0): ?>
                        <h3 style="margin: 2rem 0 1rem;"><i class="fas fa-prescription-bottle"></i> Personalized Recommendations</h3>
                        
                        <div class="recommendations-grid">
                            <?php 
                            $recommendation_icons = [
                                'cleanser' => 'fa-soap',
                                'moisturizer' => 'fa-cream',
                                'treatment' => 'fa-prescription',
                                'lifestyle' => 'fa-heart',
                                'medical' => 'fa-user-md'
                            ];
                            
                            while ($rec = $result['recommendations']->fetch_assoc()): 
                            ?>
                                <div class="recommendation-card">
                                    <div class="icon">
                                        <i class="fas <?php echo $recommendation_icons[$rec['recommendation_type']] ?? 'fa-check-circle'; ?>"></i>
                                    </div>
                                    <h4><?php echo ucfirst($rec['recommendation_type']); ?></h4>
                                    <p><?php echo htmlspecialchars($rec['recommendation']); ?></p>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Actions -->
                    <div style="display: flex; gap: 1rem; margin-top: 2rem; flex-wrap: wrap;">
                        <a href="analyze.php" class="btn btn-primary">
                            <i class="fas fa-redo"></i> New Analysis
                        </a>
                        <a href="history.php" class="btn" style="background: var(--light-bg); color: var(--text-dark);">
                            <i class="fas fa-history"></i> View History
                        </a>
                        <a href="view_analysis.php?id=<?php echo $result['id']; ?>" class="btn" style="background: var(--light-bg); color: var(--text-dark);">
                            <i class="fas fa-eye"></i> Full Details
                        </a>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <script>
        // File upload handling
        const uploadArea = document.getElementById('uploadArea');
        const fileInput = document.getElementById('skin_image');
        const previewContainer = document.getElementById('previewContainer');
        const analyzeBtn = document.getElementById('analyzeBtn');
        
        // Click upload area
        uploadArea.addEventListener('click', () => {
            fileInput.click();
        });
        
        // Drag and drop
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            uploadArea.addEventListener(eventName, preventDefaults, false);
        });
        
        function preventDefaults(e) {
            e.preventDefault();
            e.stopPropagation();
        }
        
        ['dragenter', 'dragover'].forEach(eventName => {
            uploadArea.addEventListener(eventName, highlight, false);
        });
        
        ['dragleave', 'drop'].forEach(eventName => {
            uploadArea.addEventListener(eventName, unhighlight, false);
        });
        
        function highlight() {
            uploadArea.style.borderColor = '#3498db';
            uploadArea.style.background = 'rgba(52, 152, 219, 0.05)';
        }
        
        function unhighlight() {
            uploadArea.style.borderColor = '#ecf0f1';
            uploadArea.style.background = '#f8f9fa';
        }
        
        uploadArea.addEventListener('drop', handleDrop, false);
        
        function handleDrop(e) {
            const dt = e.dataTransfer;
            const files = dt.files;
            fileInput.files = files;
            handleFiles(files);
        }
        
        fileInput.addEventListener('change', function() {
            handleFiles(this.files);
        });
        
        function handleFiles(files) {
            if (files.length) {
                const file = files[0];
                
                // Validate file type
                const validTypes = <?php echo json_encode(ALLOWED_MIME_TYPES); ?>;
                if (!validTypes.includes(file.type)) {
                    alert('Please upload a valid image file (JPEG or PNG)');
                    return;
                }
                
                // Validate file size
                const maxSize = <?php echo MAX_FILE_SIZE; ?>;
                if (file.size > maxSize) {
                    alert('File size too large. Maximum size is <?php echo MAX_FILE_SIZE / 1024 / 1024; ?>MB');
                    return;
                }
                
                const reader = new FileReader();
                reader.onload = function(e) {
                    previewContainer.innerHTML = `<img src="${e.target.result}" class="preview-image" alt="Preview">`;
                    analyzeBtn.disabled = false;
                }
                reader.readAsDataURL(file);
            }
        }
        
        // Loading state
        document.getElementById('analysisForm').addEventListener('submit', function() {
            analyzeBtn.disabled = true;
            analyzeBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Analyzing...';
        });
    </script>
</body>
</html>