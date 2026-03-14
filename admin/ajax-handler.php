<?php
require_once '../config/database.php';
requireAdmin();

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$response = ['success' => false, 'message' => 'Invalid action'];

switch($action) {
    case 'clear-cache':
        $cache_files = glob('../cache/*');
        $count = 0;
        foreach($cache_files as $file) {
            if(is_file($file)) { unlink($file); $count++; }
        }
        $response = ['success' => true, 'message' => "Cleared $count cache files"];
        break;
        
    case 'get-stats':
        $conn = getDBConnection();
        $response = [
            'success' => true,
            'users' => $conn->query("SELECT COUNT(*) as c FROM users")->fetch_assoc()['c'],
            'analyses' => $conn->query("SELECT COUNT(*) as c FROM analysis_history")->fetch_assoc()['c'],
            'today' => $conn->query("SELECT COUNT(*) as c FROM analysis_history WHERE DATE(analyzed_at)=CURDATE()")->fetch_assoc()['c']
        ];
        $conn->close();
        break;
        
    case 'toggle-user':
        $id = intval($_POST['id']);
        $conn = getDBConnection();
        $conn->query("UPDATE users SET is_active = NOT is_active WHERE id = $id");
        $response = ['success' => true];
        $conn->close();
        break;
}

header('Content-Type: application/json');
echo json_encode($response);