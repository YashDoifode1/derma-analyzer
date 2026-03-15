<?php
require_once 'config/database.php';
requireLogin();

$user = getCurrentUser();
$conn = getDBConnection();

// Pagination
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;

// Get filter type (all, skin, object)
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';

// Build WHERE clause based on filter
$where_clause = "WHERE user_id = ?";
$params = [$user['id']];
$types = "i";

if ($filter === 'skin') {
    $where_clause .= " AND (notes NOT LIKE '%object_detection%' OR notes IS NULL)";
} elseif ($filter === 'object') {
    $where_clause .= " AND notes LIKE '%object_detection%'";
}

// Get total count
$count_sql = "SELECT COUNT(*) as total FROM analysis_history $where_clause";
$stmt = $conn->prepare($count_sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$total = $stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

$total_pages = ceil($total / $per_page);

// Get analysis history with pagination
$sql = "
    SELECT ah.*, sc.condition_name, sc.severity_level, sc.description 
    FROM analysis_history ah 
    LEFT JOIN skin_conditions sc ON ah.condition_id = sc.id 
    $where_clause 
    ORDER BY ah.created_at DESC 
    LIMIT ? OFFSET ?
";

$stmt = $conn->prepare($sql);
$params[] = $per_page;
$params[] = $offset;
$types .= "ii";
$stmt->bind_param($types, ...$params);
$stmt->execute();
$analyses = $stmt->get_result();
$stmt->close();

$conn->close();

// Helper function to parse object detection data
function parseObjectDetection($notes) {
    if (empty($notes)) return null;
    
    $data = json_decode($notes, true);
    if (isset($data['type']) && $data['type'] === 'object_detection') {
        return [
            'object_type' => $data['object_type'] ?? 'unknown',
            'object_name' => $data['object_name'] ?? 'Unknown Object',
            'object_icon' => getObjectIcon($data['object_type'] ?? 'unknown')
        ];
    }
    return null;
}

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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analysis History - Derma Analyzer</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="css/style.css">
    <style>
        .filter-tabs {
            display: flex;
            gap: 1rem;
            margin-bottom: 2rem;
            background: white;
            padding: 1rem;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .filter-tab {
            padding: 0.5rem 1.5rem;
            border-radius: 20px;
            cursor: pointer;
            transition: all 0.3s;
            border: 1px solid #e2e8f0;
            background: white;
            color: #4a5568;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .filter-tab:hover {
            background: #f7fafc;
            border-color: #cbd5e0;
        }
        
        .filter-tab.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
        }
        
        .filter-tab.active i {
            color: white;
        }
        
        .filter-tab.object-filter.active {
            background: linear-gradient(135deg, #9b59b6 0%, #8e44ad 100%);
        }
        
        .object-badge {
            background: linear-gradient(135deg, #9b59b6 0%, #8e44ad 100%);
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.75rem;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
        }
        
        .skin-badge {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.75rem;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
        }
        
        .object-indicator {
            color: #9b59b6;
            margin-left: 0.5rem;
        }
        
        .stat-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            text-align: center;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .stat-card.skin {
            border-top: 4px solid #667eea;
        }
        
        .stat-card.object {
            border-top: 4px solid #9b59b6;
        }
        
        .stat-card .stat-value {
            font-size: 2rem;
            font-weight: bold;
            margin-bottom: 0.25rem;
        }
        
        .stat-card .stat-label {
            color: #7f8c8d;
            font-size: 0.9rem;
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem;
        }
        
        .empty-state i {
            font-size: 4rem;
            color: #bdc3c7;
            margin-bottom: 1rem;
        }
        
        .empty-state h3 {
            color: #7f8c8d;
            margin-bottom: 0.5rem;
        }
        
        .empty-state p {
            color: #95a5a6;
            margin-bottom: 2rem;
        }
        
        .object-thumbnail {
            background: linear-gradient(135deg, #f3e8fd 0%, #e1d5f0 100%);
            width: 50px;
            height: 50px;
            border-radius: 5px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #9b59b6;
            font-size: 1.5rem;
        }
        
        .action-buttons {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }
        
        .btn-sm {
            padding: 0.25rem 0.75rem;
            font-size: 0.85rem;
            border-radius: 4px;
        }
        
        .btn-object {
            background: linear-gradient(135deg, #9b59b6 0%, #8e44ad 100%);
            color: white;
        }
        
        .btn-object:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(155, 89, 182, 0.3);
        }
        
        .export-buttons {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
        }
        
        .export-btn {
            background: #f8f9fa;
            border: 1px solid #e2e8f0;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            color: #4a5568;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s;
        }
        
        .export-btn:hover {
            background: #edf2f7;
            border-color: #cbd5e0;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar">
        <div class="nav-container">
            <a href="index.php" class="logo">
                <i class="fas fa-clinic-medical"></i>
                Derma Analyzer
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
    
    <!-- History Content -->
    <div class="container">
        <h1 style="color: white; margin-bottom: 2rem;">Analysis History</h1>
        
        <!-- Statistics Summary -->
        <?php
        $conn_stats = getDBConnection();
        $user_id = $user['id'];
        
        // Get skin analysis count
        $result = $conn_stats->query("
            SELECT COUNT(*) as skin_count 
            FROM analysis_history 
            WHERE user_id = $user_id 
            AND (notes NOT LIKE '%object_detection%' OR notes IS NULL)
        ");
        $skin_count = $result->fetch_assoc()['skin_count'];
        
        // Get object detection count
        $result = $conn_stats->query("
            SELECT COUNT(*) as object_count 
            FROM analysis_history 
            WHERE user_id = $user_id 
            AND notes LIKE '%object_detection%'
        ");
        $object_count = $result->fetch_assoc()['object_count'];
        $conn_stats->close();
        ?>
        
        <div class="stat-summary">
            <div class="stat-card skin">
                <div class="stat-value"><?php echo $skin_count; ?></div>
                <div class="stat-label">Skin Analyses</div>
            </div>
            <div class="stat-card object">
                <div class="stat-value"><?php echo $object_count; ?></div>
                <div class="stat-label">Object Detections</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $total; ?></div>
                <div class="stat-label">Total Items</div>
            </div>
        </div>
        
        <!-- Filter Tabs -->
        <div class="filter-tabs">
            <a href="?filter=all" class="filter-tab <?php echo $filter === 'all' ? 'active' : ''; ?>">
                <i class="fas fa-list"></i> All Items
            </a>
            <a href="?filter=skin" class="filter-tab <?php echo $filter === 'skin' ? 'active' : ''; ?>">
                <i class="fas fa-clinic-medical"></i> Skin Only
            </a>
            <a href="?filter=object" class="filter-tab object-filter <?php echo $filter === 'object' ? 'active' : ''; ?>">
                <i class="fas fa-cube"></i> Objects Only
            </a>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-history"></i> Your Past Analyses</h2>
            </div>
            
            <?php if ($analyses->num_rows > 0): ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Date & Time</th>
                                <th>Type</th>
                                <th>Image</th>
                                <th>Result</th>
                                <th>Confidence</th>
                                <th>Severity</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($analysis = $analyses->fetch_assoc()): 
                                $object_data = parseObjectDetection($analysis['notes']);
                                $is_object = $object_data !== null;
                            ?>
                                <tr>
                                    <td>
                                        <strong><?php echo date('M d, Y', strtotime($analysis['created_at'] ?? $analysis['analyzed_at'])); ?></strong>
                                        <br>
                                        <small style="color: #7f8c8d;"><?php echo date('H:i', strtotime($analysis['created_at'] ?? $analysis['analyzed_at'])); ?></small>
                                    </td>
                                    <td>
                                        <?php if ($is_object): ?>
                                            <span class="object-badge">
                                                <i class="fas fa-<?php echo $object_data['object_icon']; ?>"></i>
                                                Object
                                            </span>
                                        <?php else: ?>
                                            <span class="skin-badge">
                                                <i class="fas fa-clinic-medical"></i>
                                                Skin
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($analysis['image_path'] && file_exists($analysis['image_path'])): ?>
                                            <img src="<?php echo $analysis['image_path']; ?>" alt="Analysis" style="width: 50px; height: 50px; object-fit: cover; border-radius: 5px;">
                                        <?php else: ?>
                                            <?php if ($is_object): ?>
                                                <div class="object-thumbnail">
                                                    <i class="fas fa-<?php echo $object_data['object_icon']; ?>"></i>
                                                </div>
                                            <?php else: ?>
                                                <i class="fas fa-image" style="color: #95a5a6; font-size: 2rem;"></i>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($is_object): ?>
                                            <strong><?php echo htmlspecialchars($object_data['object_name']); ?></strong>
                                            <br>
                                            <small style="color: #9b59b6;">
                                                <i class="fas fa-info-circle"></i> Non-skin image
                                            </small>
                                        <?php else: ?>
                                            <?php 
                                            if ($analysis['condition_name']) {
                                                echo '<strong>' . htmlspecialchars(ucwords(str_replace('_', ' ', $analysis['condition_name']))) . '</strong>';
                                            } else {
                                                echo '<strong>' . htmlspecialchars($analysis['custom_condition'] ?: 'Unknown') . '</strong>';
                                            }
                                            ?>
                                            <?php if ($analysis['description']): ?>
                                                <br>
                                                <small style="color: #7f8c8d;"><?php echo substr($analysis['description'], 0, 50); ?>...</small>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($is_object): ?>
                                            <div style="display: flex; align-items: center; gap: 5px;">
                                                <span>N/A</span>
                                                <span style="color: #9b59b6; font-size: 0.8rem;">
                                                    <i class="fas fa-cube"></i>
                                                </span>
                                            </div>
                                        <?php elseif ($analysis['confidence_score']): ?>
                                            <div style="display: flex; align-items: center; gap: 5px;">
                                                <span><?php echo $analysis['confidence_score']; ?>%</span>
                                                <div style="width: 50px; height: 6px; background: #e2e8f0; border-radius: 3px;">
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
                                        <?php if ($is_object): ?>
                                            <span class="condition-badge" style="background: #9b59b6;">
                                                <i class="fas fa-cube"></i> Object
                                            </span>
                                        <?php elseif ($analysis['severity_level']): ?>
                                            <span class="condition-badge" style="background: <?php
                                                switch($analysis['severity_level']) {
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
                                            ?>"><?php echo ucfirst($analysis['severity_level']); ?></span>
                                        <?php else: ?>
                                            <span class="condition-badge" style="background: #95a5a6;">Unknown</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <a href="view_analysis.php?id=<?php echo $analysis['id']; ?>" class="btn btn-primary btn-sm" title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <?php if ($is_object): ?>
                                                <a href="view_object.php?id=<?php echo $analysis['id']; ?>" class="btn btn-object btn-sm" title="View Object Details">
                                                    <i class="fas fa-cube"></i>
                                                </a>
                                            <?php else: ?>
                                                <a href="download_report.php?id=<?php echo $analysis['id']; ?>" class="btn btn-sm" style="background: var(--light-bg);" title="Download Report">
                                                    <i class="fas fa-download"></i>
                                                </a>
                                            <?php endif; ?>
                                            <button onclick="shareAnalysis(<?php echo $analysis['id']; ?>)" class="btn btn-sm" style="background: var(--light-bg);" title="Share">
                                                <i class="fas fa-share-alt"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <div style="display: flex; justify-content: center; gap: 0.5rem; margin-top: 2rem;">
                        <?php if ($page > 1): ?>
                            <a href="?page=<?php echo $page - 1; ?>&filter=<?php echo $filter; ?>" class="btn" style="padding: 0.5rem 1rem;">&laquo; Previous</a>
                        <?php endif; ?>
                        
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <a href="?page=<?php echo $i; ?>&filter=<?php echo $filter; ?>" class="btn" style="padding: 0.5rem 1rem; <?php echo $i == $page ? 'background: var(--secondary-color); color: white;' : 'background: var(--light-bg);'; ?>">
                                <?php echo $i; ?>
                            </a>
                        <?php endfor; ?>
                        
                        <?php if ($page < $total_pages): ?>
                            <a href="?page=<?php echo $page + 1; ?>&filter=<?php echo $filter; ?>" class="btn" style="padding: 0.5rem 1rem;">Next &raquo;</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-<?php echo $filter === 'object' ? 'cube' : 'history'; ?>"></i>
                    <h3>
                        <?php 
                        if ($filter === 'object') {
                            echo 'No Object Detections Found';
                        } elseif ($filter === 'skin') {
                            echo 'No Skin Analyses Found';
                        } else {
                            echo 'No History Found';
                        }
                        ?>
                    </h3>
                    <p>
                        <?php 
                        if ($filter === 'object') {
                            echo 'Upload non-skin images to see object detections here.';
                        } elseif ($filter === 'skin') {
                            echo 'Start your first skin analysis to see results here.';
                        } else {
                            echo 'Upload images to start analyzing.';
                        }
                        ?>
                    </p>
                    <div style="display: flex; gap: 1rem; justify-content: center;">
                        <a href="analyze.php" class="btn btn-primary">
                            <i class="fas fa-camera"></i> New Analysis
                        </a>
                        <?php if ($filter !== 'all'): ?>
                            <a href="?filter=all" class="btn" style="background: var(--light-bg);">
                                <i class="fas fa-list"></i> View All
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- Export Options -->
        <?php if ($analyses->num_rows > 0): ?>
            <div class="card" style="margin-top: 2rem;">
                <div class="card-header">
                    <h2><i class="fas fa-download"></i> Export Data</h2>
                </div>
                <div class="export-buttons">
                    <a href="export.php?format=csv&filter=<?php echo $filter; ?>" class="export-btn">
                        <i class="fas fa-file-csv"></i> Export as CSV
                    </a>
                    <a href="export.php?format=pdf&filter=<?php echo $filter; ?>" class="export-btn">
                        <i class="fas fa-file-pdf"></i> Export as PDF
                    </a>
                    <a href="export.php?format=json&filter=<?php echo $filter; ?>" class="export-btn">
                        <i class="fas fa-file-code"></i> Export as JSON
                    </a>
                    <?php if ($filter === 'object'): ?>
                        <a href="export.php?format=csv&type=objects" class="export-btn">
                            <i class="fas fa-cube"></i> Objects Only
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <script>
        function shareAnalysis(id) {
            // Create share dialog
            const shareUrl = window.location.origin + '/view_analysis.php?id=' + id;
            
            if (navigator.share) {
                navigator.share({
                    title: 'Derma Analyzer Results',
                    text: 'Check out my analysis results',
                    url: shareUrl
                }).catch(console.error);
            } else {
                // Fallback - copy to clipboard
                navigator.clipboard.writeText(shareUrl).then(() => {
                    alert('Link copied to clipboard!');
                }).catch(() => {
                    prompt('Copy this link:', shareUrl);
                });
            }
        }
        
        // Add active class to current filter tab
        document.querySelectorAll('.filter-tab').forEach(tab => {
            if (tab.href.includes('filter=<?php echo $filter; ?>')) {
                tab.classList.add('active');
            }
        });
    </script>
</body>
</html>