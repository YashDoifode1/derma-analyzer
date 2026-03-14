<?php
$page_title = 'User Management';
$page_subtitle = 'Create, read, update and delete users';
require_once 'includes/header.php';

$conn = getDBConnection();
$message = '';
$error = '';

// ============================================
// HANDLE ALL CRUD OPERATIONS
// ============================================

// CREATE - Add new user
if (isset($_POST['action']) && $_POST['action'] === 'create') {
    $username = $conn->real_escape_string($_POST['username']);
    $email = $conn->real_escape_string($_POST['email']);
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $full_name = $conn->real_escape_string($_POST['full_name'] ?? '');
    $age = intval($_POST['age'] ?? 0);
    $skin_type = $conn->real_escape_string($_POST['skin_type'] ?? '');
    $is_admin = isset($_POST['is_admin']) ? 1 : 0;
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    // Check if username or email exists
    $check = $conn->query("SELECT id FROM users WHERE username = '$username' OR email = '$email'");
    if ($check->num_rows > 0) {
        $error = "Username or email already exists";
    } else {
        $sql = "INSERT INTO users (username, email, password, full_name, age, skin_type, is_admin, is_active) 
                VALUES ('$username', '$email', '$password', '$full_name', $age, '$skin_type', $is_admin, $is_active)";
        if ($conn->query($sql)) {
            $message = "User created successfully";
        } else {
            $error = "Error creating user: " . $conn->error;
        }
    }
}

// READ - Get single user for editing
$edit_user = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $id = intval($_GET['edit']);
    $result = $conn->query("SELECT * FROM users WHERE id = $id");
    $edit_user = $result->fetch_assoc();
}

// UPDATE - Modify existing user
if (isset($_POST['action']) && $_POST['action'] === 'update') {
    $id = intval($_POST['id']);
    $username = $conn->real_escape_string($_POST['username']);
    $email = $conn->real_escape_string($_POST['email']);
    $full_name = $conn->real_escape_string($_POST['full_name'] ?? '');
    $age = intval($_POST['age'] ?? 0);
    $skin_type = $conn->real_escape_string($_POST['skin_type'] ?? '');
    $is_admin = isset($_POST['is_admin']) ? 1 : 0;
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    // Check if username/email exists for other users
    $check = $conn->query("SELECT id FROM users WHERE (username = '$username' OR email = '$email') AND id != $id");
    if ($check->num_rows > 0) {
        $error = "Username or email already used by another user";
    } else {
        $sql = "UPDATE users SET 
                username = '$username',
                email = '$email',
                full_name = '$full_name',
                age = $age,
                skin_type = '$skin_type',
                is_admin = $is_admin,
                is_active = $is_active
                WHERE id = $id";
        
        // Update password if provided
        if (!empty($_POST['password'])) {
            $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
            $sql = "UPDATE users SET 
                    username = '$username',
                    email = '$email',
                    password = '$password',
                    full_name = '$full_name',
                    age = $age,
                    skin_type = '$skin_type',
                    is_admin = $is_admin,
                    is_active = $is_active
                    WHERE id = $id";
        }
        
        if ($conn->query($sql)) {
            $message = "User updated successfully";
            // Clear edit mode
            $edit_user = null;
        } else {
            $error = "Error updating user: " . $conn->error;
        }
    }
}

// DELETE - Remove user
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = intval($_GET['delete']);
    
    // Don't allow self-deletion
    if ($id == $_SESSION['user_id']) {
        $error = "Cannot delete your own account";
    } else {
        // Optional: Delete user's analyses first
        if (isset($_GET['delete_analyses']) && $_GET['delete_analyses'] == 1) {
            $conn->query("DELETE FROM analysis_history WHERE user_id = $id");
        }
        
        if ($conn->query("DELETE FROM users WHERE id = $id")) {
            $message = "User deleted successfully";
        } else {
            $error = "Error deleting user: " . $conn->error;
        }
    }
}

// TOGGLE STATUS - Quick activate/deactivate
if (isset($_GET['toggle']) && is_numeric($_GET['toggle'])) {
    $id = intval($_GET['toggle']);
    $conn->query("UPDATE users SET is_active = NOT is_active WHERE id = $id");
    $message = "User status toggled";
}

