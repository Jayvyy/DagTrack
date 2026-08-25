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
$required_fields = ['fullname', 'email', 'password'];
foreach ($required_fields as $field) {
    if (!isset($input[$field])) {
        sendResponse(false, ucfirst($field) . ' is required');
    }
}

$fullname = trim($input['fullname']);
$email = trim($input['email']);
$role = 'admin'; // Automatically set all new accounts as admin
$password = trim($input['password']);

// Validate fields are not empty
if (empty($fullname) || empty($email) || empty($password)) {
    sendResponse(false, 'All fields are required');
}

// Validate fullname (at least 2 characters)
if (strlen($fullname) < 2) {
    sendResponse(false, 'Full name must be at least 2 characters');
}

// Validate email format
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    sendResponse(false, 'Invalid email format');
}

// Validate password strength
if (strlen($password) < 8) {
    sendResponse(false, 'Password must be at least 8 characters');
}

if (!preg_match('/[A-Z]/', $password)) {
    sendResponse(false, 'Password must contain at least one uppercase letter');
}

if (!preg_match('/[0-9]/', $password)) {
    sendResponse(false, 'Password must contain at least one number');
}

// Check if email already exists
$checkQuery = "SELECT id FROM users WHERE email = ?";
$checkStmt = $conn->prepare($checkQuery);

if (!$checkStmt) {
    sendResponse(false, 'Database error: ' . $conn->error);
}

$checkStmt->bind_param('s', $email);
$checkStmt->execute();
$checkResult = $checkStmt->get_result();

if ($checkResult->num_rows > 0) {
    sendResponse(false, 'Email already registered');
}

$checkStmt->close();

// Hash password
$hashedPassword = hashPassword($password);

// Insert new user
$insertQuery = "INSERT INTO users (fullname, email, password, role, status) VALUES (?, ?, ?, ?, 'active')";
$insertStmt = $conn->prepare($insertQuery);

if (!$insertStmt) {
    sendResponse(false, 'Database error: ' . $conn->error);
}

$insertStmt->bind_param('ssss', $fullname, $email, $hashedPassword, $role);

if ($insertStmt->execute()) {
    $user_id = $insertStmt->insert_id;
    
    // Generate token
    $token = generateToken($user_id, $email);
    
    // Prepare user data
    $userData = [
        'id' => $user_id,
        'fullname' => $fullname,
        'email' => $email,
        'role' => $role
    ];
    
    sendResponse(true, 'Account created successfully', [
        'token' => $token,
        'user' => $userData
    ]);
} else {
    sendResponse(false, 'Error creating account: ' . $insertStmt->error);
}

$insertStmt->close();
$conn->close();
?>