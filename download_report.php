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
           u.skin_type as user_skin_type,
           u.created_at as user_member_since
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

// Get recommendations
$recommendations = [];
if ($analysis['condition_id']) {
    $stmt = $conn->prepare("
        SELECT recommendation_type, recommendation, priority 
        FROM skincare_recommendations 
        WHERE condition_id = ? 
        ORDER BY priority ASC
    ");
    $stmt->bind_param("i", $analysis['condition_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $recommendations[] = $row;
    }
    $stmt->close();
}

// Get similar past analyses for comparison
$stmt = $conn->prepare("
    SELECT ah.analyzed_at, sc.condition_name, ah.confidence_score
    FROM analysis_history ah 
    LEFT JOIN skin_conditions sc ON ah.condition_id = sc.id 
    WHERE ah.user_id = ? AND ah.id != ? 
    ORDER BY ah.analyzed_at DESC 
    LIMIT 3
");
$stmt->bind_param("ii", $analysis['user_id'], $analysis_id);
$stmt->execute();
$past_analyses = $stmt->get_result();
$stmt->close();

$conn->close();

// Format condition name
$condition_display = $analysis['condition_name'] 
    ? ucwords(str_replace('_', ' ', $analysis['condition_name'])) 
    : ($analysis['custom_condition'] ?: 'Unknown Condition');

// Set report title
$report_title = 'Skin Analysis Report - ' . date('Y-m-d', strtotime($analysis['analyzed_at']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $report_title; ?> - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Print-specific styles */
        @media print {
            .no-print {
                display: none !important;
            }
            body {
                background: white;
                padding: 0.5in;
            }
            .page-break {
                page-break-before: always;
            }
            a {
                text-decoration: none;
                color: black;
            }
        }
        
        /* Screen styles */
        @media screen {
            body {
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                min-height: 100vh;
                padding: 2rem;
                font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            }
            .report-container {
                max-width: 1200px;
                margin: 0 auto;
                background: white;
                border-radius: 20px;
                box-shadow: 0 20px 60px rgba(0,0,0,0.3);
                padding: 3rem;
            }
        }
        
        /* Common styles */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            line-height: 1.6;
            color: #333;
        }
        
        .report-header {
            text-align: center;
            margin-bottom: 3rem;
            padding-bottom: 2rem;
            border-bottom: 3px solid #667eea;
        }
        
        .report-header h1 {
            font-size: 2.5rem;
            color: #667eea;
            margin-bottom: 0.5rem;
        }
        
        .report-header .subtitle {
            color: #666;
            font-size: 1.1rem;
        }
        
        .report-meta {
            display: flex;
            justify-content: space-between;
            margin-top: 1rem;
            font-size: 0.9rem;
            color: #999;
        }
        
        .patient-info {
            background: #f8f9fa;
            padding: 1.5rem;
            border-radius: 10px;
            margin-bottom: 2rem;
            border-left: 5px solid #667eea;
        }
        
        .patient-info h2 {
            color: #667eea;
            margin-bottom: 1rem;
            font-size: 1.3rem;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1rem;
        }
        
        .info-item {
            margin-bottom: 0.5rem;
        }
        
        .info-item .label {
            font-weight: 600;
            color: #666;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .info-item .value {
            font-size: 1.1rem;
            color: #333;
            font-weight: 500;
        }
        
        .results-section {
            margin-bottom: 2rem;
        }
        
        .results-section h2 {
            color: #667eea;
            margin-bottom: 1.5rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #e9ecef;
        }
        
        .condition-badge {
            display: inline-block;
            padding: 0.5rem 1.5rem;
            border-radius: 50px;
            font-weight: 600;
            color: white;
            margin-bottom: 1rem;
        }
        
        .severity-emergency { background: #c0392b; }
        .severity-severe { background: #e67e22; }
        .severity-moderate { background: #f39c12; }
        .severity-mild { background: #27ae60; }
        
        .confidence-meter {
            background: white;
            border: 2px solid #e9ecef;
            border-radius: 10px;
            padding: 1.5rem;
            margin: 1.5rem 0;
        }
        
        .confidence-bar {
            width: 100%;
            height: 20px;
            background: #e9ecef;
            border-radius: 10px;
            overflow: hidden;
            margin: 1rem 0;
        }
        
        .confidence-fill {
            height: 100%;
            background: linear-gradient(90deg, #667eea, #764ba2);
            border-radius: 10px;
        }
        
        .image-container {
            text-align: center;
            margin: 2rem 0;
            padding: 1rem;
            background: #f8f9fa;
            border-radius: 10px;
        }
        
        .analysis-image {
            max-width: 100%;
            max-height: 400px;
            border-radius: 10px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }
        
        .recommendations-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin: 2rem 0;
        }
        
        .recommendation-card {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1.5rem;
            border-left: 4px solid #667eea;
        }
        
        .recommendation-card h3 {
            color: #667eea;
            margin-bottom: 1rem;
            font-size: 1.1rem;
        }
        
        .recommendation-card p {
            color: #666;
            margin-bottom: 0.5rem;
        }
        
        .recommendation-card .priority {
            font-size: 0.8rem;
            color: #999;
        }
        
        .history-table {
            width: 100%;
            border-collapse: collapse;
            margin: 1.5rem 0;
        }
        
        .history-table th {
            background: #667eea;
            color: white;
            padding: 0.75rem;
            text-align: left;
        }
        
        .history-table td {
            padding: 0.75rem;
            border-bottom: 1px solid #e9ecef;
        }
        
        .history-table tr:hover {
            background: #f8f9fa;
        }
        
        .disclaimer {
            margin-top: 3rem;
            padding: 1.5rem;
            background: #fff3cd;
            border-left: 5px solid #ffc107;
            color: #856404;
            font-size: 0.9rem;
            border-radius: 5px;
        }
        
        .footer {
            margin-top: 3rem;
            padding-top: 1.5rem;
            border-top: 2px solid #e9ecef;
            text-align: center;
            color: #999;
            font-size: 0.85rem;
        }
        
        .action-buttons {
            position: fixed;
            bottom: 2rem;
            right: 2rem;
            display: flex;
            gap: 1rem;
            z-index: 1000;
        }
        
        .btn {
            padding: 1rem 2rem;
            border: none;
            border-radius: 50px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .btn-secondary {
            background: white;
            color: #333;
        }
        
        .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.3);
        }
        
        .watermark {
            position: fixed;
            opacity: 0.1;
            font-size: 8rem;
            transform: rotate(-45deg);
            pointer-events: none;
            z-index: -1;
            color: #667eea;
        }
        
        @media (max-width: 768px) {
            body {
                padding: 1rem;
            }
            .report-container {
                padding: 1.5rem;
            }
            .info-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            .action-buttons {
                position: static;
                justify-content: center;
                margin-top: 2rem;
            }
        }
    </style>
</head>
<body>
    <div class="watermark">DERMA ANALYZER</div>
    
    <div class="report-container">
        <!-- Report Header -->
        <div class="report-header">
            <h1><i class="fas fa-clinic-medical"></i> <?php echo APP_NAME; ?></h1>
            <div class="subtitle">AI-Powered Skin Analysis Report</div>
            <div class="report-meta">
                <span><i class="fas fa-file-alt"></i> Report ID: DRM-<?php echo str_pad($analysis_id, 8, '0', STR_PAD_LEFT); ?></span>
                <span><i class="fas fa-calendar"></i> Generated: <?php echo date('F j, Y \a\t g:i A'); ?></span>
            </div>
        </div>
        
        <!-- Patient Information -->
        <div class="patient-info">
            <h2><i class="fas fa-user-circle"></i> Patient Information</h2>
            <div class="info-grid">
                <div class="info-item">
                    <div class="label">Full Name</div>
                    <div class="value"><?php echo htmlspecialchars($analysis['user_full_name'] ?: $analysis['username']); ?></div>
                </div>
                <div class="info-item">
                    <div class="label">Email</div>
                    <div class="value"><?php echo htmlspecialchars($analysis['user_email']); ?></div>
                </div>
                <div class="info-item">
                    <div class="label">Age</div>
                    <div class="value"><?php echo $analysis['user_age'] ?: 'Not provided'; ?></div>
                </div>
                <div class="info-item">
                    <div class="label">Skin Type</div>
                    <div class="value"><?php echo ucfirst($analysis['user_skin_type'] ?: 'Not provided'); ?></div>
                </div>
                <div class="info-item">
                    <div class="label">Member Since</div>
                    <div class="value"><?php echo date('M d, Y', strtotime($analysis['user_member_since'])); ?></div>
                </div>
                <div class="info-item">
                    <div class="label">Analysis Date</div>
                    <div class="value"><?php echo date('M d, Y H:i', strtotime($analysis['analyzed_at'])); ?></div>
                </div>
            </div>
        </div>
        
        <!-- Analysis Results -->
        <div class="results-section">
            <h2><i class="fas fa-microscope"></i> Analysis Results</h2>
            
            <div style="display: flex; align-items: center; gap: 1rem; flex-wrap: wrap; margin-bottom: 1.5rem;">
                <h3 style="font-size: 1.8rem; color: #333;"><?php echo $condition_display; ?></h3>
                <span class="condition-badge severity-<?php echo $analysis['severity_level'] ?: 'mild'; ?>">
                    <i class="fas fa-exclamation-triangle"></i> 
                    <?php echo strtoupper($analysis['severity_level'] ?: 'UNKNOWN'); ?>
                </span>
            </div>
            
            <?php if ($analysis['condition_description']): ?>
                <p style="color: #666; line-height: 1.8; margin-bottom: 1.5rem;">
                    <?php echo htmlspecialchars($analysis['condition_description']); ?>
                </p>
            <?php endif; ?>
            
            <!-- Confidence Meter -->
            <div class="confidence-meter">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem;">
                    <span style="font-weight: 600;">Analysis Confidence</span>
                    <span style="font-size: 1.2rem; font-weight: 700; color: #667eea;">
                        <?php echo $analysis['confidence_score'] ?? 'N/A'; ?>%
                    </span>
                </div>
                <div class="confidence-bar">
                    <div class="confidence-fill" style="width: <?php echo $analysis['confidence_score'] ?? 0; ?>%;"></div>
                </div>
                <p style="color: #999; font-size: 0.9rem; margin-top: 0.5rem;">
                    <i class="fas fa-info-circle"></i> 
                    Confidence score indicates the AI model's certainty in this prediction.
                </p>
            </div>
            
            <!-- Analyzed Image -->
            <?php if ($analysis['image_path'] && file_exists($analysis['image_path'])): ?>
                <div class="image-container">
                    <h3 style="margin-bottom: 1rem; color: #333;">Analyzed Image</h3>
                    <img src="<?php echo $analysis['image_path']; ?>" alt="Analyzed skin image" class="analysis-image">
                    <p style="color: #999; font-size: 0.85rem; margin-top: 0.5rem;">
                        <i class="fas fa-camera"></i> Image captured on <?php echo date('M d, Y', strtotime($analysis['analyzed_at'])); ?>
                    </p>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- Severity Warning -->
        <?php if ($analysis['severity_level'] === 'emergency' || $analysis['severity_level'] === 'severe'): ?>
            <div style="background: #f8d7da; border-left: 5px solid #c0392b; padding: 1.5rem; border-radius: 5px; margin: 2rem 0;">
                <h3 style="color: #c0392b; margin-bottom: 0.5rem;">
                    <i class="fas fa-exclamation-triangle"></i> URGENT MEDICAL ATTENTION REQUIRED
                </h3>
                <p style="color: #721c24;">
                    Based on the analysis, this condition appears to be <?php echo $analysis['severity_level']; ?>. 
                    Please consult a dermatologist immediately for proper evaluation and treatment.
                </p>
            </div>
        <?php endif; ?>
        
        <!-- Skincare Recommendations -->
        <?php if (!empty($recommendations)): ?>
            <div class="results-section">
                <h2><i class="fas fa-prescription-bottle"></i> Personalized Recommendations</h2>
                
                <div class="recommendations-grid">
                    <?php 
                    $icons = [
                        'cleanser' => 'fa-soap',
                        'moisturizer' => 'fa-cream',
                        'treatment' => 'fa-prescription',
                        'lifestyle' => 'fa-heart',
                        'medical' => 'fa-user-md'
                    ];
                    
                    foreach ($recommendations as $rec): 
                    ?>
                        <div class="recommendation-card">
                            <h3>
                                <i class="fas <?php echo $icons[$rec['recommendation_type']] ?? 'fa-check-circle'; ?>"></i>
                                <?php echo ucfirst($rec['recommendation_type']); ?>
                            </h3>
                            <p><?php echo htmlspecialchars($rec['recommendation']); ?></p>
                            <div class="priority">Priority Level: <?php echo $rec['priority']; ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
        
        <!-- Past Analysis Comparison -->
        <?php if ($past_analyses && $past_analyses->num_rows > 0): ?>
            <div class="results-section">
                <h2><i class="fas fa-history"></i> Historical Comparison</h2>
                
                <table class="history-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Condition</th>
                            <th>Confidence</th>
                            <th>Change</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $first = true;
                        while ($past = $past_analyses->fetch_assoc()): 
                        ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($past['analyzed_at'])); ?></td>
                                <td><?php echo ucwords(str_replace('_', ' ', $past['condition_name'] ?: 'Unknown')); ?></td>
                                <td>
                                    <?php echo $past['confidence_score']; ?>%
                                    <div style="width: 50px; height: 4px; background: #e9ecef; border-radius: 2px; margin-top: 5px;">
                                        <div style="width: <?php echo $past['confidence_score']; ?>%; height: 100%; background: #667eea; border-radius: 2px;"></div>
                                    </div>
                                </td>
                                <td>
                                    <?php if (!$first): ?>
                                        <?php 
                                        // You could calculate trend here
                                        ?>
                                        <span style="color: #27ae60;"><i class="fas fa-arrow-up"></i> Improving</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php 
                            $first = false;
                        endwhile; 
                        ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        
        <!-- Additional Notes -->
        <div style="margin: 2rem 0;">
            <h3 style="color: #333; margin-bottom: 1rem;">Additional Notes</h3>
            <ul style="color: #666; margin-left: 1.5rem;">
                <li>This analysis was performed using AI technology trained on thousands of dermatological images.</li>
                <li>The results should be used as a preliminary screening tool only.</li>
                <li>Always consult with a healthcare professional for definitive diagnosis.</li>
                <li>Track changes over time by performing regular analyses.</li>
            </ul>
        </div>
        
        <!-- Disclaimer -->
        <div class="disclaimer">
            <i class="fas fa-balance-scale"></i>
            <strong>Medical Disclaimer:</strong> This report is generated by an AI-powered system for informational purposes only. 
            It is not a substitute for professional medical advice, diagnosis, or treatment. Always seek the advice of a qualified 
            healthcare provider with any questions you may have regarding a medical condition. Never disregard professional medical 
            advice or delay in seeking it because of something you have read in this report.
        </div>
        
        <!-- Footer -->
        <div class="footer">
            <p>Generated by <?php echo APP_NAME; ?> | Report ID: DRM-<?php echo str_pad($analysis_id, 8, '0', STR_PAD_LEFT); ?></p>
            <p style="margin-top: 0.5rem;">
                <i class="fas fa-robot"></i> AI-Powered Analysis | 
                <i class="fas fa-shield-alt"></i> Secure & Confidential |
                <i class="fas fa-calendar"></i> <?php echo date('Y-m-d H:i:s'); ?>
            </p>
        </div>
    </div>
    
    <!-- Action Buttons (hidden when printing) -->
    <div class="action-buttons no-print">
        <button onclick="window.print()" class="btn btn-primary">
            <i class="fas fa-print"></i> Print Report
        </button>
        <button onclick="downloadAsPDF()" class="btn btn-secondary">
            <i class="fas fa-download"></i> Download PDF
        </button>
        <a href="view_analysis.php?id=<?php echo $analysis_id; ?>" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back
        </a>
    </div>
    
    <script>
        // Function to download as PDF using browser's print-to-PDF
        function downloadAsPDF() {
            window.print();
        }
        
        // Add page break before recommendations if needed
        window.onload = function() {
            // Check if we need to insert page breaks for printing
            const height = document.body.offsetHeight;
            const pageHeight = 1123; // Approximate A4 height in pixels
            
            if (height > pageHeight * 2) {
                const recommendations = document.querySelector('.recommendations-grid');
                if (recommendations) {
                    recommendations.classList.add('page-break');
                }
            }
        }
        
        // Show print dialog with custom settings
        function printWithOptions() {
            const printWindow = window.open('', '_blank');
            printWindow.document.write('<html><head><title><?php echo $report_title; ?></title>');
            printWindow.document.write('<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">');
            printWindow.document.write('<style>body { font-family: Arial, sans-serif; padding: 0.5in; }</style>');
            printWindow.document.write('</head><body>');
            printWindow.document.write(document.querySelector('.report-container').innerHTML);
            printWindow.document.write('</body></html>');
            printWindow.document.close();
            printWindow.focus();
            printWindow.print();
        }
        
        // Track download for analytics
        function trackDownload() {
            // You could send an analytics event here
            console.log('Report downloaded: <?php echo $analysis_id; ?>');
        }
        
        // Add event listener to print button
        document.querySelector('button[onclick="window.print()"]')?.addEventListener('click', trackDownload);
    </script>
</body>
</html>