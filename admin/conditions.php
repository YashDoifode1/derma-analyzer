<?php
$page_title = 'Skin Conditions';
$page_subtitle = 'Manage skin conditions and their descriptions';
require_once 'includes/header.php';

$conn = getDBConnection();

// Handle actions
$message = '';
$error = '';

// Add new condition
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'add') {
        $condition_name = strtolower(str_replace(' ', '_', $_POST['condition_name']));
        $description = $_POST['description'];
        $severity_level = $_POST['severity_level'];
        $requires_dermatologist = isset($_POST['requires_dermatologist']) ? 1 : 0;
        
        $stmt = $conn->prepare("INSERT INTO skin_conditions (condition_name, description, severity_level, requires_dermatologist) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("sssi", $condition_name, $description, $severity_level, $requires_dermatologist);
        
        if ($stmt->execute()) {
            $message = "Condition added successfully";
        } else {
            $error = "Failed to add condition: " . $conn->error;
        }
        $stmt->close();
    }
    
    // Edit condition
    elseif ($_POST['action'] === 'edit' && isset($_POST['id'])) {
        $id = $_POST['id'];
        $condition_name = strtolower(str_replace(' ', '_', $_POST['condition_name']));
        $description = $_POST['description'];
        $severity_level = $_POST['severity_level'];
        $requires_dermatologist = isset($_POST['requires_dermatologist']) ? 1 : 0;
        
        $stmt = $conn->prepare("UPDATE skin_conditions SET condition_name = ?, description = ?, severity_level = ?, requires_dermatologist = ? WHERE id = ?");
        $stmt->bind_param("sssii", $condition_name, $description, $severity_level, $requires_dermatologist, $id);
        
        if ($stmt->execute()) {
            $message = "Condition updated successfully";
        } else {
            $error = "Failed to update condition";
        }
        $stmt->close();
    }
}

// Delete condition
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = $_GET['delete'];
    
    // Check if condition is in use
    $check = $conn->prepare("SELECT COUNT(*) as count FROM analysis_history WHERE condition_id = ?");
    $check->bind_param("i", $delete_id);
    $check->execute();
    $in_use = $check->get_result()->fetch_assoc()['count'] > 0;
    $check->close();
    
    if ($in_use) {
        $error = "Cannot delete condition that has been used in analyses";
    } else {
        $stmt = $conn->prepare("DELETE FROM skin_conditions WHERE id = ?");
        $stmt->bind_param("i", $delete_id);
        if ($stmt->execute()) {
            $message = "Condition deleted successfully";
        } else {
            $error = "Failed to delete condition";
        }
        $stmt->close();
    }
}

// Get statistics
$stats = [];
$result = $conn->query("SELECT COUNT(*) as total FROM skin_conditions");
$stats['total'] = $result->fetch_assoc()['total'];

$result = $conn->query("SELECT severity_level, COUNT(*) as count FROM skin_conditions GROUP BY severity_level");
while ($row = $result->fetch_assoc()) {
    $stats[$row['severity_level']] = $row['count'];
}

