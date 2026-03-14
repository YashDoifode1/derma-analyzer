<?php
require_once 'config/database.php';
requireLogin();

$user = getCurrentUser();
$conn = getDBConnection();

// Pagination
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;

// Get total count
$stmt = $conn->prepare("SELECT COUNT(*) as total FROM analysis_history WHERE user_id = ?");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$total = $stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

$total_pages = ceil($total / $per_page);

// Get analysis history with pagination
$stmt = $conn->prepare("
    SELECT ah.*, sc.condition_name, sc.severity_level, sc.description 
    FROM analysis_history ah 
    LEFT JOIN skin_conditions sc ON ah.condition_id = sc.id 
    WHERE ah.user_id = ? 
    ORDER BY ah.analyzed_at DESC 
    LIMIT ? OFFSET ?
");
$stmt->bind_param("iii", $user['id'], $per_page, $offset);
$stmt->execute();
$analyses = $stmt->get_result();
$stmt->close();

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analysis History - Derma Analyzer</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="css/style.css">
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
                                    <td>
                                        <strong><?php echo date('M d, Y', strtotime($analysis['analyzed_at'])); ?></strong>
                                        <br>
                                        <small style="color: #7f8c8d;"><?php echo date('H:i', strtotime($analysis['analyzed_at'])); ?></small>
                                    </td>
                                    <td>
                                        <?php if ($analysis['image_path'] && file_exists($analysis['image_path'])): ?>
                                            <img src="<?php echo $analysis['image_path']; ?>" alt="Analysis" style="width: 50px; height: 50px; object-fit: cover; border-radius: 5px;">
                                        <?php else: ?>
                                            <i class="fas fa-image" style="color: #95a5a6; font-size: 2rem;"></i>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php 
                                        if ($analysis['condition_name']) {
                                            echo htmlspecialchars(ucwords(str_replace('_', ' ', $analysis['condition_name'])));
                                        } else {
                                            echo htmlspecialchars($analysis['custom_condition'] ?: 'Unknown');
                                        }
                                        ?>
                                        <?php if ($analysis['description']): ?>
                                            <br>
                                            <small style="color: #7f8c8d;"><?php echo substr($analysis['description'], 0, 50); ?>...</small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($analysis['confidence_score']): ?>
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
                                        <?php if ($analysis['severity_level']): ?>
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
                                        <div style="display: flex; gap: 5px;">
                                            <a href="view_analysis.php?id=<?php echo $analysis['id']; ?>" class="btn btn-primary" style="padding: 0.25rem 0.5rem; font-size: 0.9rem;" title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <a href="download_report.php?id=<?php echo $analysis['id']; ?>" class="btn" style="padding: 0.25rem 0.5rem; font-size: 0.9rem; background: var(--light-bg);" title="Download Report">
                                                <i class="fas fa-download"></i>
                                            </a>
                                            <button onclick="shareAnalysis(<?php echo $analysis['id']; ?>)" class="btn" style="padding: 0.25rem 0.5rem; font-size: 0.9rem; background: var(--light-bg);" title="Share">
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
                            <a href="?page=<?php echo $page - 1; ?>" class="btn" style="padding: 0.5rem 1rem;">&laquo; Previous</a>
                        <?php endif; ?>
                        
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <a href="?page=<?php echo $i; ?>" class="btn" style="padding: 0.5rem 1rem; <?php echo $i == $page ? 'background: var(--secondary-color); color: white;' : 'background: var(--light-bg);'; ?>">
                                <?php echo $i; ?>
                            </a>
                        <?php endfor; ?>
                        
                        <?php if ($page < $total_pages): ?>
                            <a href="?page=<?php echo $page + 1; ?>" class="btn" style="padding: 0.5rem 1rem;">Next &raquo;</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                
            <?php else: ?>
                <div style="text-align: center; padding: 3rem;">
                    <i class="fas fa-history" style="font-size: 4rem; color: #bdc3c7; margin-bottom: 1rem;"></i>
                    <h3 style="color: #7f8c8d; margin-bottom: 1rem;">No Analysis History Yet</h3>
                    <p style="color: #95a5a6; margin-bottom: 2rem;">Start your first skin analysis to see results here.</p>
                    <a href="analyze.php" class="btn btn-primary">
                        <i class="fas fa-camera"></i> Start New Analysis
                    </a>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- Export Options -->
        <?php if ($analyses->num_rows > 0): ?>
            <div class="card" style="margin-top: 2rem;">
                <div class="card-header">
                    <h2><i class="fas fa-download"></i> Export Data</h2>
                </div>
                <div style="display: flex; gap: 1rem; flex-wrap: wrap;">
                    <a href="export.php?format=csv" class="btn" style="background: var(--light-bg);">
                        <i class="fas fa-file-csv"></i> Export as CSV
                    </a>
                    <a href="export.php?format=pdf" class="btn" style="background: var(--light-bg);">
                        <i class="fas fa-file-pdf"></i> Export as PDF
                    </a>
                    <a href="export.php?format=json" class="btn" style="background: var(--light-bg);">
                        <i class="fas fa-file-code"></i> Export as JSON
                    </a>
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
                    text: 'Check out my skin analysis results',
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
    </script>
</body>
</html>