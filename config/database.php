<?php
// Load environment variables from .env file
function loadEnv() {
    $envFile = __DIR__ . '/../.env';
    if (!file_exists($envFile)) {
        return false;
    }
    
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        // Skip comments
        if (strpos(trim($line), '#') === 0) {
            continue;
        }
        
        // Parse environment variable
        if (strpos($line, '=') !== false) {
            list($name, $value) = explode('=', $line, 2);
            $name = trim($name);
            $value = trim($value);
            
            // Remove quotes if present
            if (strpos($value, '"') === 0 && strrpos($value, '"') === strlen($value) - 1) {
                $value = substr($value, 1, -1);
            } elseif (strpos($value, "'") === 0 && strrpos($value, "'") === strlen($value) - 1) {
                $value = substr($value, 1, -1);
            }
            
            // Set environment variable
            putenv("$name=$value");
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }
    return true;
}

// Load environment variables
loadEnv();

// Database configuration - from .env
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_NAME', getenv('DB_NAME') ?: 'derma_analyzer');

// API Configuration - from .env
define('HF_API_ENABLED', getenv('HF_API_ENABLED') ?: true);
define('HF_API_TOKEN', getenv('HF_API_TOKEN') ?: ''); // Token from .env if needed
define('HF_API_URL', getenv('HF_API_URL') ?: ''); // Ngrok URL from .env

// API Timeout settings - from .env with defaults
define('HF_API_TIMEOUT', (int)(getenv('HF_API_TIMEOUT') ?: 30));
define('HF_API_MAX_RETRIES', (int)(getenv('HF_API_MAX_RETRIES') ?: 3));

// File upload settings - from .env with defaults
define('MAX_FILE_SIZE', (int)(getenv('MAX_FILE_SIZE') ?: 10 * 1024 * 1024));
define('ALLOWED_EXTENSIONS', getenv('ALLOWED_EXTENSIONS') ? explode(',', getenv('ALLOWED_EXTENSIONS')) : ['jpg', 'jpeg', 'png']);
define('ALLOWED_MIME_TYPES', getenv('ALLOWED_MIME_TYPES') ? explode(',', getenv('ALLOWED_MIME_TYPES')) : ['image/jpeg', 'image/png', 'image/jpg']);
define('UPLOAD_DIR', getenv('UPLOAD_DIR') ?: __DIR__ . '/../uploads/');

// Application settings - from .env with defaults
define('APP_NAME', getenv('APP_NAME') ?: 'Derma Analyzer');
define('APP_URL', getenv('APP_URL') ?: 'http://localhost/derma');
define('APP_ENV', getenv('APP_ENV') ?: 'production');
define('ITEMS_PER_PAGE', (int)(getenv('ITEMS_PER_PAGE') ?: 10));

// Debug mode - from .env
define('DEBUG_MODE', (bool)(getenv('DEBUG_MODE') ?: false));

// Set error reporting based on environment
if (APP_ENV === 'development' || DEBUG_MODE) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}

// Create connection
function getDBConnection() {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    
    if ($conn->connect_error) {
        // Log error but don't expose details in production
        error_log("Database connection failed: " . $conn->connect_error);
        if (APP_ENV === 'development') {
            die("Connection failed: " . $conn->connect_error);
        } else {
            die("Database connection error. Please try again later.");
        }
    }
    
    $conn->set_charset("utf8");
    return $conn;
}

// Start session if not started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// Redirect if not logged in
function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit();
    }
}

// Get current user ID
function getCurrentUserId() {
    return $_SESSION['user_id'] ?? null;
}

// Get current user data
function getCurrentUser() {
    if (!isLoggedIn()) {
        return null;
    }
    
    $conn = getDBConnection();
    $user_id = $_SESSION['user_id'];
    
    $stmt = $conn->prepare("SELECT id, username, email, full_name, age, skin_type, created_at FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    
    $stmt->close();
    $conn->close();
    
    return $user;
}

// Call the ngrok API endpoint
function callDermaAPI($image_content) {
    if (!HF_API_ENABLED || empty(HF_API_URL)) {
        error_log("API not enabled or URL not configured");
        return [
            'success' => false,
            'error' => 'API not enabled or URL not configured'
        ];
    }

    $ch = curl_init(HF_API_URL);
    
    // Prepare file upload
    $temp_file = tempnam(sys_get_temp_dir(), 'derma_');
    file_put_contents($temp_file, $image_content);
    
    $cfile = new CURLFile($temp_file, 'image/jpeg', 'image.jpg');
    $post_data = ['file' => $cfile];
    
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, HF_API_TIMEOUT);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    
    // Add authorization header if token is provided
    $headers = [
        'ngrok-skip-browser-warning: true',
        'User-Agent: Mozilla/5.0'
    ];
    
    if (!empty(HF_API_TOKEN)) {
        $headers[] = 'Authorization: Bearer ' . HF_API_TOKEN;
    }
    
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    $info = curl_getinfo($ch);
    
    curl_close($ch);
    unlink($temp_file); // Clean up temp file
    
    // Log API call for debugging (only in development)
    if (APP_ENV === 'development' || DEBUG_MODE) {
        error_log("API Call - URL: " . HF_API_URL);
        error_log("API Response Code: " . $http_code);
        error_log("API Response: " . substr($response, 0, 500));
    }
    
    if ($curl_error) {
        error_log("CURL Error: " . $curl_error);
        return [
            'success' => false,
            'error' => 'Connection error: ' . $curl_error
        ];
    }
    
    if ($http_code !== 200) {
        return [
            'success' => false,
            'error' => 'API Error (Code: ' . $http_code . ')',
            'response' => $response
        ];
    }
    
    return [
        'success' => true,
        'response' => $response
    ];
}

