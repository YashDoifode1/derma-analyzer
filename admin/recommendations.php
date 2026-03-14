<?php
$page_title = 'Skincare Recommendations';
$page_subtitle = 'Manage condition-specific skincare advice';
require_once 'includes/header.php';

$conn = getDBConnection();

$condition_id = isset($_GET['condition']) ? intval($_GET['condition']) : 0;

// Get condition details if specified
$condition = null;
if ($condition_id) {
    $stmt = $conn->prepare("SELECT * FROM skin_conditions WHERE id = ?");
    $stmt->bind_param("i", $condition_id);
    $stmt->execute();
    $condition = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Handle actions
$message = '';
$error = '';

// Add recommendation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'add') {
        $cond_id = $_POST['condition_id'];
        $rec_type = $_POST['recommendation_type'];
        $recommendation = $_POST['recommendation'];
        $priority = $_POST['priority'];
        
        $stmt = $conn->prepare("INSERT INTO skincare_recommendations (condition_id, recommendation_type, recommendation, priority) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("issi", $cond_id, $rec_type, $recommendation, $priority);
        
        if ($stmt->execute()) {
            $message = "Recommendation added successfully";
        } else {
            $error = "Failed to add recommendation";
        }
        $stmt->close();
    }
    
    // Edit recommendation
    elseif ($_POST['action'] === 'edit' && isset($_POST['id'])) {
        $id = $_POST['id'];
        $rec_type = $_POST['recommendation_type'];
        $recommendation = $_POST['recommendation'];
        $priority = $_POST['priority'];
        
        $stmt = $conn->prepare("UPDATE skincare_recommendations SET recommendation_type = ?, recommendation = ?, priority = ? WHERE id = ?");
        $stmt->bind_param("ssii", $rec_type, $recommendation, $priority, $id);
        
        if ($stmt->execute()) {
            $message = "Recommendation updated successfully";
        } else {
            $error = "Failed to update recommendation";
        }
        $stmt->close();
    }
}

// Delete recommendation
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = $_GET['delete'];
    
    $stmt = $conn->prepare("DELETE FROM skincare_recommendations WHERE id = ?");
    $stmt->bind_param("i", $delete_id);
    if ($stmt->execute()) {
        $message = "Recommendation deleted successfully";
    } else {
        $error = "Failed to delete recommendation";
    }
    $stmt->close();
}

// Get all conditions for dropdown
$conditions = $conn->query("SELECT id, condition_name FROM skin_conditions ORDER BY condition_name");

// Get statistics
$stats = [];
$result = $conn->query("SELECT COUNT(*) as total FROM skincare_recommendations");
$stats['total'] = $result->fetch_assoc()['total'];

$result = $conn->query("SELECT recommendation_type, COUNT(*) as count FROM skincare_recommendations GROUP BY recommendation_type");
while ($row = $result->fetch_assoc()) {
    $stats[$row['recommendation_type']] = $row['count'];
}

