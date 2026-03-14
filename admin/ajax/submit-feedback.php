<?php
require_once '../config/database.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);

if (!isset($data['analysis_id']) || !isset($data['rating'])) {
    echo json_encode(['success' => false, 'error' => 'Missing required data']);
    exit();
}

$user_id = $_SESSION['user_id'];
$analysis_id = intval($data['analysis_id']);
$rating = intval($data['rating']);
$comments = $conn->real_escape_string($data['comments'] ?? '');

$conn = getDBConnection();

// Verify analysis belongs to user
$stmt = $conn->prepare("SELECT id FROM analysis_history WHERE id = ? AND user_id = ?");
$stmt->bind_param("ii", $analysis_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();
$exists = $result->fetch_assoc();
$stmt->close();

if (!$exists) {
    echo json_encode(['success' => false, 'error' => 'Analysis not found']);
    exit();
}

// Insert feedback
$stmt = $conn->prepare("INSERT INTO user_feedback (user_id, analysis_id, feedback_type, comments) VALUES (?, ?, ?, ?)");
$feedback_type = $rating >= 4 ? 'helpful' : ($rating <= 2 ? 'not_helpful' : 'neutral');
$stmt->bind_param("iiss", $user_id, $analysis_id, $feedback_type, $comments);

if ($stmt->execute()) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'error' => 'Failed to save feedback']);
}

$stmt->close();
$conn->close();
?>