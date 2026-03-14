<?php
require_once 'config/database.php';
requireLogin();

$user = getCurrentUser();
$conn = getDBConnection();
$success = '';
$error = '';

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = $_POST['full_name'] ?? '';
    $age = $_POST['age'] ?? null;
    $skin_type = $_POST['skin_type'] ?? '';
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // Update basic info
    $stmt = $conn->prepare("UPDATE users SET full_name = ?, age = ?, skin_type = ? WHERE id = ?");
    $stmt->bind_param("sisi", $full_name, $age, $skin_type, $user['id']);
    
    if ($stmt->execute()) {
        $success = 'Profile updated successfully';
    } else {
        $error = 'Failed to update profile';
    }
    $stmt->close();
    
    // Handle password change
    if (!empty($current_password) && !empty($new_password)) {
        // Verify current password
        $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->bind_param("i", $user['id']);
        $stmt->execute();
        $result = $stmt->get_result();
        $db_password = $result->fetch_assoc()['password'];
        $stmt->close();
        
        if (password_verify($current_password, $db_password)) {
            if ($new_password === $confirm_password) {
                if (strlen($new_password) >= 6) {
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                    $stmt->bind_param("si", $hashed_password, $user['id']);
                    if ($stmt->execute()) {
                        $success .= ' Password updated successfully';
                    } else {
                        $error = 'Failed to update password';
                    }
                    $stmt->close();
                } else {
                    $error = 'New password must be at least 6 characters';
                }
            } else {
                $error = 'New passwords do not match';
            }
        } else {
            $error = 'Current password is incorrect';
        }
    }
    
    // Refresh user data
    $user = getCurrentUser();
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile - Derma Analyzer</title>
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
                <li><a href="history.php">History</a></li>
                <li><a href="profile.php" class="active">Profile</a></li>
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
    
    <!-- Profile Content -->
    <div class="container">
        <h1 style="color: white; margin-bottom: 2rem;">Your Profile</h1>
        
        <?php if ($success): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?php echo $success; ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo $error; ?>
            </div>
        <?php endif; ?>
        
        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-user-circle"></i> Personal Information</h2>
            </div>
            
            <form method="POST" action="">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem;">
                    <div class="form-group">
                        <label><i class="fas fa-user"></i> Username</label>
                        <input type="text" class="form-control" value="<?php echo htmlspecialchars($user['username']); ?>" readonly disabled>
                        <small style="color: #7f8c8d;">Username cannot be changed</small>
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-envelope"></i> Email</label>
                        <input type="email" class="form-control" value="<?php echo htmlspecialchars($user['email']); ?>" readonly disabled>
                        <small style="color: #7f8c8d;">Contact support to change email</small>
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-id-card"></i> Full Name</label>
                        <input type="text" name="full_name" class="form-control" value="<?php echo htmlspecialchars($user['full_name'] ?: ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-calendar-alt"></i> Age</label>
                        <input type="number" name="age" class="form-control" min="1" max="120" value="<?php echo htmlspecialchars($user['age'] ?: ''); ?>">
                    </div>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-tint"></i> Skin Type</label>
                    <select name="skin_type" class="form-control">
                        <option value="">Select your skin type</option>
                        <option value="normal" <?php echo $user['skin_type'] == 'normal' ? 'selected' : ''; ?>>Normal</option>
                        <option value="dry" <?php echo $user['skin_type'] == 'dry' ? 'selected' : ''; ?>>Dry</option>
                        <option value="oily" <?php echo $user['skin_type'] == 'oily' ? 'selected' : ''; ?>>Oily</option>
                        <option value="combination" <?php echo $user['skin_type'] == 'combination' ? 'selected' : ''; ?>>Combination</option>
                        <option value="sensitive" <?php echo $user['skin_type'] == 'sensitive' ? 'selected' : ''; ?>>Sensitive</option>
                    </select>
                </div>
                
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Update Profile
                </button>
            </form>
        </div>
        
        <!-- Change Password -->
        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-lock"></i> Change Password</h2>
            </div>
            
            <form method="POST" action="">
                <div class="form-group">
                    <label><i class="fas fa-lock"></i> Current Password</label>
                    <input type="password" name="current_password" class="form-control">
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-lock"></i> New Password</label>
                    <input type="password" name="new_password" class="form-control">
                    <small class="info-text">Minimum 6 characters</small>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-lock"></i> Confirm New Password</label>
                    <input type="password" name="confirm_password" class="form-control">
                </div>
                
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-key"></i> Change Password
                </button>
            </form>
        </div>
        
        <!-- Account Statistics -->
        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-chart-pie"></i> Account Statistics</h2>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem;">
                <div>
                    <strong>Member Since:</strong>
                    <p><?php echo date('F d, Y', strtotime($user['created_at'])); ?></p>
                </div>
                <div>
                    <strong>Total Analyses:</strong>
                    <p><?php 
                        $conn = getDBConnection();
                        $stmt = $conn->prepare("SELECT COUNT(*) as total FROM analysis_history WHERE user_id = ?");
                        $stmt->bind_param("i", $user['id']);
                        $stmt->execute();
                        $total = $stmt->get_result()->fetch_assoc()['total'];
                        $stmt->close();
                        $conn->close();
                        echo $total;
                    ?></p>
                </div>
                <div>
                    <strong>Last Login:</strong>
                    <p>Today</p>
                </div>
            </div>
        </div>
        
        <!-- Danger Zone -->
        <div class="card" style="border: 2px solid #e74c3c;">
            <div class="card-header">
                <h2 style="color: #e74c3c;"><i class="fas fa-exclamation-triangle"></i> Danger Zone</h2>
            </div>
            
            <p style="margin-bottom: 1rem;">Once you delete your account, there is no going back. Please be certain.</p>
            
            <button onclick="confirmDelete()" class="btn btn-danger">
                <i class="fas fa-trash"></i> Delete Account
            </button>
        </div>
    </div>
    
    <script>
        function confirmDelete() {
            if (confirm('Are you sure you want to delete your account? This action cannot be undone.')) {
                if (confirm('All your analysis history will be permanently deleted. Continue?')) {
                    window.location.href = 'delete_account.php';
                }
            }
        }
    </script>
</body>
</html>