// TOGGLE ADMIN - Quick admin status change
if (isset($_GET['toggle_admin']) && is_numeric($_GET['toggle_admin'])) {
    $id = intval($_GET['toggle_admin']);
    if ($id != $_SESSION['user_id']) {
        $conn->query("UPDATE users SET is_admin = NOT is_admin WHERE id = $id");
        $message = "Admin status toggled";
    } else {
        $error = "Cannot modify your own admin status";
    }
}

// BULK ACTIONS
if (isset($_POST['bulk_action']) && isset($_POST['user_ids'])) {
    $ids = implode(',', array_map('intval', $_POST['user_ids']));
    
    switch ($_POST['bulk_action']) {
        case 'activate':
            $conn->query("UPDATE users SET is_active = 1 WHERE id IN ($ids)");
            $message = "Selected users activated";
            break;
        case 'deactivate':
            $conn->query("UPDATE users SET is_active = 0 WHERE id IN ($ids) AND id != " . $_SESSION['user_id']);
            $message = "Selected users deactivated";
            break;
        case 'delete':
            $conn->query("DELETE FROM users WHERE id IN ($ids) AND id != " . $_SESSION['user_id']);
            $message = "Selected users deleted";
            break;
    }
}

// ============================================
// GET DATA FOR DISPLAY
// ============================================

// Pagination
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;

// Search
$search = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';
$where = "";
if ($search) {
    $where = "WHERE username LIKE '%$search%' OR email LIKE '%$search%' OR full_name LIKE '%$search%'";
}

// Get total count
$count_result = $conn->query("SELECT COUNT(*) as total FROM users $where");
$total = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total / $per_page);