// Get recommendations for selected condition
$recommendations = null;
if ($condition_id) {
    $stmt = $conn->prepare("
        SELECT r.*, c.condition_name 
        FROM skincare_recommendations r 
        JOIN skin_conditions c ON r.condition_id = c.id 
        WHERE r.condition_id = ? 
        ORDER BY r.priority ASC
    ");
    $stmt->bind_param("i", $condition_id);
    $stmt->execute();
    $recommendations = $stmt->get_result();
    $stmt->close();
}

// Get all recommendations if no condition selected
$all_recommendations = null;
if (!$condition_id) {
    $all_recommendations = $conn->query("
        SELECT r.*, c.condition_name, c.severity_level
        FROM skincare_recommendations r 
        JOIN skin_conditions c ON r.condition_id = c.id 
        ORDER BY c.condition_name, r.priority ASC
        LIMIT 50
    ");
}

$conn->close();
?>

<style>
    .recommendation-container {
        background: white;
        border-radius: 10px;
        padding: 2rem;
        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
    }
    
    .condition-selector {
        margin-bottom: 2rem;
        padding: 1.5rem;
        background: #f8f9fa;
        border-radius: 8px;
        border-left: 4px solid #667eea;
    }
    
    .recommendation-list {
        margin-top: 2rem;
    }
    
    .recommendation-item {
        background: #f8f9fa;
        border-radius: 8px;
        padding: 1.5rem;
        margin-bottom: 1rem;
        border-left: 4px solid #667eea;
        transition: transform 0.3s;
    }
    
    .recommendation-item:hover {
        transform: translateX(5px);
    }
    
    .rec-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 1rem;
        flex-wrap: wrap;
        gap: 1rem;
    }
    
    .rec-type-badge {
        padding: 0.25rem 0.75rem;
        border-radius: 50px;
        font-size: 0.85rem;
        font-weight: 600;
        color: white;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    
    .rec-type-cleanse { background: #3498db; }
    .rec-type-moisturize { background: #27ae60; }
    .rec-type-treatment { background: #e74c3c; }
    .rec-type-lifestyle { background: #f39c12; }
    .rec-type-medical { background: #9b59b6; }
    
    .rec-priority {
        padding: 0.25rem 0.75rem;
        background: #e9ecef;
        border-radius: 50px;
        font-size: 0.85rem;
        color: #495057;
    }
    
    .rec-content {
        color: #333;
        margin-bottom: 1rem;
        line-height: 1.6;
        font-size: 1rem;
    }
    
    .rec-meta {
        display: flex;
        gap: 1rem;
        margin-bottom: 1rem;
        font-size: 0.9rem;
        color: #666;
    }
    
    .rec-actions {
        display: flex;
        gap: 0.5rem;
        justify-content: flex-end;
        padding-top: 1rem;
        border-top: 1px solid #e9ecef;
    }
    
    .icon-types {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(100px, 1fr));
        gap: 1rem;
        margin-bottom: 1.5rem;
    }
    
    .type-option {
        text-align: center;
        padding: 1rem;
        border: 2px solid #e9ecef;
        border-radius: 8px;
        cursor: pointer;
        transition: all 0.3s;
    }
    
    .type-option:hover {
        border-color: #667eea;
        background: #f0f3ff;
    }
    
    .type-option.selected {
        border-color: #667eea;
        background: #f0f3ff;
        box-shadow: 0 4px 10px rgba(102, 126, 234, 0.2);
    }
    
    .type-option i {
        font-size: 2rem;
        color: #667eea;
        margin-bottom: 0.5rem;
    }
    
    .type-option span {
        display: block;
        font-size: 0.9rem;
        color: #495057;
    }
    
    .quick-stats {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
        gap: 1rem;
        margin-bottom: 2rem;
    }
    
    .quick-stat {
        background: white;
        padding: 1rem;
        border-radius: 8px;
        text-align: center;
        box-shadow: 0 2px 4px rgba(0,0,0,0.05);
    }
    
    .quick-stat .number {
        font-size: 1.5rem;
        font-weight: 700;
        color: #667eea;
    }
    
    .quick-stat .label {
        font-size: 0.85rem;
        color: #666;
    }
</style>

<?php if ($message): ?>
    <div class="alert alert-success"><?php echo $message; ?></div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger"><?php echo $error; ?></div>
<?php endif; ?>

<!-- Quick Statistics -->
<div class="quick-stats">
    <div class="quick-stat">
        <div class="number"><?php echo $stats['total']; ?></div>
        <div class="label">Total Recommendations</div>
    </div>
    <div class="quick-stat">
        <div class="number"><?php echo $stats['cleanser'] ?? 0; ?></div>
        <div class="label">Cleansers</div>
    </div>
    <div class="quick-stat">
        <div class="number"><?php echo $stats['moisturizer'] ?? 0; ?></div>
        <div class="label">Moisturizers</div>
    </div>
    <div class="quick-stat">
        <div class="number"><?php echo $stats['treatment'] ?? 0; ?></div>
        <div class="label">Treatments</div>
    </div>
</div>

<div class="recommendation-container">
    <!-- Condition Selector -->
    <div class="condition-selector">
        <form method="GET" style="display: flex; gap: 1rem; align-items: flex-end; flex-wrap: wrap;">
            <div style="flex: 2; min-width: 250px;">
                <label style="display: block; margin-bottom: 0.5rem; font-weight: 600; color: #495057;">
                    <i class="fas fa-filter"></i> Select Condition:
                </label>
                <select name="condition" class="form-control" onchange="this.form.submit()">
                    <option value="">-- View All Recommendations --</option>
                    <?php while ($cond = $conditions->fetch_assoc()): ?>
                        <option value="<?php echo $cond['id']; ?>" <?php echo $condition_id == $cond['id'] ? 'selected' : ''; ?>>
                            <?php echo ucwords(str_replace('_', ' ', $cond['condition_name'])); ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>
            <?php if ($condition_id): ?>
                <a href="?condition=<?php echo $condition_id; ?>&add=1" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Add Recommendation
                </a>
            <?php endif; ?>
            <?php if ($condition_id): ?>
                <a href="recommendations.php" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Clear Filter
                </a>
            <?php endif; ?>
        </form>
    </div>
    
    <?php if ($condition_id && $condition): ?>
        <div style="margin-bottom: 2rem;">
            <h2 style="display: flex; align-items: center; gap: 1rem; flex-wrap: wrap;">
                <span>Recommendations for: 
                    <span style="color: #667eea;"><?php echo ucwords(str_replace('_', ' ', $condition['condition_name'])); ?></span>
                </span>
                <span class="status-badge" style="background: <?php
                    switch($condition['severity_level']) {
                        case 'emergency': echo '#c0392b'; break;
                        case 'severe': echo '#e67e22'; break;
                        case 'moderate': echo '#f39c12'; break;
                        default: echo '#27ae60';
                    }
                ?>; color: white;">
                    <?php echo ucfirst($condition['severity_level']); ?>
                </span>
            </h2>
        </div>
    <?php endif; ?>
    
    <!-- Recommendations List -->
    <div class="recommendation-list">
        <?php if ($condition_id): ?>
            <!-- Show recommendations for specific condition -->
            <?php if ($recommendations && $recommendations->num_rows > 0): ?>
                <?php while ($rec = $recommendations->fetch_assoc()): ?>
                    <div class="recommendation-item">
                        <div class="rec-header">
                            <span class="rec-type-badge rec-type-<?php echo $rec['recommendation_type']; ?>">
                                <i class="fas <?php
                                    switch($rec['recommendation_type']) {
                                        case 'cleanser': echo 'fa-soap'; break;
                                        case 'moisturizer': echo 'fa-cream'; break;
                                        case 'treatment': echo 'fa-prescription'; break;
                                        case 'lifestyle': echo 'fa-heart'; break;
                                        case 'medical': echo 'fa-user-md'; break;
                                        default: echo 'fa-check';
                                    }
                                ?>"></i>
                                <?php echo ucfirst($rec['recommendation_type']); ?>
                            </span>
                            <span class="rec-priority">Priority: <?php echo $rec['priority']; ?></span>
                        </div>
                        <div class="rec-content">
                            <?php echo nl2br(htmlspecialchars($rec['recommendation'])); ?>
                        </div>
                        <div class="rec-actions">
                            <a href="#" onclick="openEditModal(<?php echo $rec['id']; ?>, '<?php echo $rec['recommendation_type']; ?>', '<?php echo addslashes($rec['recommendation']); ?>', <?php echo $rec['priority']; ?>)" class="action-btn btn-edit">
                                <i class="fas fa-edit"></i> Edit
                            </a>
                            <a href="#" onclick="confirmAction('Delete this recommendation?', '?condition=<?php echo $condition_id; ?>&delete=<?php echo $rec['id']; ?>')" class="action-btn btn-delete">
                                <i class="fas fa-trash"></i> Delete
                            </a>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div style="text-align: center; padding: 3rem; background: #f8f9fa; border-radius: 8px;">
                    <i class="fas fa-prescription" style="font-size: 3rem; color: #bdc3c7; margin-bottom: 1rem;"></i>
                    <h3 style="color: #7f8c8d; margin-bottom: 1rem;">No Recommendations Yet</h3>
                    <p style="color: #95a5a6; margin-bottom: 2rem;">
                        Add skincare recommendations for this condition to help users with their skincare routine.
                    </p>
                    <a href="?condition=<?php echo $condition_id; ?>&add=1" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Add First Recommendation
                    </a>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <!-- Show all recommendations -->
            <?php if ($all_recommendations && $all_recommendations->num_rows > 0): ?>
                <?php 
                $current_condition = '';
                while ($rec = $all_recommendations->fetch_assoc()): 
                    if ($current_condition != $rec['condition_name']):
                        $current_condition = $rec['condition_name'];
                ?>
                        <h3 style="margin: 2rem 0 1rem; color: #333; border-bottom: 2px solid #667eea; padding-bottom: 0.5rem;">
                            <?php echo ucwords(str_replace('_', ' ', $rec['condition_name'])); ?>
                        </h3>
                <?php endif; ?>
                    <div class="recommendation-item">
                        <div class="rec-header">
                            <span class="rec-type-badge rec-type-<?php echo $rec['recommendation_type']; ?>">
                                <i class="fas <?php
                                    switch($rec['recommendation_type']) {
                                        case 'cleanser': echo 'fa-soap'; break;
                                        case 'moisturizer': echo 'fa-cream'; break;
                                        case 'treatment': echo 'fa-prescription'; break;
                                        case 'lifestyle': echo 'fa-heart'; break;
                                        case 'medical': echo 'fa-user-md'; break;
                                        default: echo 'fa-check';
                                    }
                                ?>"></i>
                                <?php echo ucfirst($rec['recommendation_type']); ?>
                            </span>
                            <span class="rec-priority">Priority: <?php echo $rec['priority']; ?></span>
                        </div>
                        <div class="rec-content">
                            <?php echo nl2br(htmlspecialchars($rec['recommendation'])); ?>
                        </div>
                        <div class="rec-actions">
                            <a href="?condition=<?php echo $rec['condition_id']; ?>" class="action-btn btn-view">
                                <i class="fas fa-eye"></i> View Condition
                            </a>
                            <a href="#" onclick="openEditModal(<?php echo $rec['id']; ?>, '<?php echo $rec['recommendation_type']; ?>', '<?php echo addslashes($rec['recommendation']); ?>', <?php echo $rec['priority']; ?>)" class="action-btn btn-edit">
                                <i class="fas fa-edit"></i> Edit
                            </a>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div style="text-align: center; padding: 3rem;">
                    <i class="fas fa-prescription-bottle" style="font-size: 3rem; color: #bdc3c7; margin-bottom: 1rem;"></i>
                    <h3 style="color: #7f8c8d;">No Recommendations Found</h3>
                    <p style="color: #95a5a6;">Select a condition to add skincare recommendations.</p>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Add/Edit Modal -->
<div id="recModal" class="modal" style="display: none;">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="modalTitle">Add Recommendation</h2>
            <span class="close" onclick="closeModal()">&times;</span>
        </div>
        
        <form method="POST" id="recForm">
            <input type="hidden" name="action" id="formAction" value="add">
            <input type="hidden" name="id" id="recId" value="">
            <input type="hidden" name="condition_id" value="<?php echo $condition_id; ?>">
            
            <div class="form-group">
                <label>Recommendation Type</label>
                <div class="icon-types" id="typeSelector">
                    <div class="type-option" data-type="cleanser" onclick="selectType('cleanser')">
                        <i class="fas fa-soap"></i>
                        <span>Cleanser</span>
                    </div>
                    <div class="type-option" data-type="moisturizer" onclick="selectType('moisturizer')">
                        <i class="fas fa-cream"></i>
                        <span>Moisturizer</span>
                    </div>
                    <div class="type-option" data-type="treatment" onclick="selectType('treatment')">
                        <i class="fas fa-prescription"></i>
                        <span>Treatment</span>
                    </div>
                    <div class="type-option" data-type="lifestyle" onclick="selectType('lifestyle')">
                        <i class="fas fa-heart"></i>
                        <span>Lifestyle</span>
                    </div>
                    <div class="type-option" data-type="medical" onclick="selectType('medical')">
                        <i class="fas fa-user-md"></i>
                        <span>Medical</span>
                    </div>
                </div>
                <input type="hidden" name="recommendation_type" id="selectedType" value="cleanser" required>
            </div>
            
            <div class="form-group">
                <label>Recommendation Text</label>
                <textarea name="recommendation" id="recText" class="form-control" rows="4" required 
                          placeholder="Enter detailed skincare recommendation..."></textarea>
                <small style="color: #999;">Be specific and actionable. Include product types, ingredients, or routines.</small>
            </div>
            
            <div class="form-group">
                <label>Priority (1-10)</label>
                <input type="number" name="priority" id="recPriority" class="form-control" min="1" max="10" value="1" required>
                <small style="color: #999;">1 = Highest priority, 10 = Lowest priority</small>
            </div>
            
            <div style="display: flex; gap: 1rem; justify-content: flex-end;">
                <button type="button" class="btn btn-secondary" onclick="closeModal()">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Recommendation</button>
            </div>
        </form>
    </div>
</div>

<!-- Add Button (only shown when condition is selected) -->
<?php if ($condition_id): ?>
    <button class="add-button" onclick="openAddModal()">
        <i class="fas fa-plus"></i>
    </button>
<?php endif; ?>

<script>
function selectType(type) {
    document.querySelectorAll('.type-option').forEach(opt => opt.classList.remove('selected'));
    document.querySelector(`.type-option[data-type="${type}"]`).classList.add('selected');
    document.getElementById('selectedType').value = type;
}

function openAddModal() {
    document.getElementById('modalTitle').textContent = 'Add Recommendation';
    document.getElementById('formAction').value = 'add';
    document.getElementById('recId').value = '';
    document.getElementById('recText').value = '';
    document.getElementById('recPriority').value = '1';
    selectType('cleanser');
    document.getElementById('recModal').style.display = 'block';
}

function openEditModal(id, type, text, priority) {
    document.getElementById('modalTitle').textContent = 'Edit Recommendation';
    document.getElementById('formAction').value = 'edit';
    document.getElementById('recId').value = id;
    document.getElementById('recText').value = text;
    document.getElementById('recPriority').value = priority;
    selectType(type);
    document.getElementById('recModal').style.display = 'block';
}

function closeModal() {
    document.getElementById('recModal').style.display = 'none';
}

// Show modal if add parameter is present
<?php if (isset($_GET['add'])): ?>
    document.addEventListener('DOMContentLoaded', function() {
        openAddModal();
    });
<?php endif; ?>

// Search functionality
function searchRecommendations() {
    const search = prompt('Search recommendations:');
    if (search) {
        const items = document.querySelectorAll('.recommendation-item');
        items.forEach(item => {
            if (item.textContent.toLowerCase().includes(search.toLowerCase())) {
                item.style.display = 'block';
                item.style.animation = 'highlight 1s';
                setTimeout(() => {
                    item.style.animation = '';
                }, 1000);
            } else {
                item.style.display = 'none';
            }
        });
    }
}

// Keyboard shortcut for search
document.addEventListener('keydown', function(e) {
    if (e.ctrlKey && e.key === 'f') {
        e.preventDefault();
        searchRecommendations();
    }
});
</script>

<?php require_once 'includes/footer.php'; ?>