// Get all conditions
$conditions = $conn->query("SELECT * FROM skin_conditions ORDER BY 
    CASE severity_level 
        WHEN 'emergency' THEN 1 
        WHEN 'severe' THEN 2 
        WHEN 'moderate' THEN 3 
        WHEN 'mild' THEN 4 
        ELSE 5 
    END, condition_name");

$conn->close();
?>

<style>
    .conditions-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
        gap: 1.5rem;
        margin-top: 2rem;
    }
    
    .condition-card {
        background: white;
        border-radius: 10px;
        padding: 1.5rem;
        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        position: relative;
        border-left: 5px solid;
        transition: transform 0.3s, box-shadow 0.3s;
    }
    
    .condition-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 8px 15px rgba(0,0,0,0.15);
    }
    
    .condition-card.severity-emergency { border-left-color: #c0392b; }
    .condition-card.severity-severe { border-left-color: #e67e22; }
    .condition-card.severity-moderate { border-left-color: #f39c12; }
    .condition-card.severity-mild { border-left-color: #27ae60; }
    
    .condition-header {
        display: flex;
        justify-content: space-between;
        align-items: start;
        margin-bottom: 1rem;
    }
    
    .condition-name {
        font-size: 1.2rem;
        font-weight: 600;
        color: #333;
    }
    
    .severity-badge {
        padding: 0.25rem 0.75rem;
        border-radius: 50px;
        font-size: 0.8rem;
        font-weight: 600;
        color: white;
    }
    
    .condition-description {
        color: #666;
        font-size: 0.95rem;
        margin-bottom: 1rem;
        line-height: 1.6;
    }
    
    .condition-meta {
        display: flex;
        gap: 1rem;
        margin-bottom: 1rem;
        font-size: 0.9rem;
        color: #666;
    }
    
    .condition-meta i {
        color: #667eea;
        width: 20px;
    }
    
    .condition-actions {
        display: flex;
        gap: 0.5rem;
        margin-top: 1rem;
        padding-top: 1rem;
        border-top: 1px solid #e9ecef;
        justify-content: flex-end;
    }
    
    .filter-tabs {
        display: flex;
        gap: 0.5rem;
        margin-bottom: 2rem;
        flex-wrap: wrap;
    }
    
    .filter-tab {
        padding: 0.5rem 1.5rem;
        border: 2px solid #e9ecef;
        border-radius: 50px;
        cursor: pointer;
        transition: all 0.3s;
        font-weight: 500;
    }
    
    .filter-tab:hover,
    .filter-tab.active {
        background: #667eea;
        color: white;
        border-color: #667eea;
    }
</style>

<?php if ($message): ?>
    <div class="alert alert-success"><?php echo $message; ?></div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger"><?php echo $error; ?></div>
<?php endif; ?>

<!-- Statistics Cards -->
<div class="stats-cards">
    <div class="stat-card">
        <div class="stat-info">
            <h3>Total Conditions</h3>
            <div class="number"><?php echo $stats['total']; ?></div>
        </div>
        <div class="stat-icon">
            <i class="fas fa-disease"></i>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-info">
            <h3>Emergency</h3>
            <div class="number"><?php echo $stats['emergency'] ?? 0; ?></div>
        </div>
        <div class="stat-icon" style="background: #c0392b;">
            <i class="fas fa-exclamation-triangle"></i>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-info">
            <h3>Severe</h3>
            <div class="number"><?php echo $stats['severe'] ?? 0; ?></div>
        </div>
        <div class="stat-icon" style="background: #e67e22;">
            <i class="fas fa-exclamation-circle"></i>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-info">
            <h3>Moderate</h3>
            <div class="number"><?php echo $stats['moderate'] ?? 0; ?></div>
        </div>
        <div class="stat-icon" style="background: #f39c12;">
            <i class="fas fa-info-circle"></i>
        </div>
    </div>
</div>

<!-- Filter Tabs -->
<div class="filter-tabs">
    <span class="filter-tab active" onclick="filterConditions('all')">All</span>
    <span class="filter-tab" onclick="filterConditions('emergency')">Emergency</span>
    <span class="filter-tab" onclick="filterConditions('severe')">Severe</span>
    <span class="filter-tab" onclick="filterConditions('moderate')">Moderate</span>
    <span class="filter-tab" onclick="filterConditions('mild')">Mild</span>
</div>

<!-- Conditions Grid -->
<div class="conditions-grid" id="conditionsGrid">
    <?php while ($condition = $conditions->fetch_assoc()): ?>
        <div class="condition-card severity-<?php echo $condition['severity_level']; ?>" data-severity="<?php echo $condition['severity_level']; ?>">
            <div class="condition-header">
                <span class="condition-name">
                    <?php echo ucwords(str_replace('_', ' ', $condition['condition_name'])); ?>
                </span>
                <span class="severity-badge" style="background: <?php
                    switch($condition['severity_level']) {
                        case 'emergency': echo '#c0392b'; break;
                        case 'severe': echo '#e67e22'; break;
                        case 'moderate': echo '#f39c12'; break;
                        default: echo '#27ae60';
                    }
                ?>">
                    <?php echo ucfirst($condition['severity_level']); ?>
                </span>
            </div>
            
            <div class="condition-description">
                <?php echo nl2br(htmlspecialchars($condition['description'])); ?>
            </div>
            
            <div class="condition-meta">
                <span>
                    <i class="fas fa-exclamation-triangle"></i>
                    Requires Dermatologist: <?php echo $condition['requires_dermatologist'] ? 'Yes' : 'No'; ?>
                </span>
            </div>
            
            <div class="condition-actions">
                <a href="#" onclick="openEditModal(<?php echo $condition['id']; ?>, '<?php echo addslashes(ucwords(str_replace('_', ' ', $condition['condition_name']))); ?>', '<?php echo addslashes($condition['description']); ?>', '<?php echo $condition['severity_level']; ?>', <?php echo $condition['requires_dermatologist']; ?>)" class="action-btn btn-edit">
                    <i class="fas fa-edit"></i> Edit
                </a>
                <a href="recommendations.php?condition=<?php echo $condition['id']; ?>" class="action-btn btn-view">
                    <i class="fas fa-prescription"></i> Recommendations
                </a>
                <a href="#" onclick="confirmAction('Delete this condition?', '?delete=<?php echo $condition['id']; ?>')" class="action-btn btn-delete">
                    <i class="fas fa-trash"></i> Delete
                </a>
            </div>
        </div>
    <?php endwhile; ?>
</div>

<!-- Add Button -->
<button class="add-button" onclick="openAddModal()">
    <i class="fas fa-plus"></i>
</button>

<!-- Add/Edit Modal -->
<div id="conditionModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="modalTitle">Add New Condition</h2>
            <span class="close" onclick="closeModal()">&times;</span>
        </div>
        
        <form method="POST" id="conditionForm">
            <input type="hidden" name="action" id="formAction" value="add">
            <input type="hidden" name="id" id="conditionId" value="">
            
            <div class="form-group">
                <label>Condition Name</label>
                <input type="text" name="condition_name" id="conditionName" class="form-control" required 
                       placeholder="e.g., Acne, Eczema, Melanoma">
            </div>
            
            <div class="form-group">
                <label>Description</label>
                <textarea name="description" id="conditionDescription" class="form-control" rows="4" required 
                          placeholder="Describe the condition, its symptoms, and characteristics"></textarea>
            </div>
            
            <div class="form-group">
                <label>Severity Level</label>
                <select name="severity_level" id="severityLevel" class="form-control" required>
                    <option value="mild">Mild</option>
                    <option value="moderate">Moderate</option>
                    <option value="severe">Severe</option>
                    <option value="emergency">Emergency</option>
                </select>
            </div>
            
            <div class="form-group">
                <label>
                    <input type="checkbox" name="requires_dermatologist" id="requiresDermatologist" value="1">
                    Requires Dermatologist Consultation
                </label>
                <small style="color: #999; display: block; margin-top: 5px;">
                    Check this if patients with this condition should always consult a dermatologist
                </small>
            </div>
            
            <div style="display: flex; gap: 1rem; justify-content: flex-end;">
                <button type="button" class="btn btn-secondary" onclick="closeModal()">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Condition</button>
            </div>
        </form>
    </div>
</div>

<script>
function filterConditions(severity) {
    const cards = document.querySelectorAll('.condition-card');
    const tabs = document.querySelectorAll('.filter-tab');
    
    tabs.forEach(tab => {
        tab.classList.remove('active');
        if (tab.textContent.toLowerCase() === severity || (severity === 'all' && tab.textContent === 'All')) {
            tab.classList.add('active');
        }
    });
    
    cards.forEach(card => {
        if (severity === 'all' || card.dataset.severity === severity) {
            card.style.display = 'block';
        } else {
            card.style.display = 'none';
        }
    });
}

function openAddModal() {
    document.getElementById('modalTitle').textContent = 'Add New Condition';
    document.getElementById('formAction').value = 'add';
    document.getElementById('conditionId').value = '';
    document.getElementById('conditionName').value = '';
    document.getElementById('conditionDescription').value = '';
    document.getElementById('severityLevel').value = 'mild';
    document.getElementById('requiresDermatologist').checked = false;
    document.getElementById('conditionModal').style.display = 'block';
}

function openEditModal(id, name, description, severity, requiresDerm) {
    document.getElementById('modalTitle').textContent = 'Edit Condition';
    document.getElementById('formAction').value = 'edit';
    document.getElementById('conditionId').value = id;
    document.getElementById('conditionName').value = name;
    document.getElementById('conditionDescription').value = description;
    document.getElementById('severityLevel').value = severity;
    document.getElementById('requiresDermatologist').checked = requiresDerm == 1;
    document.getElementById('conditionModal').style.display = 'block';
}

function closeModal() {
    document.getElementById('conditionModal').style.display = 'none';
}

// Search functionality
document.addEventListener('keyup', function(e) {
    if (e.ctrlKey && e.key === 'f') {
        e.preventDefault();
        const search = prompt('Search conditions:');
        if (search) {
            const cards = document.querySelectorAll('.condition-card');
            cards.forEach(card => {
                if (card.textContent.toLowerCase().includes(search.toLowerCase())) {
                    card.style.display = 'block';
                    card.style.animation = 'highlight 1s';
                    setTimeout(() => {
                        card.style.animation = '';
                    }, 1000);
                } else {
                    card.style.display = 'none';
                }
            });
        }
    }
});

// Add highlight animation
const style = document.createElement('style');
style.textContent = `
    @keyframes highlight {
        0% { background: #fff3cd; }
        100% { background: white; }
    }
`;
document.head.appendChild(style);
</script>

<?php require_once 'includes/footer.php'; ?>