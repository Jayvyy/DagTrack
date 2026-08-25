<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed'
    ]);
    exit();
}

require 'config.php';

// Get JSON data from request
$input = json_decode(file_get_contents('php://input'), true);

// Validate input
$required_fields = ['user_id', 'old_password', 'new_password'];
foreach ($required_fields as $field) {
    if (!isset($input[$field])) {
        sendResponse(false, ucfirst(str_replace('_', ' ', $field)) . ' is required');
    }
}

$user_id = (int)$input['user_id'];
$old_password = $input['old_password'];
$new_password = $input['new_password'];

// Validate fields are not empty
if (empty($old_password) || empty($new_password)) {
    sendResponse(false, 'Passwords cannot be empty');
}

// Validate new password strength
if (strlen($new_password) < 8) {
    sendResponse(false, 'Password must be at least 8 characters');
}

if (!preg_match('/[A-Z]/', $new_password)) {
    sendResponse(false, 'Password must contain at least one uppercase letter');
}

if (!preg_match('/[0-9]/', $new_password)) {
    sendResponse(false, 'Password must contain at least one number');
}

// Fetch user from database
$query = "SELECT id, password FROM users WHERE id = ?";
$stmt = $conn->prepare($query);

if (!$stmt) {
    sendResponse(false, 'Database error: ' . $conn->error);
}

$stmt->bind_param('i', $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    sendResponse(false, 'User not found');
}

$user = $result->fetch_assoc();
$stmt->close();

// Verify old password
if (!verifyPassword($old_password, $user['password'])) {
    sendResponse(false, 'Current password is incorrect');
}

// Hash new password
$hashedPassword = hashPassword($new_password);

// Update password in database
$updateQuery = "UPDATE users SET password = ? WHERE id = ?";
$updateStmt = $conn->prepare($updateQuery);

if (!$updateStmt) {
    sendResponse(false, 'Database error: ' . $conn->error);
}

$updateStmt->bind_param('si', $hashedPassword, $user_id);

if ($updateStmt->execute()) {
    sendResponse(true, 'Password changed successfully');
} else {
    sendResponse(false, 'Error updating password: ' . $updateStmt->error);
}

$updateStmt->close();
$conn->close();
?>