// Parse the ngrok API response
function parseApiResponse($api_response) {
    $result = json_decode($api_response, true);
    
    if (!is_array($result) || !isset($result['success']) || !$result['success']) {
        error_log("Invalid API response format: " . print_r($result, true));
        return [
            'condition_id' => 20, // default
            'condition_name' => 'default',
            'confidence' => 0,
            'all_conditions' => []
        ];
    }
    
    // Extract primary condition
    $primary = $result['analysis']['primary_condition'] ?? null;
    $all_conditions = $result['analysis']['possible_conditions'] ?? [];
    
    if (!$primary) {
        return [
            'condition_id' => 20,
            'condition_name' => 'default',
            'confidence' => 0,
            'all_conditions' => []
        ];
    }
    
    return [
        'condition_id' => $primary['condition_id'],
        'condition_name' => $primary['condition_name'],
        'full_name' => $primary['full_name'] ?? '',
        'description' => $primary['description'] ?? '',
        'severity' => $primary['severity'] ?? 'mild',
        'emergency' => $primary['emergency'] ?? 0,
        'confidence' => $primary['confidence'] ?? 0,
        'all_conditions' => $all_conditions,
        'recommendation' => $result['recommendation'] ?? ''
    ];
}

// File upload helper
function validateAndUploadImage($file) {
    $errors = [];
    
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Error uploading file';
        return ['success' => false, 'errors' => $errors];
    }
    
    if ($file['size'] > MAX_FILE_SIZE) {
        $errors[] = 'File size too large. Maximum size is ' . (MAX_FILE_SIZE / 1024 / 1024) . 'MB';
    }
    
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime_type = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    if (!in_array($mime_type, ALLOWED_MIME_TYPES)) {
        $errors[] = 'Invalid file type. Please upload JPEG or PNG images.';
    }
    
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, ALLOWED_EXTENSIONS)) {
        $errors[] = 'Invalid file extension. Allowed: ' . implode(', ', ALLOWED_EXTENSIONS);
    }
    
    if (!empty($errors)) {
        return ['success' => false, 'errors' => $errors];
    }
    
    if (!file_exists(UPLOAD_DIR)) {
        if (!mkdir(UPLOAD_DIR, 0777, true)) {
            return [
                'success' => false,
                'errors' => ['Failed to create upload directory']
            ];
        }
    }
    
    $filename = uniqid() . '_' . time() . '.' . $extension;
    $filepath = UPLOAD_DIR . $filename;
    
    if (move_uploaded_file($file['tmp_name'], $filepath)) {
        return [
            'success' => true,
            'filename' => $filename,
            'filepath' => $filepath,
            'mime_type' => $mime_type
        ];
    } else {
        return [
            'success' => false,
            'errors' => ['Failed to move uploaded file']
        ];
    }
}

// Get skincare recommendations from database
function getRecommendations($conn, $condition_id) {
    $stmt = $conn->prepare("
        SELECT * FROM skincare_recommendations 
        WHERE condition_id = ? 
        ORDER BY priority ASC
    ");
    $stmt->bind_param("i", $condition_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();
    
    return $result;
}

// Log user activity
function logUserActivity($user_id, $action, $details = null) {
    $conn = getDBConnection();
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? null;
    
    $stmt = $conn->prepare("INSERT INTO user_activity_logs (user_id, action, ip_address, user_agent, details) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("issss", $user_id, $action, $ip, $user_agent, $details);
    $stmt->execute();
    $stmt->close();
    $conn->close();
}

// Log API call
function logApiCall($user_id, $endpoint, $request_data, $response_data, $http_code, $response_time) {
    $conn = getDBConnection();
    
    $stmt = $conn->prepare("INSERT INTO api_logs (user_id, endpoint, request_data, response_data, http_code, response_time) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("isssid", $user_id, $endpoint, $request_data, $response_data, $http_code, $response_time);
    $stmt->execute();
    $stmt->close();
    $conn->close();
}

// Admin helper function
function requireAdmin() {
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit();
    }
    
    $conn = getDBConnection();
    $user_id = $_SESSION['user_id'];
    
    $stmt = $conn->prepare("SELECT is_admin FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();
    $conn->close();
    
    if (!$user || !$user['is_admin']) {
        header('Location: ../index.php');
        exit();
    }
}

// Error logging
ini_set("log_errors", 1);
ini_set("error_log", __DIR__ . "/../error-log.txt");