// Get users for display
$users = $conn->query("
    SELECT u.*, 
           (SELECT COUNT(*) FROM analysis_history WHERE user_id = u.id) as analysis_count 
    FROM users u 
    $where 
    ORDER BY u.created_at DESC 
    LIMIT $offset, $per_page
");

// Get statistics
$stats = [];
$stats['total'] = $conn->query("SELECT COUNT(*) as c FROM users")->fetch_assoc()['c'];
$stats['active'] = $conn->query("SELECT COUNT(*) as c FROM users WHERE is_active = 1")->fetch_assoc()['c'];
$stats['admins'] = $conn->query("SELECT COUNT(*) as c FROM users WHERE is_admin = 1")->fetch_assoc()['c'];
$stats['today'] = $conn->query("SELECT COUNT(*) as c FROM users WHERE DATE(created_at) = CURDATE()")->fetch_assoc()['c'];

$conn->close();
?>

<!-- Stats Cards -->
<div class="stats-cards">
    <div class="stat-card">
        <div class="stat-info">
            <h3>Total Users</h3>
            <div class="number"><?php echo $stats['total']; ?></div>
        </div>
        <div class="stat-icon"><i class="fas fa-users"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <h3>Active</h3>
            <div class="number"><?php echo $stats['active']; ?></div>
        </div>
        <div class="stat-icon" style="background:#27ae60;"><i class="fas fa-user-check"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <h3>Admins</h3>
            <div class="number"><?php echo $stats['admins']; ?></div>
        </div>
        <div class="stat-icon" style="background:#f39c12;"><i class="fas fa-user-shield"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <h3>New Today</h3>
            <div class="number"><?php echo $stats['today']; ?></div>
        </div>
        <div class="stat-icon" style="background:#3498db;"><i class="fas fa-user-plus"></i></div>
    </div>
</div>

<!-- Messages -->
<?php if ($message): ?>
    <div class="alert alert-success"><?php echo $message; ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-danger"><?php echo $error; ?></div>
<?php endif; ?>

<!-- Search Bar -->
<div class="search-bar">
    <form method="GET" style="display: flex; gap: 1rem; width: 100%;">
        <input type="text" name="search" placeholder="Search users..." value="<?php echo htmlspecialchars($search); ?>" style="flex:1;">
        <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Search</button>
        <?php if ($search): ?>
            <a href="users.php" class="btn btn-secondary"><i class="fas fa-times"></i> Clear</a>
        <?php endif; ?>
        <button type="button" class="btn btn-success" onclick="showCreateModal()">
            <i class="fas fa-plus"></i> New User
        </button>
    </form>
</div>

<!-- Users Table -->
<?php if ($users && $users->num_rows > 0): ?>
<form method="POST" id="bulkForm">
    <div style="margin-bottom: 1rem; display: flex; gap: 1rem;">
        <select name="bulk_action" class="form-control" style="width: 200px;">
            <option value="">Bulk Actions</option>
            <option value="activate">Activate Selected</option>
            <option value="deactivate">Deactivate Selected</option>
            <option value="delete">Delete Selected</option>
        </select>
        <button type="submit" class="btn btn-primary" onclick="return confirm('Apply bulk action?')">Apply</button>
        <span id="selectedCount" style="align-self:center;">0 selected</span>
    </div>
    
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th width="30"><input type="checkbox" onclick="toggleAll(this)"></th>
                    <th>ID</th>
                    <th>Username</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Status</th>
                    <th>Role</th>
                    <th>Analyses</th>
                    <th>Joined</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php while($row = $users->fetch_assoc()): ?>
                <tr>
                    <td><input type="checkbox" name="user_ids[]" value="<?php echo $row['id']; ?>" class="user-checkbox" onchange="updateCount()"></td>
                    <td>#<?php echo $row['id']; ?></td>
                    <td><strong><?php echo htmlspecialchars($row['username']); ?></strong></td>
                    <td><?php echo htmlspecialchars($row['full_name'] ?: '-'); ?></td>
                    <td><?php echo htmlspecialchars($row['email']); ?></td>
                    <td>
                        <span class="status-badge <?php echo $row['is_active'] ? 'status-active' : 'status-inactive'; ?>">
                            <?php echo $row['is_active'] ? 'Active' : 'Inactive'; ?>
                        </span>
                    </td>
                    <td>
                        <?php if ($row['is_admin']): ?>
                            <span class="status-badge status-admin">Admin</span>
                        <?php else: ?>
                            <span class="status-badge" style="background:#e9ecef;">User</span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo $row['analysis_count']; ?></td>
                    <td><?php echo date('M d, Y', strtotime($row['created_at'])); ?></td>
                    <td>
                        <div class="action-buttons">
                            <a href="?edit=<?php echo $row['id']; ?>" class="action-btn btn-edit" title="Edit">
                                <i class="fas fa-edit"></i>
                            </a>
                            <a href="?toggle=<?php echo $row['id']; ?>" class="action-btn btn-toggle" title="Toggle Status">
                                <i class="fas fa-power-off"></i>
                            </a>
                            <?php if ($row['id'] != $_SESSION['user_id']): ?>
                                <a href="?toggle_admin=<?php echo $row['id']; ?>" class="action-btn btn-toggle" title="Toggle Admin">
                                    <i class="fas fa-user-shield"></i>
                                </a>
                                <a href="#" onclick="confirmDelete(<?php echo $row['id']; ?>, <?php echo $row['analysis_count']; ?>)" class="action-btn btn-delete">
                                    <i class="fas fa-trash"></i>
                                </a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</form>

<!-- Pagination -->
<?php if ($total_pages > 1): ?>
<div class="pagination">
    <?php for($i=1; $i<=$total_pages; $i++): ?>
    <a href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>" 
       class="page-link <?php echo $i==$page ? 'active' : ''; ?>"><?php echo $i; ?></a>
    <?php endfor; ?>
</div>
<?php endif; ?>

<?php else: ?>
<div style="text-align:center; padding:3rem; background:white; border-radius:10px;">
    <i class="fas fa-users" style="font-size:4rem; color:#bdc3c7;"></i>
    <p style="margin-top:1rem;">No users found</p>
</div>
<?php endif; ?>

<!-- ============================================ -->
<!-- CREATE/EDIT MODAL (SAME FORM FOR BOTH) -->
<!-- ============================================ -->
<div id="userModal" class="modal" style="display: <?php echo $edit_user ? 'block' : 'none'; ?>;">
    <div class="modal-content" style="max-width:500px;">
        <div class="modal-header">
            <h2><?php echo $edit_user ? 'Edit User' : 'Create New User'; ?></h2>
            <span class="close" onclick="closeModal()">&times;</span>
        </div>
        
        <form method="POST">
            <input type="hidden" name="action" value="<?php echo $edit_user ? 'update' : 'create'; ?>">
            <?php if ($edit_user): ?>
                <input type="hidden" name="id" value="<?php echo $edit_user['id']; ?>">
            <?php endif; ?>
            
            <div class="form-group">
                <label>Username *</label>
                <input type="text" name="username" class="form-control" required 
                       value="<?php echo $edit_user ? htmlspecialchars($edit_user['username']) : ''; ?>">
            </div>
            
            <div class="form-group">
                <label>Email *</label>
                <input type="email" name="email" class="form-control" required 
                       value="<?php echo $edit_user ? htmlspecialchars($edit_user['email']) : ''; ?>">
            </div>
            
            <div class="form-group">
                <label>Password <?php echo $edit_user ? '(leave blank to keep current)' : '*'; ?></label>
                <input type="password" name="password" class="form-control" 
                       <?php echo $edit_user ? '' : 'required'; ?>>
            </div>
            
            <div class="form-group">
                <label>Full Name</label>
                <input type="text" name="full_name" class="form-control" 
                       value="<?php echo $edit_user ? htmlspecialchars($edit_user['full_name'] ?? '') : ''; ?>">
            </div>
            
            <div class="row" style="display:grid; grid-template-columns:1fr 1fr; gap:1rem;">
                <div class="form-group">
                    <label>Age</label>
                    <input type="number" name="age" class="form-control" min="1" max="120"
                           value="<?php echo $edit_user ? ($edit_user['age'] ?? '') : ''; ?>">
                </div>
                
                <div class="form-group">
                    <label>Skin Type</label>
                    <select name="skin_type" class="form-control">
                        <option value="">Select</option>
                        <?php 
                        $types = ['normal','dry','oily','combination','sensitive'];
                        foreach($types as $type):
                            $selected = ($edit_user && ($edit_user['skin_type'] ?? '') == $type) ? 'selected' : '';
                        ?>
                        <option value="<?php echo $type; ?>" <?php echo $selected; ?>>
                            <?php echo ucfirst($type); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            
            <div class="form-group" style="display:flex; gap:2rem;">
                <label>
                    <input type="checkbox" name="is_admin" value="1" 
                           <?php echo ($edit_user && $edit_user['is_admin']) ? 'checked' : ''; ?>>
                    Administrator
                </label>
                <label>
                    <input type="checkbox" name="is_active" value="1" 
                           <?php echo ($edit_user && $edit_user['is_active']) ? 'checked' : ''; ?>
                           <?php echo !$edit_user ? 'checked' : ''; ?>>
                    Active
                </label>
            </div>
            
            <div style="display:flex; gap:1rem; justify-content:flex-end; margin-top:2rem;">
                <button type="button" class="btn btn-secondary" onclick="closeModal()">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <?php echo $edit_user ? 'Update User' : 'Create User'; ?>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Modal functions
function showCreateModal() {
    // Remove edit parameter from URL
    window.location.href = 'users.php#modal';
    // We'll use a simple approach - reload with modal flag
    // But for simplicity, just reload to clear edit mode
    if (!<?php echo json_encode((bool)$edit_user); ?>) {
        document.getElementById('userModal').style.display = 'block';
    }
}

function closeModal() {
    document.getElementById('userModal').style.display = 'none';
    // Remove edit parameter from URL without reload
    window.history.replaceState({}, '', 'users.php');
}

// Bulk actions
function toggleAll(source) {
    document.querySelectorAll('.user-checkbox').forEach(cb => cb.checked = source.checked);
    updateCount();
}

function updateCount() {
    const count = document.querySelectorAll('.user-checkbox:checked').length;
    document.getElementById('selectedCount').innerHTML = count + ' selected';
}

// Delete confirmation
function confirmDelete(userId, analysisCount) {
    let msg = 'Delete this user?';
    if (analysisCount > 0) {
        msg = `User has ${analysisCount} analyses. Delete user only? (OK) or Delete everything? (Cancel)`;
        if (confirm(msg)) {
            window.location.href = `?delete=${userId}`;
        } else {
            if (confirm('Delete user AND all analyses?')) {
                window.location.href = `?delete=${userId}&delete_analyses=1`;
            }
        }
    } else {
        if (confirm('Delete this user?')) {
            window.location.href = `?delete=${userId}`;
        }
    }
}

// Close modal with ESC key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeModal();
});

// Auto-show modal if URL has #modal
if (window.location.hash === '#modal') {
    document.getElementById('userModal').style.display = 'block';
}
</script>

<?php require_once 'includes/footer.php'; ?>