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
if (!isset($input['email']) || !isset($input['password'])) {
    sendResponse(false, 'Email and password are required');
}

// Validate reCAPTCHA response
if (!isset($input['g-recaptcha-response'])) {
    sendResponse(false, 'reCAPTCHA verification failed. Please try again.');
}

$recaptchaToken = trim($input['g-recaptcha-response']);

// Verify reCAPTCHA with Google
$verificationUrl = 'https://www.google.com/recaptcha/api/siteverify';
$postData = http_build_query([
    'secret' => RECAPTCHA_SECRET_KEY,
    'response' => $recaptchaToken
]);

$context = stream_context_create([
    'http' => [
        'method' => 'POST',
        'header' => 'Content-type: application/x-www-form-urlencoded',
        'content' => $postData
    ]
]);

$response = file_get_contents($verificationUrl, false, $context);
$recaptchaData = json_decode($response, true);

// Check if reCAPTCHA verification was successful
if (!$recaptchaData['success']) {
    sendResponse(false, 'reCAPTCHA verification failed. Please try again.');
}

$email = trim($input['email']);
$password = trim($input['password']);

// Basic validation
if (empty($email) || empty($password)) {
    sendResponse(false, 'Email and password cannot be empty');
}

// Validate email format
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    sendResponse(false, 'Invalid email format');
}

// Check if user exists
$query = "SELECT id, fullname, email, password, role, status FROM users WHERE email = ?";
$stmt = $conn->prepare($query);

if (!$stmt) {
    sendResponse(false, 'Database error: ' . $conn->error);
}

$stmt->bind_param('s', $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    sendResponse(false, 'Invalid email or password');
}

$user = $result->fetch_assoc();

// Check if account is active
if ($user['status'] !== 'active') {
    sendResponse(false, 'Your account has been deactivated');
}

// Verify password
if (!verifyPassword($password, $user['password'])) {
    sendResponse(false, 'Invalid email or password');
}

// Generate token
$token = generateToken($user['id'], $user['email']);

// Prepare user data (without password)
$userData = [
    'id' => $user['id'],
    'fullname' => $user['fullname'],
    'email' => $user['email'],
    'role' => $user['role']
];

// Update last login
$updateQuery = "UPDATE users SET updated_at = NOW() WHERE id = ?";
$updateStmt = $conn->prepare($updateQuery);
$updateStmt->bind_param('i', $user['id']);
$updateStmt->execute();

sendResponse(true, 'Login successful', [
    'token' => $token,
    'user' => $userData
]);

$stmt->close();
$conn->close();
?>